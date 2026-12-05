<?php

namespace App\Services\ClientNotifications;

use App\Models\ClientChecklistItem;
use App\Models\ClientMilestone;
use App\Models\ClientProgressComment;
use App\Models\ClientProgressUpdate;
use App\Models\ClientProject;
use App\Models\ClientProjectReview;
use App\Models\User;
use App\Services\ClientNotifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Handles notifications for progress updates, checklist buyer verification, discussion comments, and reviews.
 */
class ProgressAndReviewNotifications
{
    public function __construct(private ClientNotificationDispatcher $dispatcher) {}

    /**
     * Event 9: `progress.posted`.
     */
    public function notifyProgressPosted(ClientProject $project, ClientProgressUpdate $update, User $actor): void
    {
        $project->loadMissing(['status', 'assignees', 'buyerAccesses.user']);
        $tone = $update->requires_buyer_check ? 'warning' : 'info';

        if ((bool) $project->status?->is_visible_to_buyer) {
            $this->dispatcher->dispatchToUsers(
                recipients: $this->dispatcher->activeProjectBuyers($project),
                eventCode: ClientNotifier::EVENT_PROGRESS_POSTED,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: $tone,
                ctaUrl: $this->dispatcher->clientProjectUrl($project, 'progress'),
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_progress_posted_title', [], $locale),
                    'body' => __('client.notify_progress_posted_body', [
                        'code' => $project->code,
                        'title' => $update->title,
                        'actor' => $actor->name,
                    ], $locale),
                    'cta_label' => __('client.check_progress_cta', [], $locale),
                    'meta' => [
                        __('client.project_code', [], $locale) => $project->code,
                        __('client.project_title', [], $locale) => $project->title,
                        __('client.update_title', [], $locale) => $update->title,
                    ],
                ],
            );
        }

        $this->dispatcher->ccLeadOnCollaboratorAction(
            project: $project,
            actor: $actor,
            eventCode: ClientNotifier::EVENT_PROGRESS_POSTED,
            tone: 'info',
            tab: 'progress',
            payloadBuilder: fn (string $locale): array => [
                'title' => __('client.notify_progress_posted_title', [], $locale),
                'body' => __('client.notify_progress_posted_body', [
                    'code' => $project->code,
                    'title' => $update->title,
                    'actor' => $actor->name,
                ], $locale),
                'cta_label' => __('client.mail_cta_open_project_admin', [], $locale),
                'meta' => [
                    __('client.project_code', [], $locale) => $project->code,
                    __('client.update_title', [], $locale) => $update->title,
                    __('admin.actor', [], $locale) => $actor->name,
                ],
            ],
        );
    }

    /**
     * Event 10: `checklist.buyer_checked`.
     */
    public function notifyChecklistBuyerChecked(
        ClientProject $project,
        ClientChecklistItem $item,
        User $buyer,
        string $status,
    ): void {
        $project->loadMissing(['assignees', 'creator']);
        $item->loadMissing(['assignee', 'milestone.assignee']);

        $recipients = collect();
        if ($lead = $project->primaryAssignee()) {
            $recipients->push($lead);
        } elseif ($project->assignees->isNotEmpty()) {
            $recipients = $recipients->merge($project->assignees);
        }
        if ($item->assignee instanceof User) {
            $recipients->push($item->assignee);
        }
        if ($item->milestone?->assignee instanceof User) {
            $recipients->push($item->milestone->assignee);
        }
        if ($recipients->isEmpty() && $project->creator instanceof User) {
            $recipients->push($project->creator);
        }

        $verified = $status === ClientChecklistItem::BUYER_CHECK_VERIFIED;

        $this->dispatcher->dispatchToUsers(
            recipients: $recipients,
            eventCode: ClientNotifier::EVENT_CHECKLIST_BUYER_CHECKED,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: $verified ? 'success' : 'warning',
            ctaUrl: $this->dispatcher->adminProjectUrl($project, 'progress'),
            payloadBuilder: fn (string $locale): array => [
                'title' => __($verified ? 'client.notify_checklist_verified_title' : 'client.notify_checklist_revision_title', [], $locale),
                'body' => __($verified ? 'client.notify_checklist_verified_body' : 'client.notify_checklist_revision_body', [
                    'code' => $project->code,
                    'item' => $item->title,
                    'buyer' => $buyer->name,
                ], $locale),
                'cta_label' => __('client.mail_cta_open_project_admin', [], $locale),
                'meta' => array_filter([
                    __('client.project_code', [], $locale) => $project->code,
                    __('client.checklist_item_title', [], $locale) => $item->title,
                    __('client.buyer_name', [], $locale) => $buyer->name,
                    __('client.revision_note', [], $locale) => filled($item->buyer_check_note) ? Str::limit((string) $item->buyer_check_note, 300) : null,
                ], fn (mixed $v): bool => filled($v)),
            ],
        );
    }

    /**
     * Event 11: `comment.from_buyer` — multi-PIC targeted routing:
     * Lead PIC + target milestone/update assignee/author + internal collaborators in that thread (or solo creator).
     */
    public function notifyCommentFromBuyer(
        ClientProject $project,
        Model $target,
        ClientProgressComment $comment,
        User $buyer,
        bool $isRevisionRequest,
    ): void {
        $project->loadMissing(['assignees', 'creator']);

        $recipients = collect();
        if ($lead = $project->primaryAssignee()) {
            $recipients->push($lead);
        } elseif ($project->assignees->isNotEmpty()) {
            $recipients = $recipients->merge($project->assignees);
        }

        if ($target instanceof ClientProgressUpdate) {
            $target->loadMissing(['author', 'milestone.assignee']);
            if ($target->author instanceof User) {
                $recipients->push($target->author);
            }
            if ($target->milestone?->assignee instanceof User) {
                $recipients->push($target->milestone->assignee);
            }
        } elseif ($target instanceof ClientMilestone) {
            $target->loadMissing('assignee');
            if ($target->assignee instanceof User) {
                $recipients->push($target->assignee);
            }
        }

        // Include internal collaborators who previously participated in the same discussion thread.
        $threadParticipants = ClientProgressComment::query()
            ->where('client_project_id', $project->id)
            ->where('commentable_type', $target->getMorphClass())
            ->where('commentable_id', $target->getKey())
            ->where('is_internal', false)
            ->where('id', '!=', $comment->id)
            ->with('author')
            ->get()
            ->pluck('author')
            ->filter(fn (mixed $u): bool => $u instanceof User && $u->can('dashboard.access') && ! $u->can('client_portal.access'));

        $recipients = $recipients->merge($threadParticipants);

        if ($recipients->isEmpty() && $project->creator instanceof User) {
            $recipients->push($project->creator);
        }

        $this->dispatcher->dispatchToUsers(
            recipients: $recipients,
            eventCode: ClientNotifier::EVENT_COMMENT_FROM_BUYER,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: $isRevisionRequest ? 'warning' : 'info',
            ctaUrl: $this->dispatcher->adminProjectUrl($project, 'discussion'),
            payloadBuilder: fn (string $locale): array => [
                'title' => __($isRevisionRequest ? 'client.notify_revision_requested_title' : 'client.notify_buyer_comment_title', [], $locale),
                'body' => __($isRevisionRequest ? 'client.notify_revision_requested_body' : 'client.notify_buyer_comment_body', [
                    'code' => $project->code,
                    'buyer' => $buyer->name,
                ], $locale),
                'cta_label' => __('client.mail_cta_open_discussion_admin', [], $locale),
                'meta' => [
                    __('client.project_code', [], $locale) => $project->code,
                    __('client.buyer_name', [], $locale) => $buyer->name,
                    __('client.comment_body', [], $locale) => Str::limit($comment->body, 300),
                ],
            ],
        );
    }

    /**
     * Event 12: `comment.from_team` (never triggered for internal notes `is_internal = true`).
     */
    public function notifyCommentFromTeam(ClientProject $project, ClientProgressComment $comment, User $actor): void
    {
        if ($comment->is_internal) {
            return;
        }

        $project->loadMissing(['status', 'assignees', 'buyerAccesses.user']);

        if ((bool) $project->status?->is_visible_to_buyer) {
            $this->dispatcher->dispatchToUsers(
                recipients: $this->dispatcher->activeProjectBuyers($project),
                eventCode: ClientNotifier::EVENT_COMMENT_FROM_TEAM,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: 'info',
                ctaUrl: $this->dispatcher->clientProjectUrl($project, 'progress'),
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_team_comment_title', [], $locale),
                    'body' => __('client.notify_team_comment_body', [
                        'code' => $project->code,
                        'actor' => $actor->name,
                    ], $locale),
                    'cta_label' => __('client.mail_cta_open_progress_client', [], $locale),
                    'meta' => [
                        __('client.project_code', [], $locale) => $project->code,
                        __('admin.actor', [], $locale) => $actor->name,
                        __('client.comment_body', [], $locale) => Str::limit($comment->body, 300),
                    ],
                ],
            );
        }

        $this->dispatcher->ccLeadOnCollaboratorAction(
            project: $project,
            actor: $actor,
            eventCode: ClientNotifier::EVENT_COMMENT_FROM_TEAM,
            tone: 'info',
            tab: 'discussion',
            payloadBuilder: fn (string $locale): array => [
                'title' => __('client.notify_team_comment_title', [], $locale),
                'body' => __('client.notify_team_comment_body', [
                    'code' => $project->code,
                    'actor' => $actor->name,
                ], $locale),
                'cta_label' => __('client.mail_cta_open_discussion_admin', [], $locale),
                'meta' => [
                    __('client.project_code', [], $locale) => $project->code,
                    __('admin.actor', [], $locale) => $actor->name,
                    __('client.comment_body', [], $locale) => Str::limit($comment->body, 300),
                ],
            ],
        );
    }

    /**
     * Event 18a: `review.requested` (triggered automatically when project transitions to `completed`).
     */
    public function notifyReviewRequested(ClientProject $project, User $actor): void
    {
        $project->loadMissing(['buyerAccesses.user']);

        $this->dispatcher->dispatchToUsers(
            recipients: $this->dispatcher->activeProjectBuyers($project),
            eventCode: ClientNotifier::EVENT_REVIEW_REQUESTED,
            surface: 'client',
            actor: $actor,
            project: $project,
            tone: 'success',
            ctaUrl: $this->dispatcher->clientProjectUrl($project, 'reviews'),
            payloadBuilder: fn (string $locale): array => [
                'title' => __('client.notify_review_requested_title', [], $locale),
                'body' => __('client.notify_review_requested_body', [
                    'code' => $project->code,
                    'title' => $project->title,
                ], $locale),
                'cta_label' => __('client.give_review_cta', [], $locale),
                'meta' => [
                    __('client.project_code', [], $locale) => $project->code,
                    __('client.project_title', [], $locale) => $project->title,
                ],
            ],
        );
    }

    /**
     * Event 18b: `review.submitted` (buyer submits or updates review).
     */
    public function notifyReviewSubmitted(ClientProject $project, ClientProjectReview $review, User $buyer): void
    {
        $project->loadMissing(['assignees', 'creator']);

        $recipients = collect();
        foreach ($project->assignees as $member) {
            if ($member->can('client_reviews.view')) {
                $recipients->push($member);
            }
        }

        $moderators = User::query()
            ->where('is_active', true)
            ->with(['roles.permissions', 'permissions'])
            ->get()
            ->filter(fn (User $u): bool => $u->can('dashboard.access') && $u->can('client_reviews.moderate') && $u->can('client_reviews.view_all'));

        $recipients = $recipients->merge($moderators);
        if ($recipients->isEmpty() && $project->creator instanceof User && $project->creator->can('client_reviews.view')) {
            $recipients->push($project->creator);
        }

        $this->dispatcher->dispatchToUsers(
            recipients: $recipients,
            eventCode: ClientNotifier::EVENT_REVIEW_SUBMITTED,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: 'success',
            ctaUrl: $this->dispatcher->adminProjectUrl($project, 'reviews'),
            payloadBuilder: fn (string $locale): array => [
                'title' => __('client.notify_review_submitted_title', [], $locale),
                'body' => __('client.notify_review_submitted_body', [
                    'buyer' => $buyer->name,
                    'code' => $project->code,
                    'rating' => (string) $review->overall_rating,
                ], $locale),
                'cta_label' => __('client.mail_cta_open_reviews_admin', [], $locale),
                'meta' => [
                    __('client.project_code', [], $locale) => $project->code,
                    __('client.buyer_name', [], $locale) => $buyer->name,
                    __('client.overall_rating', [], $locale) => $review->overall_rating.' / 5',
                ],
            ],
        );
    }

    /**
     * Notifies the buyer when Gavreka replies to their review (+ CC Lead PIC if Admin collaborator replied).
     */
    public function notifyReviewReplied(ClientProjectReview $review, User $actor): void
    {
        $review->loadMissing(['project.assignees', 'buyer']);
        $project = $review->project;
        if (! $project instanceof ClientProject) {
            return;
        }

        if ($review->buyer instanceof User) {
            $this->dispatcher->dispatchToUsers(
                recipients: collect([$review->buyer]),
                eventCode: ClientNotifier::EVENT_REVIEW_SUBMITTED,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: 'info',
                ctaUrl: $this->dispatcher->clientProjectUrl($project, 'reviews'),
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_review_replied_title', [], $locale),
                    'body' => __('client.notify_review_replied_body', [
                        'code' => $project->code,
                        'actor' => $actor->name,
                    ], $locale),
                    'cta_label' => __('client.mail_cta_open_reviews_client', [], $locale),
                    'meta' => [
                        __('client.project_code', [], $locale) => $project->code,
                        __('client.admin_reply_label', [], $locale) => Str::limit((string) $review->admin_reply, 300),
                    ],
                ],
            );
        }

        $this->dispatcher->ccLeadOnCollaboratorAction(
            project: $project,
            actor: $actor,
            eventCode: ClientNotifier::EVENT_REVIEW_SUBMITTED,
            tone: 'info',
            tab: 'reviews',
            payloadBuilder: fn (string $locale): array => [
                'title' => __('client.notify_review_replied_title', [], $locale),
                'body' => __('client.notify_review_replied_body', [
                    'code' => $project->code,
                    'actor' => $actor->name,
                ], $locale),
                'cta_label' => __('client.mail_cta_open_reviews_admin', [], $locale),
                'meta' => [
                    __('client.project_code', [], $locale) => $project->code,
                    __('admin.actor', [], $locale) => $actor->name,
                ],
            ],
        );
    }
}
