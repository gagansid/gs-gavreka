<?php

namespace App\Filament\Resources\ClientProjectHandlers\Concerns;

use App\Filament\Resources\ClientPaymentTermResource;
use App\Filament\Shared\ResourceFields;
use App\Filament\Shared\ResourceTable;
use App\Models\ClientPaymentTerm;
use App\Models\ClientProject;
use App\Models\User;
use App\Services\ClientPaymentService;
use App\Services\SiteSettings;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Payment term CRUD, manual proof review, manual payment reminders, and refund actions (strictly gated from Developers).
 */
trait HandlesPaymentActions
{
    public function createPaymentTermAction(): Action
    {
        return Action::make('createPaymentTerm')
            ->label(__('client.add_payment_term'))
            ->icon(Heroicon::OutlinedPlus)
            ->color('primary')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('createForProject', [ClientPaymentTerm::class, $this->getRecord()]))
            ->authorize(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('createForProject', [ClientPaymentTerm::class, $this->getRecord()]))
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalIcon(Heroicon::OutlinedReceiptPercent)
            ->modalHeading(__('client.add_payment_term_heading'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->schema(function (): array {
                if (! Gate::allows('createForProject', [ClientPaymentTerm::class, $this->getRecord()])) {
                    return [];
                }

                return $this->paymentTermFormSchema();
            })
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    abort_unless(Gate::allows('createForProject', [ClientPaymentTerm::class, $record]), 403);
                    /** @var User $actor */
                    $actor = auth()->user();
                    app(ClientPaymentService::class)->createTerm($record, $actor, $data);
                    Notification::make()->success()->title(__('client.payment_term_created_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function editPaymentTermAction(): Action
    {
        return Action::make('editPaymentTerm')
            ->label(__('admin.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && $this->canSeePaymentsTab() && (auth()->user()?->can('client_payments.update') ?? false))
            ->authorize(fn (): bool => ! $this->getRecord()->trashed() && $this->canSeePaymentsTab() && (auth()->user()?->can('client_payments.update') ?? false))
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalIcon(Heroicon::OutlinedPencilSquare)
            ->modalHeading(__('client.edit_payment_term_heading'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->fillForm(function (array $arguments): array {
                $term = $this->findProjectPaymentTerm((string) ($arguments['term'] ?? ''));
                abort_unless(Gate::allows('update', $term), 403);

                return [
                    'title' => $term->title,
                    'client_milestone_id' => $term->client_milestone_id,
                    'percentage' => $term->percentage,
                    'amount' => $term->amount,
                    'due_date' => $term->due_date?->toDateString(),
                    'sort_order' => $term->sort_order,
                    'description' => $term->description,
                ];
            })
            ->schema(function (array $arguments): array {
                $termId = (string) ($arguments['term'] ?? '');
                if ($termId === '' || ! $this->canSeePaymentsTab() || ! (auth()->user()?->can('client_payments.update') ?? false)) {
                    return [];
                }
                $term = $this->findProjectPaymentTerm($termId);
                if (! Gate::allows('update', $term)) {
                    return [];
                }

                return $this->paymentTermFormSchema($term);
            })
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $term = $this->findProjectPaymentTerm((string) ($arguments['term'] ?? ''));
                    abort_unless(Gate::allows('update', $term), 403);
                    app(ClientPaymentService::class)->updateTerm($term, $actor, $data);
                    Notification::make()->success()->title(__('admin.saved'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function reviewPaymentProofAction(): Action
    {
        return Action::make('reviewPaymentProof')
            ->label(__('client.review_manual_proof'))
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('warning')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && $this->canSeePaymentsTab() && (auth()->user()?->can('client_payments.verify') ?? false))
            ->authorize(fn (): bool => ! $this->getRecord()->trashed() && $this->canSeePaymentsTab() && (auth()->user()?->can('client_payments.verify') ?? false))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading(function (array $arguments): string {
                $termId = (string) ($arguments['term'] ?? '');
                if ($termId === '') {
                    return __('client.review_manual_proof');
                }
                $term = $this->findProjectPaymentTerm($termId);
                abort_unless(Gate::allows('verify', $term), 403);

                return __('client.review_manual_proof_heading', ['invoice' => $term->invoice_number]);
            })
            ->modalSubmitActionLabel(__('client.confirm_review_btn'))
            ->schema(function (array $arguments): array {
                $termId = (string) ($arguments['term'] ?? '');
                if ($termId === '' || ! $this->canSeePaymentsTab() || ! (auth()->user()?->can('client_payments.verify') ?? false)) {
                    return [];
                }
                $term = $this->findProjectPaymentTerm($termId);
                if (! Gate::allows('verify', $term)) {
                    return [];
                }
                $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');

                return ClientPaymentTermResource::reviewProofSchema(
                    $term,
                    ResourceTable::zone(),
                    $dateFormat,
                    ResourceTable::dateTimeFormat(),
                );
            })
            ->action(function (array $data, array $arguments): void {
                $term = $this->findProjectPaymentTerm((string) ($arguments['term'] ?? ''));
                abort_unless(Gate::allows('verify', $term), 403);
                ClientPaymentTermResource::handleReviewProofAction($term, $data);
            });
    }

    public function sendPaymentReminderAction(): Action
    {
        return Action::make('sendPaymentReminder')
            ->label(__('client.send_payment_reminder'))
            ->icon(Heroicon::OutlinedBellAlert)
            ->color('warning')
            ->visible(function (): bool {
                $user = auth()->user();

                return ! $this->getRecord()->trashed()
                    && $this->canSeePaymentsTab()
                    && $user instanceof User
                    && ($user->can('client_payments.update') || $user->can('client_payments.verify') || $user->can('client_payments.create'));
            })
            ->authorize(function (): bool {
                $user = auth()->user();

                return ! $this->getRecord()->trashed()
                    && $this->canSeePaymentsTab()
                    && $user instanceof User
                    && ($user->can('client_payments.update') || $user->can('client_payments.verify') || $user->can('client_payments.create'));
            })
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedBellAlert)
            ->modalIconColor('warning')
            ->modalHeading(function (array $arguments): string {
                $termId = (string) ($arguments['term'] ?? '');
                if ($termId === '') {
                    return __('client.send_payment_reminder');
                }
                $term = $this->findProjectPaymentTerm($termId);
                abort_unless(Gate::allows('remind', $term), 403);

                return __('client.send_payment_reminder_heading', ['invoice' => $term->invoice_number]);
            })
            ->modalDescription(__('client.send_payment_reminder_desc'))
            ->modalSubmitActionLabel(__('client.send_payment_reminder_btn'))
            ->schema(fn (): array => ClientPaymentTermResource::sendReminderSchema())
            ->action(function (array $data, array $arguments): void {
                $term = $this->findProjectPaymentTerm((string) ($arguments['term'] ?? ''));
                abort_unless(Gate::allows('remind', $term), 403);
                ClientPaymentTermResource::handleSendReminderAction($term, $data);
            });
    }

    public function refundPaymentTermAction(): Action
    {
        return Action::make('refundPaymentTerm')
            ->label(__('client.refund_term_btn'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('danger')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && $this->canSeePaymentsTab() && (auth()->user()?->can('client_payments.refund') ?? false))
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalIconColor('danger')
            ->modalHeading(function (array $arguments): string {
                $term = $this->findProjectPaymentTerm((string) ($arguments['term'] ?? ''));
                abort_unless(Gate::allows('refund', $term), 403);

                return __('client.refund_term_heading', ['invoice' => $term->invoice_number]);
            })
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
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $term = $this->findProjectPaymentTerm((string) ($arguments['term'] ?? ''));
                    app(ClientPaymentService::class)->refundTerm($term, $actor, (string) ($data['refund_reason'] ?? ''));
                    Notification::make()->success()->title(__('client.refund_term_success'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function deletePaymentTermAction(): Action
    {
        return Action::make('deletePaymentTerm')
            ->label(__('admin.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && $this->canSeePaymentsTab() && (auth()->user()?->can('client_payments.delete') ?? false))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalIconColor('danger')
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedTrash))
            ->modalSubmitActionLabel(__('admin.delete'))
            ->action(function (array $arguments): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $term = $this->findProjectPaymentTerm((string) ($arguments['term'] ?? ''));
                    abort_unless(Gate::forUser($actor)->allows('delete', $term), 403);
                    $term->delete();
                    Notification::make()->success()->title(__('client.payment_term_deleted_notice'))->send();
                } catch (ValidationException $e) {
                    Notification::make()
                        ->danger()
                        ->title(collect($e->errors())->flatten()->first() ?: __('client.payment_term_paid_delete_blocked'))
                        ->send();
                }
            });
    }

    /** @return array<int, Component> */
    protected function paymentTermFormSchema(?ClientPaymentTerm $editingTerm = null): array
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();
        $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');
        $summary = $record->paymentSummary();
        $remaining = $summary['unbilled_total'] + ($editingTerm ? max(0, (int) $editingTerm->amount) : 0);

        return [
            Grid::make(['default' => 1, 'md' => 2])->schema([
                TextInput::make('title')
                    ->label(__('client.term_title'))
                    ->required()
                    ->maxLength(255)
                    ->placeholder(__('client.term_title_placeholder')),
                Select::make('client_milestone_id')
                    ->label(__('client.milestone'))
                    ->placeholder(__('client.optional_placeholder'))
                    ->options(fn (): array => $this->milestoneOptions())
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
                    ->afterStateUpdated(function (?string $state, Set $set) use ($record): void {
                        if (! is_numeric($state) || (int) $record->active_total_amount <= 0) {
                            return;
                        }
                        $calculated = (int) round((int) $record->active_total_amount * (float) $state / 100);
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
                        ->prefix(Money::prefix($record->currency))
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (mixed $state, Get $get, Set $set) use ($record): void {
                            $pct = $get('percentage');
                            if (! is_numeric($pct) || (int) $record->active_total_amount <= 0) {
                                return;
                            }
                            $expected = (int) round((int) $record->active_total_amount * (float) $pct / 100);
                            if (Money::parseInput($state) !== $expected) {
                                $set('percentage', null);
                            }
                        })
                        ->helperText(__('client.term_unbilled_remaining_help', [
                            'remaining' => Money::format($remaining, $record->currency),
                            'total' => Money::format((int) $record->active_total_amount, $record->currency),
                        ])),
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
                    ->default(fn (): int => $record->paymentTerms()->count() + 1),
                Textarea::make('description')
                    ->label(__('admin.description'))
                    ->rows(2)
                    ->maxLength(2000)
                    ->columnSpanFull(),
            ]),
        ];
    }

    protected function findProjectPaymentTerm(string $id): ClientPaymentTerm
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return ClientPaymentTerm::query()
            ->where('client_project_id', $record->id)
            ->whereKey($id)
            ->firstOrFail();
    }
}
