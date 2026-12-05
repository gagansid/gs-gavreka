<?php

namespace App\Filament\Client\Resources\ClientProjectResource\Pages;

use App\Filament\Client\Resources\ClientPaymentResource;
use App\Filament\Client\Resources\ClientProjectResource;
use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\ResourceTable;
use App\Models\ClientAttachment;
use App\Models\ClientChecklistItem;
use App\Models\ClientPaymentSubmission;
use App\Models\ClientPaymentTerm;
use App\Models\ClientProgressComment;
use App\Models\ClientProgressUpdate;
use App\Models\ClientProject;
use App\Models\ClientProjectAddendum;
use App\Models\ClientProjectEstimationNote;
use App\Models\ClientProjectReview;
use App\Models\ClientProjectStatus;
use App\Models\User;
use App\Services\ClientProgressCalculator;
use App\Services\ClientProgressService;
use App\Services\ClientProjectWorkflow;
use App\Services\ClientReviewService;
use App\Services\ContentRenderer;
use App\Services\SiteSettings;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ViewClientProject extends ViewRecord
{
    use HasIconBreadcrumbs;

    protected static string $resource = ClientProjectResource::class;

    protected string $view = 'filament.client.project-view';

    public string $activeTab = 'overview';

    /** @var array<string, string> */
    public array $inlineCommentBody = [];

    /** @var array<string, bool> */
    public array $inlineCommentRevision = [];

    /** @var array<string, mixed> */
    public array $inlineCommentFiles = [];

    public int $reviewOverall = 0;

    public int $reviewQuality = 0;

    public int $reviewCommunication = 0;

    public int $reviewTimeliness = 0;

    public int $reviewTransparency = 0;

    public string $reviewPublicComment = '';

    public string $reviewPrivateFeedback = '';

    public bool $reviewAllowPublic = false;

    public string $reviewDisplayName = '';

    public string $reviewDisplayRole = '';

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

        $this->hydrateBuyerReviewForm($project, $buyer);

        $requestedTab = (string) request()->query('tab', '');
        if ($requestedTab !== '') {
            $this->setTab($requestedTab);

            return;
        }

        $savedTab = session()->get($this->tabSessionKey());
        if (is_string($savedTab) && $savedTab !== '') {
            $this->setTab($savedTab);
        }
    }

    protected function tabSessionKey(): string
    {
        return 'gavreka.active_tab.'.static::class.':'.$this->getRecord()->getKey();
    }

    protected function fillForm(): void
    {
        // Buyer workspace renders curated buyer-safe views only; never hydrate full model attributes into Livewire form state.
    }

    public function getTitle(): string|Htmlable
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return $record->code;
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
            session()->put($this->tabSessionKey(), $this->activeTab);
        }
    }

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();
        $tab = $this->activeTab;

        $record->loadMissing([
            'status',
            'assignees' => fn ($q) => $q->select(['users.id', 'users.name', 'users.avatar']),
            'estimationApprover' => fn ($q) => $q->select(['users.id', 'users.name']),
        ]);

        $assignees = $record->assignees
            ->sortByDesc(fn (User $member): int => (int) ($member->pivot?->is_primary ?? false))
            ->values();

        /** @var User $buyer */
        $buyer = Filament::auth()->user();

        // Always-needed lightweight progress summary (single checklist query, no duplicate DB query).
        $milestones = $record->milestones()
            ->select([
                'id', 'client_project_id', 'title', 'description', 'sort_order',
                'weight_percent', 'due_date', 'assignee_id', 'milestone_status_id', 'created_at',
            ])
            ->when($tab === 'progress', fn ($q) => $q->with([
                'status',
                'assignee' => fn ($u) => $u->select(['users.id', 'users.name']),
            ]))
            ->get();

        $allChecklistItems = $record->checklistItems()
            ->select([
                'id', 'client_project_id', 'client_milestone_id', 'title', 'description',
                'sort_order', 'is_completed', 'completed_at', 'buyer_check_status',
                'buyer_checked_at', 'buyer_checked_by', 'buyer_check_note', 'created_at',
            ])
            ->when($tab === 'progress', fn ($q) => $q->with(['buyerChecker' => fn ($u) => $u->select(['users.id', 'users.name'])]))
            ->get();

        $checklistByMilestone = $allChecklistItems->groupBy('client_milestone_id');
        foreach ($milestones as $milestone) {
            $milestone->setRelation('checklistItems', ($checklistByMilestone[$milestone->id] ?? collect())->values());
        }

        $unassignedChecklistItems = $allChecklistItems->whereNull('client_milestone_id')->values();
        $record->setRelation('milestones', $milestones);
        $record->setRelation('checklistItems', $allChecklistItems);

        $progressSummary = app(ClientProgressCalculator::class)->summary($record);

        // Tab-specific lazy loading: only hydrate heavy queries for the active tab, keeping banner badges lightweight.
        $items = collect();
        $addendums = collect();
        $estimationNotes = collect();
        $latestAdminEstimationReply = null;
        $subtotalItems = 0;
        $discountAmount = max(0, (int) $record->discount_amount);
        $taxMode = Money::normalizeTaxMode($record->tax_mode);
        $taxableBase = 0;
        $taxAmount = 0;
        $approvedAddendums = 0;
        $scopeHtml = null;

        if ($tab === 'overview') {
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
            $afterDiscount = $items->isNotEmpty() ? max(0, $subtotalItems - $discountAmount) : 0;
            $taxCalc = $items->isNotEmpty()
                ? Money::calculateTax($afterDiscount, $record->tax_percent, $record->tax_mode)
                : ['tax_mode' => $taxMode, 'taxable_base' => $afterDiscount, 'tax_percent' => 0.0, 'tax_amount' => 0, 'total' => $afterDiscount];
            $taxAmount = $taxCalc['tax_amount'];
            $taxableBase = $taxCalc['taxable_base'];
            $taxMode = $taxCalc['tax_mode'];
            $approvedAddendums = (int) $addendums
                ->where('status', ClientProjectAddendum::STATUS_APPROVED)
                ->sum('amount_delta');
            $proposedAddendums = $addendums
                ->where('status', ClientProjectAddendum::STATUS_PROPOSED)
                ->values();
            $estimationNotes = $record->estimationNotes()
                ->with(['author' => fn ($q) => $q->select(['users.id', 'users.name'])->with(['roles.permissions', 'permissions'])])
                ->get(['id', 'client_project_id', 'author_id', 'kind', 'body', 'amount_snapshot', 'currency', 'created_at']);
            $latestAdminEstimationReply = $estimationNotes
                ->where('kind', ClientProjectEstimationNote::KIND_ADMIN_REPLY)
                ->last();
            $scopeHtml = filled($record->scope_markdown) ? ContentRenderer::render($record->scope_markdown) : null;
        } else {
            $proposedAddendums = $record->addendums()
                ->where('status', ClientProjectAddendum::STATUS_PROPOSED)
                ->get(['id', 'client_project_id', 'status']);
        }

        // Strict anti-leak: ONLY visibleToBuyer() comments and attachments are ever loaded here.
        $progressUpdates = collect();
        if ($tab === 'progress') {
            $progressUpdates = $record->progressUpdates()
                ->select([
                    'id', 'client_project_id', 'client_milestone_id', 'author_id', 'title',
                    'body_markdown', 'preview_url', 'requires_buyer_check', 'published_at', 'created_at',
                ])
                ->with([
                    'author' => fn ($q) => $q->select(['users.id', 'users.name', 'users.avatar'])->with(['roles.permissions', 'permissions']),
                    'milestone' => fn ($q) => $q->select(['id', 'title']),
                    'attachments' => fn ($q) => $q->visibleToBuyer()->select([
                        'id', 'client_project_id', 'attachable_type', 'attachable_id',
                        'disk', 'path', 'original_name', 'mime_type', 'size_bytes', 'is_internal', 'uploaded_by', 'created_at',
                    ]),
                    'comments' => fn ($q) => $q
                        ->visibleToBuyer()
                        ->select([
                            'id', 'client_project_id', 'commentable_type', 'commentable_id', 'author_id',
                            'body', 'is_internal', 'is_revision_request', 'resolved_at', 'resolved_by', 'edited_at', 'created_at',
                        ])
                        ->with([
                            'author' => fn ($u) => $u->select(['users.id', 'users.name'])->with(['roles.permissions', 'permissions']),
                            'resolver' => fn ($u) => $u->select(['users.id', 'users.name']),
                            'attachments' => fn ($a) => $a->visibleToBuyer()->select([
                                'id', 'client_project_id', 'attachable_type', 'attachable_id',
                                'disk', 'path', 'original_name', 'mime_type', 'size_bytes', 'is_internal', 'uploaded_by', 'created_at',
                            ]),
                        ]),
                ])
                ->get();
            $pendingProgressChecksCount = $progressUpdates->where('requires_buyer_check', true)->count();
        } else {
            $pendingProgressChecksCount = $record->progressUpdates()->where('requires_buyer_check', true)->count();
        }

        $visibleFiles = collect();
        $fileGroups = [];
        if ($tab === 'files') {
            $visibleFiles = $record->attachments()
                ->visibleToBuyer()
                ->select([
                    'id', 'client_project_id', 'attachable_type', 'attachable_id',
                    'disk', 'path', 'original_name', 'mime_type', 'size_bytes', 'is_internal', 'uploaded_by', 'created_at',
                ])
                ->with([
                    'uploader' => fn ($q) => $q->select(['users.id', 'users.name'])->with(['roles.permissions', 'permissions']),
                    'attachable',
                ])
                ->get()
                ->filter(function (ClientAttachment $att): bool {
                    if ($att->is_internal) {
                        return false;
                    }
                    if ($att->attachable_type === ClientProgressComment::class) {
                        return $att->attachable instanceof ClientProgressComment && ! $att->attachable->is_internal;
                    }
                    if ($att->attachable_type === ClientProgressUpdate::class) {
                        return $att->attachable instanceof ClientProgressUpdate;
                    }

                    return true;
                })
                ->values();

            $fileGroups = [
                [
                    'label' => __('client.file_group_updates'),
                    'items' => $visibleFiles->where('attachable_type', ClientProgressUpdate::class)->values(),
                ],
                [
                    'label' => __('client.file_group_comments'),
                    'items' => $visibleFiles->where('attachable_type', ClientProgressComment::class)->values(),
                ],
                [
                    'label' => __('client.file_group_payments'),
                    'items' => $visibleFiles->where('attachable_type', ClientPaymentSubmission::class)->values(),
                ],
                [
                    'label' => __('client.file_group_other'),
                    'items' => $visibleFiles->reject(fn (ClientAttachment $a): bool => in_array($a->attachable_type, [
                        ClientProgressUpdate::class,
                        ClientProgressComment::class,
                        ClientPaymentSubmission::class,
                    ], true))->values(),
                ],
            ];
        }

        $paymentTerms = collect();
        $paymentSummary = [
            'active_total' => max(0, (int) $record->active_total_amount),
            'billed_total' => 0,
            'paid_total' => 0,
            'production_paid_total' => 0,
            'sandbox_paid_total' => 0,
            'pending_verification_total' => 0,
            'remaining_total' => max(0, (int) $record->active_total_amount),
            'unbilled_total' => max(0, (int) $record->active_total_amount),
        ];

        if ($tab === 'payments') {
            $paymentTerms = $record->paymentTerms()
                ->with([
                    'status',
                    'milestone' => fn ($q) => $q->select(['id', 'title']),
                    'paymentGateway',
                    'submissions' => fn ($q) => $q->with(['attachments' => fn ($a) => $a->visibleToBuyer()]),
                    'transactions' => fn ($q) => $q->with('gateway'),
                ])
                ->get();
            $record->setRelation('paymentTerms', $paymentTerms);
            $paymentSummary = $record->paymentSummary();
            $payableTermsCount = $paymentTerms->filter(fn (ClientPaymentTerm $t): bool => $t->isPayable())->count();
        } else {
            $payableTermsCount = $record->paymentTerms()
                ->whereHas('status', fn ($q) => $q->whereIn('code', ['unpaid', 'overdue', 'rejected']))
                ->count();
        }

        $progressService = app(ClientProgressService::class);
        $authorRoleBadges = [];
        $authors = collect()
            ->merge($progressUpdates->pluck('author'))
            ->merge($progressUpdates->flatMap(fn (ClientProgressUpdate $u) => $u->comments->pluck('author')))
            ->merge($visibleFiles->pluck('uploader'))
            ->merge($estimationNotes->pluck('author'))
            ->filter(fn (mixed $u): bool => $u instanceof User)
            ->unique('id');
        foreach ($authors as $author) {
            $authorRoleBadges[$author->id] = $progressService->authorRoleBadge($author, $record);
        }

        $isCompletedForReview = $record->status?->code === 'completed';
        if ($tab === 'reviews') {
            $buyerReview = $record->reviews()
                ->where('user_id', $buyer->id)
                ->with(['adminReplier' => fn ($q) => $q->select(['users.id', 'users.name'])])
                ->first();
            $needsBuyerReview = $isCompletedForReview && $buyerReview === null;
        } else {
            $buyerReview = null;
            $needsBuyerReview = $isCompletedForReview
                && ! $record->reviews()->where('user_id', $buyer->id)->exists();
        }

        $zone = ResourceTable::zone();
        $dateTimeFormat = ResourceTable::dateTimeFormat();
        $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');

        return [
            'record' => $record,
            'buyer' => $buyer,
            'scopeHtml' => $scopeHtml,
            'stepper' => $this->buildStepper($record),
            'items' => $items,
            'addendums' => $addendums,
            'proposedAddendums' => $proposedAddendums,
            'estimationNotes' => $estimationNotes,
            'latestAdminEstimationReply' => $latestAdminEstimationReply,
            'hasPendingEstimation' => $record->hasPendingEstimationForBuyer(),
            'subtotalItems' => $subtotalItems,
            'discountAmount' => $discountAmount,
            'taxMode' => $taxMode,
            'taxableBase' => $taxableBase,
            'taxAmount' => $taxAmount,
            'approvedAddendums' => $approvedAddendums,
            'assignees' => $assignees,
            'progressSummary' => $progressSummary,
            'milestones' => $milestones,
            'unassignedChecklistItems' => $unassignedChecklistItems,
            'progressUpdates' => $progressUpdates,
            'pendingProgressChecksCount' => $pendingProgressChecksCount,
            'paymentTerms' => $paymentTerms,
            'paymentSummary' => $paymentSummary,
            'payableTermsCount' => $payableTermsCount,
            'fileGroups' => $fileGroups,
            'totalFilesCount' => $visibleFiles->count(),
            'buyerReview' => $buyerReview,
            'isCompletedForReview' => $isCompletedForReview,
            'needsBuyerReview' => $needsBuyerReview,
            'authorRoleBadges' => $authorRoleBadges,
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

    public function verifyChecklistItem(string $itemId): void
    {
        try {
            /** @var User $buyer */
            $buyer = Filament::auth()->user();
            /** @var ClientProject $record */
            $record = $this->getRecord();
            abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $record), 404);

            $item = ClientChecklistItem::query()
                ->where('client_project_id', $record->id)
                ->whereKey($itemId)
                ->firstOrFail();

            app(ClientProgressService::class)->buyerCheckItem(
                $item,
                $buyer,
                ClientChecklistItem::BUYER_CHECK_VERIFIED,
            );
            $this->refreshSafeRecord();

            Notification::make()
                ->success()
                ->title(__('client.checklist_verified_notice'))
                ->send();
        } catch (ValidationException $e) {
            Notification::make()
                ->danger()
                ->title(collect($e->errors())->flatten()->first() ?: __('client.checklist_must_be_completed_first'))
                ->send();
        }
    }

    public function requestChecklistRevisionAction(): Action
    {
        return Action::make('requestChecklistRevision')
            ->label(__('client.request_item_revision_btn'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('danger')
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedArrowPath)
            ->modalIconColor('danger')
            ->modalHeading(__('client.request_item_revision_heading'))
            ->modalDescription(__('client.request_item_revision_desc'))
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedArrowPath))
            ->modalSubmitActionLabel(__('client.send_revision_request'))
            ->schema([
                Textarea::make('note')
                    ->label(__('client.revision_note'))
                    ->required()
                    ->minLength(3)
                    ->maxLength(2000)
                    ->rows(4)
                    ->placeholder(__('client.revision_note_placeholder')),
            ])
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var User $buyer */
                    $buyer = Filament::auth()->user();
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $record), 404);

                    $item = ClientChecklistItem::query()
                        ->where('client_project_id', $record->id)
                        ->whereKey((string) ($arguments['item'] ?? ''))
                        ->firstOrFail();

                    app(ClientProgressService::class)->buyerCheckItem(
                        $item,
                        $buyer,
                        ClientChecklistItem::BUYER_CHECK_NEEDS_REVISION,
                        (string) ($data['note'] ?? ''),
                    );
                    $this->refreshSafeRecord();

                    Notification::make()
                        ->success()
                        ->title(__('client.checklist_revision_sent_notice'))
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

    public function submitInlineComment(string $updateId): void
    {
        /** @var User $buyer */
        $buyer = Filament::auth()->user();
        /** @var ClientProject $record */
        $record = $this->getRecord();
        abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $record), 404);

        $update = ClientProgressUpdate::query()
            ->where('client_project_id', $record->id)
            ->whereKey($updateId)
            ->firstOrFail();

        $body = trim((string) ($this->inlineCommentBody[$updateId] ?? ''));
        $isRevision = (bool) ($this->inlineCommentRevision[$updateId] ?? false);
        $files = array_values(array_filter(
            Arr::wrap($this->inlineCommentFiles[$updateId] ?? []),
            fn (mixed $f): bool => $f instanceof UploadedFile,
        ));

        $this->resetErrorBag([
            'inlineCommentBody.'.$updateId,
            'inlineCommentFiles.'.$updateId,
        ]);

        try {
            app(ClientProgressService::class)->postComment(
                $update,
                $buyer,
                $body,
                isInternal: false,
                isRevisionRequest: $isRevision,
                files: $files,
            );

            unset($this->inlineCommentBody[$updateId], $this->inlineCommentRevision[$updateId], $this->inlineCommentFiles[$updateId]);
            $this->refreshSafeRecord();

            Notification::make()
                ->success()
                ->title($isRevision ? __('client.revision_comment_posted_notice') : __('client.comment_posted_notice'))
                ->send();
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $targetKey = $field === 'attachments'
                    ? 'inlineCommentFiles.'.$updateId
                    : 'inlineCommentBody.'.$updateId;
                foreach ($messages as $msg) {
                    $this->addError($targetKey, $msg);
                }
            }
        }
    }

    public function editBuyerCommentAction(): Action
    {
        return Action::make('editBuyerComment')
            ->label(__('admin.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->modalWidth(Width::Medium)
            ->modalHeading(__('client.edit_comment_heading'))
            ->modalDescription(__('client.edit_comment_window_hint'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->fillForm(function (array $arguments): array {
                /** @var User $buyer */
                $buyer = Filament::auth()->user();
                /** @var ClientProject $record */
                $record = $this->getRecord();
                abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $record), 404);

                $comment = ClientProgressComment::query()
                    ->visibleToBuyer()
                    ->where('client_project_id', $record->id)
                    ->where('author_id', $buyer->id)
                    ->whereKey((string) ($arguments['comment'] ?? ''))
                    ->firstOrFail();

                return ['body' => $comment->body];
            })
            ->schema([
                Textarea::make('body')
                    ->label(__('client.comment_body'))
                    ->required()
                    ->rows(4)
                    ->maxLength(10000),
            ])
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var User $buyer */
                    $buyer = Filament::auth()->user();
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $record), 404);

                    $comment = ClientProgressComment::query()
                        ->visibleToBuyer()
                        ->where('client_project_id', $record->id)
                        ->where('author_id', $buyer->id)
                        ->whereKey((string) ($arguments['comment'] ?? ''))
                        ->firstOrFail();

                    app(ClientProgressService::class)->editComment($comment, $buyer, (string) ($data['body'] ?? ''));
                    $this->refreshSafeRecord();

                    Notification::make()->success()->title(__('client.comment_edited_notice'))->send();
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

    public function payNowAction(): Action
    {
        return Action::make('payNow')
            ->label(__('client.pay_now_btn'))
            ->icon(Heroicon::OutlinedCreditCard)
            ->color('primary')
            ->modalWidth(Width::Large)
            ->modalHeading(function (array $arguments): string {
                $term = $this->findBuyerPaymentTerm((string) ($arguments['term'] ?? ''));

                return __('client.pay_now_modal_heading', [
                    'invoice' => $term->invoice_number,
                    'amount' => Money::format((int) $term->amount, $term->currency),
                ]);
            })
            ->modalSubmitActionLabel(__('client.proceed_payment_btn'))
            ->schema(function (array $arguments): array {
                $term = $this->findBuyerPaymentTerm((string) ($arguments['term'] ?? ''));

                return ClientPaymentResource::payNowFormSchema($term);
            })
            ->action(function (array $data, array $arguments) {
                $term = $this->findBuyerPaymentTerm((string) ($arguments['term'] ?? ''));
                $result = ClientPaymentResource::handlePayNowAction($term, $data, $this);
                $this->refreshSafeRecord();

                return $result;
            });
    }

    public function submitBuyerReview(): void
    {
        /** @var User $buyer */
        $buyer = Filament::auth()->user();
        /** @var ClientProject $record */
        $record = $this->getRecord();
        abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $record), 404);

        $this->resetErrorBag([
            'reviewOverall',
            'reviewQuality',
            'reviewCommunication',
            'reviewTimeliness',
            'reviewTransparency',
            'reviewPublicComment',
            'reviewPrivateFeedback',
            'reviewDisplayName',
            'reviewDisplayRole',
            'review',
        ]);

        try {
            $saved = app(ClientReviewService::class)->submitByBuyer($record, $buyer, [
                'overall_rating' => $this->reviewOverall,
                'quality_rating' => $this->reviewQuality > 0 ? $this->reviewQuality : null,
                'communication_rating' => $this->reviewCommunication > 0 ? $this->reviewCommunication : null,
                'timeliness_rating' => $this->reviewTimeliness > 0 ? $this->reviewTimeliness : null,
                'transparency_rating' => $this->reviewTransparency > 0 ? $this->reviewTransparency : null,
                'public_comment' => $this->reviewPublicComment,
                'private_feedback' => $this->reviewPrivateFeedback,
                'allow_public_display' => $this->reviewAllowPublic,
                'display_name' => $this->reviewDisplayName,
                'display_role' => $this->reviewDisplayRole,
            ]);

            $this->refreshSafeRecord();
            $this->hydrateBuyerReviewForm($this->getRecord(), $buyer, $saved);

            Notification::make()
                ->success()
                ->title(__('client.review_submitted_notice'))
                ->send();
        } catch (ValidationException $e) {
            $map = [
                'overall_rating' => 'reviewOverall',
                'quality_rating' => 'reviewQuality',
                'communication_rating' => 'reviewCommunication',
                'timeliness_rating' => 'reviewTimeliness',
                'transparency_rating' => 'reviewTransparency',
                'public_comment' => 'reviewPublicComment',
                'private_feedback' => 'reviewPrivateFeedback',
                'display_name' => 'reviewDisplayName',
                'display_role' => 'reviewDisplayRole',
            ];
            foreach ($e->errors() as $field => $messages) {
                $targetKey = $map[$field] ?? 'review';
                foreach ($messages as $msg) {
                    $this->addError($targetKey, $msg);
                }
            }
        }
    }

    private function hydrateBuyerReviewForm(ClientProject $project, User $buyer, ?ClientProjectReview $review = null): void
    {
        $review ??= $project->reviews()->where('user_id', $buyer->id)->first();

        if ($review instanceof ClientProjectReview) {
            $this->reviewOverall = (int) $review->overall_rating;
            $this->reviewQuality = (int) ($review->quality_rating ?? 0);
            $this->reviewCommunication = (int) ($review->communication_rating ?? 0);
            $this->reviewTimeliness = (int) ($review->timeliness_rating ?? 0);
            $this->reviewTransparency = (int) ($review->transparency_rating ?? 0);
            $this->reviewPublicComment = (string) ($review->public_comment ?? '');
            $this->reviewPrivateFeedback = (string) ($review->private_feedback ?? '');
            $this->reviewAllowPublic = (bool) $review->allow_public_display;
            $this->reviewDisplayName = (string) ($review->display_name ?? $buyer->name);
            $this->reviewDisplayRole = (string) ($review->display_role ?? '');

            return;
        }

        $profile = $buyer->buyerProfile()->first();
        $defaultRole = trim(implode(' · ', array_filter([
            $profile?->job_title,
            $profile?->company_name,
        ])));

        $this->reviewDisplayName = $buyer->name;
        $this->reviewDisplayRole = $defaultRole;
    }

    private function findBuyerPaymentTerm(string $termId): ClientPaymentTerm
    {
        /** @var User $buyer */
        $buyer = Filament::auth()->user();
        /** @var ClientProject $record */
        $record = $this->getRecord();
        abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $record), 404);

        return ClientPaymentTerm::query()
            ->where('client_project_id', $record->id)
            ->whereKey($termId)
            ->with('status')
            ->firstOrFail();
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
