<?php

namespace App\Services\ClientNotifications;

use App\Filament\Client\Resources\ClientProjectResource as BuyerClientProjectResource;
use App\Filament\Resources\BuyerProfileResource;
use App\Filament\Resources\ClientProjectResource as AdminClientProjectResource;
use App\Jobs\Email\SendQueuedMailJob;
use App\Mail\ClientEventMail;
use App\Models\BuyerProfile;
use App\Models\ClientInvitation;
use App\Models\ClientNotificationLog;
use App\Models\ClientProject;
use App\Models\User;
use App\Services\ClientNotifier;
use App\Services\MailSenderResolver;
use App\Services\SiteSettings;
use App\Support\Locales;
use App\Support\Seo;
use App\Support\SurfaceDomains;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * Shared multichannel transport, recipient filtering, collaborator CC, URL normalization,
 * deduplication, and honest SMTP/queue logging for client project notifications.
 */
class ClientNotificationDispatcher
{
    /** @var array<string, string> */
    private const EVENT_TOGGLE_MAP = [
        ClientNotifier::EVENT_BUYER_INVITED => 'client_notify_email_invitations',
        ClientNotifier::EVENT_BUYER_INVITATION_ACCEPTED => 'client_notify_email_invitations',
        ClientNotifier::EVENT_TEAM_ASSIGNED => 'client_notify_email_invitations',
        ClientNotifier::EVENT_TEAM_REASSIGNED => 'client_notify_email_invitations',
        ClientNotifier::EVENT_ESTIMATION_SENT => 'client_notify_email_estimation',
        ClientNotifier::EVENT_ESTIMATION_APPROVED => 'client_notify_email_estimation',
        ClientNotifier::EVENT_ESTIMATION_ADJUSTMENT_REQUESTED => 'client_notify_email_estimation',
        ClientNotifier::EVENT_ESTIMATION_ADJUSTMENT_REPLIED => 'client_notify_email_estimation',
        ClientNotifier::EVENT_ADDENDUM_PROPOSED => 'client_notify_email_estimation',
        ClientNotifier::EVENT_ADDENDUM_DECIDED => 'client_notify_email_estimation',
        ClientNotifier::EVENT_PROGRESS_POSTED => 'client_notify_email_progress',
        ClientNotifier::EVENT_CHECKLIST_BUYER_CHECKED => 'client_notify_email_progress',
        ClientNotifier::EVENT_COMMENT_FROM_BUYER => 'client_notify_email_progress',
        ClientNotifier::EVENT_COMMENT_FROM_TEAM => 'client_notify_email_progress',
        ClientNotifier::EVENT_PROJECT_STATUS_CHANGED => 'client_notify_email_progress',
        ClientNotifier::EVENT_PAYMENT_INVOICE_ISSUED => 'client_notify_email_payments',
        ClientNotifier::EVENT_PAYMENT_DUE_REMINDER => 'client_notify_email_payments',
        ClientNotifier::EVENT_PAYMENT_PROOF_SUBMITTED => 'client_notify_email_payments',
        ClientNotifier::EVENT_PAYMENT_VERIFIED_OR_REJECTED => 'client_notify_email_payments',
        ClientNotifier::EVENT_REVIEW_REQUESTED => 'client_notify_email_reviews',
        ClientNotifier::EVENT_REVIEW_SUBMITTED => 'client_notify_email_reviews',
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
            'event' => ClientNotifier::EVENT_BUYER_INVITED,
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
    public function dispatchToUsers(
        Collection $recipients,
        string $eventCode,
        string $surface,
        ?User $actor,
        ?ClientProject $project,
        string $tone,
        string $ctaUrl,
        \Closure $payloadBuilder,
        ?string $dedupeBase = null,
        ?string $senderKey = null,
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
            if ($this->sendSingleRecipient($recipient, $eventCode, $surface, $project, $tone, $ctaUrl, $payloadBuilder, $dedupeBase, $senderKey)) {
                $sentCount++;
            }
        }

        return $sentCount;
    }

    /**
     * CC synchronous notification to the project's Lead PIC whenever an Admin/Collaborator
     * (who is not the Lead PIC) acts on a PIC-owned project.
     *
     * @param  \Closure(string): array{title: string, body: string, cta_label: string, meta?: array<string, string>}  $payloadBuilder
     */
    public function ccLeadOnCollaboratorAction(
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
    public function activeProjectBuyers(ClientProject $project): Collection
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
    public function projectLeadAndCreatorRecipients(ClientProject $project): Collection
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
    public function financialTeamRecipients(ClientProject $project): Collection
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
            ->with(['roles.permissions', 'permissions'])
            ->get()
            ->filter(fn (User $u): bool => $u->can('dashboard.access')
                && ! $u->can('client_portal.access')
                && $u->can('client_payments.verify')
                && $u->can('client_payments.view_all'));

        return $recipients->merge($verifiers)->unique('id')->values();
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
        ?string $senderKey = null,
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

                if (! app(MailSenderResolver::class)->isAvailable($senderKey, $purpose)) {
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
                                senderKey: $senderKey,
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
                            $resolved = app(MailSenderResolver::class)->apply($senderKey, $purpose);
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

    private function formatDedupeKey(string $base, string $channel, string $recipientId): string
    {
        $key = $base.':'.$channel.':'.$recipientId;

        return strlen($key) <= 120
            ? $key
            : substr($base, 0, 50).':'.$channel.':'.substr(hash('sha256', $key), 0, 32);
    }
}
