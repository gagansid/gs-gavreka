<?php

namespace App\Services;

use App\Models\BuyerProfile;
use App\Models\ClientChecklistItem;
use App\Models\ClientInvitation;
use App\Models\ClientNotificationLog;
use App\Models\ClientPaymentSubmission;
use App\Models\ClientPaymentTerm;
use App\Models\ClientProgressComment;
use App\Models\ClientProgressUpdate;
use App\Models\ClientProject;
use App\Models\ClientProjectAddendum;
use App\Models\ClientProjectEstimationNote;
use App\Models\ClientProjectReview;
use App\Models\User;
use App\Services\ClientNotifications\ClientNotificationDispatcher;
use App\Services\ClientNotifications\PaymentNotifications;
use App\Services\ClientNotifications\ProgressAndReviewNotifications;
use App\Services\ClientNotifications\ProjectLifecycleNotifications;
use Illuminate\Database\Eloquent\Model;

/**
 * Facade for all client project lifecycle multichannel notifications.
 * Delegates cleanly to focused domain notification services under `App\Services\ClientNotifications\*`.
 */
class ClientNotifier
{
    public const EVENT_BUYER_INVITED = 'buyer.invited';

    public const EVENT_BUYER_INVITATION_ACCEPTED = 'buyer.invitation_accepted';

    public const EVENT_TEAM_ASSIGNED = 'team.assigned';

    public const EVENT_TEAM_REASSIGNED = 'team.reassigned';

    public const EVENT_ESTIMATION_SENT = 'estimation.sent';

    public const EVENT_ESTIMATION_APPROVED = 'estimation.approved';

    public const EVENT_ESTIMATION_ADJUSTMENT_REQUESTED = 'estimation.adjustment_requested';

    public const EVENT_ESTIMATION_ADJUSTMENT_REPLIED = 'estimation.adjustment_replied';

    public const EVENT_ADDENDUM_PROPOSED = 'addendum.proposed';

    public const EVENT_ADDENDUM_DECIDED = 'addendum.decided';

    public const EVENT_PROGRESS_POSTED = 'progress.posted';

    public const EVENT_CHECKLIST_BUYER_CHECKED = 'checklist.buyer_checked';

    public const EVENT_COMMENT_FROM_BUYER = 'comment.from_buyer';

    public const EVENT_COMMENT_FROM_TEAM = 'comment.from_team';

    public const EVENT_PROJECT_STATUS_CHANGED = 'project.status_changed';

    public const EVENT_PAYMENT_INVOICE_ISSUED = 'payment.invoice_issued';

    public const EVENT_PAYMENT_DUE_REMINDER = 'payment.due_reminder';

    public const EVENT_PAYMENT_PROOF_SUBMITTED = 'payment.proof_submitted';

    public const EVENT_PAYMENT_VERIFIED_OR_REJECTED = 'payment.verified_or_rejected';

    public const EVENT_REVIEW_REQUESTED = 'review.requested';

    public const EVENT_REVIEW_SUBMITTED = 'review.submitted';

    public function __construct(
        private ClientNotificationDispatcher $dispatcher,
        private ProjectLifecycleNotifications $lifecycle,
        private ProgressAndReviewNotifications $progressAndReviews,
        private PaymentNotifications $payments,
    ) {}

    public function isEmailCategoryEnabled(string $eventCode): bool
    {
        return $this->dispatcher->isEmailCategoryEnabled($eventCode);
    }

    public function logBuyerInvited(ClientInvitation $invitation, string $status, ?string $errorClass = null): ?ClientNotificationLog
    {
        return $this->dispatcher->logBuyerInvited($invitation, $status, $errorClass);
    }

    public function notifyInvitationAccepted(ClientInvitation $invitation, User $buyer): void
    {
        $this->lifecycle->notifyInvitationAccepted($invitation, $buyer);
    }

    /**
     * @param  array<int, string>  $addedUserIds
     * @param  array<int, string>  $removedUserIds
     */
    public function notifyProjectTeamChanged(
        ClientProject $project,
        User $actor,
        array $addedUserIds,
        array $removedUserIds,
        ?string $previousPrimaryId,
        ?string $newPrimaryId,
    ): void {
        $this->lifecycle->notifyProjectTeamChanged($project, $actor, $addedUserIds, $removedUserIds, $previousPrimaryId, $newPrimaryId);
    }

    /**
     * @param  array<int, string>  $addedUserIds
     * @param  array<int, string>  $removedUserIds
     */
    public function notifyBuyerHandlersChanged(
        BuyerProfile $profile,
        User $actor,
        array $addedUserIds,
        array $removedUserIds,
        ?string $previousPrimaryId,
        ?string $newPrimaryId,
    ): void {
        $this->lifecycle->notifyBuyerHandlersChanged($profile, $actor, $addedUserIds, $removedUserIds, $previousPrimaryId, $newPrimaryId);
    }

    public function notifyEstimationSent(ClientProject $project, User $actor): void
    {
        $this->lifecycle->notifyEstimationSent($project, $actor);
    }

    public function notifyEstimationApproved(ClientProject $project, User $buyer): void
    {
        $this->lifecycle->notifyEstimationApproved($project, $buyer);
    }

    public function notifyEstimationAdjustmentRequested(ClientProject $project, User $buyer, string $note): void
    {
        $this->lifecycle->notifyEstimationAdjustmentRequested($project, $buyer, $note);
    }

    public function notifyEstimationAdjustmentReplied(
        ClientProject $project,
        ClientProjectEstimationNote $reply,
        User $actor,
    ): void {
        $this->lifecycle->notifyEstimationAdjustmentReplied($project, $reply, $actor);
    }

    public function notifyAddendumProposed(ClientProject $project, ClientProjectAddendum $addendum, User $actor): void
    {
        $this->lifecycle->notifyAddendumProposed($project, $addendum, $actor);
    }

    public function notifyAddendumDecided(
        ClientProject $project,
        ClientProjectAddendum $addendum,
        User $buyer,
        bool $approved,
    ): void {
        $this->lifecycle->notifyAddendumDecided($project, $addendum, $buyer, $approved);
    }

    public function notifyProgressPosted(ClientProject $project, ClientProgressUpdate $update, User $actor): void
    {
        $this->progressAndReviews->notifyProgressPosted($project, $update, $actor);
    }

    public function notifyChecklistBuyerChecked(
        ClientProject $project,
        ClientChecklistItem $item,
        User $buyer,
        string $status,
    ): void {
        $this->progressAndReviews->notifyChecklistBuyerChecked($project, $item, $buyer, $status);
    }

    public function notifyCommentFromBuyer(
        ClientProject $project,
        Model $target,
        ClientProgressComment $comment,
        User $buyer,
        bool $isRevisionRequest,
    ): void {
        $this->progressAndReviews->notifyCommentFromBuyer($project, $target, $comment, $buyer, $isRevisionRequest);
    }

    public function notifyCommentFromTeam(ClientProject $project, ClientProgressComment $comment, User $actor): void
    {
        $this->progressAndReviews->notifyCommentFromTeam($project, $comment, $actor);
    }

    public function notifyProjectStatusChanged(
        ClientProject $project,
        User $actor,
        ?string $fromCode,
        string $toCode,
    ): void {
        $this->lifecycle->notifyProjectStatusChanged($project, $actor, $fromCode, $toCode);
    }

    public function notifyInvoiceIssued(ClientPaymentTerm $term, ?User $actor = null): void
    {
        $this->payments->notifyInvoiceIssued($term, $actor);
    }

    public function notifyPaymentDueReminder(ClientPaymentTerm $term, string $stage, int $diffDays): int
    {
        return $this->payments->notifyPaymentDueReminder($term, $stage, $diffDays);
    }

    public function notifyPaymentManualReminder(
        ClientPaymentTerm $term,
        User $actor,
        ?string $customNote = null,
        ?string $senderKey = null,
    ): int {
        return $this->payments->notifyPaymentManualReminder($term, $actor, $customNote, $senderKey);
    }

    public function notifyPaymentProofSubmitted(
        ClientPaymentTerm $term,
        ClientPaymentSubmission $submission,
        User $buyer,
    ): void {
        $this->payments->notifyPaymentProofSubmitted($term, $submission, $buyer);
    }

    public function notifyPaymentOutcome(
        ClientPaymentTerm $term,
        string $outcome,
        ?User $actor = null,
        ?string $reason = null,
    ): void {
        $this->payments->notifyPaymentOutcome($term, $outcome, $actor, $reason);
    }

    public function notifyReviewRequested(ClientProject $project, User $actor): void
    {
        $this->progressAndReviews->notifyReviewRequested($project, $actor);
    }

    public function notifyReviewSubmitted(ClientProject $project, ClientProjectReview $review, User $buyer): void
    {
        $this->progressAndReviews->notifyReviewSubmitted($project, $review, $buyer);
    }

    public function notifyReviewReplied(ClientProjectReview $review, User $actor): void
    {
        $this->progressAndReviews->notifyReviewReplied($review, $actor);
    }

    public function adminProjectUrl(ClientProject $project, ?string $tab = null): string
    {
        return $this->dispatcher->adminProjectUrl($project, $tab);
    }

    public function clientProjectUrl(ClientProject $project, ?string $tab = null): string
    {
        return $this->dispatcher->clientProjectUrl($project, $tab);
    }

    public function adminBuyerUrl(BuyerProfile $profile): string
    {
        return $this->dispatcher->adminBuyerUrl($profile);
    }

    public function adminHomeUrl(): string
    {
        return $this->dispatcher->adminHomeUrl();
    }

    public function normalizeSurfaceUrl(string $url, string $surface): string
    {
        return $this->dispatcher->normalizeSurfaceUrl($url, $surface);
    }
}
