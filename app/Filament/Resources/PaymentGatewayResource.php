<?php

namespace App\Filament\Resources;

use App\Filament\Shared\BadgeColumn;
use App\Filament\Shared\RecordResource;
use App\Filament\Shared\ResourceTable;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\ClientPaymentService;
use App\Services\Payments\PaymentGatewayRegistry;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PaymentGatewayResource extends RecordResource
{
    protected static ?string $model = PaymentGateway::class;

    protected static ?string $slug = 'payment-gateways';

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('ui.system');
    }

    public static function getNavigationSort(): ?int
    {
        return 85;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('viewAny', PaymentGateway::class) ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('create', PaymentGateway::class) ?? false;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['code', 'driver'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record instanceof PaymentGateway
            ? $record->label.' ('.$record->code.')'
            : parent::getGlobalSearchResultTitle($record);
    }

    public static function form(Schema $schema): Schema
    {
        $registry = app(PaymentGatewayRegistry::class);

        $secretInput = fn (string $column, string $label, string $placeholder = ''): TextInput => TextInput::make($column)
            ->label($label)
            ->password()
            ->autocomplete('new-password')
            ->maxLength(512)
            ->placeholder($placeholder)
            ->formatStateUsing(fn (): ?string => null)
            ->dehydrated(fn (?string $state): bool => filled($state))
            ->helperText(fn (?PaymentGateway $record): string => $record?->hasStoredSecret($column)
                ? __('client.secret_stored_keep_blank')
                : __('client.secret_not_set_help'))
            ->hint(fn (?PaymentGateway $record): ?string => $record?->hasStoredSecret($column)
                ? __('client.secret_stored_badge')
                : null)
            ->hintColor('success')
            ->extraInputAttributes([
                'readonly' => true,
                'x-on:focus' => '$el.removeAttribute(\'readonly\')',
                'x-on:pointerdown' => '$el.removeAttribute(\'readonly\')',
                'data-lpignore' => 'true',
                'data-1p-ignore' => 'true',
            ]);

        $isManual = fn (Get $get): bool => $get('driver') === PaymentGateway::DRIVER_MANUAL;
        $needsMerchantId = fn (Get $get): bool => in_array($get('driver'), [
            PaymentGateway::DRIVER_MIDTRANS,
            PaymentGateway::DRIVER_TRIPAY,
            PaymentGateway::DRIVER_DUITKU,
        ], true);
        $needsWebhookSecret = fn (Get $get): bool => $get('driver') === PaymentGateway::DRIVER_XENDIT;

        return $schema->components([
            // Section 1: General Settings (allows creating > 1 gateway simultaneously via Select Provider)
            Section::make(__('client.gateway_general_section'))
                ->description(__('client.gateway_general_section_desc'))
                ->icon(Heroicon::OutlinedCreditCard)
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    Select::make('driver')
                        ->label(__('client.gateway_provider'))
                        ->options(fn (): array => $registry->options())
                        ->default(PaymentGateway::DRIVER_MIDTRANS)
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set, Get $get, string $operation): void {
                            if ($operation !== 'create' || blank($state)) {
                                return;
                            }
                            if (blank($get('code'))) {
                                $set('code', Str::slug($state.'-'.Str::lower(Str::random(4))));
                            }
                            if ($state === PaymentGateway::DRIVER_MANUAL) {
                                $set('enabled_channels', ['bank_transfer']);
                            } elseif (empty($get('enabled_channels'))) {
                                $set('enabled_channels', ['qris', 'va', 'ewallet']);
                            }
                        })
                        ->helperText(__('client.gateway_provider_help')),
                    TextInput::make('code')
                        ->label(__('client.gateway_code'))
                        ->required()
                        ->maxLength(60)
                        ->regex('/^[a-z0-9][a-z0-9_-]{1,59}$/')
                        ->unique(ignoreRecord: true)
                        ->live(onBlur: true)
                        ->placeholder('midtrans-utama')
                        ->helperText(__('client.gateway_code_help')),
                    TextInput::make('name.id')
                        ->label(__('fields.name_id'))
                        ->required()
                        ->maxLength(120)
                        ->placeholder('Midtrans (QRIS & Virtual Account)'),
                    TextInput::make('name.en')
                        ->label(__('fields.name_en'))
                        ->required()
                        ->maxLength(120)
                        ->placeholder('Midtrans (QRIS & Virtual Account)'),
                    Textarea::make('description.id')
                        ->label(__('fields.description_id'))
                        ->rows(2)
                        ->maxLength(500),
                    Textarea::make('description.en')
                        ->label(__('fields.description_en'))
                        ->rows(2)
                        ->maxLength(500),
                    Radio::make('mode')
                        ->label(__('client.gateway_active_mode'))
                        ->options([
                            PaymentGateway::MODE_SANDBOX => __('client.gateway_mode_sandbox_label'),
                            PaymentGateway::MODE_PRODUCTION => __('client.gateway_mode_production_label'),
                        ])
                        ->descriptions([
                            PaymentGateway::MODE_SANDBOX => __('client.gateway_mode_sandbox_desc'),
                            PaymentGateway::MODE_PRODUCTION => __('client.gateway_mode_production_desc'),
                        ])
                        ->default(PaymentGateway::MODE_SANDBOX)
                        ->required()
                        ->live()
                        ->columnSpanFull(),
                    View::make('filament.admin.payment-gateway-mode-warning')
                        ->viewData(fn (Get $get): array => [
                            'mode' => (string) ($get('mode') ?: PaymentGateway::MODE_SANDBOX),
                        ])
                        ->columnSpanFull(),
                    Toggle::make('is_active')
                        ->label(__('client.gateway_is_active'))
                        ->default(false)
                        ->helperText(__('client.gateway_is_active_help')),
                    Toggle::make('is_default')
                        ->label(__('client.gateway_is_default'))
                        ->default(false)
                        ->helperText(__('client.gateway_is_default_help')),
                    TextInput::make('sort_order')
                        ->label(__('admin.sort_order'))
                        ->integer()
                        ->minValue(0)
                        ->maxValue(999)
                        ->default(0),
                    Select::make('supported_currencies')
                        ->label(__('client.supported_currencies'))
                        ->options([
                            'IDR' => 'IDR (Rupiah)',
                            'USD' => 'USD (US Dollar)',
                        ])
                        ->multiple()
                        ->minItems(1)
                        ->default(['IDR'])
                        ->required(),
                    CheckboxList::make('enabled_channels')
                        ->label(__('client.enabled_channels'))
                        ->options(fn (): array => $registry->channelOptions())
                        ->columns(['default' => 2, 'md' => 3])
                        ->default(['qris', 'va', 'ewallet'])
                        ->columnSpanFull(),
                ]),

            // Section 2: Separate Sandbox & Production Credential Tabs
            Section::make(__('client.gateway_credentials_section'))
                ->description(__('client.gateway_credentials_section_desc'))
                ->icon(Heroicon::OutlinedKey)
                ->columnSpanFull()
                ->schema([
                    Tabs::make('gateway_mode_credentials')
                        ->columnSpanFull()
                        ->tabs([
                            Tab::make(__('client.gateway_tab_sandbox'))
                                ->key('sandbox', isInheritable: false)
                                ->icon(Heroicon::OutlinedBeaker)
                                ->columns(2)
                                ->schema([
                                    View::make('filament.admin.payment-gateway-endpoint-box')
                                        ->viewData(fn (Get $get): array => [
                                            'mode' => PaymentGateway::MODE_SANDBOX,
                                            'driver' => (string) ($get('driver') ?: PaymentGateway::DRIVER_MIDTRANS),
                                        ])
                                        ->columnSpanFull(),
                                    TextInput::make('sandbox_merchant_id')
                                        ->label(__('client.merchant_id_sandbox'))
                                        ->maxLength(120)
                                        ->visible(fn (Get $get): bool => ! $isManual($get) && $needsMerchantId($get)),
                                    TextInput::make('sandbox_client_key')
                                        ->label(__('client.client_key_sandbox'))
                                        ->maxLength(255)
                                        ->visible(fn (Get $get): bool => ! $isManual($get)),
                                    $secretInput('sandbox_server_key', __('client.server_key_sandbox'))
                                        ->visible(fn (Get $get): bool => ! $isManual($get)),
                                    $secretInput('sandbox_webhook_secret', __('client.webhook_secret_sandbox'))
                                        ->visible(fn (Get $get): bool => ! $isManual($get) && $needsWebhookSecret($get)),

                                    // Manual Transfer optional Sandbox bank fields
                                    TextInput::make('sandbox_extra_config.bank_name')
                                        ->label(__('client.manual_bank_name').' (Sandbox)')
                                        ->maxLength(120)
                                        ->visible($isManual),
                                    TextInput::make('sandbox_extra_config.account_number')
                                        ->label(__('client.manual_account_number').' (Sandbox)')
                                        ->maxLength(80)
                                        ->visible($isManual),
                                    TextInput::make('sandbox_extra_config.account_holder')
                                        ->label(__('client.manual_account_holder').' (Sandbox)')
                                        ->maxLength(120)
                                        ->visible($isManual)
                                        ->columnSpanFull(),
                                    Textarea::make('sandbox_extra_config.instructions_id')
                                        ->label(__('client.manual_instructions_id').' (Sandbox)')
                                        ->rows(2)
                                        ->maxLength(1000)
                                        ->visible($isManual),
                                    Textarea::make('sandbox_extra_config.instructions_en')
                                        ->label(__('client.manual_instructions_en').' (Sandbox)')
                                        ->rows(2)
                                        ->maxLength(1000)
                                        ->visible($isManual),

                                    Actions::make([
                                        Action::make('testSandboxConnection')
                                            ->label(__('client.test_sandbox_connection'))
                                            ->icon(Heroicon::OutlinedSignal)
                                            ->color('warning')
                                            ->outlined()
                                            ->visible(fn (?PaymentGateway $record): bool => $record !== null && $record->exists)
                                            ->action(function (PaymentGateway $record): void {
                                                /** @var User $actor */
                                                $actor = auth()->user();
                                                $res = app(ClientPaymentService::class)->testGatewayConnection($record, PaymentGateway::MODE_SANDBOX, $actor);
                                                $res['ok']
                                                    ? Notification::make()->success()->title($res['message'])->send()
                                                    : Notification::make()->danger()->title($res['message'])->persistent()->send();
                                            }),
                                    ])->columnSpanFull(),
                                ]),

                            Tab::make(__('client.gateway_tab_production'))
                                ->key('production', isInheritable: false)
                                ->icon(Heroicon::OutlinedShieldCheck)
                                ->columns(2)
                                ->schema([
                                    View::make('filament.admin.payment-gateway-endpoint-box')
                                        ->viewData(fn (Get $get): array => [
                                            'mode' => PaymentGateway::MODE_PRODUCTION,
                                            'driver' => (string) ($get('driver') ?: PaymentGateway::DRIVER_MIDTRANS),
                                        ])
                                        ->columnSpanFull(),
                                    TextInput::make('production_merchant_id')
                                        ->label(__('client.merchant_id_production'))
                                        ->maxLength(120)
                                        ->visible(fn (Get $get): bool => ! $isManual($get) && $needsMerchantId($get)),
                                    TextInput::make('production_client_key')
                                        ->label(__('client.client_key_production'))
                                        ->maxLength(255)
                                        ->visible(fn (Get $get): bool => ! $isManual($get)),
                                    $secretInput('production_server_key', __('client.server_key_production'))
                                        ->visible(fn (Get $get): bool => ! $isManual($get)),
                                    $secretInput('production_webhook_secret', __('client.webhook_secret_production'))
                                        ->visible(fn (Get $get): bool => ! $isManual($get) && $needsWebhookSecret($get)),

                                    // Manual Transfer Production bank details
                                    TextInput::make('production_extra_config.bank_name')
                                        ->label(__('client.manual_bank_name'))
                                        ->maxLength(120)
                                        ->placeholder('Bank Central Asia (BCA)')
                                        ->visible($isManual),
                                    TextInput::make('production_extra_config.account_number')
                                        ->label(__('client.manual_account_number'))
                                        ->maxLength(80)
                                        ->placeholder('1234567890')
                                        ->visible($isManual),
                                    TextInput::make('production_extra_config.account_holder')
                                        ->label(__('client.manual_account_holder'))
                                        ->maxLength(120)
                                        ->placeholder('PT Gavreka Teknologi')
                                        ->visible($isManual)
                                        ->columnSpanFull(),
                                    Textarea::make('production_extra_config.instructions_id')
                                        ->label(__('client.manual_instructions_id'))
                                        ->rows(3)
                                        ->maxLength(1500)
                                        ->placeholder('Cantumkan nomor invoice pada berita transfer lalu unggah bukti bayar di Portal Buyer.')
                                        ->visible($isManual),
                                    Textarea::make('production_extra_config.instructions_en')
                                        ->label(__('client.manual_instructions_en'))
                                        ->rows(3)
                                        ->maxLength(1500)
                                        ->placeholder('Include the invoice number in your transfer note and upload the receipt in the Buyer Portal.')
                                        ->visible($isManual),

                                    Actions::make([
                                        Action::make('testProductionConnection')
                                            ->label(__('client.test_production_connection'))
                                            ->icon(Heroicon::OutlinedSignal)
                                            ->color('success')
                                            ->outlined()
                                            ->visible(fn (?PaymentGateway $record): bool => $record !== null && $record->exists)
                                            ->action(function (PaymentGateway $record): void {
                                                /** @var User $actor */
                                                $actor = auth()->user();
                                                $res = app(ClientPaymentService::class)->testGatewayConnection($record, PaymentGateway::MODE_PRODUCTION, $actor);
                                                $res['ok']
                                                    ? Notification::make()->success()->title($res['message'])->send()
                                                    : Notification::make()->danger()->title($res['message'])->persistent()->send();
                                            }),
                                    ])->columnSpanFull(),
                                ]),
                        ]),
                ]),

            // Section 3: Auto-generated Webhook Callback URL & Return URL with 1-click copy
            Section::make(__('client.gateway_urls_section'))
                ->description(__('client.gateway_urls_section_desc'))
                ->icon(Heroicon::OutlinedLink)
                ->columnSpanFull()
                ->schema([
                    View::make('filament.admin.payment-gateway-urls')
                        ->viewData(function (Get $get, ?PaymentGateway $record): array {
                            $code = filled($get('code')) ? Str::lower(trim((string) $get('code'))) : ($record?->code ?: 'kode-gateway');
                            $driver = (string) ($get('driver') ?: $record?->driver ?: PaymentGateway::DRIVER_MIDTRANS);
                            $webhookUrl = route('payments.webhook', ['gateway' => $code]);
                            $returnUrl = url('/payments/return/{transaction}');

                            return [
                                'driver' => $driver,
                                'webhookUrl' => $webhookUrl,
                                'returnUrl' => $returnUrl,
                                'isManual' => $driver === PaymentGateway::DRIVER_MANUAL,
                            ];
                        })
                        ->columnSpanFull(),
                ]),

            // Section 4: Dynamic Built-In Setup Guide (updates live with Select Provider!)
            Section::make(__('client.gateway_setup_guide_section'))
                ->description(__('client.gateway_setup_guide_section_desc'))
                ->icon(Heroicon::OutlinedBookOpen)
                ->columnSpanFull()
                ->schema([
                    View::make('filament.admin.payment-gateway-setup-guide')
                        ->viewData(function (Get $get, ?PaymentGateway $record) use ($registry): array {
                            $driverCode = (string) ($get('driver') ?: $record?->driver ?: PaymentGateway::DRIVER_MIDTRANS);
                            if (! in_array($driverCode, PaymentGateway::DRIVERS, true)) {
                                $driverCode = PaymentGateway::DRIVER_MIDTRANS;
                            }
                            $code = filled($get('code')) ? Str::lower(trim((string) $get('code'))) : ($record?->code ?: 'kode-gateway');
                            $webhookUrl = route('payments.webhook', ['gateway' => $code]);
                            $returnUrl = url('/payments/return/{transaction}');

                            return [
                                'guide' => $registry->driver($driverCode)->setupGuide(app()->getLocale(), $webhookUrl, $returnUrl),
                                'driverCode' => $driverCode,
                            ];
                        })
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('webhookLogs');
    }

    public static function table(Table $table): Table
    {
        $zone = ResourceTable::zone();
        $dateTimeFormat = ResourceTable::dateTimeFormat();
        $registry = app(PaymentGatewayRegistry::class);
        $icon = fn (Action $action) => $action->iconButton()->tooltip($action->getLabel());

        return $table
            ->heading(view('filament.table-heading', ['icon' => static::getNavigationIcon(), 'label' => static::getPluralModelLabel()]))
            ->columns([
                TextColumn::make('label')
                    ->label(__('client.gateway_name'))
                    ->state(fn (PaymentGateway $record): string => $record->label)
                    ->description(fn (PaymentGateway $record): string => $record->code)
                    ->weight(FontWeight::Medium)
                    ->wrap()
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.$search.'%';

                        return $query->where(fn (Builder $q) => $q
                            ->where('code', 'like', $like)
                            ->orWhere('driver', 'like', $like)
                            ->orWhere('name->id', 'like', $like)
                            ->orWhere('name->en', 'like', $like));
                    }),
                BadgeColumn::make('driver')
                    ->label(__('client.gateway_provider'))
                    ->color(fn (string $state): string => $state === PaymentGateway::DRIVER_MANUAL ? 'info' : 'primary')
                    ->badgeLabel(fn (string $state): string => $registry->providerLabel($state)),
                BadgeColumn::make('mode')
                    ->label(__('client.gateway_active_mode'))
                    ->color(fn (string $state): string => $state === PaymentGateway::MODE_PRODUCTION ? 'success' : 'warning')
                    ->badgeLabel(fn (string $state): string => $state === PaymentGateway::MODE_PRODUCTION
                        ? __('client.mode_production_short')
                        : __('client.mode_sandbox_short')),
                BadgeColumn::make('is_active')
                    ->label(__('admin.active'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->badgeLabel(fn (bool $state): string => $state ? __('admin.yes') : __('admin.no')),
                BadgeColumn::make('is_default')
                    ->label(__('client.gateway_default_col'))
                    ->color(fn (bool $state): string => $state ? 'primary' : 'gray')
                    ->badgeLabel(fn (bool $state): string => $state ? __('client.default_badge') : '—'),
                TextColumn::make('sort_order')
                    ->label(__('admin.sort_order'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                BadgeColumn::make('last_test_status')
                    ->label(__('client.gateway_last_test'))
                    ->placeholder('—')
                    ->color(fn (?string $state): string => match ($state) {
                        'ok' => 'success',
                        'failed' => 'danger',
                        default => 'gray',
                    })
                    ->badgeLabel(fn (?string $state, PaymentGateway $record): string => match ($state) {
                        'ok' => strtoupper((string) $record->last_test_mode).' · '.__('client.test_ok'),
                        'failed' => strtoupper((string) $record->last_test_mode).' · '.__('client.test_failed'),
                        default => __('client.test_never'),
                    })
                    ->tooltip(fn (PaymentGateway $record): ?string => $record->last_tested_at
                        ? $record->last_tested_at->timezone($zone)->translatedFormat($dateTimeFormat).' — '.($record->last_test_message ?? '')
                        : null),
            ])
            ->filters([
                SelectFilter::make('driver')
                    ->label(__('client.gateway_provider'))
                    ->options(fn (): array => $registry->options())
                    ->native(false),
                SelectFilter::make('mode')
                    ->label(__('client.gateway_active_mode'))
                    ->options([
                        PaymentGateway::MODE_SANDBOX => __('client.mode_sandbox_short'),
                        PaymentGateway::MODE_PRODUCTION => __('client.mode_production_short'),
                    ])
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
                $icon(Action::make('webhookLogs')
                    ->label(__('client.webhook_logs_heading'))
                    ->icon(Heroicon::OutlinedDocumentMagnifyingGlass)
                    ->color('info')
                    ->modalHeading(fn (PaymentGateway $record): string => __('client.webhook_logs_for', ['name' => $record->label]))
                    ->modalWidth(Width::FourExtraLarge)
                    ->modalContent(fn (PaymentGateway $record) => view('filament.admin.payment-gateway-webhook-logs', [
                        'gateway' => $record,
                        'logs' => $record->webhookLogs()->limit(25)->get(),
                        'zone' => $zone,
                        'dateTimeFormat' => $dateTimeFormat,
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('admin.close'))),
                $icon(EditAction::make()->color('primary'))
                    ->hidden(fn (PaymentGateway $record): bool => $record->trashed()),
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
            'index' => PaymentGatewayHandlers\ListRecords::route('/'),
            'create' => PaymentGatewayHandlers\CreateRecord::route('/create'),
            'edit' => PaymentGatewayHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
