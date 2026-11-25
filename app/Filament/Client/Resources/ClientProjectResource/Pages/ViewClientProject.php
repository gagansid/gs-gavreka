<?php

namespace App\Filament\Client\Resources\ClientProjectResource\Pages;

use App\Filament\Client\Resources\ClientProjectResource;
use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\ResourceTable;
use App\Models\ClientProject;
use App\Models\ClientProjectAddendum;
use App\Models\ClientProjectStatus;
use App\Models\User;
use App\Services\ClientProjectWorkflow;
use App\Services\ContentRenderer;
use App\Services\SiteSettings;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ViewClientProject extends ViewRecord
{
    use HasIconBreadcrumbs;

    protected static string $resource = ClientProjectResource::class;

    protected string $view = 'filament.client.project-view';

    public string $activeTab = 'overview';

    private const ALLOWED_TABS = ['overview', 'progress', 'payments', 'files', 'reviews'];

    private const STEPPER_CODES = ['estimation', 'in_progress', 'in_review', 'revision', 'completed'];

    public function mount(int|string $record): void
    {
        parent::mount($record);

        /** @var User|null $buyer */
        $buyer = Filament::auth()->user();
        /** @var ClientProject $project */
        $project = $this->getRecord();

        abort_unless($buyer instanceof User && Gate::forUser($buyer)->allows('accessAsBuyer', $project), 404);
    }

    protected function fillForm(): void
    {
        // Buyer workspace renders curated buyer-safe views only; never hydrate full model attributes into Livewire form state.
    }

    public function getTitle(): string|Htmlable
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return $record->title;
    }

    public function getSubheading(): string|Htmlable|null
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return $record->title;
    }

    public function getBreadcrumb(): string
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return $record->code;
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, self::ALLOWED_TABS, true)) {
            $this->activeTab = $tab;
        }
    }

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();
        $record->loadMissing([
            'status',
            'assignees' => fn ($q) => $q->select(['users.id', 'users.name', 'users.avatar']),
            'estimationApprover' => fn ($q) => $q->select(['users.id', 'users.name']),
        ]);

        $items = $record->items()->get([
            'id', 'client_project_id', 'title', 'description', 'quantity', 'unit', 'unit_price', 'subtotal', 'sort_order',
        ]);
        $addendums = $record->addendums()
            ->with(['decider' => fn ($q) => $q->select(['users.id', 'users.name'])])
            ->get([
                'id', 'client_project_id', 'title', 'description', 'amount_delta', 'days_delta',
                'status', 'decided_by', 'decided_at', 'decision_note', 'created_at',
            ]);

        $subtotalItems = (int) $items->sum('subtotal');
        $discountAmount = max(0, (int) $record->discount_amount);
        $afterDiscount = $items->isNotEmpty() ? max(0, $subtotalItems - $discountAmount) : 0;
        $taxAmount = $items->isNotEmpty()
            ? (int) round($afterDiscount * max(0.0, (float) $record->tax_percent) / 100)
            : 0;
        $approvedAddendums = (int) $addendums
            ->where('status', ClientProjectAddendum::STATUS_APPROVED)
            ->sum('amount_delta');

        $proposedAddendums = $addendums
            ->where('status', ClientProjectAddendum::STATUS_PROPOSED)
            ->values();

        $assignees = $record->assignees
            ->sortByDesc(fn (User $member): int => (int) ($member->pivot?->is_primary ?? false))
            ->values();

        $zone = ResourceTable::zone();
        $dateTimeFormat = ResourceTable::dateTimeFormat();
        $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');

        return [
            'record' => $record,
            'scopeHtml' => filled($record->scope_markdown) ? ContentRenderer::render($record->scope_markdown) : null,
            'stepper' => $this->buildStepper($record),
            'items' => $items,
            'addendums' => $addendums,
            'proposedAddendums' => $proposedAddendums,
            'hasPendingEstimation' => $record->hasPendingEstimationForBuyer(),
            'subtotalItems' => $subtotalItems,
            'discountAmount' => $discountAmount,
            'taxAmount' => $taxAmount,
            'approvedAddendums' => $approvedAddendums,
            'assignees' => $assignees,
            'zone' => $zone,
            'dateTimeFormat' => $dateTimeFormat,
            'dateFormat' => $dateFormat,
        ];
    }

    public function approveEstimationAction(): Action
    {
        return Action::make('approveEstimation')
            ->label(__('client.approve_estimation'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('primary')
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedCheckCircle)
            ->modalIconColor('success')
            ->modalHeading(__('client.approve_estimation_confirm_heading'))
            ->modalDescription(__('client.approve_estimation_confirm_desc'))
            ->modalSubmitActionLabel(__('client.approve_estimation'))
            ->action(function (): void {
                try {
                    /** @var User $buyer */
                    $buyer = Filament::auth()->user();
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $record), 404);

                    app(ClientProjectWorkflow::class)->approveEstimation($record, $buyer);
                    $this->refreshSafeRecord();

                    Notification::make()
                        ->success()
                        ->title(__('client.estimation_approved_notice'))
                        ->send();
                } catch (ValidationException $e) {
                    Notification::make()
                        ->danger()
                        ->title(collect($e->errors())->flatten()->first() ?: __('client.estimation_not_pending'))
                        ->send();
                }
            });
    }

    public function requestAdjustmentAction(): Action
    {
        return Action::make('requestAdjustment')
            ->label(__('client.request_estimation_adjustment'))
            ->icon(Heroicon::OutlinedChatBubbleBottomCenterText)
            ->color('gray')
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedChatBubbleBottomCenterText)
            ->modalHeading(__('client.request_adjustment_modal_heading'))
            ->modalDescription(__('client.request_adjustment_modal_desc'))
            ->modalSubmitActionLabel(__('client.send_adjustment_request'))
            ->schema([
                Textarea::make('note')
                    ->label(__('client.adjustment_note'))
                    ->required()
                    ->minLength(3)
                    ->maxLength(2000)
                    ->rows(4)
                    ->placeholder(__('client.adjustment_note_placeholder')),
            ])
            ->action(function (array $data): void {
                try {
                    /** @var User $buyer */
                    $buyer = Filament::auth()->user();
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $record), 404);

                    app(ClientProjectWorkflow::class)->requestEstimationAdjustment(
                        $record,
                        $buyer,
                        (string) ($data['note'] ?? ''),
                    );
                    $this->refreshSafeRecord();

                    Notification::make()
                        ->success()
                        ->title(__('client.adjustment_requested_notice'))
                        ->send();
                } catch (ValidationException $e) {
                    $mapped = [];
                    foreach ($e->errors() as $key => $messages) {
                        $field = str_starts_with($key, 'mountedActions.') ? $key : 'mountedActions.0.data.'.$key;
                        $mapped[$field] = $messages;
                    }
                    throw ValidationException::withMessages($mapped);
                }
            });
    }

    public function approveAddendumAction(): Action
    {
        return Action::make('approveAddendum')
            ->label(__('client.approve_addendum'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('primary')
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedCheckCircle)
            ->modalIconColor('success')
            ->modalHeading(__('client.approve_addendum_heading'))
            ->modalDescription(__('client.approve_addendum_desc'))
            ->modalSubmitActionLabel(__('client.approve_addendum'))
            ->schema([
                Textarea::make('decision_note')
                    ->label(__('client.decision_note_optional'))
                    ->rows(3)
                    ->maxLength(2000),
            ])
            ->action(function (array $data, array $arguments): void {
                $this->handleAddendumDecision(
                    (string) ($arguments['addendum'] ?? ''),
                    true,
                    $data['decision_note'] ?? null,
                );
            });
    }

    public function rejectAddendumAction(): Action
    {
        return Action::make('rejectAddendum')
            ->label(__('client.reject_addendum'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedXCircle)
            ->modalIconColor('danger')
            ->modalHeading(__('client.reject_addendum_heading'))
            ->modalDescription(__('client.reject_addendum_desc'))
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedXCircle))
            ->modalSubmitActionLabel(__('client.reject_addendum'))
            ->schema([
                Textarea::make('decision_note')
                    ->label(__('client.decision_note_optional'))
                    ->rows(3)
                    ->maxLength(2000),
            ])
            ->action(function (array $data, array $arguments): void {
                $this->handleAddendumDecision(
                    (string) ($arguments['addendum'] ?? ''),
                    false,
                    $data['decision_note'] ?? null,
                );
            });
    }

    private function handleAddendumDecision(string $addendumId, bool $approve, ?string $note): void
    {
        try {
            /** @var User $buyer */
            $buyer = Filament::auth()->user();
            /** @var ClientProject $record */
            $record = $this->getRecord();
            abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $record), 404);

            $addendum = ClientProjectAddendum::query()
                ->where('client_project_id', $record->id)
                ->whereKey($addendumId)
                ->firstOrFail();

            app(ClientProjectWorkflow::class)->decideAddendum($addendum, $buyer, $approve, $note);
            $this->refreshSafeRecord();

            Notification::make()
                ->success()
                ->title($approve ? __('client.addendum_approved_notice') : __('client.addendum_rejected_notice'))
                ->send();
        } catch (ValidationException $e) {
            Notification::make()
                ->danger()
                ->title(collect($e->errors())->flatten()->first() ?: __('client.addendum_already_decided'))
                ->send();
        }
    }

    private function refreshSafeRecord(): void
    {
        /** @var User $buyer */
        $buyer = Filament::auth()->user();
        $fresh = ClientProject::query()
            ->select(ClientProject::BUYER_SAFE_COLUMNS)
            ->visibleToBuyer($buyer)
            ->whereKey($this->record->getKey())
            ->with([
                'status',
                'assignees' => fn ($q) => $q->select(['users.id', 'users.name', 'users.avatar']),
                'estimationApprover' => fn ($q) => $q->select(['users.id', 'users.name']),
            ])
            ->firstOrFail();

        $this->record = $fresh;
    }

    /**
     * @return array<int, array{code: string, label: string, state: string}>
     */
    private function buildStepper(ClientProject $record): array
    {
        $statuses = ClientProjectStatus::query()
            ->whereIn('code', self::STEPPER_CODES)
            ->get()
            ->keyBy('code');

        $currentCode = (string) ($record->status?->code ?? 'estimation');
        $currentIndex = array_search($currentCode, self::STEPPER_CODES, true);

        $steps = [];
        foreach (self::STEPPER_CODES as $index => $code) {
            if ($currentIndex === false) {
                $state = $code === 'estimation' && $record->estimation_approved_at !== null ? 'done' : 'upcoming';
            } elseif ($currentCode === 'completed') {
                $state = $index === $currentIndex ? 'current' : 'done';
            } elseif ($index < $currentIndex) {
                $state = 'done';
            } elseif ($index === $currentIndex) {
                $state = 'current';
            } else {
                $state = 'upcoming';
            }

            $steps[] = [
                'code' => $code,
                'label' => $statuses[$code]?->label ?? ucfirst(str_replace('_', ' ', $code)),
                'state' => $state,
            ];
        }

        return $steps;
    }
}
