<?php

namespace App\Filament\Resources\ClientProjectHandlers;

use App\Filament\Resources\BuyerProfileResource;
use App\Filament\Resources\ClientInvitationResource;
use App\Filament\Resources\ClientPaymentTermResource;
use App\Filament\Resources\ClientProjectResource;
use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\ResourceFields;
use App\Filament\Shared\ResourceTable;
use App\Models\ClientChecklistItem;
use App\Models\ClientMilestone;
use App\Models\ClientMilestoneStatus;
use App\Models\ClientPaymentTerm;
use App\Models\ClientProgressComment;
use App\Models\ClientProgressUpdate;
use App\Models\ClientProject;
use App\Models\ClientProjectAddendum;
use App\Models\ClientProjectBuyer;
use App\Models\ClientProjectReview;
use App\Models\ClientProjectRevision;
use App\Models\User;
use App\Services\ClientAttachmentService;
use App\Services\ClientInvitationService;
use App\Services\ClientPaymentService;
use App\Services\ClientProgressCalculator;
use App\Services\ClientProgressService;
use App\Services\ClientProjectWorkflow;
use App\Services\ClientReviewService;
use App\Services\ContentRenderer;
use App\Services\MailSenderResolver;
use App\Services\SiteSettings;
use App\Support\Locales;
use App\Support\Money;
use App\Support\UploadLimits;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord as BaseViewRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;

class ViewRecord extends BaseViewRecord
{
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
                ->with(['author', 'milestone', 'attachments'])
                ->withCount(['comments as buyer_comments_count' => fn ($q) => $q->visibleToBuyer()])
                ->get()
            : collect();

        $publicComments = $isDiscussion
            ? $record->progressComments()
                ->visibleToBuyer()
                ->with(['author', 'resolver', 'attachments', 'commentable', 'revision'])
                ->latest('created_at')
                ->get()
            : collect();

        $internalNotes = $isDiscussion && $canViewInternalNotes
            ? $record->progressComments()
                ->internalOnly()
                ->with(['author', 'resolver', 'attachments', 'commentable'])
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

    public function changeStatusAction(): Action
    {
        return Action::make('changeStatus')
            ->label(__('client.change_status'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('primary')
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                /** @var User|null $actor */
                $actor = auth()->user();

                return $actor !== null
                    && ! $record->trashed()
                    && app(ClientProjectWorkflow::class)->availableTransitions($record, $actor)->isNotEmpty();
            })
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedArrowsRightLeft)
            ->modalHeading(__('client.change_status_modal_heading'))
            ->modalDescription(__('client.change_status_modal_desc'))
            ->modalSubmitActionLabel(__('client.apply_status_change'))
            ->schema(function (): array {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                /** @var User $actor */
                $actor = auth()->user();
                $transitions = app(ClientProjectWorkflow::class)->availableTransitions($record, $actor);

                return [
                    Select::make('target_status')
                        ->label(__('client.target_status'))
                        ->options($transitions->mapWithKeys(fn ($t): array => [$t->toStatus->code => $t->toStatus->label])->all())
                        ->required()
                        ->live(),
                    Textarea::make('status_reason')
                        ->label(__('client.status_reason'))
                        ->rows(3)
                        ->maxLength(2000)
                        ->required(fn (Get $get): bool => in_array($get('target_status'), ClientProjectWorkflow::REASON_REQUIRED_TARGETS, true)
                            || ($get('target_status') === 'in_progress' && $record->status?->code === 'estimation' && $record->estimation_approved_at === null))
                        ->helperText(fn (Get $get): ?string => match (true) {
                            in_array($get('target_status'), ClientProjectWorkflow::REASON_REQUIRED_TARGETS, true) => __('client.status_reason_required_help'),
                            $get('target_status') === 'in_progress' && $record->status?->code === 'estimation' && $record->estimation_approved_at === null => __('client.start_without_approval_help'),
                            default => __('client.status_reason_optional_help'),
                        }),
                    Checkbox::make('confirm_without_dp')
                        ->label(__('client.confirm_without_dp_label'))
                        ->visible(fn (Get $get): bool => $get('target_status') === 'in_progress' && $record->status?->code === 'estimation'),
                ];
            })
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $updated = app(ClientProjectWorkflow::class)->transition(
                        $record,
                        (string) $data['target_status'],
                        $actor,
                        $data['status_reason'] ?? null,
                        (bool) ($data['confirm_without_dp'] ?? false),
                    );
                    $this->record = $updated;
                    Notification::make()
                        ->success()
                        ->title(__('client.status_updated_notice', ['status' => $updated->status?->label ?? '']))
                        ->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function inviteProjectBuyerAction(): Action
    {
        return Action::make('inviteProjectBuyer')
            ->label(__('client.invite_buyer_to_project'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('gray')
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                /** @var User|null $actor */
                $actor = auth()->user();

                return $actor !== null
                    && ! $record->trashed()
                    && $record->status?->code !== 'cancelled'
                    && Gate::forUser($actor)->allows('inviteBuyer', $record);
            })
            ->modalWidth(Width::TwoExtraLarge)
            ->modalIcon(Heroicon::OutlinedEnvelopeOpen)
            ->modalHeading(__('client.invite_project_buyer_modal_heading'))
            ->modalDescription(__('client.invite_project_buyer_modal_desc'))
            ->modalSubmitActionLabel(__('client.send_invitation'))
            ->fillForm(function (): array {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                $buyerUser = $record->buyerProfile?->user;

                $primaryAlreadyJoinedOrInvited = false;
                if ($buyerUser instanceof User) {
                    $primaryAlreadyJoinedOrInvited = $record->buyerAccesses()
                        ->where('user_id', $buyerUser->id)
                        ->whereNotNull('accepted_at')
                        ->whereNull('revoked_at')
                        ->exists()
                        || $record->invitations()
                            ->whereRaw('LOWER(email) = ?', [mb_strtolower($buyerUser->email)])
                            ->whereHas('status', fn ($q) => $q->where('code', 'pending'))
                            ->where('expires_at', '>', now('UTC'))
                            ->exists();
                }

                if ($primaryAlreadyJoinedOrInvited) {
                    return [
                        'email' => '',
                        'buyer_name' => '',
                        'company_name' => $record->buyerProfile?->company_name ?? '',
                        'job_title' => '',
                        'locale' => $buyerUser?->locale ?: Locales::default(),
                    ];
                }

                return [
                    'email' => $buyerUser?->email ?? '',
                    'buyer_name' => $buyerUser?->name ?? '',
                    'company_name' => $record->buyerProfile?->company_name ?? '',
                    'job_title' => $record->buyerProfile?->job_title ?? '',
                    'locale' => $buyerUser?->locale ?: Locales::default(),
                ];
            })
            ->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    TextInput::make('email')
                        ->label(__('admin.email_address'))
                        ->email()
                        ->required()
                        ->maxLength(254)
                        ->prefixIcon(Heroicon::OutlinedEnvelope),
                    TextInput::make('buyer_name')
                        ->label(__('client.buyer_name'))
                        ->required()
                        ->maxLength(150),
                    TextInput::make('company_name')
                        ->label(__('client.company_name'))
                        ->maxLength(180),
                    TextInput::make('job_title')
                        ->label(__('client.job_title'))
                        ->maxLength(120),
                    Select::make('locale')
                        ->label(__('admin.language'))
                        ->options(config('gavreka.locales'))
                        ->default(Locales::default())
                        ->required(),
                    Select::make('mail_sender')
                        ->label(__('fields.mail_sender'))
                        ->options(fn (): array => app(MailSenderResolver::class)->selectOptions('invitation'))
                        ->default('default')
                        ->searchable()
                        ->selectablePlaceholder(false)
                        ->disabled(fn (): bool => app(MailSenderResolver::class)->isLockedFor('invitation'))
                        ->helperText(fn (): string => app(MailSenderResolver::class)->isLockedFor('invitation')
                            ? __('mail_senders.helpers.locked_by_routing')
                            : __('mail_senders.helpers.select_sender')),
                ]),
            ])
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $result = app(ClientInvitationService::class)->createInvitation($actor, array_merge($data, [
                        'client_project_id' => $record->id,
                        'assigned_handler_ids' => $record->assignees()->pluck('users.id')->all(),
                    ]));
                    $this->record = $record->fresh();
                    ClientInvitationResource::presentDeliveryOutcome($result['invitation'], $result['plain_url'], $this);
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            })
            ->registerModalActions([ClientInvitationResource::makeShowInvitationLinkAction()]);
    }

    public function replyEstimationAdjustmentAction(): Action
    {
        return Action::make('replyEstimationAdjustment')
            ->label(__('client.reply_estimation_adjustment_btn'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();

                return ! $record->trashed()
                    && $record->hasPendingEstimationForBuyer()
                    && Gate::allows('manageFinancials', $record);
            })
            ->modalWidth(Width::Large)
            ->modalIcon(Heroicon::OutlinedChatBubbleLeftRight)
            ->modalHeading(__('client.reply_estimation_adjustment_heading'))
            ->modalDescription(function (): string {
                /** @var ClientProject $record */
                $record = $this->getRecord();

                return __('client.reply_estimation_adjustment_desc', [
                    'amount' => Money::format((int) $record->active_total_amount, $record->currency),
                ]);
            })
            ->modalSubmitActionLabel(__('client.send_estimation_reply_btn'))
            ->schema([
                Textarea::make('reply')
                    ->label(__('client.estimation_reply_label'))
                    ->required()
                    ->minLength(3)
                    ->maxLength(2000)
                    ->rows(4)
                    ->placeholder(__('client.estimation_reply_placeholder'))
                    ->helperText(__('client.estimation_reply_help')),
            ])
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();

                    app(ClientProjectWorkflow::class)->replyEstimationAdjustment(
                        $record,
                        $actor,
                        (string) ($data['reply'] ?? ''),
                    );
                    $this->record = $record->fresh();

                    Notification::make()
                        ->success()
                        ->title(__('client.estimation_reply_sent_notice'))
                        ->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function proposeAddendumAction(): Action
    {
        return Action::make('proposeAddendum')
            ->label(__('client.propose_addendum'))
            ->icon(Heroicon::OutlinedDocumentPlus)
            ->color('primary')
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();

                return ! $record->trashed()
                    && ! in_array($record->status?->code, ['cancelled', 'completed'], true)
                    && Gate::allows('manageFinancials', $record);
            })
            ->modalWidth(Width::TwoExtraLarge)
            ->modalIcon(Heroicon::OutlinedDocumentPlus)
            ->modalHeading(__('client.propose_addendum_heading'))
            ->modalDescription(__('client.propose_addendum_desc'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->schema(fn (): array => $this->addendumFormSchema())
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    app(ClientProjectWorkflow::class)->proposeAddendum($record, $actor, $data);
                    $this->record = $record->fresh();
                    Notification::make()->success()->title(__('client.addendum_proposed_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function editAddendumAction(): Action
    {
        return Action::make('editAddendum')
            ->label(__('admin.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();

                return ! $record->trashed()
                    && ! in_array($record->status?->code, ['cancelled', 'completed'], true)
                    && Gate::allows('manageFinancials', $record);
            })
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading(__('client.edit_addendum_heading'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->fillForm(function (array $arguments): array {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                abort_unless(Gate::allows('manageFinancials', $record), 403);
                $addendum = $this->findProjectAddendum((string) ($arguments['addendum'] ?? ''));
                abort_unless($addendum->status === ClientProjectAddendum::STATUS_PROPOSED, 403);

                return [
                    'title' => $addendum->title,
                    'description' => $addendum->description,
                    'amount_delta' => $addendum->amount_delta,
                    'days_delta' => $addendum->days_delta,
                ];
            })
            ->schema(fn (): array => $this->addendumFormSchema())
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $addendum = $this->findProjectAddendum((string) ($arguments['addendum'] ?? ''));
                    app(ClientProjectWorkflow::class)->updateAddendum($addendum, $actor, [
                        'title' => trim((string) $data['title']),
                        'description' => trim((string) $data['description']),
                        'amount_delta' => Money::parseInput($data['amount_delta'] ?? 0, allowNegative: true),
                        'days_delta' => (int) ($data['days_delta'] ?? 0),
                    ]);
                    $this->record = $record->fresh();
                    Notification::make()->success()->title(__('admin.saved'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function deleteAddendumAction(): Action
    {
        return Action::make('deleteAddendum')
            ->label(__('admin.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();

                return ! $record->trashed()
                    && ! in_array($record->status?->code, ['cancelled', 'completed'], true)
                    && Gate::allows('manageFinancials', $record);
            })
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalIconColor('danger')
            ->modalHeading(__('client.delete_addendum_heading'))
            ->modalDescription(__('client.delete_addendum_desc'))
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedTrash))
            ->action(function (array $arguments): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    abort_unless(Gate::allows('manageFinancials', $record), 403);
                    $addendum = $this->findProjectAddendum((string) ($arguments['addendum'] ?? ''));
                    $addendum->delete();
                    $this->record = $record->fresh();
                    Notification::make()->success()->title(__('client.addendum_deleted_notice'))->send();
                } catch (ValidationException $e) {
                    Notification::make()
                        ->danger()
                        ->title(collect($e->errors())->flatten()->first() ?: __('client.addendum_approved_locked'))
                        ->send();
                }
            });
    }

    public function manageTeamAction(): Action
    {
        return Action::make('manageTeam')
            ->label(__('client.manage_team'))
            ->icon(Heroicon::OutlinedUsers)
            ->color('primary')
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();

                return ! $record->trashed() && Gate::allows('assignTeam', $record);
            })
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalIcon(Heroicon::OutlinedUsers)
            ->modalHeading(__('client.manage_team_heading'))
            ->modalDescription(__('client.project_team_section_desc'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->fillForm(function (): array {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                $record->loadMissing('assignees');

                return [
                    'assignees_repeater' => $record->assignees
                        ->sortByDesc(fn (User $member): int => (int) ($member->pivot?->is_primary ?? false))
                        ->values()
                        ->map(fn (User $member): array => [
                            'user_id' => $member->id,
                            'is_primary' => (bool) ($member->pivot?->is_primary ?? false),
                            'project_role_label' => $member->pivot?->project_role_label,
                        ])
                        ->all(),
                ];
            })
            ->schema([
                Repeater::make('assignees_repeater')
                    ->label(__('client.project_assignees'))
                    ->hiddenLabel()
                    ->compact()
                    ->table([
                        TableColumn::make(__('client.team_member'))->markAsRequired(),
                        TableColumn::make(__('client.project_role_label'))->width('240px'),
                        TableColumn::make(__('client.lead_pic'))->width('96px')->alignment(Alignment::Center),
                    ])
                    ->schema([
                        Select::make('user_id')
                            ->label(__('client.team_member'))
                            ->options(fn (): array => BuyerProfileResource::internalStaffOptions())
                            ->searchable()
                            ->required()
                            ->distinct()
                            ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                        TextInput::make('project_role_label')
                            ->label(__('client.project_role_label'))
                            ->placeholder(__('client.role_label_placeholder'))
                            ->maxLength(60),
                        Toggle::make('is_primary')
                            ->label(__('client.lead_pic'))
                            ->default(false),
                    ])
                    ->addActionLabel(__('client.add_team_member'))
                    ->addActionAlignment(Alignment::Start)
                    ->reorderable(false)
                    ->minItems(1),
            ])
            ->action(function (array $data): void {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                /** @var User $actor */
                $actor = auth()->user();
                app(ClientProjectWorkflow::class)->syncAssignees($record, (array) ($data['assignees_repeater'] ?? []), $actor);
                $this->record = $record->fresh(['assignees']);
                Notification::make()->success()->title(__('client.team_updated_notice'))->send();
            });
    }

    public function revokeBuyerAccessAction(): Action
    {
        return Action::make('revokeBuyerAccess')
            ->label(__('client.revoke_buyer_access'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();

                return ! $record->trashed() && (Gate::allows('update', $record) || Gate::allows('assignTeam', $record));
            })
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedNoSymbol)
            ->modalIconColor('danger')
            ->modalHeading(__('client.revoke_buyer_access_heading'))
            ->modalDescription(__('client.revoke_buyer_access_desc'))
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedNoSymbol))
            ->modalSubmitActionLabel(__('client.revoke_buyer_access'))
            ->action(function (array $arguments): void {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                /** @var User $actor */
                $actor = auth()->user();
                $access = ClientProjectBuyer::query()
                    ->where('client_project_id', $record->id)
                    ->whereKey((string) ($arguments['access'] ?? ''))
                    ->firstOrFail();

                app(ClientProjectWorkflow::class)->revokeBuyerAccess($record, $access, $actor);
                $this->record = $record->fresh(['buyerAccesses.user']);
                Notification::make()->success()->title(__('client.buyer_access_revoked_notice'))->send();
            });
    }

    public function showInvitationLinkAction(): Action
    {
        return ClientInvitationResource::makeShowInvitationLinkAction();
    }

    public function addQuickChecklistItem(): void
    {
        $title = trim($this->quickChecklistTitle);
        if ($title === '') {
            $this->addError('quickChecklistTitle', __('validation.required', ['attribute' => __('client.checklist_title')]));

            return;
        }

        $this->resetErrorBag('quickChecklistTitle');

        /** @var ClientProject $record */
        $record = $this->getRecord();
        /** @var User $actor */
        $actor = auth()->user();

        try {
            app(ClientProgressService::class)->createChecklistItem($record, $actor, [
                'title' => $title,
                'client_milestone_id' => $this->quickChecklistMilestoneId ?: null,
            ]);
            $this->quickChecklistTitle = '';
            Notification::make()->success()->title(__('client.checklist_added_notice'))->send();
        } catch (ValidationException $e) {
            $this->addError('quickChecklistTitle', collect($e->errors())->flatten()->first() ?: __('admin.saved'));
        }
    }

    public function toggleChecklistItem(string $itemId): void
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();
        /** @var User $actor */
        $actor = auth()->user();

        $item = ClientChecklistItem::query()
            ->where('client_project_id', $record->id)
            ->whereKey($itemId)
            ->firstOrFail();

        app(ClientProgressService::class)->toggleChecklistCompletion($item, $actor, ! $item->is_completed);
        Notification::make()
            ->success()
            ->title($item->is_completed ? __('client.checklist_reopened_notice') : __('client.checklist_completed_notice'))
            ->send();
    }

    public function createMilestoneAction(): Action
    {
        return Action::make('createMilestone')
            ->label(__('client.add_milestone'))
            ->icon(Heroicon::OutlinedFlag)
            ->color('primary')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('createProgress', $this->getRecord()))
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalIcon(Heroicon::OutlinedFlag)
            ->modalHeading(__('client.add_milestone_heading'))
            ->modalDescription(__('client.add_milestone_desc'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->schema(fn (): array => $this->milestoneFormSchema())
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    app(ClientProgressService::class)->createMilestone($record, $actor, $data);
                    Notification::make()->success()->title(__('client.milestone_saved_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function editMilestoneAction(): Action
    {
        return Action::make('editMilestone')
            ->label(__('admin.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('updateProgress', $this->getRecord()))
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalHeading(__('client.edit_milestone_heading'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->fillForm(function (array $arguments): array {
                abort_unless(Gate::allows('updateProgress', $this->getRecord()), 403);
                $milestone = $this->findProjectMilestone((string) ($arguments['milestone'] ?? ''));

                return [
                    'title' => $milestone->title,
                    'description' => $milestone->description,
                    'milestone_status_id' => $milestone->milestone_status_id,
                    'assignee_id' => $milestone->assignee_id,
                    'weight_percent' => $milestone->weight_percent,
                    'due_date' => $milestone->due_date?->format('Y-m-d'),
                    'sort_order' => $milestone->sort_order,
                ];
            })
            ->schema(fn (): array => $this->milestoneFormSchema())
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $milestone = $this->findProjectMilestone((string) ($arguments['milestone'] ?? ''));
                    app(ClientProgressService::class)->updateMilestone($milestone, $actor, $data);
                    Notification::make()->success()->title(__('admin.saved'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function deleteMilestoneAction(): Action
    {
        return Action::make('deleteMilestone')
            ->label(__('admin.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('deleteProgress', $this->getRecord()))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalIconColor('danger')
            ->modalHeading(__('client.delete_milestone_heading'))
            ->modalDescription(__('client.delete_milestone_desc'))
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedTrash))
            ->action(function (array $arguments): void {
                /** @var User $actor */
                $actor = auth()->user();
                $milestone = $this->findProjectMilestone((string) ($arguments['milestone'] ?? ''));
                app(ClientProgressService::class)->deleteMilestone($milestone, $actor);
                Notification::make()->success()->title(__('client.milestone_deleted_notice'))->send();
            });
    }

    public function createChecklistItemAction(): Action
    {
        return Action::make('createChecklistItem')
            ->label(__('client.add_checklist_item'))
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->color('primary')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('createProgress', $this->getRecord()))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalIcon(Heroicon::OutlinedClipboardDocumentCheck)
            ->modalHeading(__('client.add_checklist_item_heading'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->fillForm(fn (array $arguments): array => [
                'client_milestone_id' => $arguments['milestone'] ?? null,
            ])
            ->schema(fn (): array => $this->checklistFormSchema())
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    app(ClientProgressService::class)->createChecklistItem($record, $actor, $data);
                    Notification::make()->success()->title(__('client.checklist_added_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function editChecklistItemAction(): Action
    {
        return Action::make('editChecklistItem')
            ->label(__('admin.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('updateProgress', $this->getRecord()))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading(__('client.edit_checklist_item_heading'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->fillForm(function (array $arguments): array {
                abort_unless(Gate::allows('updateProgress', $this->getRecord()), 403);
                $item = $this->findProjectChecklistItem((string) ($arguments['item'] ?? ''));

                return [
                    'title' => $item->title,
                    'description' => $item->description,
                    'client_milestone_id' => $item->client_milestone_id,
                    'assignee_id' => $item->assignee_id,
                    'sort_order' => $item->sort_order,
                ];
            })
            ->schema(fn (): array => $this->checklistFormSchema())
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $item = $this->findProjectChecklistItem((string) ($arguments['item'] ?? ''));
                    app(ClientProgressService::class)->updateChecklistItem($item, $actor, $data);
                    Notification::make()->success()->title(__('admin.saved'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function deleteChecklistItemAction(): Action
    {
        return Action::make('deleteChecklistItem')
            ->label(__('admin.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('deleteProgress', $this->getRecord()))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalIconColor('danger')
            ->modalHeading(__('client.delete_checklist_item_heading'))
            ->modalDescription(__('client.delete_checklist_item_desc'))
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedTrash))
            ->action(function (array $arguments): void {
                /** @var User $actor */
                $actor = auth()->user();
                $item = $this->findProjectChecklistItem((string) ($arguments['item'] ?? ''));
                app(ClientProgressService::class)->deleteChecklistItem($item, $actor);
                Notification::make()->success()->title(__('client.checklist_deleted_notice'))->send();
            });
    }

    public function createProgressUpdateAction(): Action
    {
        return Action::make('createProgressUpdate')
            ->label(__('client.post_progress_update'))
            ->icon(Heroicon::OutlinedNewspaper)
            ->color('primary')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('createProgress', $this->getRecord()))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalIcon(Heroicon::OutlinedNewspaper)
            ->modalHeading(__('client.post_progress_update_heading'))
            ->modalDescription(__('client.post_progress_update_desc'))
            ->modalSubmitActionLabel(__('client.publish_progress_update'))
            ->schema(fn (): array => [
                TextInput::make('title')
                    ->label(__('client.progress_update_title'))
                    ->required()
                    ->maxLength(255),
                Select::make('client_milestone_id')
                    ->label(__('client.milestone'))
                    ->placeholder(__('client.optional_placeholder'))
                    ->options(fn (): array => $this->milestoneOptions())
                    ->searchable(),
                MarkdownEditor::make('body_markdown')
                    ->label(__('client.progress_update_body'))
                    ->required()
                    ->fileAttachments(false)
                    ->disableToolbarButtons(['attachFiles'])
                    ->helperText(__('client.scope_markdown_help')),
                TextInput::make('preview_url')
                    ->label(__('client.preview_url'))
                    ->placeholder('https://staging.example.com')
                    ->maxLength(500)
                    ->prefixIcon(Heroicon::OutlinedGlobeAlt)
                    ->helperText(__('client.preview_url_help'))
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                        if (filled($value) && ! ClientProgressUpdate::isSafePreviewUrl((string) $value)) {
                            $fail(__('client.preview_url_invalid'));
                        }
                    }),
                Toggle::make('requires_buyer_check')
                    ->label(__('client.requires_buyer_check_label'))
                    ->helperText(__('client.requires_buyer_check_help'))
                    ->default(false),
                $this->privateAttachmentUploadField(internal: false),
            ])
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $files = $this->extractUploadedFiles($data['attachments'] ?? null);
                    app(ClientProgressService::class)->createProgressUpdate($record, $actor, $data, $files);
                    Notification::make()->success()->title(__('client.progress_update_posted_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function deleteProgressUpdateAction(): Action
    {
        return Action::make('deleteProgressUpdate')
            ->label(__('admin.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('deleteProgress', $this->getRecord()))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalIconColor('danger')
            ->modalHeading(__('client.delete_progress_update_heading'))
            ->modalDescription(__('client.delete_progress_update_desc'))
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedTrash))
            ->action(function (array $arguments): void {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                /** @var User $actor */
                $actor = auth()->user();
                $update = ClientProgressUpdate::query()
                    ->where('client_project_id', $record->id)
                    ->whereKey((string) ($arguments['update'] ?? ''))
                    ->firstOrFail();

                app(ClientProgressService::class)->deleteProgressUpdate($update, $actor);
                Notification::make()->success()->title(__('client.progress_update_deleted_notice'))->send();
            });
    }

    public function postProjectCommentAction(): Action
    {
        return Action::make('postProjectComment')
            ->label(__('client.add_project_comment'))
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->color('primary')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('commentProgress', $this->getRecord()))
            ->modalWidth(Width::Large)
            ->modalIcon(Heroicon::OutlinedChatBubbleLeftRight)
            ->modalHeading(__('client.add_project_comment_heading'))
            ->modalDescription(__('client.add_project_comment_desc'))
            ->modalSubmitActionLabel(__('client.send_comment'))
            ->fillForm(function (array $arguments): array {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                $type = (string) ($arguments['target_type'] ?? '');
                $id = (string) ($arguments['target_id'] ?? '');
                if ($type !== '' && $id !== '') {
                    return ['target_ref' => $type.':'.$id];
                }

                $latestUpdate = $record->progressUpdates()->first();

                return ['target_ref' => $latestUpdate ? 'update:'.$latestUpdate->id : 'project:'.$record->id];
            })
            ->schema(fn (): array => [
                Select::make('target_ref')
                    ->label(__('client.comment_thread_target'))
                    ->options(fn (): array => $this->commentTargetOptions())
                    ->required()
                    ->searchable(),
                Textarea::make('body')
                    ->label(__('client.comment_body'))
                    ->required()
                    ->rows(4)
                    ->maxLength(10000),
                $this->privateAttachmentUploadField(internal: false),
            ])
            ->action(function (array $data): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $target = $this->resolveTargetRef((string) ($data['target_ref'] ?? ''));
                    $files = $this->extractUploadedFiles($data['attachments'] ?? null);
                    app(ClientProgressService::class)->postComment(
                        $target,
                        $actor,
                        (string) ($data['body'] ?? ''),
                        isInternal: false,
                        isRevisionRequest: false,
                        files: $files,
                    );
                    Notification::make()->success()->title(__('client.comment_posted_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function postInternalNoteAction(): Action
    {
        return Action::make('postInternalNote')
            ->label(__('client.add_internal_note'))
            ->icon(Heroicon::OutlinedLockClosed)
            ->color('warning')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('postInternalNote', $this->getRecord()))
            ->modalWidth(Width::Large)
            ->modalIcon(Heroicon::OutlinedLockClosed)
            ->modalIconColor('warning')
            ->modalHeading(__('client.add_internal_note_heading'))
            ->modalDescription(__('client.internal_private_banner_copy'))
            ->modalSubmitActionLabel(__('client.save_internal_note'))
            ->schema(fn (): array => [
                Textarea::make('body')
                    ->label(__('client.internal_note_body'))
                    ->required()
                    ->rows(4)
                    ->maxLength(10000),
                $this->privateAttachmentUploadField(internal: true),
            ])
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $files = $this->extractUploadedFiles($data['attachments'] ?? null);
                    app(ClientProgressService::class)->postComment(
                        $record,
                        $actor,
                        (string) ($data['body'] ?? ''),
                        isInternal: true,
                        isRevisionRequest: false,
                        files: $files,
                    );
                    Notification::make()->success()->title(__('client.internal_note_saved_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function editCommentAction(): Action
    {
        return Action::make('editComment')
            ->label(__('admin.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && (Gate::allows('commentProgress', $this->getRecord()) || Gate::allows('postInternalNote', $this->getRecord())))
            ->modalWidth(Width::Medium)
            ->modalHeading(__('client.edit_comment_heading'))
            ->modalDescription(__('client.edit_comment_window_hint'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->fillForm(function (array $arguments): array {
                /** @var User $actor */
                $actor = auth()->user();
                $comment = $this->findProjectComment((string) ($arguments['comment'] ?? ''));
                if ($comment->is_internal) {
                    abort_unless(Gate::forUser($actor)->allows('postInternalNote', $this->getRecord()), 403);
                } else {
                    abort_unless(Gate::forUser($actor)->allows('commentProgress', $this->getRecord()), 403);
                }
                abort_unless($comment->author_id === $actor->id, 403);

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
                    /** @var User $actor */
                    $actor = auth()->user();
                    $comment = $this->findProjectComment((string) ($arguments['comment'] ?? ''));
                    app(ClientProgressService::class)->editComment($comment, $actor, (string) ($data['body'] ?? ''));
                    Notification::make()->success()->title(__('client.comment_edited_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function resolveCommentAction(): Action
    {
        return Action::make('resolveComment')
            ->label(__('client.mark_resolved'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('updateProgress', $this->getRecord()))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedCheckCircle)
            ->modalIconColor('success')
            ->modalHeading(__('client.resolve_comment_heading'))
            ->modalDescription(__('client.resolve_comment_desc'))
            ->modalSubmitActionLabel(__('client.mark_resolved'))
            ->action(function (array $arguments): void {
                /** @var User $actor */
                $actor = auth()->user();
                $comment = $this->findProjectComment((string) ($arguments['comment'] ?? ''));
                app(ClientProgressService::class)->resolveComment($comment, $actor);
                Notification::make()->success()->title(__('client.comment_resolved_notice'))->send();
            });
    }

    public function resolveRevisionAction(): Action
    {
        return Action::make('resolveRevision')
            ->label(__('client.resolve_revision_btn'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('updateProgress', $this->getRecord()))
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedCheckCircle)
            ->modalIconColor('success')
            ->modalHeading(__('client.resolve_revision_heading'))
            ->modalDescription(__('client.resolve_revision_desc'))
            ->modalSubmitActionLabel(__('client.resolve_revision_btn'))
            ->schema([
                Textarea::make('resolution_note')
                    ->label(__('client.resolution_note_optional'))
                    ->rows(3)
                    ->maxLength(2000),
            ])
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $revision = ClientProjectRevision::query()
                        ->where('client_project_id', $record->id)
                        ->whereKey((string) ($arguments['revision'] ?? ''))
                        ->firstOrFail();

                    app(ClientProgressService::class)->resolveRevision($revision, $actor, $data['resolution_note'] ?? null);
                    Notification::make()->success()->title(__('client.revision_resolved_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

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
    private function paymentTermFormSchema(?ClientPaymentTerm $editingTerm = null): array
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

    private function findProjectPaymentTerm(string $id): ClientPaymentTerm
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return ClientPaymentTerm::query()
            ->where('client_project_id', $record->id)
            ->whereKey($id)
            ->firstOrFail();
    }

    /** @return array<int, Component> */
    private function milestoneFormSchema(): array
    {
        $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');

        return [
            Grid::make(['default' => 1, 'md' => 2])->schema([
                TextInput::make('title')
                    ->label(__('client.milestone_title'))
                    ->required()
                    ->maxLength(255),
                Select::make('milestone_status_id')
                    ->label(__('admin.status'))
                    ->options(fn (): array => ClientMilestoneStatus::query()->where('is_active', true)->orderBy('sort_order')->get()->pluck('label', 'id')->all())
                    ->default(fn (): ?string => ClientMilestoneStatus::query()->where('code', 'pending')->value('id'))
                    ->required(),
                Select::make('assignee_id')
                    ->label(__('client.assignee_label'))
                    ->placeholder(__('client.optional_placeholder'))
                    ->options(fn (): array => $this->projectAssigneeOptions())
                    ->searchable(),
                DatePicker::make('due_date')
                    ->label(__('client.due_date'))
                    ->displayFormat($dateFormat),
                TextInput::make('weight_percent')
                    ->label(__('client.weight_percent'))
                    ->integer()
                    ->minValue(0)
                    ->maxValue(100)
                    ->suffix('%')
                    ->helperText(__('client.weight_percent_help')),
                TextInput::make('sort_order')
                    ->label(__('admin.sort_order'))
                    ->integer()
                    ->minValue(0)
                    ->default(0),
                Textarea::make('description')
                    ->label(__('admin.description'))
                    ->rows(2)
                    ->maxLength(5000)
                    ->columnSpanFull(),
            ]),
        ];
    }

    /** @return array<int, Component> */
    private function checklistFormSchema(): array
    {
        return [
            Grid::make(['default' => 1, 'md' => 2])->schema([
                TextInput::make('title')
                    ->label(__('client.checklist_title'))
                    ->required()
                    ->maxLength(255),
                Select::make('client_milestone_id')
                    ->label(__('client.milestone'))
                    ->placeholder(__('client.checklist_no_milestone'))
                    ->options(fn (): array => $this->milestoneOptions())
                    ->searchable(),
                Select::make('assignee_id')
                    ->label(__('client.assignee_label'))
                    ->placeholder(__('client.optional_placeholder'))
                    ->options(fn (): array => $this->projectAssigneeOptions())
                    ->searchable(),
                TextInput::make('sort_order')
                    ->label(__('admin.sort_order'))
                    ->integer()
                    ->minValue(0)
                    ->default(0),
                Textarea::make('description')
                    ->label(__('admin.description'))
                    ->rows(2)
                    ->maxLength(2000)
                    ->columnSpanFull(),
            ]),
        ];
    }

    private function privateAttachmentUploadField(bool $internal): FileUpload
    {
        $maxKb = UploadLimits::effectiveKb();

        return FileUpload::make('attachments')
            ->label($internal ? __('client.internal_attachments') : __('client.attachments'))
            ->multiple()
            ->storeFiles(false)
            ->acceptedFileTypes(ClientAttachmentService::acceptedMimes(true))
            ->maxSize($maxKb)
            ->maxFiles(8)
            ->helperText(__('client.attachments_internal_help', ['max' => Number::fileSize($maxKb * 1024)]));
    }

    /** @return list<UploadedFile> */
    private function extractUploadedFiles(mixed $raw): array
    {
        return array_values(array_filter(
            Arr::wrap($raw),
            fn (mixed $file): bool => $file instanceof UploadedFile,
        ));
    }

    /** @return array<string, string> */
    private function projectAssigneeOptions(): array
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
    private function milestoneOptions(): array
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return $record->milestones()->pluck('title', 'id')->all();
    }

    /** @return array<string, string> */
    private function commentTargetOptions(): array
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();
        $options = ['project:'.$record->id => __('client.comment_on_project')];

        foreach ($record->progressUpdates()->get(['id', 'title']) as $update) {
            $options['update:'.$update->id] = __('client.comment_on_update', ['title' => $update->title]);
        }
        foreach ($record->milestones()->get(['id', 'title']) as $milestone) {
            $options['milestone:'.$milestone->id] = __('client.comment_on_milestone', ['title' => $milestone->title]);
        }

        return $options;
    }

    private function resolveTargetRef(string $ref): Model
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();
        [$type, $id] = array_pad(explode(':', $ref, 2), 2, '');

        return match ($type) {
            'update' => ClientProgressUpdate::query()->where('client_project_id', $record->id)->whereKey($id)->firstOrFail(),
            'milestone' => ClientMilestone::query()->where('client_project_id', $record->id)->whereKey($id)->firstOrFail(),
            default => $record,
        };
    }

    private function findProjectMilestone(string $id): ClientMilestone
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return ClientMilestone::query()
            ->where('client_project_id', $record->id)
            ->whereKey($id)
            ->firstOrFail();
    }

    private function findProjectChecklistItem(string $id): ClientChecklistItem
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return ClientChecklistItem::query()
            ->where('client_project_id', $record->id)
            ->whereKey($id)
            ->firstOrFail();
    }

    private function findProjectComment(string $id): ClientProgressComment
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return ClientProgressComment::query()
            ->where('client_project_id', $record->id)
            ->whereKey($id)
            ->firstOrFail();
    }

    /** @return array<int, Component> */
    private function addendumFormSchema(): array
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return [
            Grid::make(['default' => 1, 'md' => 2])->schema([
                TextInput::make('title')
                    ->label(__('client.addendum_title'))
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                ResourceFields::money(
                    TextInput::make('amount_delta')
                        ->label(__('client.amount_delta'))
                        ->required()
                        ->default(0)
                        ->prefix(Money::prefix($record->currency))
                        ->helperText(__('client.amount_delta_help')),
                    allowNegative: true,
                ),
                TextInput::make('days_delta')
                    ->label(__('client.days_delta'))
                    ->integer()
                    ->default(0)
                    ->minValue(-365)
                    ->maxValue(3650)
                    ->suffix(__('client.days_unit'))
                    ->helperText(__('client.days_delta_help')),
                Textarea::make('description')
                    ->label(__('client.addendum_description'))
                    ->required()
                    ->rows(3)
                    ->maxLength(5000)
                    ->columnSpanFull(),
            ]),
        ];
    }

    public function replyReviewAction(): Action
    {
        return Action::make('replyReview')
            ->label(__('client.reply_review_btn'))
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->color('primary')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('replyReview', $this->getRecord()))
            ->modalWidth(Width::Large)
            ->modalIcon(Heroicon::OutlinedChatBubbleLeftRight)
            ->modalHeading(__('client.reply_review_heading'))
            ->modalSubmitActionLabel(__('client.save_reply_btn'))
            ->fillForm(function (array $arguments): array {
                abort_unless(Gate::allows('replyReview', $this->getRecord()), 403);
                $review = $this->findProjectReview((string) ($arguments['review'] ?? ''));

                return ['admin_reply' => $review->admin_reply ?? ''];
            })
            ->schema([
                Textarea::make('admin_reply')
                    ->label(__('client.admin_reply_label'))
                    ->required()
                    ->minLength(2)
                    ->maxLength(4000)
                    ->rows(4)
                    ->placeholder(__('client.admin_reply_placeholder')),
            ])
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $review = $this->findProjectReview((string) ($arguments['review'] ?? ''));
                    app(ClientReviewService::class)->reply($review, $actor, (string) ($data['admin_reply'] ?? ''));

                    Notification::make()->success()->title(__('client.review_reply_saved_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function approvePublicReviewAction(): Action
    {
        return Action::make('approvePublicReview')
            ->label(__('client.approve_public_review_btn'))
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('moderateReview', $this->getRecord()))
            ->requiresConfirmation()
            ->modalHeading(__('client.approve_public_review_heading'))
            ->modalDescription(__('client.approve_public_review_desc'))
            ->action(function (array $arguments): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $review = $this->findProjectReview((string) ($arguments['review'] ?? ''));
                    app(ClientReviewService::class)->moderate($review, $actor, true);

                    Notification::make()->success()->title(__('client.review_approved_public_notice'))->send();
                } catch (ValidationException $e) {
                    Notification::make()
                        ->danger()
                        ->title(collect($e->errors())->flatten()->first() ?: __('client.review_consent_required_for_approval'))
                        ->send();
                }
            });
    }

    public function revokePublicReviewAction(): Action
    {
        return Action::make('revokePublicReview')
            ->label(__('client.revoke_public_review_btn'))
            ->icon(Heroicon::OutlinedEyeSlash)
            ->color('warning')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('moderateReview', $this->getRecord()))
            ->requiresConfirmation()
            ->modalHeading(__('client.revoke_public_review_heading'))
            ->modalDescription(__('client.revoke_public_review_desc'))
            ->action(function (array $arguments): void {
                /** @var User $actor */
                $actor = auth()->user();
                $review = $this->findProjectReview((string) ($arguments['review'] ?? ''));
                app(ClientReviewService::class)->moderate($review, $actor, false);

                Notification::make()->success()->title(__('client.review_revoked_public_notice'))->send();
            });
    }

    public function unlockReviewAction(): Action
    {
        return Action::make('unlockReview')
            ->label(__('client.unlock_review_btn'))
            ->icon(Heroicon::OutlinedLockOpen)
            ->color('gray')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('moderateReview', $this->getRecord()))
            ->requiresConfirmation()
            ->modalHeading(__('client.unlock_review_heading'))
            ->modalDescription(__('client.unlock_review_desc'))
            ->action(function (array $arguments): void {
                /** @var User $actor */
                $actor = auth()->user();
                $review = $this->findProjectReview((string) ($arguments['review'] ?? ''));
                app(ClientReviewService::class)->unlock($review, $actor);

                Notification::make()->success()->title(__('client.review_unlocked_notice'))->send();
            });
    }

    private function findProjectReview(string $id): ClientProjectReview
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return ClientProjectReview::query()
            ->where('client_project_id', $record->id)
            ->whereKey($id)
            ->firstOrFail();
    }

    private function findProjectAddendum(string $id): ClientProjectAddendum
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return ClientProjectAddendum::query()
            ->where('client_project_id', $record->id)
            ->whereKey($id)
            ->firstOrFail();
    }

    private function rethrowMappedModalValidation(ValidationException $e): never
    {
        $mapped = [];
        foreach ($e->errors() as $key => $messages) {
            $field = str_starts_with($key, 'mountedActions.') ? $key : 'mountedActions.0.data.'.$key;
            $mapped[$field] = $messages;
        }

        throw ValidationException::withMessages($mapped);
    }
}
