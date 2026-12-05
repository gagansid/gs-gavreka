<?php

namespace App\Filament\Resources\ClientProjectHandlers;

use App\Filament\Resources\ClientProjectHandlers\Concerns\HandlesDiscussionActions;
use App\Filament\Resources\ClientProjectHandlers\Concerns\HandlesPaymentActions;
use App\Filament\Resources\ClientProjectHandlers\Concerns\HandlesProgressActions;
use App\Filament\Resources\ClientProjectHandlers\Concerns\HandlesReviewActions;
use App\Filament\Resources\ClientProjectHandlers\Concerns\HandlesWorkflowAndTeamActions;
use App\Filament\Resources\ClientProjectResource;
use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\ResourceTable;
use App\Models\ClientPaymentTerm;
use App\Models\ClientProject;
use App\Models\ClientProjectAddendum;
use App\Models\User;
use App\Services\ClientProgressCalculator;
use App\Services\ClientProgressService;
use App\Services\ContentRenderer;
use App\Services\SiteSettings;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord as BaseViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ViewRecord extends BaseViewRecord
{
    use HandlesDiscussionActions;
    use HandlesPaymentActions;
    use HandlesProgressActions;
    use HandlesReviewActions;
    use HandlesWorkflowAndTeamActions;
    use HasIconBreadcrumbs;

    protected static string $resource = ClientProjectResource::class;

    protected string $view = 'filament.admin.client-project-workspace';

    public string $activeTab = 'overview';

    public string $quickChecklistTitle = '';

    public string $quickChecklistMilestoneId = '';

    private const ALLOWED_TABS = ['overview', 'progress', 'discussion', 'payments', 'team', 'reviews'];

    public function mount(int|string $record): void
    {
        parent::mount($record);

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
        // Workspace renders custom Blade tabs with strict per-user financial gating; never hydrate form/repeater data.
    }

    protected function resolveRecord(int|string $key): Model
    {
        $record = ClientProject::withTrashed()
            ->with([
                'buyerProfile.user',
                'portfolioProject.translations',
                'status',
                'assignees',
                'buyerAccesses.user',
                'buyerAccesses.inviter',
                'buyerAccesses.revoker',
                'invitations.status',
                'estimationApprover',
                'creator',
            ])
            ->find($key);

        if (! $record) {
            abort(404);
        }

        abort_unless(Gate::allows('view', $record), 403);

        return $record;
    }

    public function getTitle(): string|Htmlable
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return $record->code.' — '.$record->title;
    }

    public function getSubheading(): string|Htmlable|null
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();
        $buyer = $record->buyerProfile?->display_name;

        return filled($buyer) ? $record->title.' · '.$buyer : $record->title;
    }

    public function getBreadcrumb(): string
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return $record->code;
    }

    public function setTab(string $tab): void
    {
        if (! in_array($tab, self::ALLOWED_TABS, true)) {
            return;
        }
        if ($tab === 'payments' && ! $this->canSeePaymentsTab()) {
            $this->activeTab = 'overview';
            session()->put($this->tabSessionKey(), $this->activeTab);

            return;
        }
        if ($tab === 'reviews' && ! $this->canSeeReviewsTab()) {
            $this->activeTab = 'overview';
            session()->put($this->tabSessionKey(), $this->activeTab);

            return;
        }

        $this->activeTab = $tab;
        session()->put($this->tabSessionKey(), $this->activeTab);
    }

    public function canSeeReviewsTab(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return $user instanceof User && Gate::forUser($user)->allows('viewReviews', $record);
    }

    public function canSeePaymentsTab(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();
        /** @var ClientProject $record */
        $record = $this->getRecord();

        if (! $user) {
            return false;
        }

        return Gate::forUser($user)->allows('viewFinancials', $record)
            || $user->can('client_payments.view');
    }

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();
        $record->loadMissing([
            'buyerProfile.user',
            'portfolioProject.translations',
            'status',
            'assignees',
            'buyerAccesses.user',
            'buyerAccesses.inviter',
            'buyerAccesses.revoker',
            'invitations.status',
            'estimationApprover',
            'creator',
        ]);

        /** @var User $user */
        $user = auth()->user();
        $canViewFinancials = Gate::forUser($user)->allows('viewFinancials', $record);
        $canManageFinancials = Gate::forUser($user)->allows('manageFinancials', $record);
        $canAssignTeam = Gate::forUser($user)->allows('assignTeam', $record);
        $canManageBuyers = Gate::forUser($user)->allows('update', $record) || $canAssignTeam;
        $canInviteBuyer = Gate::forUser($user)->allows('inviteBuyer', $record);
        $isActiveCollaborator = Gate::forUser($user)->allows('isActiveCollaborator', $record);
        $canSeePaymentsTab = $this->canSeePaymentsTab();
        $canSeeReviewsTab = $this->canSeeReviewsTab();

        $canViewProgress = Gate::forUser($user)->allows('viewProgress', $record);
        $canCreateProgress = ! $record->trashed() && Gate::forUser($user)->allows('createProgress', $record);
        $canUpdateProgress = ! $record->trashed() && Gate::forUser($user)->allows('updateProgress', $record);
        $canDeleteProgress = ! $record->trashed() && Gate::forUser($user)->allows('deleteProgress', $record);
        $canCommentProgress = ! $record->trashed() && Gate::forUser($user)->allows('commentProgress', $record);
        $canViewInternalNotes = Gate::forUser($user)->allows('viewInternalNotes', $record);
        $canPostInternalNote = ! $record->trashed() && Gate::forUser($user)->allows('postInternalNote', $record);

        if ($this->activeTab === 'payments' && ! $canSeePaymentsTab) {
            $this->activeTab = 'overview';
        }
        if ($this->activeTab === 'reviews' && ! $canSeeReviewsTab) {
            $this->activeTab = 'overview';
        }

        $tab = $this->activeTab;
        $isOverview = $tab === 'overview';
        $isProgress = $tab === 'progress';
        $isDiscussion = $tab === 'discussion';
        $isPayments = $tab === 'payments';
        $isTeam = $tab === 'team';
        $isReviews = $tab === 'reviews';

        $items = $isOverview && $canViewFinancials ? $record->items()->get() : collect();
        $addendums = $isOverview && $canViewFinancials ? $record->addendums()->with('decider')->get() : collect();
        $estimationNotes = $isOverview && $canViewFinancials ? $record->estimationNotes()->with('author')->get() : collect();
        $subtotalItems = $isOverview && $canViewFinancials ? (int) $items->sum('subtotal') : 0;
        $discount = $isOverview && $canViewFinancials ? max(0, (int) $record->discount_amount) : 0;
        $afterDiscount = $isOverview && $canViewFinancials && $items->isNotEmpty() ? max(0, $subtotalItems - $discount) : 0;
        $taxCalc = $isOverview && $canViewFinancials && $items->isNotEmpty()
            ? Money::calculateTax($afterDiscount, $record->tax_percent, $record->tax_mode)
            : ['tax_mode' => Money::normalizeTaxMode($record->tax_mode), 'taxable_base' => $afterDiscount, 'tax_percent' => 0.0, 'tax_amount' => 0, 'total' => $afterDiscount];
        $taxAmount = $taxCalc['tax_amount'];
        $taxableBase = $taxCalc['taxable_base'];
        $taxMode = $taxCalc['tax_mode'];
        $approvedAddendums = $isOverview && $canViewFinancials
            ? (int) $addendums->where('status', ClientProjectAddendum::STATUS_APPROVED)->sum('amount_delta')
            : 0;

        if ($isProgress) {
            $milestones = $record->milestones()
                ->with([
                    'status',
                    'assignee',
                    'checklistItems.assignee',
                    'checklistItems.completer',
                    'checklistItems.buyerChecker',
                ])
                ->get();
            $allChecklistItems = $record->checklistItems()
                ->with(['assignee', 'completer', 'buyerChecker'])
                ->get();
        } else {
            $milestones = $record->milestones()->with('status')->get(['id', 'client_project_id', 'milestone_status_id', 'weight_percent']);
            $allChecklistItems = $record->checklistItems()->get(['id', 'client_project_id', 'client_milestone_id', 'is_completed', 'buyer_check_status']);
        }
        $unassignedChecklistItems = $allChecklistItems->whereNull('client_milestone_id')->values();
        $record->setRelation('milestones', $milestones);
        $record->setRelation('checklistItems', $allChecklistItems);

        $progressSummary = app(ClientProgressCalculator::class)->summary($record);

        $progressUpdates = $isProgress
            ? $record->progressUpdates()
                ->with(['author.roles.permissions', 'milestone', 'attachments'])
                ->withCount(['comments as buyer_comments_count' => fn ($q) => $q->visibleToBuyer()])
                ->get()
            : collect();

        $publicComments = $isDiscussion
            ? $record->progressComments()
                ->visibleToBuyer()
                ->with(['author.roles.permissions', 'resolver', 'attachments', 'commentable', 'revision'])
                ->latest('created_at')
                ->get()
            : collect();

        $internalNotes = $isDiscussion && $canViewInternalNotes
            ? $record->progressComments()
                ->internalOnly()
                ->with(['author.roles.permissions', 'resolver', 'attachments', 'commentable'])
                ->latest('created_at')
                ->get()
            : collect();

        $revisions = $isDiscussion
            ? $record->revisions()
                ->with(['milestone', 'requester', 'resolver', 'sourceComment'])
                ->get()
            : collect();

        $authorRoleBadges = [];
        if ($isOverview || $isProgress || $isDiscussion) {
            $progressService = app(ClientProgressService::class);
            $authors = collect()
                ->merge($progressUpdates->pluck('author'))
                ->merge($publicComments->pluck('author'))
                ->merge($internalNotes->pluck('author'))
                ->merge($estimationNotes->pluck('author'))
                ->filter(fn (mixed $u): bool => $u instanceof User)
                ->unique('id');
            foreach ($authors as $author) {
                $authorRoleBadges[$author->id] = $progressService->authorRoleBadge($author, $record);
            }
        }

        $paymentTerms = $isPayments && $canSeePaymentsTab
            ? $record->paymentTerms()
                ->with([
                    'status',
                    'milestone',
                    'paymentGateway',
                    'verifier',
                    'submissions.attachments',
                    'submissions.submitter',
                    'submissions.reviewer',
                    'submissions.gateway',
                    'transactions.gateway',
                ])
                ->get()
            : collect();

        if ($isPayments && $canSeePaymentsTab) {
            $record->setRelation('paymentTerms', $paymentTerms);
        }

        $paymentSummary = $isPayments && $canSeePaymentsTab ? $record->paymentSummary() : null;
        $canCreatePaymentTerm = $canSeePaymentsTab && ! $record->trashed() && Gate::forUser($user)->allows('createForProject', [ClientPaymentTerm::class, $record]);
        $canVerifyPayments = $canSeePaymentsTab && ! $record->trashed() && $user->can('client_payments.verify');
        $canRefundPayments = $canSeePaymentsTab && ! $record->trashed() && $user->can('client_payments.refund');

        $reviews = $isReviews && $canSeeReviewsTab
            ? $record->reviews()
                ->with(['buyer', 'approver', 'adminReplier'])
                ->get()
            : collect();
        $canReplyReviews = $canSeeReviewsTab && ! $record->trashed() && Gate::forUser($user)->allows('replyReview', $record);
        $canModerateReviews = $canSeeReviewsTab && ! $record->trashed() && Gate::forUser($user)->allows('moderateReview', $record);

        $zone = ResourceTable::zone();
        $dateTimeFormat = ResourceTable::dateTimeFormat();
        $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');

        $assignees = $record->assignees
            ->sortByDesc(fn (User $member): int => (int) ($member->pivot?->is_primary ?? false))
            ->values();

        return [
            'record' => $record,
            'currentUser' => $user,
            'scopeHtml' => $isOverview && filled($record->scope_markdown) ? ContentRenderer::render($record->scope_markdown) : null,
            'canViewFinancials' => $canViewFinancials,
            'canManageFinancials' => $canManageFinancials && ! $record->trashed() && ! in_array($record->status?->code, ['cancelled', 'completed'], true),
            'canEditProject' => ! $record->trashed() && ClientProjectResource::canEdit($record),
            'canReplyEstimationAdjustment' => $canManageFinancials && ! $record->trashed() && $record->hasPendingEstimationForBuyer(),
            'canAssignTeam' => $canAssignTeam && ! $record->trashed(),
            'canManageBuyers' => $canManageBuyers && ! $record->trashed(),
            'canInviteBuyer' => $canInviteBuyer && ! $record->trashed() && $record->status?->code !== 'cancelled',
            'canSeePaymentsTab' => $canSeePaymentsTab,
            'paymentTerms' => $paymentTerms,
            'paymentSummary' => $paymentSummary,
            'canCreatePaymentTerm' => $canCreatePaymentTerm,
            'canVerifyPayments' => $canVerifyPayments,
            'canRefundPayments' => $canRefundPayments,
            'canSeeReviewsTab' => $canSeeReviewsTab,
            'reviews' => $reviews,
            'canReplyReviews' => $canReplyReviews,
            'canModerateReviews' => $canModerateReviews,
            'isActiveCollaborator' => $isActiveCollaborator,
            'canViewProgress' => $canViewProgress,
            'canCreateProgress' => $canCreateProgress,
            'canUpdateProgress' => $canUpdateProgress,
            'canDeleteProgress' => $canDeleteProgress,
            'canCommentProgress' => $canCommentProgress,
            'canViewInternalNotes' => $canViewInternalNotes,
            'canPostInternalNote' => $canPostInternalNote,
            'progressSummary' => $progressSummary,
            'milestones' => $milestones,
            'unassignedChecklistItems' => $unassignedChecklistItems,
            'progressUpdates' => $progressUpdates,
            'publicComments' => $publicComments,
            'internalNotes' => $internalNotes,
            'revisions' => $revisions,
            'authorRoleBadges' => $authorRoleBadges,
            'assignees' => $assignees,
            'buyerAccesses' => $isTeam ? $record->buyerAccesses()->with(['user', 'inviter', 'revoker'])->latest('created_at')->get() : collect(),
            'invitations' => $isTeam ? $record->invitations()->with('status')->latest('created_at')->get() : collect(),
            'items' => $items,
            'addendums' => $addendums,
            'estimationNotes' => $estimationNotes,
            'subtotalItems' => $subtotalItems,
            'discountAmount' => $discount,
            'taxMode' => $taxMode,
            'taxableBase' => $taxableBase,
            'taxAmount' => $taxAmount,
            'approvedAddendums' => $approvedAddendums,
            'zone' => $zone,
            'dateTimeFormat' => $dateTimeFormat,
            'dateFormat' => $dateFormat,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->changeStatusAction(),
            $this->inviteProjectBuyerAction(),
            Action::make('edit')
                ->label(__('admin.edit'))
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('gray')
                ->url(fn (): string => ClientProjectResource::getUrl('edit', ['record' => $this->getRecord()]))
                ->visible(function (): bool {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();

                    return ! $record->trashed() && ClientProjectResource::canEdit($record);
                }),
        ];
    }

    /** @return array<string, string> */
    protected function projectAssigneeOptions(): array
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();
        $record->loadMissing('assignees');

        return $record->assignees
            ->sortByDesc(fn (User $member): int => (int) ($member->pivot?->is_primary ?? false))
            ->mapWithKeys(fn (User $member): array => [
                $member->id => $member->pivot?->is_primary
                    ? $member->name.' ('.__('client.lead_pic').')'
                    : $member->name,
            ])
            ->all();
    }

    /** @return array<string, string> */
    protected function milestoneOptions(): array
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return $record->milestones()->pluck('title', 'id')->all();
    }

    protected function rethrowMappedModalValidation(ValidationException $e): never
    {
        $mapped = [];
        foreach ($e->errors() as $key => $messages) {
            $field = str_starts_with($key, 'mountedActions.') ? $key : 'mountedActions.0.data.'.$key;
            $mapped[$field] = $messages;
        }

        throw ValidationException::withMessages($mapped);
    }
}
