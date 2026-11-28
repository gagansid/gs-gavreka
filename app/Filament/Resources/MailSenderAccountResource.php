<?php

namespace App\Filament\Resources;

use App\Filament\Shared\BadgeColumn;
use App\Filament\Shared\RecordResource;
use App\Filament\Shared\ResourceTable;
use App\Jobs\Email\SendQueuedMailJob;
use App\Models\MailSenderAccount;
use App\Models\QueueJobRun;
use App\Models\User;
use App\Services\MailRuntimeConfig;
use App\Services\MailSenderResolver;
use App\Services\Queue\QueueTracker;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MailSenderAccountResource extends RecordResource
{
    protected static ?string $model = MailSenderAccount::class;

    protected static ?string $slug = 'mail-senders';

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return Heroicon::OutlinedAtSymbol;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('viewAny', MailSenderAccount::class) ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('create', MailSenderAccount::class) ?? false;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'from_name', 'from_address', 'reply_to_address'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record instanceof MailSenderAccount
            ? $record->name.' <'.$record->from_address.'>'
            : parent::getGlobalSearchResultTitle($record);
    }

    /**
     * Active internal staff options for linking a sender profile to a specific User.
     *
     * @return array<string, string>
     */
    public static function staffOptions(): array
    {
        return User::query()
            ->where('is_active', true)
            ->whereNotNull('email')
            ->where(function ($q): void {
                $q->whereHas('roles.permissions', fn ($p) => $p->where('name', 'dashboard.access'))
                    ->orWhereHas('permissions', fn ($p) => $p->where('name', 'dashboard.access'));
            })
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (User $user): array => [$user->id => $user->name.' <'.$user->email.'>'])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function purposeOptions(): array
    {
        $options = [];
        foreach (MailSenderAccount::PURPOSES as $purpose) {
            $options[$purpose] = __('mail_senders.purposes.'.$purpose);
        }

        return $options;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('mail_senders.sections.identity'))
                ->description(__('mail_senders.sections.identity_desc'))
                ->icon(Heroicon::OutlinedUserCircle)
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')
                        ->label(__('mail_senders.fields.name'))
                        ->required()
                        ->maxLength(120)
                        ->placeholder(__('mail_senders.placeholders.name')),
                    Select::make('user_id')
                        ->label(__('mail_senders.fields.user'))
                        ->options(fn (): array => self::staffOptions())
                        ->searchable()
                        ->preload()
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set, Get $get): void {
                            if (blank($state)) {
                                return;
                            }
                            $user = User::query()->find($state);
                            if (! $user) {
                                return;
                            }
                            if (blank($get('name'))) {
                                $set('name', $user->name);
                            }
                            if (blank($get('from_name'))) {
                                $set('from_name', $user->name);
                            }
                            if (blank($get('from_address')) && filled($user->email)) {
                                $set('from_address', $user->email);
                            }
                            if (blank($get('reply_to_address')) && filled($user->email)) {
                                $set('reply_to_address', $user->email);
                            }
                        })
                        ->helperText(__('mail_senders.helpers.user')),
                    TextInput::make('from_name')
                        ->label(__('mail_senders.fields.from_name'))
                        ->required()
                        ->maxLength(120)
                        ->placeholder('Tim Gavreka'),
                    TextInput::make('from_address')
                        ->label(__('mail_senders.fields.from_address'))
                        ->email()
                        ->required()
                        ->maxLength(254)
                        ->prefixIcon(Heroicon::OutlinedEnvelope)
                        ->placeholder('halo@gavreka.id'),
                    TextInput::make('reply_to_address')
                        ->label(__('mail_senders.fields.reply_to_address'))
                        ->email()
                        ->maxLength(254)
                        ->prefixIcon(Heroicon::OutlinedArrowUturnLeft)
                        ->helperText(__('mail_senders.helpers.reply_to')),
                    Select::make('purposes')
                        ->label(__('mail_senders.fields.purposes'))
                        ->options(fn (): array => self::purposeOptions())
                        ->multiple()
                        ->searchable()
                        ->helperText(__('mail_senders.helpers.purposes')),
                    Toggle::make('is_default')
                        ->label(__('mail_senders.fields.is_default'))
                        ->default(false)
                        ->helperText(__('mail_senders.helpers.is_default')),
                    Toggle::make('is_active')
                        ->label(__('admin.active'))
                        ->default(true),
                    TextInput::make('sort_order')
                        ->label(__('admin.sort_order'))
                        ->integer()
                        ->minValue(0)
                        ->maxValue(999)
                        ->default(0),
                ]),

            Section::make(__('mail_senders.sections.smtp'))
                ->description(__('mail_senders.sections.smtp_desc'))
                ->icon(Heroicon::OutlinedServerStack)
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    Toggle::make('use_custom_smtp')
                        ->label(__('mail_senders.fields.use_custom_smtp'))
                        ->helperText(__('mail_senders.helpers.use_custom_smtp'))
                        ->default(false)
                        ->live()
                        ->columnSpanFull(),
                    TextInput::make('smtp_host')
                        ->label(__('fields.smtp_host'))
                        ->maxLength(255)
                        ->placeholder('smtp.gmail.com')
                        ->required(fn (Get $get): bool => (bool) $get('use_custom_smtp'))
                        ->visible(fn (Get $get): bool => (bool) $get('use_custom_smtp')),
                    TextInput::make('smtp_port')
                        ->label(__('fields.smtp_port'))
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(65535)
                        ->placeholder('587')
                        ->visible(fn (Get $get): bool => (bool) $get('use_custom_smtp')),
                    Select::make('smtp_scheme')
                        ->label(__('fields.smtp_scheme'))
                        ->options(['smtp' => 'SMTP / STARTTLS', 'smtps' => 'SMTPS'])
                        ->default('smtp')
                        ->selectablePlaceholder(false)
                        ->helperText(__('fields.smtp_scheme_help'))
                        ->visible(fn (Get $get): bool => (bool) $get('use_custom_smtp')),
                    TextInput::make('smtp_username')
                        ->label(__('fields.smtp_username'))
                        ->maxLength(255)
                        ->visible(fn (Get $get): bool => (bool) $get('use_custom_smtp')),
                    TextInput::make('smtp_password')
                        ->label(__('fields.smtp_password'))
                        ->password()
                        ->revealable()
                        ->autocomplete('new-password')
                        ->maxLength(512)
                        ->formatStateUsing(fn (): ?string => null)
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->helperText(fn (?MailSenderAccount $record): string => filled($record?->getRawOriginal('smtp_password'))
                            ? __('mail_senders.helpers.smtp_password_stored')
                            : __('fields.smtp_password_help'))
                        ->hint(fn (?MailSenderAccount $record): ?string => filled($record?->getRawOriginal('smtp_password'))
                            ? __('mail_senders.stored_badge')
                            : null)
                        ->hintColor('success')
                        ->extraInputAttributes([
                            'readonly' => true,
                            'x-on:focus' => '$el.removeAttribute(\'readonly\')',
                            'x-on:pointerdown' => '$el.removeAttribute(\'readonly\')',
                            'data-lpignore' => 'true',
                            'data-1p-ignore' => 'true',
                        ])
                        ->visible(fn (Get $get): bool => (bool) $get('use_custom_smtp'))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['user']);
    }

    public static function table(Table $table): Table
    {
        $zone = ResourceTable::zone();
        $dateTimeFormat = ResourceTable::dateTimeFormat();
        $icon = fn (Action $action) => $action->iconButton()->tooltip($action->getLabel());

        return $table
            ->heading(view('filament.table-heading', ['icon' => static::getNavigationIcon(), 'label' => static::getPluralModelLabel()]))
            ->columns([
                TextColumn::make('name')
                    ->label(__('mail_senders.fields.name'))
                    ->description(fn (MailSenderAccount $record): string => $record->from_name.' <'.$record->from_address.'>')
                    ->weight(FontWeight::Medium)
                    ->wrap()
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.$search.'%';

                        return $query->where(fn (Builder $q) => $q
                            ->where('name', 'like', $like)
                            ->orWhere('from_name', 'like', $like)
                            ->orWhere('from_address', 'like', $like)
                            ->orWhere('reply_to_address', 'like', $like));
                    }),
                TextColumn::make('user.name')
                    ->label(__('mail_senders.fields.user'))
                    ->description(fn (MailSenderAccount $record): ?string => $record->user?->email)
                    ->placeholder('—')
                    ->wrap(),
                BadgeColumn::make('use_custom_smtp')
                    ->label(__('mail_senders.fields.smtp_mode'))
                    ->color(fn (bool $state): string => $state ? 'primary' : 'gray')
                    ->badgeLabel(fn (bool $state): string => $state
                        ? __('mail_senders.smtp_custom_short')
                        : __('mail_senders.smtp_global_short'))
                    ->tooltip(fn (MailSenderAccount $record): ?string => $record->hasValidCustomSmtp()
                        ? trim(($record->smtp_host ?? '').($record->smtp_port ? ':'.$record->smtp_port : ''))
                        : null),
                TextColumn::make('purposes')
                    ->label(__('mail_senders.fields.purposes'))
                    ->state(function (MailSenderAccount $record): string {
                        $list = is_array($record->purposes) ? $record->purposes : [];
                        if ($list === []) {
                            return '—';
                        }

                        return collect($list)
                            ->map(fn (string $code): string => __('mail_senders.purposes.'.$code))
                            ->join(', ');
                    })
                    ->color('gray')
                    ->wrap(),
                BadgeColumn::make('is_default')
                    ->label(__('mail_senders.fields.is_default_col'))
                    ->color(fn (bool $state): string => $state ? 'primary' : 'gray')
                    ->badgeLabel(fn (bool $state): string => $state ? __('mail_senders.default_badge') : '—'),
                BadgeColumn::make('is_active')
                    ->label(__('admin.active'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->badgeLabel(fn (bool $state): string => $state ? __('admin.yes') : __('admin.no')),
                TextColumn::make('updated_at')
                    ->label(__('admin.fields.updated_at'))
                    ->dateTime($dateTimeFormat, $zone)
                    ->color('gray')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('use_custom_smtp')
                    ->label(__('mail_senders.fields.smtp_mode'))
                    ->placeholder(__('admin.all'))
                    ->trueLabel(__('mail_senders.smtp_custom_short'))
                    ->falseLabel(__('mail_senders.smtp_global_short'))
                    ->native(false),
                TernaryFilter::make('is_active')
                    ->label(__('admin.active'))
                    ->placeholder(__('admin.all'))
                    ->trueLabel(__('admin.yes'))
                    ->falseLabel(__('admin.no'))
                    ->native(false),
                TrashedFilter::make(),
            ])
            ->recordActions([
                $icon(Action::make('sendTestEmail')
                    ->label(__('mail_senders.actions.send_test'))
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->color('info')
                    ->hidden(fn (MailSenderAccount $record): bool => $record->trashed() || ! $record->is_active)
                    ->modalWidth(Width::Medium)
                    ->modalIcon(Heroicon::OutlinedPaperAirplane)
                    ->modalHeading(fn (MailSenderAccount $record): string => __('mail_senders.modals.test_heading', ['name' => $record->name]))
                    ->modalDescription(__('mail_senders.modals.test_desc'))
                    ->modalSubmitActionLabel(__('fields.test_email'))
                    ->schema([
                        TextInput::make('recipient_email')
                            ->label(__('mail_senders.fields.recipient_email'))
                            ->email()
                            ->required()
                            ->maxLength(254)
                            ->default(fn (): ?string => auth()->user()?->email),
                    ])
                    ->action(function (MailSenderAccount $record, array $data): void {
                        $senderKey = MailSenderResolver::keyForAccount($record);
                        $resolver = app(MailSenderResolver::class);
                        if (! $resolver->isAvailable($senderKey, 'general')) {
                            Notification::make()
                                ->warning()
                                ->title(__('fields.test_email_smtp_required'))
                                ->body(__('fields.test_email_smtp_required_body'))
                                ->send();

                            return;
                        }

                        /** @var User $actor */
                        $actor = auth()->user();
                        $recipient = trim((string) ($data['recipient_email'] ?? '')) ?: (string) $actor->email;

                        try {
                            $job = new SendQueuedMailJob(
                                kind: SendQueuedMailJob::KIND_TEST_EMAIL,
                                recipientEmail: $recipient,
                                subjectLabel: __('security.mail_test_subject', ['brand' => config('app.name', 'Gavreka')]),
                                mailData: [
                                    'user_id' => $actor->id,
                                    'recipient_name' => $actor->name,
                                    'locale' => $actor->locale ?: config('app.locale', 'id'),
                                ],
                                senderKey: $senderKey,
                                purpose: 'general',
                            );
                            $job->triggeredById = (string) $actor->getKey();
                            $job->triggeredByName = $actor->name;
                            QueueTracker::rememberManagedJob($job);

                            dispatch($job);

                            $run = QueueJobRun::withTrashed()->with('status')->find($job->queueRunId());
                            if ($run?->isCompleted()) {
                                Notification::make()->title(__('fields.test_email_sent'))->success()->send();
                            } else {
                                Notification::make()
                                    ->title(__('fields.test_email_queued'))
                                    ->body(__('mail_senders.notices.test_queued_body', ['code' => $run?->reference_code ?? '—']))
                                    ->info()
                                    ->send();
                            }
                        } catch (\Throwable $e) {
                            report($e);
                            Notification::make()
                                ->title(__('fields.test_email_failed'))
                                ->body(MailRuntimeConfig::diagnoseFailure($e))
                                ->danger()
                                ->send();
                        }
                    })),
                $icon(EditAction::make()->color('primary'))
                    ->hidden(fn (MailSenderAccount $record): bool => $record->trashed()),
                $icon(DeleteAction::make()->color('danger')),
                $icon(RestoreAction::make()->color('success')),
                ActionGroup::make([ForceDeleteAction::make()])
                    ->icon(Heroicon::OutlinedEllipsisHorizontal)
                    ->iconButton()
                    ->color('gray')
                    ->label(__('ui.more_actions'))
                    ->tooltip(__('ui.more_actions')),
            ])
            ->defaultSort('sort_order', 'asc')
            ->emptyStateIcon(static::getNavigationIcon());
    }

    public static function getPages(): array
    {
        return [
            'index' => MailSenderAccountHandlers\ListRecords::route('/'),
            'create' => MailSenderAccountHandlers\CreateRecord::route('/create'),
            'edit' => MailSenderAccountHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
