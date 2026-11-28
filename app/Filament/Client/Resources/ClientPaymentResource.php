<?php

namespace App\Filament\Client\Resources;

use App\Filament\Client\Resources\ClientPaymentResource\Pages\ListClientPayments;
use App\Filament\Shared\BadgeColumn;
use App\Filament\Shared\ResourceFields;
use App\Filament\Shared\ResourceTable;
use App\Models\ClientPaymentStatus;
use App\Models\ClientPaymentTerm;
use App\Models\ClientProject;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\ClientAttachmentService;
use App\Services\ClientPaymentService;
use App\Services\SiteSettings;
use App\Support\Money;
use App\Support\UploadLimits;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;

class ClientPaymentResource extends Resource
{
    protected static ?string $model = ClientPaymentTerm::class;

    protected static ?string $slug = 'payments';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 20;

    public static function getNavigationLabel(): string
    {
        return __('client.buyer_payments_nav');
    }

    public static function getModelLabel(): string
    {
        return __('client.buyer_payments_nav');
    }

    public static function getPluralModelLabel(): string
    {
        return __('client.buyer_payments_nav');
    }

    public static function canViewAny(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User
            && $user->is_active
            && ! $user->trashed()
            && $user->can('client_portal.access')
            && ! $user->can('dashboard.access');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $buyer */
        $buyer = Filament::auth()->user();

        return parent::getEloquentQuery()
            ->visibleToBuyer($buyer)
            ->with([
                'status',
                'project' => fn ($q) => $q->select(ClientProject::BUYER_SAFE_COLUMNS),
                'paymentGateway',
                'submissions' => fn ($q) => $q->latest('created_at'),
                'transactions' => fn ($q) => $q->latest('created_at'),
            ]);
    }

    public static function table(Table $table): Table
    {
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
                            ->orWhereHas('project', fn (Builder $p) => $p->where('code', 'like', $like)->orWhere('title', 'like', $like)));
                    }),
                TextColumn::make('project_display')
                    ->label(__('client.my_projects'))
                    ->state(fn (ClientPaymentTerm $record): string => $record->project ? $record->project->code.' — '.$record->project->title : '—')
                    ->url(fn (ClientPaymentTerm $record): ?string => $record->project
                        ? ClientProjectResource::getUrl('view', ['record' => $record->project], panel: 'client').'?tab=payments'
                        : null)
                    ->wrap(),
                TextColumn::make('title')
                    ->label(__('client.term_title'))
                    ->wrap(),
                TextColumn::make('amount')
                    ->label(__('client.term_amount'))
                    ->state(fn (ClientPaymentTerm $record): string => Money::format((int) $record->amount, $record->currency))
                    ->alignEnd()
                    ->sortable(),
                BadgeColumn::make('status.label')
                    ->label(__('admin.status'))
                    ->color(fn (ClientPaymentTerm $record): string => $record->status?->color ?? 'gray'),
                BadgeColumn::make('sandbox_flag')
                    ->label(__('client.payment_mode_label'))
                    ->state(fn (ClientPaymentTerm $record): string => $record->isSandboxPaid()
                        ? '[SANDBOX]'
                        : ($record->paid_mode ? __('client.paid_mode_'.$record->paid_mode) : '—'))
                    ->color(fn (ClientPaymentTerm $record): string => match (true) {
                        $record->isSandboxPaid() => 'warning',
                        $record->paid_mode === ClientPaymentTerm::PAID_MODE_PRODUCTION => 'success',
                        $record->paid_mode === ClientPaymentTerm::PAID_MODE_MANUAL => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('due_date')
                    ->label(__('client.due_date'))
                    ->date($dateFormat)
                    ->placeholder('—')
                    ->sortable()
                    ->color('gray'),
            ])
            ->filters([
                SelectFilter::make('payment_status_id')
                    ->label(__('admin.status'))
                    ->options(fn (): array => ClientPaymentStatus::query()->where('is_active', true)->orderBy('sort_order')->get()->pluck('label', 'id')->all())
                    ->native(false),
                SelectFilter::make('client_project_id')
                    ->label(__('client.my_projects'))
                    ->options(function (): array {
                        /** @var User|null $buyer */
                        $buyer = Filament::auth()->user();

                        return ClientProject::query()
                            ->visibleToBuyer($buyer)
                            ->orderBy('title')
                            ->get()
                            ->mapWithKeys(fn (ClientProject $p): array => [$p->id => $p->code.' — '.$p->title])
                            ->all();
                    })
                    ->native(false),
            ])
            ->recordActions([
                Action::make('payNow')
                    ->label(__('client.pay_now_btn'))
                    ->icon(Heroicon::OutlinedCreditCard)
                    ->color('primary')
                    ->visible(fn (ClientPaymentTerm $record): bool => $record->isPayable())
                    ->modalHeading(fn (ClientPaymentTerm $record): string => __('client.pay_now_modal_heading', [
                        'invoice' => $record->invoice_number,
                        'amount' => Money::format((int) $record->amount, $record->currency),
                    ]))
                    ->modalWidth(Width::Large)
                    ->modalSubmitActionLabel(__('client.proceed_payment_btn'))
                    ->schema(fn (ClientPaymentTerm $record): array => self::payNowFormSchema($record))
                    ->action(function (ClientPaymentTerm $record, array $data, $livewire) {
                        return self::handlePayNowAction($record, $data, $livewire);
                    }),
                $icon(Action::make('printInvoice')
                    ->label(__('client.print_invoice'))
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('info')
                    ->url(fn (ClientPaymentTerm $record): string => route('client.payments.invoice', ['term' => $record->id]))
                    ->openUrlInNewTab()),
                $icon(Action::make('printReceipt')
                    ->label(__('client.print_receipt'))
                    ->icon(Heroicon::OutlinedDocumentCheck)
                    ->color('success')
                    ->visible(fn (ClientPaymentTerm $record): bool => in_array($record->statusCode(), ['paid', 'refunded'], true) && filled($record->receipt_number))
                    ->url(fn (ClientPaymentTerm $record): string => route('client.payments.receipt', ['term' => $record->id]))
                    ->openUrlInNewTab()),
            ])
            ->defaultSort('issued_at', 'desc')
            ->emptyStateIcon(static::getNavigationIcon())
            ->emptyStateHeading(__('client.buyer_no_invoices_title'))
            ->emptyStateDescription(__('client.buyer_no_invoices_body'));
    }

    /**
     * Multi-gateway checkout & manual transfer upload schema shared between
     * Buyer Portal payments table and Project Workspace Payments tab.
     *
     * @return array<int, Component>
     */
    public static function payNowFormSchema(ClientPaymentTerm $term): array
    {
        $gateways = app(ClientPaymentService::class)->activeGatewaysForCurrency($term->currency);
        $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');
        $maxKb = UploadLimits::effectiveKb();

        if ($gateways->isEmpty()) {
            return [
                View::make('filament.client.partials.manual-gateway-info')
                    ->viewData([
                        'gateway' => null,
                        'emptyGateways' => true,
                        'term' => $term,
                    ]),
            ];
        }

        $options = [];
        $descriptions = [];
        $defaultGatewayId = $gateways->first()?->id;
        foreach ($gateways as $gw) {
            $label = $gw->label;
            if ($gw->isSandbox() && ! $gw->isManual()) {
                $label .= ' [SANDBOX]';
            }
            $options[$gw->id] = $label;
            $descriptions[$gw->id] = $gw->description_text
                ?: ($gw->isManual() ? __('client.gateway_option_manual_desc') : __('client.gateway_option_online_desc'));
        }

        $isSelectedManual = function (Get $get) use ($gateways): bool {
            $selectedId = (string) ($get('payment_gateway_id') ?? '');
            $gw = $gateways->firstWhere('id', $selectedId);

            return $gw instanceof PaymentGateway && $gw->isManual();
        };

        $zone = (string) app(SiteSettings::class)->get('timezone', 'Asia/Jakarta');
        $todayInZone = now($zone)->toDateString();

        return [
            Radio::make('payment_gateway_id')
                ->label(__('client.choose_payment_method'))
                ->options($options)
                ->descriptions($descriptions)
                ->default($defaultGatewayId)
                ->required()
                ->live(),

            View::make('filament.client.partials.manual-gateway-info')
                ->viewData(function (Get $get) use ($gateways, $term): array {
                    $selectedId = (string) ($get('payment_gateway_id') ?? '');
                    $gw = $gateways->firstWhere('id', $selectedId);

                    return [
                        'gateway' => $gw,
                        'emptyGateways' => false,
                        'term' => $term,
                    ];
                }),

            ResourceFields::money(
                TextInput::make('transfer_amount')
                    ->label(__('client.transfer_amount'))
                    ->minValue(1)
                    ->default((int) $term->amount)
                    ->prefix(Money::prefix($term->currency))
                    ->required($isSelectedManual)
                    ->visible($isSelectedManual),
                nullable: true,
            ),

            DatePicker::make('transfer_date')
                ->label(__('client.transfer_date'))
                ->default($todayInZone)
                ->maxDate($todayInZone)
                ->displayFormat($dateFormat)
                ->required($isSelectedManual)
                ->visible($isSelectedManual),

            TextInput::make('sender_bank_name')
                ->label(__('client.sender_bank_name'))
                ->placeholder('BCA / Mandiri / BNI / BRI')
                ->maxLength(120)
                ->required($isSelectedManual)
                ->visible($isSelectedManual),

            TextInput::make('sender_account_name')
                ->label(__('client.sender_account_name'))
                ->maxLength(120)
                ->required($isSelectedManual)
                ->visible($isSelectedManual),

            FileUpload::make('proof_files')
                ->label(__('client.upload_payment_proof'))
                ->multiple()
                ->storeFiles(false)
                ->acceptedFileTypes(ClientAttachmentService::acceptedMimes(false))
                ->maxSize($maxKb)
                ->maxFiles(4)
                ->required($isSelectedManual)
                ->visible($isSelectedManual)
                ->helperText(__('client.upload_payment_proof_help', ['max' => Number::fileSize($maxKb * 1024)])),

            Textarea::make('reference_note')
                ->label(__('client.reference_note_optional'))
                ->rows(2)
                ->maxLength(2000)
                ->visible($isSelectedManual),
        ];
    }

    /**
     * Executes selected gateway checkout (redirects to online gateway or saves private manual proof).
     *
     * @param  array<string, mixed>  $data
     */
    public static function handlePayNowAction(ClientPaymentTerm $term, array $data, object $livewire): mixed
    {
        /** @var User $buyer */
        $buyer = Filament::auth()->user();
        abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $term), 404);

        $gatewayId = (string) ($data['payment_gateway_id'] ?? '');
        $gateway = PaymentGateway::query()->whereKey($gatewayId)->where('is_active', true)->first();

        if (! $gateway) {
            Notification::make()->danger()->title(__('client.gateway_inactive_error'))->send();

            return null;
        }

        $service = app(ClientPaymentService::class);

        try {
            if ($gateway->isManual()) {
                $files = array_values(array_filter(
                    Arr::wrap($data['proof_files'] ?? []),
                    fn (mixed $f): bool => $f instanceof UploadedFile,
                ));

                $service->submitManualProof($term, $buyer, [
                    'payment_gateway_id' => $gateway->id,
                    'transfer_amount' => $data['transfer_amount'] ?? $term->amount,
                    'transfer_date' => $data['transfer_date'] ?? now(ResourceTable::zone())->toDateString(),
                    'sender_bank_name' => $data['sender_bank_name'] ?? '',
                    'sender_account_name' => $data['sender_account_name'] ?? '',
                    'reference_note' => $data['reference_note'] ?? null,
                ], $files);

                Notification::make()->success()->title(__('client.manual_proof_submitted_notice'))->send();

                return null;
            }

            $checkout = $service->initiateGatewayCheckout($term, $gateway, $buyer);
            if (filled($checkout['checkout_url'])) {
                if (method_exists($livewire, 'redirect')) {
                    return $livewire->redirect($checkout['checkout_url']);
                }
            }

            Notification::make()->success()->title(__('client.gateway_checkout_created_notice'))->send();
        } catch (ValidationException $e) {
            $mapped = [];
            foreach ($e->errors() as $key => $messages) {
                $field = $key === 'attachments' ? 'proof_files' : $key;
                $mapped[str_starts_with($field, 'mountedActions.') ? $field : 'mountedActions.0.data.'.$field] = $messages;
            }
            throw ValidationException::withMessages($mapped);
        }

        return null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClientPayments::route('/'),
        ];
    }
}
