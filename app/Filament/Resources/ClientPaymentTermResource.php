<?php

namespace App\Filament\Resources;

use App\Filament\Shared\BadgeColumn;
use App\Filament\Shared\RecordResource;
use App\Filament\Shared\ResourceFields;
use App\Filament\Shared\ResourceTable;
use App\Models\ClientMilestone;
use App\Models\ClientPaymentStatus;
use App\Models\ClientPaymentSubmission;
use App\Models\ClientPaymentTerm;
use App\Models\ClientProject;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\ClientPaymentService;
use App\Services\MailSenderResolver;
use App\Services\SiteSettings;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ClientPaymentTermResource extends RecordResource
{
    protected static ?string $model = ClientPaymentTerm::class;

    protected static ?string $slug = 'client-payments';

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('viewAny', ClientPaymentTerm::class) ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('create', ClientPaymentTerm::class) ?? false;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['invoice_number', 'receipt_number', 'title'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record instanceof ClientPaymentTerm
            ? $record->invoice_number.' — '.$record->title
            : parent::getGlobalSearchResultTitle($record);
    }

    /** @return array<string, string> */
    public static function accessibleProjectOptions(?string $includeId = null): array
    {
        $user = auth()->user();
        if (! $user instanceof User || ! $user->can('client_payments.view')) {
            return [];
        }

        $query = ClientProject::query()->with('buyerProfile.user');
        if (! $user->can('client_payments.view_all') && ! $user->can('client_projects.view_all')) {
            $query->where(function (Builder $q) use ($user, $includeId): void {
                $q->whereHas('assignees', fn (Builder $a) => $a->whereKey($user->id));
                if ($includeId !== null) {
                    $q->orWhere('client_projects.id', $includeId);
                }
            });
        }

        return $query->latest('created_at')
            ->get()
            ->mapWithKeys(fn (ClientProject $p): array => [
                $p->id => $p->code.' — '.$p->title.' ('.Money::format((int) $p->active_total_amount, $p->currency).')',
            ])
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');

        return $schema->components([
            Section::make(__('client.payment_term_section'))
                ->description(__('client.payment_term_section_desc'))
                ->icon(Heroicon::OutlinedReceiptPercent)
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    Select::make('client_project_id')
                        ->label(__('client.project_label'))
                        ->options(fn (?ClientPaymentTerm $record): array => self::accessibleProjectOptions($record?->client_project_id))
                        ->searchable()
                        ->required()
                        ->live()
                        ->disabled(fn (string $operation): bool => $operation === 'edit')
                        ->dehydrated()
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            $set('client_milestone_id', null);
                            $set('percentage', null);
                            $set('amount', null);
                        })
                        ->columnSpanFull(),
                    TextInput::make('title')
                        ->label(__('client.term_title'))
                        ->required()
                        ->maxLength(255)
                        ->placeholder(__('client.term_title_placeholder')),
                    Select::make('client_milestone_id')
                        ->label(__('client.milestone'))
                        ->placeholder(__('client.optional_placeholder'))
                        ->options(function (Get $get): array {
                            $projectId = (string) ($get('client_project_id') ?? '');
                            if ($projectId === '') {
                                return [];
                            }

                            return ClientMilestone::query()
                                ->where('client_project_id', $projectId)
                                ->orderBy('sort_order')
                                ->pluck('title', 'id')
                                ->all();
                        })
                        ->searchable(),
                    TextInput::make('percentage')
                        ->label(__('client.term_percentage'))
                        ->numeric()
                        ->minValue(0.01)
                        ->maxValue(100)
                        ->step('0.01')
                        ->suffix('%')
                        ->live(onBlur: true)
                        ->extraInputAttributes(['class' => 'gv-num-input'])
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                            $projectId = (string) ($get('client_project_id') ?? '');
                            if ($projectId === '' || ! is_numeric($state)) {
                                return;
                            }
                            $project = ClientProject::query()->find($projectId);
                            if (! $project || (int) $project->active_total_amount <= 0) {
                                return;
                            }
                            $calculated = (int) round((int) $project->active_total_amount * (float) $state / 100);
                            if ($calculated > 0) {
                                $set('amount', Money::formatInput($calculated));
                            }
                        })
                        ->helperText(__('client.term_percentage_help')),
                    ResourceFields::money(
                        TextInput::make('amount')
                            ->label(__('client.term_amount'))
                            ->minValue(1)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (mixed $state, Get $get, Set $set): void {
                                $projectId = (string) ($get('client_project_id') ?? '');
                                $pct = $get('percentage');
                                if ($projectId === '' || ! is_numeric($pct)) {
                                    return;
                                }
                                $project = ClientProject::query()->find($projectId);
                                if (! $project || (int) $project->active_total_amount <= 0) {
                                    return;
                                }
                                $expected = (int) round((int) $project->active_total_amount * (float) $pct / 100);
                                if (Money::parseInput($state) !== $expected) {
                                    $set('percentage', null);
                                }
                            })
                            ->prefix(function (Get $get): string {
                                $project = filled($get('client_project_id'))
                                    ? ClientProject::query()->find($get('client_project_id'))
                                    : null;

                                return Money::prefix($project?->currency ?? 'IDR');
                            })
                            ->helperText(function (Get $get, ?ClientPaymentTerm $record): ?string {
                                $project = filled($get('client_project_id'))
                                    ? ClientProject::query()->find($get('client_project_id'))
                                    : null;
                                if (! $project) {
                                    return null;
                                }
                                $summary = $project->paymentSummary();
                                $unbilled = $summary['unbilled_total'] + ($record && ! $record->isCancelled() && ! $record->isRefunded() ? (int) $record->amount : 0);

                                return __('client.term_unbilled_remaining_help', [
                                    'remaining' => Money::format($unbilled, $project->currency),
                                    'total' => Money::format((int) $project->active_total_amount, $project->currency),
                                ]);
                            }),
                        nullable: true,
                    ),
                    DatePicker::make('due_date')
                        ->label(__('client.due_date'))
                        ->displayFormat($dateFormat),
                    TextInput::make('sort_order')
                        ->label(__('admin.sort_order'))
                        ->integer()
                        ->minValue(0)
                        ->maxValue(999)
                        ->default(1),
                    Textarea::make('description')
                        ->label(__('admin.description'))
                        ->rows(3)
                        ->maxLength(2000)
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->forInternalUser(auth()->user())
            ->with([
                'project.buyerProfile.user',
                'status',
                'paymentGateway',
                'verifier',
                'milestone',
                'submissions.attachments',
                'submissions.submitter',
                'submissions.gateway',
                'transactions.gateway',
            ]);
    }

    public static function table(Table $table): Table
    {
        $zone = ResourceTable::zone();
        $dateTimeFormat = ResourceTable::dateTimeFormat();
        $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');
        $icon = fn (Action $action) => $action->iconButton()->tooltip($action->getLabel());

        return $table
            ->heading(view('filament.table-heading', ['icon' => static::getNavigationIcon(), 'label' => static::getPluralModelLabel()]))
            ->columns([
                TextColumn::make('invoice_number')
                    ->label(__('client.invoice_number'))
                    ->fontFamily('mono')
                    ->weight(FontWeight::Medium)
                    ->description(fn (ClientPaymentTerm $record): ?string => $record->receipt_number ? __('client.receipt_short').': '.$record->receipt_number : null)
                    ->sortable()
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.$search.'%';

                        return $query->where(fn (Builder $q) => $q
                            ->where('invoice_number', 'like', $like)
                            ->orWhere('receipt_number', 'like', $like)
                            ->orWhere('title', 'like', $like)
                            ->orWhereHas('project', fn (Builder $p) => $p
                                ->where('code', 'like', $like)
                                ->orWhere('title', 'like', $like)
                                ->orWhereHas('buyerProfile', fn (Builder $b) => $b
                                    ->where('company_name', 'like', $like)
                                    ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', $like)))));
                    }),
                TextColumn::make('project_display')
                    ->label(__('client.project_label'))
                    ->state(fn (ClientPaymentTerm $record): string => $record->project ? $record->project->code.' — '.$record->project->title : '—')
                    ->url(fn (ClientPaymentTerm $record): ?string => $record->project && ! $record->project->trashed() && Gate::allows('view', $record->project)
                        ? ClientProjectResource::getUrl('view', ['record' => $record->project]).'?tab=payments'
                        : null)
                    ->wrap(),
                TextColumn::make('buyer_display')
                    ->label(__('client.buyer_label'))
                    ->state(fn (ClientPaymentTerm $record): string => $record->project?->buyerProfile?->display_name ?? '—')
                    ->color('gray')
                    ->wrap(),
                TextColumn::make('title')
                    ->label(__('client.term_title'))
                    ->description(fn (ClientPaymentTerm $record): ?string => $record->percentage !== null ? number_format((float) $record->percentage, 2).'%' : null)
                    ->wrap(),
                TextColumn::make('amount')
                    ->label(__('client.term_amount'))
                    ->state(fn (ClientPaymentTerm $record): string => Money::format((int) $record->amount, $record->currency))
                    ->alignEnd()
                    ->sortable(),
                BadgeColumn::make('status.label')
                    ->label(__('admin.status'))
                    ->color(fn (ClientPaymentTerm $record): string => $record->status?->color ?? 'gray'),
                BadgeColumn::make('mode_badge')
                    ->label(__('client.payment_mode_label'))
                    ->state(function (ClientPaymentTerm $record): string {
                        if ($record->paid_mode === ClientPaymentTerm::PAID_MODE_SANDBOX) {
                            return '[SANDBOX]';
                        }
                        if ($record->paid_mode === ClientPaymentTerm::PAID_MODE_PRODUCTION) {
                            return __('client.mode_production_short');
                        }
                        if ($record->paid_mode === ClientPaymentTerm::PAID_MODE_MANUAL) {
                            return __('client.paid_mode_manual');
                        }
                        $latestTx = $record->latestTransaction();
                        if ($latestTx && $latestTx->isSandbox()) {
                            return '[SANDBOX]';
                        }

                        return '—';
                    })
                    ->color(function (ClientPaymentTerm $record): string {
                        if ($record->paid_mode === ClientPaymentTerm::PAID_MODE_SANDBOX) {
                            return 'warning';
                        }
                        if ($record->paid_mode === ClientPaymentTerm::PAID_MODE_PRODUCTION) {
                            return 'success';
                        }
                        if ($record->paid_mode === ClientPaymentTerm::PAID_MODE_MANUAL) {
                            return 'info';
                        }
                        $latestTx = $record->latestTransaction();

                        return ($latestTx && $latestTx->isSandbox()) ? 'warning' : 'gray';
                    }),
                TextColumn::make('due_date')
                    ->label(__('client.due_date'))
                    ->date($dateFormat)
                    ->placeholder('—')
                    ->sortable()
                    ->color('gray'),
                TextColumn::make('paid_at')
                    ->label(__('client.paid_at'))
                    ->dateTime($dateTimeFormat, $zone)
                    ->placeholder('—')
                    ->sortable()
                    ->color('gray'),
            ])
            ->filters([
                SelectFilter::make('payment_status_id')
                    ->label(__('admin.status'))
                    ->options(fn (): array => ClientPaymentStatus::query()->orderBy('sort_order')->get()->pluck('label', 'id')->all())
                    ->native(false),
                SelectFilter::make('client_project_id')
                    ->label(__('client.project_label'))
                    ->options(fn (): array => self::accessibleProjectOptions())
                    ->searchable()
                    ->native(false),
                SelectFilter::make('buyer_profile_id')
                    ->label(__('client.buyer_label'))
                    ->options(fn (): array => ClientProjectResource::accessibleBuyerOptions())
                    ->searchable()
                    ->native(false)
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, string $buyerId) => $q->whereHas('project', fn (Builder $p) => $p->where('buyer_profile_id', $buyerId)),
                    )),
                SelectFilter::make('paid_mode')
                    ->label(__('client.payment_mode_label'))
                    ->options([
                        ClientPaymentTerm::PAID_MODE_PRODUCTION => __('client.paid_mode_production'),
                        ClientPaymentTerm::PAID_MODE_MANUAL => __('client.paid_mode_manual'),
                        ClientPaymentTerm::PAID_MODE_SANDBOX => '[SANDBOX] '.__('client.paid_mode_sandbox'),
                    ])
                    ->native(false)
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        function (Builder $q, string $mode): Builder {
                            if ($mode === ClientPaymentTerm::PAID_MODE_SANDBOX) {
                                return $q->where(fn (Builder $sub) => $sub
                                    ->where('paid_mode', ClientPaymentTerm::PAID_MODE_SANDBOX)
                                    ->orWhereHas('transactions', fn (Builder $t) => $t->where('mode', PaymentGateway::MODE_SANDBOX)));
                            }

                            return $q->where('paid_mode', $mode);
                        },
                    )),
                SelectFilter::make('queue')
                    ->label(__('client.payment_queue_filter'))
                    ->options([
                        'pending_verification' => __('client.queue_pending_verification'),
                        'overdue' => __('client.queue_overdue'),
                    ])
                    ->native(false)
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'pending_verification' => $query->whereHas('status', fn (Builder $s) => $s->where('code', 'pending_verification')),
                        'overdue' => $query
                            ->whereHas('status', fn (Builder $s) => $s->whereIn('code', ['unpaid', 'overdue', 'rejected']))
                            ->whereNotNull('due_date')
                            ->whereDate('due_date', '<', now($zone)->toDateString()),
                        default => $query,
                    }),
                ResourceTable::dateRange('date', __('admin.date_range'), 'issued_at'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                $icon(Action::make('reviewProof')
                    ->label(__('client.review_manual_proof'))
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('warning')
                    ->visible(function (ClientPaymentTerm $record): bool {
                        if ($record->trashed() || ! Gate::allows('verify', $record)) {
                            return false;
                        }

                        return $record->submissions->contains(fn (ClientPaymentSubmission $s): bool => $s->isPending());
                    })
                    ->modalHeading(fn (ClientPaymentTerm $record): string => __('client.review_manual_proof_heading', ['invoice' => $record->invoice_number]))
                    ->modalWidth(Width::TwoExtraLarge)
                    ->modalSubmitActionLabel(__('client.confirm_review_btn'))
                    ->schema(fn (ClientPaymentTerm $record): array => self::reviewProofSchema($record, $zone, $dateFormat, $dateTimeFormat))
                    ->action(function (ClientPaymentTerm $record, array $data): void {
                        self::handleReviewProofAction($record, $data);
                    })),
                $icon(Action::make('sendReminder')
                    ->label(__('client.send_payment_reminder'))
                    ->icon(Heroicon::OutlinedBellAlert)
                    ->color('warning')
                    ->visible(fn (ClientPaymentTerm $record): bool => ! $record->trashed() && Gate::allows('remind', $record))
                    ->modalHeading(fn (ClientPaymentTerm $record): string => __('client.send_payment_reminder_heading', ['invoice' => $record->invoice_number]))
                    ->modalDescription(__('client.send_payment_reminder_desc'))
                    ->modalWidth(Width::Medium)
                    ->modalIcon(Heroicon::OutlinedBellAlert)
                    ->modalIconColor('warning')
                    ->modalSubmitActionLabel(__('client.send_payment_reminder_btn'))
                    ->schema(fn (): array => self::sendReminderSchema())
                    ->action(function (ClientPaymentTerm $record, array $data): void {
                        self::handleSendReminderAction($record, $data);
                    })),
                $icon(Action::make('printInvoice')
                    ->label(__('client.print_invoice'))
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('info')
                    ->hidden(fn (ClientPaymentTerm $record): bool => $record->trashed())
                    ->url(fn (ClientPaymentTerm $record): string => route('admin.client-payments.invoice', ['term' => $record->id]))
                    ->openUrlInNewTab()),
                $icon(Action::make('printReceipt')
                    ->label(__('client.print_receipt'))
                    ->icon(Heroicon::OutlinedDocumentCheck)
                    ->color('success')
                    ->visible(fn (ClientPaymentTerm $record): bool => ! $record->trashed() && in_array($record->statusCode(), ['paid', 'refunded'], true) && filled($record->receipt_number))
                    ->url(fn (ClientPaymentTerm $record): string => route('admin.client-payments.receipt', ['term' => $record->id]))
                    ->openUrlInNewTab()),
                $icon(Action::make('refundPaymentTerm')
                    ->label(__('client.refund_term_btn'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('danger')
                    ->visible(fn (ClientPaymentTerm $record): bool => ! $record->trashed() && Gate::allows('refund', $record))
                    ->modalHeading(fn (ClientPaymentTerm $record): string => __('client.refund_term_heading', ['invoice' => $record->invoice_number]))
                    ->modalWidth(Width::Medium)
                    ->modalIcon(Heroicon::OutlinedExclamationTriangle)
                    ->modalIconColor('danger')
                    ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedArrowUturnLeft))
                    ->modalSubmitActionLabel(__('client.refund_term_btn'))
                    ->schema([
                        Textarea::make('refund_reason')
                            ->label(__('client.refund_reason'))
                            ->required()
                            ->minLength(3)
                            ->maxLength(2000)
                            ->rows(4),
                    ])
                    ->action(function (ClientPaymentTerm $record, array $data): void {
                        /** @var User $actor */
                        $actor = auth()->user();
                        app(ClientPaymentService::class)->refundTerm($record, $actor, (string) ($data['refund_reason'] ?? ''));
                        Notification::make()->success()->title(__('client.refund_term_success'))->send();
                    })),
                $icon(EditAction::make()->color('primary'))
                    ->hidden(fn (ClientPaymentTerm $record): bool => $record->trashed() || $record->isPaid() || $record->isRefunded() || ! static::canEdit($record)),
                $icon(DeleteAction::make()->color('danger'))
                    ->hidden(fn (ClientPaymentTerm $record): bool => $record->trashed() || $record->isPaid() || $record->isRefunded() || ! static::canDelete($record)),
                $icon(RestoreAction::make()->color('success')),
                ActionGroup::make([ForceDeleteAction::make()])
                    ->icon(Heroicon::OutlinedEllipsisHorizontal)
                    ->iconButton()
                    ->color('gray')
                    ->label(__('ui.more_actions'))
                    ->tooltip(__('ui.more_actions')),
            ])
            ->defaultSort('issued_at', 'desc')
            ->emptyStateIcon(static::getNavigationIcon());
    }

    /** @return array<int, Component> */
    public static function reviewProofSchema(
        ClientPaymentTerm $term,
        string $zone,
        string $dateFormat,
        string $dateTimeFormat,
    ): array {
        $submission = $term->submissions()
            ->where('review_status', ClientPaymentSubmission::STATUS_PENDING)
            ->with(['attachments', 'submitter', 'gateway'])
            ->latest('created_at')
            ->first();

        return [
            View::make('filament.admin.payment-proof-review')
                ->viewData([
                    'term' => $term,
                    'submission' => $submission,
                    'zone' => $zone,
                    'dateFormat' => $dateFormat,
                    'dateTimeFormat' => $dateTimeFormat,
                ]),
            Radio::make('decision')
                ->label(__('client.review_decision'))
                ->options([
                    'approve' => __('client.review_decision_approve'),
                    'reject' => __('client.review_decision_reject'),
                ])
                ->default('approve')
                ->required()
                ->live(),
            Textarea::make('rejection_reason')
                ->label(__('client.rejection_reason'))
                ->placeholder(__('client.rejection_reason_placeholder'))
                ->rows(3)
                ->maxLength(2000)
                ->required(fn (Get $get): bool => $get('decision') === 'reject')
                ->visible(fn (Get $get): bool => $get('decision') === 'reject'),
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function handleReviewProofAction(ClientPaymentTerm $term, array $data): void
    {
        /** @var User $actor */
        $actor = auth()->user();
        $submission = $term->submissions()
            ->where('review_status', ClientPaymentSubmission::STATUS_PENDING)
            ->latest('created_at')
            ->first();

        if (! $submission) {
            Notification::make()
                ->warning()
                ->title(__('client.submission_already_reviewed'))
                ->send();

            return;
        }

        try {
            if (($data['decision'] ?? '') === 'reject') {
                app(ClientPaymentService::class)->rejectManualProof(
                    $submission,
                    $actor,
                    (string) ($data['rejection_reason'] ?? ''),
                );
                Notification::make()->warning()->title(__('client.payment_proof_rejected_notice'))->send();
            } else {
                app(ClientPaymentService::class)->verifyManualProof($submission, $actor);
                Notification::make()->success()->title(__('client.payment_proof_verified_notice'))->send();
            }
        } catch (ValidationException $e) {
            Notification::make()
                ->danger()
                ->title(collect($e->errors())->flatten()->first() ?: __('client.submission_already_reviewed'))
                ->send();
        }
    }

    /** @return array<int, Component> */
    public static function sendReminderSchema(): array
    {
        $resolver = app(MailSenderResolver::class);
        $lockedSender = $resolver->isLockedFor('billing');

        return [
            Select::make('mail_sender')
                ->label(__('fields.mail_sender'))
                ->options(fn (): array => $resolver->selectOptions('billing'))
                ->default('default')
                ->searchable()
                ->selectablePlaceholder(false)
                ->disabled($lockedSender)
                ->helperText($lockedSender
                    ? __('mail_senders.helpers.locked_by_routing')
                    : __('mail_senders.helpers.select_sender')),
            Textarea::make('note')
                ->label(__('client.reminder_custom_note'))
                ->placeholder(__('client.reminder_custom_note_placeholder'))
                ->rows(3)
                ->maxLength(1000),
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function handleSendReminderAction(ClientPaymentTerm $term, array $data): void
    {
        /** @var User $actor */
        $actor = auth()->user();
        $senderKey = filled($data['mail_sender'] ?? null) && $data['mail_sender'] !== 'default'
            ? (string) $data['mail_sender']
            : null;

        try {
            $sent = app(ClientPaymentService::class)->sendManualReminder(
                $term,
                $actor,
                filled($data['note'] ?? null) ? (string) $data['note'] : null,
                $senderKey,
            );
            Notification::make()
                ->success()
                ->title(__('client.payment_reminder_sent_notice', ['count' => $sent]))
                ->send();
        } catch (ValidationException $e) {
            Notification::make()
                ->danger()
                ->title(collect($e->errors())->flatten()->first() ?: __('client.payment_reminder_not_payable'))
                ->send();
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ClientPaymentTermHandlers\ListRecords::route('/'),
            'create' => ClientPaymentTermHandlers\CreateRecord::route('/create'),
            'edit' => ClientPaymentTermHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
