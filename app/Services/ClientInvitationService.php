<?php

namespace App\Services;

use App\Jobs\Email\SendQueuedMailJob;
use App\Mail\ClientInvitationMail;
use App\Models\BuyerProfile;
use App\Models\ClientInvitation;
use App\Models\ClientInvitationStatus;
use App\Models\ClientNotificationLog;
use App\Models\ClientProject;
use App\Models\ClientProjectBuyer;
use App\Models\User;
use App\Support\Locales;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Manages invite-only buyer onboarding: SHA-256 single-use tokens, honest SMTP delivery status,
 * internal-staff hijacking protection, multi-PIC handler inheritance, and transactional activation.
 */
class ClientInvitationService
{
    public function __construct(private SiteSettings $settings) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{invitation: ClientInvitation, plain_url: string}
     */
    public function createInvitation(User $actor, array $data): array
    {
        abort_unless($actor->is_active && ! $actor->trashed() && $actor->can('client_invitations.create'), 403);

        $normalized = array_merge($data, [
            'email' => mb_strtolower(trim((string) ($data['email'] ?? ''))),
            'buyer_name' => trim((string) ($data['buyer_name'] ?? '')),
            'company_name' => $this->nullableTrim($data['company_name'] ?? null),
            'job_title' => $this->nullableTrim($data['job_title'] ?? null),
            'locale' => filled($data['locale'] ?? null) ? (string) $data['locale'] : Locales::default(),
        ]);

        Validator::make($normalized, [
            'email' => ['required', 'email', 'max:254'],
            'buyer_name' => ['required', 'string', 'max:150'],
            'company_name' => ['nullable', 'string', 'max:180'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'locale' => ['required', 'string', 'in:'.implode(',', Locales::codes())],
            'client_project_id' => ['nullable', 'uuid'],
            'assigned_handler_ids' => ['nullable', 'array'],
            'assigned_handler_ids.*' => ['uuid'],
        ])->validate();

        $targetProject = null;
        if (filled($normalized['client_project_id'] ?? null)) {
            $targetProject = ClientProject::query()
                ->with('status')
                ->whereKey($normalized['client_project_id'])
                ->first();

            if (! $targetProject) {
                throw ValidationException::withMessages(['client_project_id' => __('client.project_not_found')]);
            }

            abort_unless(Gate::forUser($actor)->allows('inviteBuyer', $targetProject), 403);

            if ($targetProject->status?->code === 'cancelled') {
                throw ValidationException::withMessages(['client_project_id' => __('client.cannot_invite_cancelled_project')]);
            }
        }

        $existingUser = User::withTrashed()->whereRaw('LOWER(email) = ?', [$normalized['email']])->first();
        $isExistingBuyer = false;
        $buyerProfileId = null;

        if ($existingUser !== null) {
            if ($existingUser->can('dashboard.access')) {
                throw ValidationException::withMessages(['email' => __('client.invite_internal_user_forbidden')]);
            }
            if ($existingUser->trashed() || ! $existingUser->is_active) {
                throw ValidationException::withMessages(['email' => __('client.invite_inactive_user_forbidden')]);
            }
            if (! ($existingUser->hasRole('Buyer') && $existingUser->can('client_portal.access'))) {
                throw ValidationException::withMessages(['email' => __('client.invite_internal_user_forbidden')]);
            }
            $isExistingBuyer = true;
            $buyerProfileId = $existingUser->buyerProfile()->value('id');

            if ($targetProject !== null && $this->hasActiveProjectBuyerAccess($targetProject->id, $existingUser->id)) {
                throw ValidationException::withMessages(['email' => __('client.invite_buyer_already_in_project')]);
            }
        }

        $handlerIds = $this->resolveHandlerIds($actor, $normalized['assigned_handler_ids'] ?? []);
        $plainToken = Str::random(64);
        $tokenHash = hash('sha256', $plainToken);
        $pendingStatusId = $this->statusId('pending');
        $expiresAt = now('UTC')->addDays($this->ttlDays());

        $invitation = DB::transaction(function () use (
            $normalized,
            $targetProject,
            $existingUser,
            $tokenHash,
            $buyerProfileId,
            $actor,
            $pendingStatusId,
            $isExistingBuyer,
            $expiresAt,
            $handlerIds,
        ): ClientInvitation {
            if ($targetProject !== null) {
                // Re-check inside transaction with row lock to prevent concurrent duplicate invites for the same buyer + project.
                ClientProject::query()->whereKey($targetProject->id)->lockForUpdate()->first();

                if ($existingUser !== null && $this->hasActiveProjectBuyerAccess($targetProject->id, $existingUser->id)) {
                    throw ValidationException::withMessages(['email' => __('client.invite_buyer_already_in_project')]);
                }

                if ($this->hasActivePendingProjectInvitation($targetProject->id, $normalized['email'], $pendingStatusId)) {
                    throw ValidationException::withMessages(['email' => __('client.invite_pending_already_exists_for_project')]);
                }
            }

            return ClientInvitation::create([
                'email' => $normalized['email'],
                'buyer_name' => $normalized['buyer_name'],
                'company_name' => $normalized['company_name'],
                'job_title' => $normalized['job_title'],
                'token_hash' => $tokenHash,
                'client_project_id' => $normalized['client_project_id'] ?? null,
                'buyer_profile_id' => $buyerProfileId,
                'invited_by' => $actor->id,
                'invitation_status_id' => $pendingStatusId,
                'locale' => $normalized['locale'],
                'is_existing_buyer' => $isExistingBuyer,
                'delivery_status' => ClientInvitation::DELIVERY_PENDING,
                'expires_at' => $expiresAt,
                'assigned_handler_ids' => $handlerIds,
            ]);
        });

        $plainUrl = $this->invitationUrl($plainToken);
        $senderKey = is_string($data['mail_sender'] ?? null) && trim($data['mail_sender']) !== '' ? trim($data['mail_sender']) : null;
        $this->deliverEmail($invitation, $plainUrl, $senderKey);

        return [
            'invitation' => $invitation->fresh(['status', 'inviter', 'buyerProfile']),
            'plain_url' => $plainUrl,
        ];
    }

    /**
     * @return array{invitation: ClientInvitation, plain_url: string}
     */
    public function resend(User $actor, ClientInvitation $invitation, ?string $senderKey = null): array
    {
        Gate::forUser($actor)->authorize('resend', $invitation);

        $plainToken = Str::random(64);
        $tokenHash = hash('sha256', $plainToken);
        $pendingStatusId = $this->statusId('pending');
        $expiresAt = now('UTC')->addDays($this->ttlDays());

        $updated = DB::transaction(function () use ($invitation, $tokenHash, $pendingStatusId, $expiresAt): ClientInvitation {
            $locked = ClientInvitation::query()
                ->whereKey($invitation->getKey())
                ->lockForUpdate()
                ->with('status')
                ->firstOrFail();

            if (! $locked->canResend()) {
                throw ValidationException::withMessages(['invitation' => __('client.invite_cannot_resend')]);
            }

            $existingUser = User::withTrashed()->whereRaw('LOWER(email) = ?', [$locked->email])->first();
            if ($existingUser !== null && $existingUser->can('dashboard.access')) {
                throw ValidationException::withMessages(['email' => __('client.invite_internal_user_forbidden')]);
            }
            if ($locked->client_project_id !== null && $existingUser !== null && $this->hasActiveProjectBuyerAccess($locked->client_project_id, $existingUser->id)) {
                throw ValidationException::withMessages(['invitation' => __('client.invite_buyer_already_in_project')]);
            }

            $locked->forceFill([
                'token_hash' => $tokenHash,
                'invitation_status_id' => $pendingStatusId,
                'delivery_status' => ClientInvitation::DELIVERY_PENDING,
                'expires_at' => $expiresAt,
                'is_existing_buyer' => $existingUser !== null && $existingUser->is_active && ! $existingUser->trashed() && $existingUser->hasRole('Buyer'),
                'buyer_profile_id' => $existingUser?->buyerProfile()->value('id') ?? $locked->buyer_profile_id,
            ])->save();

            return $locked;
        });

        $plainUrl = $this->invitationUrl($plainToken);
        $cleanSender = is_string($senderKey) && trim($senderKey) !== '' ? trim($senderKey) : null;
        $this->deliverEmail($updated, $plainUrl, $cleanSender);

        return [
            'invitation' => $updated->fresh(['status', 'inviter', 'buyerProfile']),
            'plain_url' => $plainUrl,
        ];
    }

    public function revoke(User $actor, ClientInvitation $invitation): void
    {
        Gate::forUser($actor)->authorize('revoke', $invitation);

        $revokedStatusId = $this->statusId('revoked');

        DB::transaction(function () use ($actor, $invitation, $revokedStatusId): void {
            $locked = ClientInvitation::query()
                ->whereKey($invitation->getKey())
                ->lockForUpdate()
                ->with('status')
                ->firstOrFail();

            if (! $locked->canRevoke()) {
                throw ValidationException::withMessages(['invitation' => __('client.invite_cannot_revoke')]);
            }

            $locked->forceFill([
                'invitation_status_id' => $revokedStatusId,
                'revoked_at' => now('UTC'),
                'revoked_by' => $actor->id,
            ])->save();
        });
    }

    public function findByPlainToken(string $plainToken): ?ClientInvitation
    {
        if (blank($plainToken) || strlen($plainToken) > 128) {
            return null;
        }

        return ClientInvitation::query()
            ->with(['status', 'inviter', 'buyerProfile', 'project.status'])
            ->where('token_hash', hash('sha256', $plainToken))
            ->first();
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function acceptNewBuyer(string $plainToken, array $input): User
    {
        if (blank($plainToken) || strlen($plainToken) > 128) {
            throw ValidationException::withMessages(['token' => __('client.invite_invalid_or_expired')]);
        }

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'locale' => ['required', 'string', 'in:'.implode(',', Locales::codes())],
            'password' => ['required', 'string', Password::min(12)->letters()->numbers()],
            'company_name' => ['nullable', 'string', 'max:180'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
        ];
        if (array_key_exists('password_confirmation', $input)) {
            $rules['password'][] = 'confirmed';
        }

        $validated = Validator::make($input, $rules, [], [
            'name' => __('client.buyer_name'),
            'company_name' => __('client.company_name'),
            'job_title' => __('client.job_title'),
            'phone' => __('client.phone'),
            'locale' => __('admin.language'),
            'password' => __('fields.new_password'),
        ])->validate();
        $tokenHash = hash('sha256', $plainToken);
        $acceptedStatusId = $this->statusId('accepted');

        [$user, $invitation] = DB::transaction(function () use ($tokenHash, $validated, $acceptedStatusId): array {
            $invitation = ClientInvitation::query()
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->with(['status', 'inviter'])
                ->first();

            if (! $invitation || ! $invitation->isUsable() || $invitation->is_existing_buyer) {
                throw ValidationException::withMessages(['token' => __('client.invite_invalid_or_expired')]);
            }

            if (User::withTrashed()->whereRaw('LOWER(email) = ?', [$invitation->email])->exists()) {
                throw ValidationException::withMessages(['email' => __('client.invite_email_already_registered')]);
            }

            $user = new User([
                'name' => trim((string) $validated['name']),
                'email' => $invitation->email,
                'phone' => $this->nullableTrim($validated['phone'] ?? null),
                'password' => (string) $validated['password'],
                'locale' => (string) $validated['locale'],
                'is_active' => true,
            ]);
            $user->forceFill(['email_verified_at' => now('UTC')]);
            $user->save();

            $beforeRoles = RelationAudit::snapshot($user);
            $user->assignRole('Buyer');
            RelationAudit::record($user, $beforeRoles);

            $profile = BuyerProfile::create([
                'user_id' => $user->id,
                'company_name' => $this->nullableTrim($validated['company_name'] ?? $invitation->company_name),
                'job_title' => $this->nullableTrim($validated['job_title'] ?? $invitation->job_title),
                'phone' => $this->nullableTrim($validated['phone'] ?? null),
            ]);

            $handlerIds = $this->validInternalHandlerIds((array) ($invitation->assigned_handler_ids ?? []), $invitation->invited_by);
            $this->syncHandlersWithAudit($profile, $handlerIds, replaceExisting: true);

            $this->attachProjectBuyerIfTargeted($invitation, $user);

            $invitation->forceFill([
                'invitation_status_id' => $acceptedStatusId,
                'buyer_profile_id' => $profile->id,
                'accepted_at' => now('UTC'),
            ])->save();

            return [$user, $invitation];
        });

        $this->notifyInviterAccepted($invitation, $user);

        return $user->fresh(['roles', 'buyerProfile']);
    }

    public function acceptExistingBuyer(string $plainToken, User $buyer): void
    {
        if (blank($plainToken) || strlen($plainToken) > 128) {
            throw ValidationException::withMessages(['token' => __('client.invite_invalid_or_expired')]);
        }

        if (! $buyer->is_active || $buyer->trashed() || ! $buyer->hasRole('Buyer') || ! $buyer->can('client_portal.access') || $buyer->can('dashboard.access')) {
            throw ValidationException::withMessages(['token' => __('client.invite_existing_buyer_required')]);
        }

        $tokenHash = hash('sha256', $plainToken);
        $acceptedStatusId = $this->statusId('accepted');

        $invitation = DB::transaction(function () use ($tokenHash, $buyer, $acceptedStatusId): ClientInvitation {
            $invitation = ClientInvitation::query()
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->with(['status', 'inviter'])
                ->first();

            if (! $invitation || ! $invitation->isUsable()) {
                throw ValidationException::withMessages(['token' => __('client.invite_invalid_or_expired')]);
            }

            if (strcasecmp($buyer->email, $invitation->email) !== 0) {
                throw ValidationException::withMessages(['token' => __('client.invite_email_mismatch')]);
            }

            $profile = BuyerProfile::withTrashed()->firstWhere('user_id', $buyer->id);
            if ($profile === null) {
                $profile = BuyerProfile::create([
                    'user_id' => $buyer->id,
                    'company_name' => $invitation->company_name,
                    'job_title' => $invitation->job_title,
                    'phone' => $buyer->phone,
                ]);
            } elseif ($profile->trashed()) {
                $profile->restore();
            }

            $handlerIds = $this->validInternalHandlerIds((array) ($invitation->assigned_handler_ids ?? []), $invitation->invited_by);
            $this->syncHandlersWithAudit($profile, $handlerIds, replaceExisting: false);

            $this->attachProjectBuyerIfTargeted($invitation, $buyer);

            $invitation->forceFill([
                'invitation_status_id' => $acceptedStatusId,
                'buyer_profile_id' => $profile->id,
                'accepted_at' => now('UTC'),
            ])->save();

            return $invitation;
        });

        $this->notifyInviterAccepted($invitation, $buyer);
    }

    public function invitationUrl(string $plainToken): string
    {
        return route('client.invite.show', ['token' => $plainToken]);
    }

    /**
     * @param  array<int, mixed>  $requestedIds
     * @return array<int, string>
     */
    private function resolveHandlerIds(User $actor, array $requestedIds): array
    {
        if (! $actor->can('buyers.assign_team') || $requestedIds === []) {
            return [$actor->id];
        }

        $valid = $this->validInternalHandlerIds($requestedIds, $actor->id);

        return $valid !== [] ? $valid : [$actor->id];
    }

    /**
     * @param  array<int, mixed>  $candidateIds
     * @return array<int, string>
     */
    private function validInternalHandlerIds(array $candidateIds, ?string $fallbackActorId): array
    {
        $ids = collect($candidateIds)
            ->filter(fn (mixed $id): bool => is_string($id) && filled($id))
            ->unique()
            ->values()
            ->all();

        $valid = $ids === [] ? [] : User::query()
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->get()
            ->filter(fn (User $u): bool => $u->can('dashboard.access') && ! $u->can('client_portal.access'))
            ->pluck('id')
            ->values()
            ->all();

        if ($valid === [] && $fallbackActorId !== null) {
            $fallback = User::query()->whereKey($fallbackActorId)->where('is_active', true)->first();
            if ($fallback && $fallback->can('dashboard.access')) {
                return [$fallback->id];
            }
        }

        // Preserve submitted ordering so the first selected handler remains primary.
        return array_values(array_intersect($ids, $valid)) ?: $valid;
    }

    /**
     * @param  array<int, string>  $handlerIds
     */
    private function syncHandlersWithAudit(BuyerProfile $profile, array $handlerIds, bool $replaceExisting): void
    {
        if ($handlerIds === []) {
            return;
        }

        $before = RelationAudit::snapshot($profile);

        if ($replaceExisting) {
            $payload = [];
            foreach (array_values($handlerIds) as $index => $handlerId) {
                $payload[$handlerId] = ['is_primary' => $index === 0];
            }
            $profile->handlers()->sync($payload);
        } else {
            $existing = $profile->handlers()->get();
            $existingIds = $existing->pluck('id')->all();
            $hasPrimary = $existing->contains(fn (User $u): bool => (bool) ($u->pivot?->is_primary ?? false));

            foreach (array_values($handlerIds) as $handlerId) {
                if (in_array($handlerId, $existingIds, true)) {
                    continue;
                }
                $profile->handlers()->attach($handlerId, ['is_primary' => ! $hasPrimary]);
                $hasPrimary = true;
            }
        }

        RelationAudit::record($profile, $before);
    }

    private function attachProjectBuyerIfTargeted(ClientInvitation $invitation, User $buyer): void
    {
        if (blank($invitation->client_project_id)) {
            return;
        }

        $project = ClientProject::query()->whereKey($invitation->client_project_id)->first();
        if (! $project) {
            return;
        }

        $before = RelationAudit::snapshot($project);

        $membership = ClientProjectBuyer::withTrashed()->firstOrNew([
            'client_project_id' => $project->id,
            'user_id' => $buyer->id,
        ]);

        if ($membership->trashed()) {
            $membership->restore();
        }

        $hasExistingPrimary = ClientProjectBuyer::query()
            ->where('client_project_id', $project->id)
            ->where('is_primary_buyer', true)
            ->whereNull('revoked_at')
            ->where('user_id', '!=', $buyer->id)
            ->exists();

        $membership->fill([
            'invitation_id' => $invitation->id,
            'invited_by' => $invitation->invited_by,
            'is_primary_buyer' => $membership->exists ? $membership->is_primary_buyer : ! $hasExistingPrimary,
            'accepted_at' => now('UTC'),
            'revoked_at' => null,
            'revoked_by' => null,
        ])->save();

        RelationAudit::record($project, $before);
    }

    private function deliverEmail(ClientInvitation $invitation, string $plainUrl, ?string $senderKey = null): void
    {
        $notifier = app(ClientNotifier::class);

        if (! $notifier->isEmailCategoryEnabled(ClientNotifier::EVENT_BUYER_INVITED) || ! app(MailSenderResolver::class)->isAvailable($senderKey, 'invitation')) {
            $invitation->forceFill(['delivery_status' => ClientInvitation::DELIVERY_UNAVAILABLE])->save();
            $notifier->logBuyerInvited($invitation, ClientNotificationLog::STATUS_UNAVAILABLE);

            return;
        }

        if ((bool) $this->settings->get('queue_async_mail', true)) {
            $invitation->forceFill(['delivery_status' => ClientInvitation::DELIVERY_QUEUED])->saveQuietly();
            $notifLog = $notifier->logBuyerInvited($invitation, ClientNotificationLog::STATUS_QUEUED);

            try {
                SendQueuedMailJob::dispatch(
                    kind: SendQueuedMailJob::KIND_CLIENT_INVITATION,
                    recipientEmail: (string) $invitation->email,
                    subjectLabel: $invitation->buyer_name,
                    mailData: [
                        'invitation_id' => $invitation->id,
                        'plain_url' => $plainUrl,
                        'locale' => $invitation->locale,
                        'client_project_id' => $invitation->client_project_id,
                    ],
                    notificationLogId: $notifLog?->id,
                    clientInvitationId: $invitation->id,
                    senderKey: $senderKey,
                    purpose: 'invitation',
                );
            } catch (\Throwable $e) {
                $invitation->forceFill(['delivery_status' => ClientInvitation::DELIVERY_FAILED])->saveQuietly();
                Log::channel('operations')->warning('Client invitation email delivery failed', [
                    'invitation_id' => $invitation->id,
                    'error' => class_basename($e),
                ]);
            }

            return;
        }

        try {
            $invitation->loadMissing(['inviter', 'buyerProfile']);
            $resolved = app(MailSenderResolver::class)->apply($senderKey, 'invitation');
            $mail = new ClientInvitationMail($invitation, $plainUrl);
            if ($resolved && filled($resolved['from_address'] ?? null)) {
                $mail->from((string) $resolved['from_address'], filled($resolved['from_name'] ?? null) ? (string) $resolved['from_name'] : null);
            }
            Mail::to($invitation->email)->send($mail);
            $invitation->forceFill(['delivery_status' => ClientInvitation::DELIVERY_SENT])->save();
            $notifier->logBuyerInvited($invitation, ClientNotificationLog::STATUS_SENT);
        } catch (\Throwable $e) {
            $invitation->forceFill(['delivery_status' => ClientInvitation::DELIVERY_FAILED])->save();
            $notifier->logBuyerInvited($invitation, ClientNotificationLog::STATUS_FAILED, class_basename($e));
            Log::channel('operations')->warning('Client invitation email delivery failed', [
                'invitation_id' => $invitation->id,
                'error' => class_basename($e),
            ]);
        }
    }

    private function notifyInviterAccepted(ClientInvitation $invitation, User $buyer): void
    {
        app(ClientNotifier::class)->notifyInvitationAccepted($invitation, $buyer);
    }

    private function statusId(string $code): string
    {
        return (string) ClientInvitationStatus::query()->where('code', $code)->firstOrFail()->getKey();
    }

    private function ttlDays(): int
    {
        return max(1, min(30, (int) $this->settings->get('client_invitation_ttl_days', 7)));
    }

    private function hasActiveProjectBuyerAccess(string $projectId, string $userId): bool
    {
        return ClientProjectBuyer::query()
            ->where('client_project_id', $projectId)
            ->where('user_id', $userId)
            ->whereNotNull('accepted_at')
            ->whereNull('revoked_at')
            ->exists();
    }

    private function hasActivePendingProjectInvitation(string $projectId, string $normalizedEmail, string $pendingStatusId): bool
    {
        return ClientInvitation::query()
            ->where('client_project_id', $projectId)
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->where('invitation_status_id', $pendingStatusId)
            ->where('expires_at', '>', now('UTC'))
            ->exists();
    }

    private function nullableTrim(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }
}
