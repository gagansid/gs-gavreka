<?php

namespace App\Services;

use App\Filament\Client\Resources\ClientProjectResource as BuyerClientProjectResource;
use App\Filament\Resources\BuyerProfileResource;
use App\Filament\Resources\ClientProjectResource as AdminClientProjectResource;
use App\Jobs\Email\SendQueuedMailJob;
use App\Mail\ClientEventMail;
use App\Models\BuyerProfile;
use App\Models\ClientChecklistItem;
use App\Models\ClientInvitation;
use App\Models\ClientMilestone;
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
use App\Support\Locales;
use App\Support\Money;
use App\Support\Seo;
use App\Support\SurfaceDomains;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Multichannel notification orchestrator for all 18 client project lifecycle events:
 * - In-App database notifications (Filament bell in /admin and /client)
 * - Standardized bilingual HTML + plain-text emails (resources/views/mail/layout.blade.php)
 * - Multi-PIC anti-spam routing, strict financial isolation (never to Developers),
 *   Admin collaborator CC to Lead PIC, anti-self-notify, honest SMTP logging, and K14 host-safe URLs.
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

    /** @var array<string, string> */
    private const EVENT_TOGGLE_MAP = [
        self::EVENT_BUYER_INVITED => 'client_notify_email_invitations',
        self::EVENT_BUYER_INVITATION_ACCEPTED => 'client_notify_email_invitations',
        self::EVENT_TEAM_ASSIGNED => 'client_notify_email_invitations',
        self::EVENT_TEAM_REASSIGNED => 'client_notify_email_invitations',
        self::EVENT_ESTIMATION_SENT => 'client_notify_email_estimation',
        self::EVENT_ESTIMATION_APPROVED => 'client_notify_email_estimation',
        self::EVENT_ESTIMATION_ADJUSTMENT_REQUESTED => 'client_notify_email_estimation',
        self::EVENT_ESTIMATION_ADJUSTMENT_REPLIED => 'client_notify_email_estimation',
        self::EVENT_ADDENDUM_PROPOSED => 'client_notify_email_estimation',
        self::EVENT_ADDENDUM_DECIDED => 'client_notify_email_estimation',
        self::EVENT_PROGRESS_POSTED => 'client_notify_email_progress',
        self::EVENT_CHECKLIST_BUYER_CHECKED => 'client_notify_email_progress',
        self::EVENT_COMMENT_FROM_BUYER => 'client_notify_email_progress',
        self::EVENT_COMMENT_FROM_TEAM => 'client_notify_email_progress',
        self::EVENT_PROJECT_STATUS_CHANGED => 'client_notify_email_progress',
        self::EVENT_PAYMENT_INVOICE_ISSUED => 'client_notify_email_payments',
        self::EVENT_PAYMENT_DUE_REMINDER => 'client_notify_email_payments',
        self::EVENT_PAYMENT_PROOF_SUBMITTED => 'client_notify_email_payments',
        self::EVENT_PAYMENT_VERIFIED_OR_REJECTED => 'client_notify_email_payments',
        self::EVENT_REVIEW_REQUESTED => 'client_notify_email_reviews',
        self::EVENT_REVIEW_SUBMITTED => 'client_notify_email_reviews',
    ];

    public function __construct(private SiteSettings $settings) {}

    public function isEmailCategoryEnabled(string $eventCode): bool
    {
        $toggleKey = self::EVENT_TOGGLE_MAP[$eventCode] ?? null;
        if ($toggleKey === null) {
            return true;
        }

        return (bool) $this->settings->get($toggleKey, true);
    }

    /**
     * Event 1: `buyer.invited` — records honest email delivery outcome in client_notification_logs
     * without storing email addresses, tokens, or SMTP secrets.
     */
    public function logBuyerInvited(ClientInvitation $invitation, string $status, ?string $errorClass = null): ?ClientNotificationLog
    {
        if (! Schema::hasTable('client_notification_logs')) {
            return null;
        }

        $notifiableId = $invitation->buyerProfile?->user_id ?: $invitation->id;

        return ClientNotificationLog::create([
            'event' => self::EVENT_BUYER_INVITED,
            'channel' => ClientNotificationLog::CHANNEL_EMAIL,
            'notifiable_id' => $notifiableId,
            'client_project_id' => $invitation->client_project_id,
            'dedupe_key' => null,
            'status' => $status,
            'error_class' => $errorClass ? mb_substr($errorClass, 0, 120) : null,
            'sent_at' => $status === ClientNotificationLog::STATUS_SENT ? now('UTC') : null,
            'created_at' => now('UTC'),
        ]);
    }

    /**
     * Event 2: `buyer.invitation_accepted`.
     */
    public function notifyInvitationAccepted(ClientInvitation $invitation, User $buyer): void
    {
        $invitation->loadMissing(['inviter', 'buyerProfile.handlers', 'project.assignees']);
        $project = $invitation->project;

        $recipients = collect();
        if ($invitation->inviter instanceof User) {
            $recipients->push($invitation->inviter);
        }
        if ($project instanceof ClientProject) {
            if ($lead = $project->primaryAssignee()) {
                $recipients->push($lead);
            }
        } elseif ($invitation->buyerProfile instanceof BuyerProfile) {
            $recipients = $recipients->merge($invitation->buyerProfile->handlers);
        }

        $ctaUrl = $project instanceof ClientProject
            ? $this->adminProjectUrl($project, 'team')
            : ($invitation->buyerProfile instanceof BuyerProfile
                ? $this->adminBuyerUrl($invitation->buyerProfile)
                : $this->adminHomeUrl());

        $this->dispatchToUsers(
            recipients: $recipients,
            eventCode: self::EVENT_BUYER_INVITATION_ACCEPTED,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: 'success',
            ctaUrl: $ctaUrl,
            payloadBuilder: fn (string $locale): array => [
                'title' => __('client.notify_invitation_accepted_title', [], $locale),
                'body' => __('client.notify_invitation_accepted_body', [
                    'name' => $buyer->name,
                    'email' => $buyer->email,
                ], $locale),
                'cta_label' => $project instanceof ClientProject
                    ? __('client.mail_cta_open_project_admin', [], $locale)
                    : __('client.mail_cta_open_buyer_admin', [], $locale),
                'meta' => array_filter([
                    __('client.buyer_name', [], $locale) => $buyer->name,
                    __('client.company_name', [], $locale) => $invitation->buyerProfile?->company_name ?: $invitation->company_name,
                    __('client.project_code', [], $locale) => $project?->code,
                ], fn (mixed $v): bool => filled($v)),
            ],
        );
    }

    /**
     * Events 3 & 4: `team.assigned` and `team.reassigned` for ClientProject assignees.
     *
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
        $project->loadMissing(['assignees', 'buyerProfile.user']);
        $ctaUrl = $this->adminProjectUrl($project, 'team');

        if ($addedUserIds !== []) {
            $addedUsers = User::query()->whereIn('id', $addedUserIds)->get();
            $this->dispatchToUsers(
                recipients: $addedUsers,
                eventCode: self::EVENT_TEAM_ASSIGNED,
                surface: 'admin',
                actor: $actor,
                project: $project,
                tone: 'info',
                ctaUrl: $ctaUrl,
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_team_assigned_title', [], $locale),
                    'body' => __('client.notify_team_assigned_body', [
                        'code' => $project->code,
                        'title' => $project->title,
                        'actor' => $actor->name,
                    ], $locale),
                    'cta_label' => __('client.mail_cta_open_project_admin', [], $locale),
                    'meta' => [
                        __('client.project_code', [], $locale) => $project->code,
                        __('client.project_title', [], $locale) => $project->title,
                        __('admin.models.BuyerProfile', [], $locale) => $project->buyerProfile?->display_name ?? '—',
                    ],
                ],
            );
        }

        $primaryChanged = $previousPrimaryId !== null && $previousPrimaryId !== $newPrimaryId;
        if ($removedUserIds !== [] || $primaryChanged) {
            $affectedIds = collect($removedUserIds);
            if ($primaryChanged) {
                $affectedIds->push($previousPrimaryId);
                if ($newPrimaryId !== null) {
                    $affectedIds->push($newPrimaryId);
                }
            }
            $reassignedUsers = User::query()
                ->whereIn('id', $affectedIds->filter()->unique()->values()->all())
                ->get();

            $newLeadName = $newPrimaryId ? (User::query()->whereKey($newPrimaryId)->value('name') ?? '—') : '—';

            $this->dispatchToUsers(
                recipients: $reassignedUsers,
                eventCode: self::EVENT_TEAM_REASSIGNED,
                surface: 'admin',
                actor: $actor,
                project: $project,
                tone: 'warning',
                ctaUrl: $ctaUrl,
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_team_reassigned_title', [], $locale),
                    'body' => __('client.notify_team_reassigned_body', [
                        'code' => $project->code,
                        'title' => $project->title,
                        'lead' => $newLeadName,
                        'actor' => $actor->name,
                    ], $locale),
                    'cta_label' => __('client.mail_cta_open_project_admin', [], $locale),
                    'meta' => [
                        __('client.project_code', [], $locale) => $project->code,
                        __('client.project_title', [], $locale) => $project->title,
                        __('client.lead_pic', [], $locale) => $newLeadName,
                    ],
                ],
            );
        }
    }

    /**
     * Events 3 & 4 for BuyerProfile handler assignments.
     *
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
        $profile->loadMissing('user');
        $ctaUrl = $this->adminBuyerUrl($profile);

        if ($addedUserIds !== []) {
            $addedUsers = User::query()->whereIn('id', $addedUserIds)->get();
            $this->dispatchToUsers(
                recipients: $addedUsers,
                eventCode: self::EVENT_TEAM_ASSIGNED,
                surface: 'admin',
                actor: $actor,
                project: null,
                tone: 'info',
                ctaUrl: $ctaUrl,
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_buyer_handler_assigned_title', [], $locale),
                    'body' => __('client.notify_buyer_handler_assigned_body', [
                        'buyer' => $profile->display_name,
                        'actor' => $actor->name,
                    ], $locale),
                    'cta_label' => __('client.mail_cta_open_buyer_admin', [], $locale),
                    'meta' => [
                        __('admin.models.BuyerProfile', [], $locale) => $profile->display_name,
                    ],
                ],
            );
        }

        $primaryChanged = $previousPrimaryId !== null && $previousPrimaryId !== $newPrimaryId;
        if ($removedUserIds !== [] || $primaryChanged) {
            $affectedIds = collect($removedUserIds);
            if ($primaryChanged) {
                $affectedIds->push($previousPrimaryId);
                if ($newPrimaryId !== null) {
                    $affectedIds->push($newPrimaryId);
                }
            }
            $reassignedUsers = User::query()
                ->whereIn('id', $affectedIds->filter()->unique()->values()->all())
                ->get();

            $this->dispatchToUsers(
                recipients: $reassignedUsers,
                eventCode: self::EVENT_TEAM_REASSIGNED,
                surface: 'admin',
                actor: $actor,
                project: null,
                tone: 'warning',
                ctaUrl: $ctaUrl,
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_buyer_handler_reassigned_title', [], $locale),
                    'body' => __('client.notify_buyer_handler_reassigned_body', [
                        'buyer' => $profile->display_name,
                        'actor' => $actor->name,
                    ], $locale),
                    'cta_label' => __('client.mail_cta_open_buyer_admin', [], $locale),
                    'meta' => [
                        __('admin.models.BuyerProfile', [], $locale) => $profile->display_name,
                    ],
                ],
            );
        }
    }

    /**
     * Event 5: `estimation.sent`.
     */
    public function notifyEstimationSent(ClientProject $project, User $actor): void
    {
        $project->loadMissing(['status', 'assignees', 'buyerAccesses.user']);

        $buyerPayload = fn (string $locale): array => [
            'title' => __('client.notify_estimation_sent_title', [], $locale),
            'body' => __('client.notify_estimation_sent_body', [
                'code' => $project->code,
                'title' => $project->title,
                'amount' => Money::format((int) $project->active_total_amount, $project->currency),
            ], $locale),
            'cta_label' => __('client.review_estimation_cta', [], $locale),
            'meta' => [
                __('client.project_code', [], $locale) => $project->code,
                __('client.project_title', [], $locale) => $project->title,
                __('client.active_total_amount', [], $locale) => Money::format((int) $project->active_total_amount, $project->currency),
            ],
        ];

        $this->dispatchToUsers(
            recipients: $this->activeProjectBuyers($project),
            eventCode: self::EVENT_ESTIMATION_SENT,
            surface: 'client',
            actor: $actor,
            project: $project,
            tone: 'info',
            ctaUrl: $this->clientProjectUrl($project, 'overview'),
            payloadBuilder: $buyerPayload,
        );

        $this->ccLeadOnCollaboratorAction(
            project: $project,
            actor: $actor,
            eventCode: self::EVENT_ESTIMATION_SENT,
            tone: 'info',
            tab: 'overview',
            payloadBuilder: fn (string $locale): array => [
                'title' => __('client.notify_estimation_sent_title', [], $locale),
                'body' => __('client.notify_collaborator_estimation_sent_body', [
                    'code' => $project->code,
                    'title' => $project->title,
                    'actor' => $actor->name,
                ], $locale),
                'cta_label' => __('client.mail_cta_open_project_admin', [], $locale),
                'meta' => [
                    __('client.project_code', [], $locale) => $project->code,
                    __('client.project_title', [], $locale) => $project->title,
                ],
            ],
        );
    }

    /**
     * Event 6: `estimation.approved`.
     */
    public function notifyEstimationApproved(ClientProject $project, User $buyer): void
    {
        $project->loadMissing(['assignees', 'creator', 'status']);

        $this->dispatchToUsers(
            recipients: $this->projectLeadAndCreatorRecipients($project),
            eventCode: self::EVENT_ESTIMATION_APPROVED,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: 'success',
            ctaUrl: $this->adminProjectUrl($project, 'overview'),
            payloadBuilder: fn (string $locale): array => [
                'title' => __('client.notify_estimation_approved_title', [], $locale),
                'body' => __('client.notify_estimation_approved_body', [
                    'code' => $project->code,
                    'title' => $project->title,
                    'buyer' => $buyer->name,
                ], $locale),
                'cta_label' => __('client.mail_cta_open_project_admin', [], $locale),
                'meta' => [
                    __('client.project_code', [], $locale) => $project->code,
                    __('client.project_title', [], $locale) => $project->title,
                    __('client.buyer_name', [], $locale) => $buyer->name,
                ],
            ],
        );
    }

    /**
     * Event 7: `estimation.adjustment_requested`.
     */
    public function notifyEstimationAdjustmentRequested(ClientProject $project, User $buyer, string $note): void
    {
        $project->loadMissing(['assignees', 'creator']);
        $excerpt = Str::limit($note, 180);

        $this->dispatchToUsers(
            recipients: $this->projectLeadAndCreatorRecipients($project),
            eventCode: self::EVENT_ESTIMATION_ADJUSTMENT_REQUESTED,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: 'warning',
            ctaUrl: $this->adminProjectUrl($project, 'overview'),
            payloadBuilder: fn (string $locale): array => [
                'title' => __('client.notify_estimation_adjustment_title', [], $locale),
                'body' => __('client.notify_estimation_adjustment_body', [
                    'code' => $project->code,
                    'title' => $project->title,
                    'buyer' => $buyer->name,
                ], $locale).' — "'.$excerpt.'"',
                'cta_label' => __('client.mail_cta_open_project_admin', [], $locale),
                'meta' => [
                    __('client.project_code', [], $locale) => $project->code,
                    __('client.buyer_name', [], $locale) => $buyer->name,
                    __('client.adjustment_note', [], $locale) => Str::limit($note, 300),
                ],
            ],
        );
    }

    /**
     * Event 7b: `estimation.adjustment_replied`.
     */
    public function notifyEstimationAdjustmentReplied(
        ClientProject $project,
        ClientProjectEstimationNote $reply,
        User $actor,
    ): void {
        $project->loadMissing(['status', 'assignees', 'buyerAccesses.user']);
        $excerpt = Str::limit($reply->body, 180);
        $amountFormatted = Money::format((int) $project->active_total_amount, $project->currency);

        if ((bool) $project->status?->is_visible_to_buyer) {
            $this->dispatchToUsers(
                recipients: $this->activeProjectBuyers($project),
                eventCode: self::EVENT_ESTIMATION_ADJUSTMENT_REPLIED,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: 'info',
                ctaUrl: $this->clientProjectUrl($project, 'overview'),
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_estimation_adjustment_replied_title', [], $locale),
                    'body' => __('client.notify_estimation_adjustment_replied_body', [
                        'code' => $project->code,
                        'title' => $project->title,
                        'actor' => $actor->name,
                        'amount' => $amountFormatted,
                    ], $locale).' — "'.$excerpt.'"',
                    'cta_label' => __('client.review_estimation_cta', [], $locale),
                    'meta' => [
                        __('client.project_code', [], $locale) => $project->code,
                        __('client.active_total_amount', [], $locale) => $amountFormatted,
                        __('client.estimation_reply_label', [], $locale) => Str::limit($reply->body, 300),
                    ],
                ],
            );
        }

        $this->ccLeadOnCollaboratorAction(
            project: $project,
            actor: $actor,
            eventCode: self::EVENT_ESTIMATION_ADJUSTMENT_REPLIED,
            tone: 'info',
            tab: 'overview',
            payloadBuilder: fn (string $locale): array => [
                'title' => __('client.notify_estimation_adjustment_replied_title', [], $locale),
                'body' => __('client.notify_collaborator_estimation_replied_body', [
                    'code' => $project->code,
                    'title' => $project->title,
                    'actor' => $actor->name,
                ], $locale).' — "'.$excerpt.'"',
                'cta_label' => __('client.mail_cta_open_project_admin', [], $locale),
                'meta' => [
                    __('client.project_code', [], $locale) => $project->code,
                    __('client.active_total_amount', [], $locale) => $amountFormatted,
                    __('client.estimation_reply_label', [], $locale) => Str::limit($reply->body, 300),
                ],
            ],
        );
    }

    /**
     * Event 8a: `addendum.proposed`.
     */
    public function notifyAddendumProposed(ClientProject $project, ClientProjectAddendum $addendum, User $actor): void
    {
        $project->loadMissing(['status', 'assignees', 'buyerAccesses.user']);
        $deltaFormatted = Money::format((int) $addendum->amount_delta, $project->currency, signed: true);

        if ((bool) $project->status?->is_visible_to_buyer) {
            $this->dispatchToUsers(
                recipients: $this->activeProjectBuyers($project),
                eventCode: self::EVENT_ADDENDUM_PROPOSED,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: 'info',
                ctaUrl: $this->clientProjectUrl($project, 'overview'),
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_addendum_proposed_title', [], $locale),
                    'body' => __('client.notify_addendum_proposed_body', [
                        'code' => $project->code,
                        'title' => $addendum->title,
                        'amount' => $deltaFormatted,
                    ], $locale),
                    'cta_label' => __('client.review_addendum_cta', [], $locale),
                    'meta' => [
                        __('client.project_code', [], $locale) => $project->code,
                        __('client.addendum_title', [], $locale) => $addendum->title,
                        __('client.amount_delta', [], $locale) => $deltaFormatted,
                    ],
                ],
            );
        }

        $this->ccLeadOnCollaboratorAction(
            project: $project,
            actor: $actor,
            eventCode: self::EVENT_ADDENDUM_PROPOSED,
            tone: 'info',
            tab: 'overview',
            payloadBuilder: fn (string $locale): array => [
                'title' => __('client.notify_addendum_proposed_title', [], $locale),
                'body' => __('client.notify_collaborator_addendum_proposed_body', [
                    'code' => $project->code,
                    'title' => $addendum->title,
                    'actor' => $actor->name,
                ], $locale),
                'cta_label' => __('client.mail_cta_open_project_admin', [], $locale),
                'meta' => [
                    __('client.project_code', [], $locale) => $project->code,
                    __('client.addendum_title', [], $locale) => $addendum->title,
                    __('client.amount_delta', [], $locale) => $deltaFormatted,
                ],
            ],
        );
    }

    /**
     * Event 8b: `addendum.decided`.
     */
    public function notifyAddendumDecided(
        ClientProject $project,
        ClientProjectAddendum $addendum,
        User $buyer,
        bool $approved,
    ): void {
        $project->loadMissing(['assignees', 'creator']);

        $this->dispatchToUsers(
            recipients: $this->projectLeadAndCreatorRecipients($project),
            eventCode: self::EVENT_ADDENDUM_DECIDED,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: $approved ? 'success' : 'warning',
            ctaUrl: $this->adminProjectUrl($project, 'overview'),
            payloadBuilder: fn (string $locale): array => [
                'title' => __($approved ? 'client.notify_addendum_approved_title' : 'client.notify_addendum_rejected_title', [], $locale),
                'body' => __($approved ? 'client.notify_addendum_approved_body' : 'client.notify_addendum_rejected_body', [
                    'code' => $project->code,
                    'title' => $addendum->title,
                    'buyer' => $buyer->name,
                ], $locale),
                'cta_label' => __('client.mail_cta_open_project_admin', [], $locale),
                'meta' => array_filter([
                    __('client.project_code', [], $locale) => $project->code,
                    __('client.addendum_title', [], $locale) => $addendum->title,
                    __('client.decision_note', [], $locale) => filled($addendum->decision_note) ? Str::limit((string) $addendum->decision_note, 300) : null,
                ], fn (mixed $v): bool => filled($v)),
            ],
        );
    }

    /**
     * Event 9: `progress.posted`.
     */
    public function notifyProgressPosted(ClientProject $project, ClientProgressUpdate $update, User $actor): void
    {
        $project->loadMissing(['status', 'assignees', 'buyerAccesses.user']);
        $tone = $update->requires_buyer_check ? 'warning' : 'info';

        if ((bool) $project->status?->is_visible_to_buyer) {
            $this->dispatchToUsers(
                recipients: $this->activeProjectBuyers($project),
                eventCode: self::EVENT_PROGRESS_POSTED,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: $tone,
                ctaUrl: $this->clientProjectUrl($project, 'progress'),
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

        $this->ccLeadOnCollaboratorAction(
            project: $project,
            actor: $actor,
            eventCode: self::EVENT_PROGRESS_POSTED,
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

        $this->dispatchToUsers(
            recipients: $recipients,
            eventCode: self::EVENT_CHECKLIST_BUYER_CHECKED,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: $verified ? 'success' : 'warning',
            ctaUrl: $this->adminProjectUrl($project, 'progress'),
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

        $this->dispatchToUsers(
            recipients: $recipients,
            eventCode: self::EVENT_COMMENT_FROM_BUYER,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: $isRevisionRequest ? 'warning' : 'info',
            ctaUrl: $this->adminProjectUrl($project, 'discussion'),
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
            $this->dispatchToUsers(
                recipients: $this->activeProjectBuyers($project),
                eventCode: self::EVENT_COMMENT_FROM_TEAM,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: 'info',
                ctaUrl: $this->clientProjectUrl($project, 'progress'),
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

        $this->ccLeadOnCollaboratorAction(
            project: $project,
            actor: $actor,
            eventCode: self::EVENT_COMMENT_FROM_TEAM,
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
     * Event 13: `project.status_changed`.
     */
    public function notifyProjectStatusChanged(
        ClientProject $project,
        User $actor,
        ?string $fromCode,
        string $toCode,
    ): void {
        $project->loadMissing(['status', 'assignees', 'buyerAccesses.user']);
        $tone = match ($toCode) {
            'completed' => 'success',
            'on_hold', 'revision' => 'warning',
            'cancelled' => 'danger',
            default => 'info',
        };

        $buildPayload = fn (string $locale, bool $forBuyer): array => [
            'title' => __('client.notify_project_status_changed_title', [], $locale),
            'body' => __('client.notify_project_status_changed_body', [
                'code' => $project->code,
                'title' => $project->title,
                'status' => $project->status?->labelFor($locale) ?? $toCode,
                'actor' => $actor->name,
            ], $locale),
            'cta_label' => $forBuyer
                ? __('client.open_project_workspace', [], $locale)
                : __('client.mail_cta_open_project_admin', [], $locale),
            'meta' => array_filter([
                __('client.project_code', [], $locale) => $project->code,
                __('client.project_title', [], $locale) => $project->title,
                __('admin.status', [], $locale) => $project->status?->labelFor($locale) ?? $toCode,
                __('client.status_reason', [], $locale) => filled($project->status_reason) ? Str::limit((string) $project->status_reason, 240) : null,
            ], fn (mixed $v): bool => filled($v)),
        ];

        if ((bool) $project->status?->is_visible_to_buyer) {
            $this->dispatchToUsers(
                recipients: $this->activeProjectBuyers($project),
                eventCode: self::EVENT_PROJECT_STATUS_CHANGED,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: $tone,
                ctaUrl: $this->clientProjectUrl($project, 'overview'),
                payloadBuilder: fn (string $locale): array => $buildPayload($locale, true),
            );
        }

        // Notify assigned internal team (including Lead PIC CC when Admin collaborator changes status).
        $internalRecipients = $project->assignees->filter(fn (User $u): bool => $u->id !== $actor->id);
        $this->dispatchToUsers(
            recipients: $internalRecipients,
            eventCode: self::EVENT_PROJECT_STATUS_CHANGED,
            surface: 'admin',
            actor: $actor,
            project: $project,
            tone: $tone,
            ctaUrl: $this->adminProjectUrl($project, 'overview'),
            payloadBuilder: fn (string $locale): array => $buildPayload($locale, false),
        );
    }

    /**
     * Event 14: `payment.invoice_issued` — Buyers + Lead PIC CC (ONLY if Lead PIC has financial permission; never Developers).
     */
    public function notifyInvoiceIssued(ClientPaymentTerm $term, ?User $actor = null): void
    {
        $term->loadMissing(['project.status', 'project.assignees', 'project.buyerAccesses.user']);
        $project = $term->project;
        if (! $project instanceof ClientProject) {
            return;
        }

        $formattedAmount = Money::format((int) $term->amount, $term->currency);
        $dueText = $term->due_date?->format('Y-m-d');

        if ((bool) $project->status?->is_visible_to_buyer) {
            $this->dispatchToUsers(
                recipients: $this->activeProjectBuyers($project),
                eventCode: self::EVENT_PAYMENT_INVOICE_ISSUED,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: 'info',
                ctaUrl: $this->clientProjectUrl($project, 'payments'),
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_invoice_issued_title', [], $locale),
                    'body' => __('client.notify_invoice_issued_body', [
                        'invoice' => $term->invoice_number,
                        'title' => $term->title,
                        'amount' => $formattedAmount,
                    ], $locale),
                    'cta_label' => __('client.pay_now_btn', [], $locale),
                    'meta' => array_filter([
                        __('client.project_code', [], $locale) => $project->code,
                        __('client.invoice_number', [], $locale) => $term->invoice_number,
                        __('client.term_amount', [], $locale) => $formattedAmount,
                        __('client.due_date', [], $locale) => $dueText,
                    ], fn (mixed $v): bool => filled($v)),
                ],
            );
        }

        if ($actor instanceof User) {
            $this->ccLeadOnCollaboratorAction(
                project: $project,
                actor: $actor,
                eventCode: self::EVENT_PAYMENT_INVOICE_ISSUED,
                tone: 'info',
                tab: 'payments',
                requireFinancialPermission: true,
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_invoice_issued_title', [], $locale),
                    'body' => __('client.notify_invoice_issued_body', [
                        'invoice' => $term->invoice_number,
                        'title' => $term->title,
                        'amount' => $formattedAmount,
                    ], $locale),
                    'cta_label' => __('client.mail_cta_open_payments_admin', [], $locale),
                    'meta' => [
                        __('client.project_code', [], $locale) => $project->code,
                        __('client.invoice_number', [], $locale) => $term->invoice_number,
                        __('client.term_amount', [], $locale) => $formattedAmount,
                    ],
                ],
            );
        }
    }

    /**
     * Event 15: `payment.due_reminder` — 100% idempotent via dedupe_key `payment_due:{stage}:{term_id}:...`.
     * Sends to active buyers for all stages, plus financial team (NEVER Developers) for overdue stages.
     */
    public function notifyPaymentDueReminder(ClientPaymentTerm $term, string $stage, int $diffDays): int
    {
        $term->loadMissing(['project.status', 'project.assignees', 'project.buyerAccesses.user']);
        $project = $term->project;
        if (! $project instanceof ClientProject) {
            return 0;
        }

        $formattedAmount = Money::format((int) $term->amount, $term->currency);
        $dueStr = $term->due_date?->format('Y-m-d') ?? '—';
        $dedupeBase = "payment_due:{$stage}:{$term->id}";
        $isOverdue = $diffDays < 0;
        $tone = $isOverdue ? 'danger' : 'warning';

        $dispatched = 0;

        $buyerPayload = fn (string $locale): array => [
            'title' => __($isOverdue ? 'client.notify_payment_overdue_title' : 'client.notify_payment_due_reminder_title', [], $locale),
            'body' => __($isOverdue
                ? 'client.notify_payment_overdue_body'
                : ($diffDays === 0 ? 'client.notify_payment_due_today_body' : 'client.notify_payment_due_upcoming_body'), [
                    'invoice' => $term->invoice_number,
                    'title' => $term->title,
                    'amount' => $formattedAmount,
                    'due_date' => $dueStr,
                    'days' => (string) abs($diffDays),
                ], $locale),
            'cta_label' => __('client.pay_now_btn', [], $locale),
            'meta' => [
                __('client.project_code', [], $locale) => $project->code,
                __('client.invoice_number', [], $locale) => $term->invoice_number,
                __('client.term_amount', [], $locale) => $formattedAmount,
                __('client.due_date', [], $locale) => $dueStr,
            ],
        ];

        if ((bool) $project->status?->is_visible_to_buyer) {
            $dispatched += $this->dispatchToUsers(
                recipients: $this->activeProjectBuyers($project),
                eventCode: self::EVENT_PAYMENT_DUE_REMINDER,
                surface: 'client',
                actor: null,
                project: $project,
                tone: $tone,
                ctaUrl: $this->clientProjectUrl($project, 'payments'),
                payloadBuilder: $buyerPayload,
                dedupeBase: $dedupeBase,
            );
        }

        if ($isOverdue) {
            $dispatched += $this->dispatchToUsers(
                recipients: $this->financialTeamRecipients($project),
                eventCode: self::EVENT_PAYMENT_DUE_REMINDER,
                surface: 'admin',
                actor: null,
                project: $project,
                tone: 'danger',
                ctaUrl: $this->adminProjectUrl($project, 'payments'),
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_payment_overdue_title', [], $locale),
                    'body' => __('client.notify_payment_overdue_body', [
                        'invoice' => $term->invoice_number,
                        'title' => $term->title,
                        'amount' => $formattedAmount,
                        'due_date' => $dueStr,
                        'days' => (string) abs($diffDays),
                    ], $locale),
                    'cta_label' => __('client.mail_cta_open_payments_admin', [], $locale),
                    'meta' => [
                        __('client.project_code', [], $locale) => $project->code,
                        __('client.invoice_number', [], $locale) => $term->invoice_number,
                        __('client.term_amount', [], $locale) => $formattedAmount,
                        __('client.due_date', [], $locale) => $dueStr,
                    ],
                ],
                dedupeBase: $dedupeBase,
            );
        }

        return $dispatched;
    }

    /**
     * Event 16: `payment.proof_submitted` — Financial team ONLY (strictly excludes Developers).
     */
    public function notifyPaymentProofSubmitted(
        ClientPaymentTerm $term,
        ClientPaymentSubmission $submission,
        User $buyer,
    ): void {
        $term->loadMissing(['project.assignees']);
        $project = $term->project;
        if (! $project instanceof ClientProject) {
            return;
        }

        $formattedAmount = Money::format((int) $submission->transfer_amount, $term->currency);

        $this->dispatchToUsers(
            recipients: $this->financialTeamRecipients($project),
            eventCode: self::EVENT_PAYMENT_PROOF_SUBMITTED,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: 'warning',
            ctaUrl: $this->adminProjectUrl($project, 'payments'),
            payloadBuilder: fn (string $locale): array => [
                'title' => __('client.notify_proof_submitted_title', [], $locale),
                'body' => __('client.notify_proof_submitted_body', [
                    'buyer' => $buyer->name,
                    'invoice' => $term->invoice_number,
                    'amount' => $formattedAmount,
                ], $locale),
                'cta_label' => __('client.review_manual_proof', [], $locale),
                'meta' => [
                    __('client.project_code', [], $locale) => $project->code,
                    __('client.invoice_number', [], $locale) => $term->invoice_number,
                    __('client.transfer_amount', [], $locale) => $formattedAmount,
                    __('client.sender_bank_name', [], $locale) => $submission->sender_bank_name,
                ],
            ],
        );
    }

    /**
     * Event 17: `payment.verified_or_rejected` — covers gateway webhook auto-settlement,
     * manual proof verification, manual proof rejection, and refunds. Strictly excludes Developers!
     */
    public function notifyPaymentOutcome(
        ClientPaymentTerm $term,
        string $outcome,
        ?User $actor = null,
        ?string $reason = null,
    ): void {
        $term->loadMissing(['project.status', 'project.assignees', 'project.buyerAccesses.user']);
        $project = $term->project;
        if (! $project instanceof ClientProject) {
            return;
        }

        $formattedAmount = Money::format((int) $term->amount, $term->currency);
        $modeLabel = $term->isSandboxPaid() ? ' [SANDBOX]' : '';

        $tone = match ($outcome) {
            'settled', 'verified' => 'success',
            'rejected' => 'danger',
            default => 'warning',
        };

        $buildPayload = fn (string $locale, bool $forBuyer): array => [
            'title' => match ($outcome) {
                'settled' => __('client.notify_payment_settled_title', [], $locale),
                'verified' => __('client.notify_payment_verified_title', [], $locale),
                'rejected' => __('client.notify_payment_rejected_title', [], $locale),
                default => __('client.notify_payment_refunded_title', [], $locale),
            },
            'body' => match ($outcome) {
                'settled' => __('client.notify_payment_settled_body', [
                    'invoice' => $term->invoice_number,
                    'receipt' => (string) $term->receipt_number,
                    'amount' => $formattedAmount,
                    'mode' => $modeLabel,
                ], $locale),
                'verified' => __('client.notify_payment_verified_body', [
                    'invoice' => $term->invoice_number,
                    'receipt' => (string) $term->receipt_number,
                    'amount' => $formattedAmount,
                ], $locale),
                'rejected' => __('client.notify_payment_rejected_body', [
                    'invoice' => $term->invoice_number,
                    'reason' => (string) $reason,
                ], $locale),
                default => __('client.notify_payment_refunded_body', [
                    'invoice' => $term->invoice_number,
                    'amount' => $formattedAmount,
                ], $locale),
            },
            'cta_label' => $forBuyer
                ? __('client.mail_cta_open_payments_client', [], $locale)
                : __('client.mail_cta_open_payments_admin', [], $locale),
            'meta' => array_filter([
                __('client.project_code', [], $locale) => $project->code,
                __('client.invoice_number', [], $locale) => $term->invoice_number,
                __('client.receipt_number', [], $locale) => filled($term->receipt_number) ? (string) $term->receipt_number : null,
                __('client.term_amount', [], $locale) => $formattedAmount,
            ], fn (mixed $v): bool => filled($v)),
        ];

        if ((bool) $project->status?->is_visible_to_buyer) {
            $this->dispatchToUsers(
                recipients: $this->activeProjectBuyers($project),
                eventCode: self::EVENT_PAYMENT_VERIFIED_OR_REJECTED,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: $tone,
                ctaUrl: $this->clientProjectUrl($project, 'payments'),
                payloadBuilder: fn (string $locale): array => $buildPayload($locale, true),
            );
        }

        if ($outcome === 'settled') {
            // Automatic webhook settlement notifies the financial team (excluding Developers).
            $this->dispatchToUsers(
                recipients: $this->financialTeamRecipients($project),
                eventCode: self::EVENT_PAYMENT_VERIFIED_OR_REJECTED,
                surface: 'admin',
                actor: $actor,
                project: $project,
                tone: 'success',
                ctaUrl: $this->adminProjectUrl($project, 'payments'),
                payloadBuilder: fn (string $locale): array => $buildPayload($locale, false),
            );
        } elseif ($actor instanceof User) {
            // Collaborator Admin manual verify/reject/refund sends CC to Lead PIC (only if Lead PIC has financial access).
            $this->ccLeadOnCollaboratorAction(
                project: $project,
                actor: $actor,
                eventCode: self::EVENT_PAYMENT_VERIFIED_OR_REJECTED,
                tone: $tone,
                tab: 'payments',
                requireFinancialPermission: true,
                payloadBuilder: fn (string $locale): array => $buildPayload($locale, false),
            );
        }
    }

    /**
     * Event 18a: `review.requested` (triggered automatically when project transitions to `completed`).
     */
    public function notifyReviewRequested(ClientProject $project, User $actor): void
    {
        $project->loadMissing(['buyerAccesses.user']);

        $this->dispatchToUsers(
            recipients: $this->activeProjectBuyers($project),
            eventCode: self::EVENT_REVIEW_REQUESTED,
            surface: 'client',
            actor: $actor,
            project: $project,
            tone: 'success',
            ctaUrl: $this->clientProjectUrl($project, 'reviews'),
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
            ->get()
            ->filter(fn (User $u): bool => $u->can('dashboard.access') && $u->can('client_reviews.moderate') && $u->can('client_reviews.view_all'));

        $recipients = $recipients->merge($moderators);
        if ($recipients->isEmpty() && $project->creator instanceof User && $project->creator->can('client_reviews.view')) {
            $recipients->push($project->creator);
        }

        $this->dispatchToUsers(
            recipients: $recipients,
            eventCode: self::EVENT_REVIEW_SUBMITTED,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: 'success',
            ctaUrl: $this->adminProjectUrl($project, 'reviews'),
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
            $this->dispatchToUsers(
                recipients: collect([$review->buyer]),
                eventCode: self::EVENT_REVIEW_SUBMITTED,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: 'info',
                ctaUrl: $this->clientProjectUrl($project, 'reviews'),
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

        $this->ccLeadOnCollaboratorAction(
            project: $project,
            actor: $actor,
            eventCode: self::EVENT_REVIEW_SUBMITTED,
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

    public function adminProjectUrl(ClientProject $project, ?string $tab = null): string
    {
        $url = AdminClientProjectResource::getUrl('view', ['record' => $project], panel: 'admin');
        if ($tab !== null) {
            $url .= (str_contains($url, '?') ? '&' : '?').'tab='.$tab;
        }

        return $this->normalizeSurfaceUrl($url, 'admin');
    }

    public function clientProjectUrl(ClientProject $project, ?string $tab = null): string
    {
        $url = BuyerClientProjectResource::getUrl('view', ['record' => $project], panel: 'client');
        if ($tab !== null) {
            $url .= (str_contains($url, '?') ? '&' : '?').'tab='.$tab;
        }

        return $this->normalizeSurfaceUrl($url, 'client');
    }

    public function adminBuyerUrl(BuyerProfile $profile): string
    {
        return $this->normalizeSurfaceUrl(
            BuyerProfileResource::getUrl('edit', ['record' => $profile], panel: 'admin'),
            'admin',
        );
    }

    public function adminHomeUrl(): string
    {
        return $this->normalizeSurfaceUrl(url('/admin'), 'admin');
    }

    /**
     * K14: Ensures generated CTA links always target the configured subdomain when domain mode is active
     * (even when config is changed dynamically) and fall back cleanly to /admin or /client in path mode.
     */
    public function normalizeSurfaceUrl(string $url, string $surface): string
    {
        $targetDomain = $surface === 'client' ? SurfaceDomains::clientDomain() : SurfaceDomains::adminDomain();
        if ($targetDomain === null) {
            return $url;
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            return $url;
        }

        $scheme = $parts['scheme'] ?? 'https';
        $path = $parts['path'] ?? '/';
        $prefix = $surface === 'client' ? '/client' : '/admin';
        if ($path === $prefix) {
            $path = '/';
        } elseif (str_starts_with($path, $prefix.'/')) {
            $path = substr($path, strlen($prefix));
        }

        $rebuilt = $scheme.'://'.$targetDomain.$path;
        if (isset($parts['query']) && $parts['query'] !== '') {
            $rebuilt .= '?'.$parts['query'];
        }

        return $rebuilt;
    }

    /**
     * @param  Collection<int, mixed>  $recipients
     * @param  \Closure(string): array{title: string, body: string, cta_label: string, meta?: array<string, string>}  $payloadBuilder
     */
    private function dispatchToUsers(
        Collection $recipients,
        string $eventCode,
        string $surface,
        ?User $actor,
        ?ClientProject $project,
        string $tone,
        string $ctaUrl,
        \Closure $payloadBuilder,
        ?string $dedupeBase = null,
    ): int {
        $isFinancialEvent = str_starts_with($eventCode, 'payment.');
        $sentCount = 0;

        $eligible = $recipients
            ->filter(function (mixed $u) use ($actor, $surface, $isFinancialEvent): bool {
                if (! $u instanceof User || ! $u->is_active || $u->trashed()) {
                    return false;
                }
                // Anti-self-notify rule.
                if ($actor instanceof User && $u->id === $actor->id) {
                    return false;
                }
                if ($surface === 'client') {
                    return $u->can('client_portal.access') && ! $u->can('dashboard.access');
                }
                if (! $u->can('dashboard.access') || $u->can('client_portal.access')) {
                    return false;
                }
                // Hard financial isolation defense-in-depth (K4): never send payment.* to technical Developers.
                if ($isFinancialEvent && ! $u->can('client_payments.view') && ! $u->can('client_payments.verify')) {
                    return false;
                }

                return true;
            })
            ->unique('id')
            ->values();

        foreach ($eligible as $recipient) {
            if ($this->sendSingleRecipient($recipient, $eventCode, $surface, $project, $tone, $ctaUrl, $payloadBuilder, $dedupeBase)) {
                $sentCount++;
            }
        }

        return $sentCount;
    }

    /**
     * @param  \Closure(string): array{title: string, body: string, cta_label: string, meta?: array<string, string>}  $payloadBuilder
     */
    private function sendSingleRecipient(
        User $recipient,
        string $eventCode,
        string $surface,
        ?ClientProject $project,
        string $tone,
        string $ctaUrl,
        \Closure $payloadBuilder,
        ?string $dedupeBase = null,
    ): bool {
        $locale = Locales::supports($recipient->locale) ? $recipient->locale : Locales::default();
        $payload = $payloadBuilder($locale);
        $title = (string) $payload['title'];
        $body = (string) $payload['body'];
        $ctaLabel = (string) ($payload['cta_label'] ?? __('client.open_project_workspace', [], $locale));
        $meta = (array) ($payload['meta'] ?? []);
        $anyDispatched = false;

        $hasLogTable = Schema::hasTable('client_notification_logs');

        // 1. In-App Database Notification (Filament bell in /admin or /client).
        if (Schema::hasTable('notifications')) {
            $dbDedupe = $dedupeBase !== null
                ? $this->formatDedupeKey($dedupeBase, ClientNotificationLog::CHANNEL_DATABASE, $recipient->id)
                : null;

            $alreadySentDb = $hasLogTable && $dbDedupe !== null
                && ClientNotificationLog::query()->where('dedupe_key', $dbDedupe)->exists();

            if (! $alreadySentDb) {
                try {
                    $notification = Notification::make()
                        ->title($title)
                        ->body($body)
                        ->actions([
                            Action::make('open')
                                ->label($ctaLabel)
                                ->url($ctaUrl)
                                ->markAsRead(),
                        ]);

                    match ($tone) {
                        'success' => $notification->success(),
                        'warning' => $notification->warning(),
                        'danger' => $notification->danger(),
                        default => $notification->info(),
                    };

                    // Deliver synchronously so bell notifications appear immediately without a queue daemon.
                    $recipient->notifyNow($notification->toDatabase());
                    $anyDispatched = true;

                    if ($hasLogTable) {
                        ClientNotificationLog::create([
                            'event' => $eventCode,
                            'channel' => ClientNotificationLog::CHANNEL_DATABASE,
                            'notifiable_id' => $recipient->id,
                            'client_project_id' => $project?->id,
                            'dedupe_key' => $dbDedupe,
                            'status' => ClientNotificationLog::STATUS_SENT,
                            'sent_at' => now('UTC'),
                            'created_at' => now('UTC'),
                        ]);
                    }
                } catch (\Throwable $e) {
                    if ($hasLogTable) {
                        ClientNotificationLog::create([
                            'event' => $eventCode,
                            'channel' => ClientNotificationLog::CHANNEL_DATABASE,
                            'notifiable_id' => $recipient->id,
                            'client_project_id' => $project?->id,
                            'dedupe_key' => $dbDedupe,
                            'status' => ClientNotificationLog::STATUS_FAILED,
                            'error_class' => mb_substr(class_basename($e), 0, 120),
                            'sent_at' => null,
                            'created_at' => now('UTC'),
                        ]);
                    }
                }
            }
        }

        // 2. Bilingual Email Notification (respects SiteSettings toggle & honest SMTP availability).
        if ($this->isEmailCategoryEnabled($eventCode) && filled($recipient->email)) {
            $emailDedupe = $dedupeBase !== null
                ? $this->formatDedupeKey($dedupeBase, ClientNotificationLog::CHANNEL_EMAIL, $recipient->id)
                : null;

            $alreadyLoggedEmail = $hasLogTable && $emailDedupe !== null
                && ClientNotificationLog::query()->where('dedupe_key', $emailDedupe)->exists();

            if (! $alreadyLoggedEmail) {
                $purpose = match (true) {
                    str_starts_with($eventCode, 'payment.') => 'billing',
                    str_starts_with($eventCode, 'buyer.'), str_starts_with($eventCode, 'team.') => 'invitation',
                    default => 'client_project',
                };

                if (! app(MailSenderResolver::class)->isAvailable(null, $purpose)) {
                    if ($hasLogTable) {
                        ClientNotificationLog::create([
                            'event' => $eventCode,
                            'channel' => ClientNotificationLog::CHANNEL_EMAIL,
                            'notifiable_id' => $recipient->id,
                            'client_project_id' => $project?->id,
                            'dedupe_key' => $emailDedupe,
                            'status' => ClientNotificationLog::STATUS_UNAVAILABLE,
                            'error_class' => null,
                            'sent_at' => null,
                            'created_at' => now('UTC'),
                        ]);
                    }
                } else {
                    $brand = Seo::siteName();
                    $categoryLabel = $surface === 'client'
                        ? __('client.mail_category_portal', [], $locale)
                        : __('client.mail_category_workspace', [], $locale);
                    $subjectLine = $project instanceof ClientProject
                        ? '['.$project->code.'] '.$title.' — '.$brand
                        : $title.' — '.$brand;

                    if ((bool) $this->settings->get('queue_async_mail', true)) {
                        $notifLog = null;
                        if ($hasLogTable) {
                            $notifLog = ClientNotificationLog::create([
                                'event' => $eventCode,
                                'channel' => ClientNotificationLog::CHANNEL_EMAIL,
                                'notifiable_id' => $recipient->id,
                                'client_project_id' => $project?->id,
                                'dedupe_key' => $emailDedupe,
                                'status' => ClientNotificationLog::STATUS_QUEUED,
                                'error_class' => null,
                                'sent_at' => null,
                                'created_at' => now('UTC'),
                            ]);
                        }

                        try {
                            SendQueuedMailJob::dispatch(
                                kind: SendQueuedMailJob::KIND_CLIENT_EVENT,
                                recipientEmail: (string) $recipient->email,
                                subjectLabel: $subjectLine,
                                mailData: [
                                    'event_code' => $eventCode,
                                    'locale' => $locale,
                                    'recipient_name' => $recipient->name,
                                    'category_label' => $categoryLabel,
                                    'subject_line' => $subjectLine,
                                    'heading_line' => $title,
                                    'body_text' => $body,
                                    'cta_label' => $ctaLabel,
                                    'cta_url' => $ctaUrl,
                                    'meta' => $meta,
                                    'tone' => $tone,
                                    'client_project_id' => $project?->id,
                                ],
                                notificationLogId: $notifLog?->id,
                                purpose: $purpose,
                            );
                            $anyDispatched = true;
                        } catch (\Throwable $e) {
                            // On sync queue, SendQueuedMailJob already updated notification log to failed.
                            Log::channel('operations')->warning('Client notification email failed', [
                                'event' => $eventCode,
                                'notifiable_id' => $recipient->id,
                                'client_project_id' => $project?->id,
                                'error' => class_basename($e),
                            ]);
                        }
                    } else {
                        try {
                            $resolved = app(MailSenderResolver::class)->apply(null, $purpose);
                            if ($resolved === null) {
                                throw new \RuntimeException('SMTP host is not configured for the selected email sender.');
                            }
                            try {
                                $mail = new ClientEventMail(
                                    eventCode: $eventCode,
                                    locale: $locale,
                                    recipientName: $recipient->name,
                                    categoryLabel: $categoryLabel,
                                    subjectLine: $subjectLine,
                                    headingLine: $title,
                                    bodyText: $body,
                                    ctaLabel: $ctaLabel,
                                    ctaUrl: $ctaUrl,
                                    meta: $meta,
                                    tone: $tone,
                                );
                                if (filled($resolved['from_address'] ?? null)) {
                                    $mail->from((string) $resolved['from_address'], filled($resolved['from_name'] ?? null) ? (string) $resolved['from_name'] : null);
                                }
                                if (($resolved['mode'] ?? 'global') !== 'global' && filled($resolved['reply_to'] ?? null)) {
                                    $mail->replyTo((string) $resolved['reply_to'], filled($resolved['user_name'] ?? null) ? (string) $resolved['user_name'] : null);
                                }
                                Mail::to($recipient->email)->send($mail);
                            } finally {
                                MailSenderResolver::restoreGlobal();
                            }
                            $anyDispatched = true;

                            if ($hasLogTable) {
                                ClientNotificationLog::create([
                                    'event' => $eventCode,
                                    'channel' => ClientNotificationLog::CHANNEL_EMAIL,
                                    'notifiable_id' => $recipient->id,
                                    'client_project_id' => $project?->id,
                                    'dedupe_key' => $emailDedupe,
                                    'status' => ClientNotificationLog::STATUS_SENT,
                                    'error_class' => null,
                                    'sent_at' => now('UTC'),
                                    'created_at' => now('UTC'),
                                ]);
                            }
                        } catch (\Throwable $e) {
                            if ($hasLogTable) {
                                ClientNotificationLog::create([
                                    'event' => $eventCode,
                                    'channel' => ClientNotificationLog::CHANNEL_EMAIL,
                                    'notifiable_id' => $recipient->id,
                                    'client_project_id' => $project?->id,
                                    'dedupe_key' => $emailDedupe,
                                    'status' => ClientNotificationLog::STATUS_FAILED,
                                    'error_class' => mb_substr(class_basename($e), 0, 120),
                                    'sent_at' => null,
                                    'created_at' => now('UTC'),
                                ]);
                            }
                            // Never log email addresses, tokens, or SMTP secrets.
                            Log::channel('operations')->warning('Client notification email failed', [
                                'event' => $eventCode,
                                'notifiable_id' => $recipient->id,
                                'client_project_id' => $project?->id,
                                'error' => class_basename($e),
                            ]);
                        }
                    }
                }
            }
        }

        return $anyDispatched;
    }

    /**
     * CC synchronous notification to the project's Lead PIC whenever an Admin/Collaborator
     * (who is not the Lead PIC) acts on a PIC-owned project.
     *
     * @param  \Closure(string): array{title: string, body: string, cta_label: string, meta?: array<string, string>}  $payloadBuilder
     */
    private function ccLeadOnCollaboratorAction(
        ClientProject $project,
        User $actor,
        string $eventCode,
        string $tone,
        string $tab,
        \Closure $payloadBuilder,
        bool $requireFinancialPermission = false,
    ): void {
        if (! $actor->can('client_projects.collaborate_all')) {
            return;
        }

        $project->loadMissing('assignees');
        $lead = $project->primaryAssignee();
        if (! $lead instanceof User || $lead->id === $actor->id) {
            return;
        }

        if ($requireFinancialPermission && ! $lead->can('client_payments.view') && ! $lead->can('client_payments.verify')) {
            return;
        }

        $this->dispatchToUsers(
            recipients: collect([$lead]),
            eventCode: $eventCode,
            surface: 'admin',
            actor: $actor,
            project: $project,
            tone: $tone,
            ctaUrl: $this->adminProjectUrl($project, $tab),
            payloadBuilder: $payloadBuilder,
        );
    }

    /** @return Collection<int, User> */
    private function activeProjectBuyers(ClientProject $project): Collection
    {
        $project->loadMissing('buyerAccesses.user');

        return $project->buyerAccesses
            ->filter(fn ($access): bool => $access->isActiveAccess() && $access->user instanceof User)
            ->map(fn ($access): User => $access->user)
            ->filter(fn (User $u): bool => $u->is_active && ! $u->trashed() && $u->can('client_portal.access') && ! $u->can('dashboard.access'))
            ->unique('id')
            ->values();
    }

    /** @return Collection<int, User> */
    private function projectLeadAndCreatorRecipients(ClientProject $project): Collection
    {
        $project->loadMissing(['assignees', 'creator']);
        $recipients = collect();

        if ($lead = $project->primaryAssignee()) {
            $recipients->push($lead);
        } elseif ($project->assignees->isNotEmpty()) {
            $recipients = $recipients->merge($project->assignees);
        }

        if ($project->creator instanceof User) {
            $recipients->push($project->creator);
        }

        return $recipients;
    }

    /**
     * Financial team for a project: project assignees with client_payments.view/verify
     * plus active internal verifiers with view_all. Strictly excludes Developers (K4).
     *
     * @return Collection<int, User>
     */
    private function financialTeamRecipients(ClientProject $project): Collection
    {
        $project->loadMissing('assignees');
        $recipients = collect();

        foreach ($project->assignees as $member) {
            if ($member->can('client_payments.view') || $member->can('client_payments.verify')) {
                $recipients->push($member);
            }
        }

        $verifiers = User::query()
            ->where('is_active', true)
            ->get()
            ->filter(fn (User $u): bool => $u->can('dashboard.access')
                && ! $u->can('client_portal.access')
                && $u->can('client_payments.verify')
                && $u->can('client_payments.view_all'));

        return $recipients->merge($verifiers)->unique('id')->values();
    }

    private function formatDedupeKey(string $base, string $channel, string $recipientId): string
    {
        $key = $base.':'.$channel.':'.$recipientId;

        return strlen($key) <= 120
            ? $key
            : substr($base, 0, 50).':'.$channel.':'.substr(hash('sha256', $key), 0, 32);
    }
}
