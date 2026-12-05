<?php

namespace App\Services\ClientNotifications;

use App\Models\BuyerProfile;
use App\Models\ClientInvitation;
use App\Models\ClientProject;
use App\Models\ClientProjectAddendum;
use App\Models\ClientProjectEstimationNote;
use App\Models\User;
use App\Services\ClientNotifier;
use App\Support\Money;
use Illuminate\Support\Str;

/**
 * Handles notifications for buyer onboarding, team assignments, estimations, addendums, and project status transitions.
 */
class ProjectLifecycleNotifications
{
    public function __construct(private ClientNotificationDispatcher $dispatcher) {}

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
            ? $this->dispatcher->adminProjectUrl($project, 'team')
            : ($invitation->buyerProfile instanceof BuyerProfile
                ? $this->dispatcher->adminBuyerUrl($invitation->buyerProfile)
                : $this->dispatcher->adminHomeUrl());

        $this->dispatcher->dispatchToUsers(
            recipients: $recipients,
            eventCode: ClientNotifier::EVENT_BUYER_INVITATION_ACCEPTED,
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
        $ctaUrl = $this->dispatcher->adminProjectUrl($project, 'team');

        if ($addedUserIds !== []) {
            $addedUsers = User::query()->whereIn('id', $addedUserIds)->get();
            $this->dispatcher->dispatchToUsers(
                recipients: $addedUsers,
                eventCode: ClientNotifier::EVENT_TEAM_ASSIGNED,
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

            $this->dispatcher->dispatchToUsers(
                recipients: $reassignedUsers,
                eventCode: ClientNotifier::EVENT_TEAM_REASSIGNED,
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
        $ctaUrl = $this->dispatcher->adminBuyerUrl($profile);

        if ($addedUserIds !== []) {
            $addedUsers = User::query()->whereIn('id', $addedUserIds)->get();
            $this->dispatcher->dispatchToUsers(
                recipients: $addedUsers,
                eventCode: ClientNotifier::EVENT_TEAM_ASSIGNED,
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

            $this->dispatcher->dispatchToUsers(
                recipients: $reassignedUsers,
                eventCode: ClientNotifier::EVENT_TEAM_REASSIGNED,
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

        $this->dispatcher->dispatchToUsers(
            recipients: $this->dispatcher->activeProjectBuyers($project),
            eventCode: ClientNotifier::EVENT_ESTIMATION_SENT,
            surface: 'client',
            actor: $actor,
            project: $project,
            tone: 'info',
            ctaUrl: $this->dispatcher->clientProjectUrl($project, 'overview'),
            payloadBuilder: $buyerPayload,
        );

        $this->dispatcher->ccLeadOnCollaboratorAction(
            project: $project,
            actor: $actor,
            eventCode: ClientNotifier::EVENT_ESTIMATION_SENT,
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

        $this->dispatcher->dispatchToUsers(
            recipients: $this->dispatcher->projectLeadAndCreatorRecipients($project),
            eventCode: ClientNotifier::EVENT_ESTIMATION_APPROVED,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: 'success',
            ctaUrl: $this->dispatcher->adminProjectUrl($project, 'overview'),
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

        $this->dispatcher->dispatchToUsers(
            recipients: $this->dispatcher->projectLeadAndCreatorRecipients($project),
            eventCode: ClientNotifier::EVENT_ESTIMATION_ADJUSTMENT_REQUESTED,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: 'warning',
            ctaUrl: $this->dispatcher->adminProjectUrl($project, 'overview'),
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
            $this->dispatcher->dispatchToUsers(
                recipients: $this->dispatcher->activeProjectBuyers($project),
                eventCode: ClientNotifier::EVENT_ESTIMATION_ADJUSTMENT_REPLIED,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: 'info',
                ctaUrl: $this->dispatcher->clientProjectUrl($project, 'overview'),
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

        $this->dispatcher->ccLeadOnCollaboratorAction(
            project: $project,
            actor: $actor,
            eventCode: ClientNotifier::EVENT_ESTIMATION_ADJUSTMENT_REPLIED,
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
            $this->dispatcher->dispatchToUsers(
                recipients: $this->dispatcher->activeProjectBuyers($project),
                eventCode: ClientNotifier::EVENT_ADDENDUM_PROPOSED,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: 'info',
                ctaUrl: $this->dispatcher->clientProjectUrl($project, 'overview'),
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

        $this->dispatcher->ccLeadOnCollaboratorAction(
            project: $project,
            actor: $actor,
            eventCode: ClientNotifier::EVENT_ADDENDUM_PROPOSED,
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

        $this->dispatcher->dispatchToUsers(
            recipients: $this->dispatcher->projectLeadAndCreatorRecipients($project),
            eventCode: ClientNotifier::EVENT_ADDENDUM_DECIDED,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: $approved ? 'success' : 'warning',
            ctaUrl: $this->dispatcher->adminProjectUrl($project, 'overview'),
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
            $this->dispatcher->dispatchToUsers(
                recipients: $this->dispatcher->activeProjectBuyers($project),
                eventCode: ClientNotifier::EVENT_PROJECT_STATUS_CHANGED,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: $tone,
                ctaUrl: $this->dispatcher->clientProjectUrl($project, 'overview'),
                payloadBuilder: fn (string $locale): array => $buildPayload($locale, true),
            );
        }

        // Notify assigned internal team (including Lead PIC CC when Admin collaborator changes status).
        $internalRecipients = $project->assignees->filter(fn (User $u): bool => $u->id !== $actor->id);
        $this->dispatcher->dispatchToUsers(
            recipients: $internalRecipients,
            eventCode: ClientNotifier::EVENT_PROJECT_STATUS_CHANGED,
            surface: 'admin',
            actor: $actor,
            project: $project,
            tone: $tone,
            ctaUrl: $this->dispatcher->adminProjectUrl($project, 'overview'),
            payloadBuilder: fn (string $locale): array => $buildPayload($locale, false),
        );
    }
}
