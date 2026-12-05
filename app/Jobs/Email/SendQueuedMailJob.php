<?php

namespace App\Jobs\Email;

use App\Jobs\ManagedJob;
use App\Mail\AccountVerificationMail;
use App\Mail\ClientEventMail;
use App\Mail\ClientInvitationMail;
use App\Mail\ContactReplyMail;
use App\Mail\SystemErrorAlertMail;
use App\Mail\TestEmailMail;
use App\Models\ClientInvitation;
use App\Models\ClientNotificationLog;
use App\Models\ContactMessage;
use App\Models\ContactReply;
use App\Models\QueueChannel;
use App\Models\SystemErrorLog;
use App\Models\User;
use App\Services\MailSenderResolver;
use App\Services\Queue\QueuePayloadSanitizer;
use App\Services\SiteSettings;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Unified queued outbound SMTP email delivery job on the `email` channel.
 * Supports selectable sender accounts / staff users via MailSenderResolver.
 * SMTP credentials are always resolved at runtime and never stored inside payloads or retry specs.
 */
class SendQueuedMailJob extends ManagedJob implements ShouldBeEncrypted
{
    public const KIND_CLIENT_EVENT = 'client_event';

    public const KIND_CONTACT_REPLY = 'contact_reply';

    public const KIND_CLIENT_INVITATION = 'client_invitation';

    public const KIND_ACCOUNT_VERIFICATION = 'account_verification';

    public const KIND_TEST_EMAIL = 'test_email';

    public const KIND_ERROR_ALERT = 'error_alert';

    public const KIND_GENERIC = 'generic';

    /**
     * @param  array<string, mixed>  $mailData
     */
    public function __construct(
        public string $kind,
        public string $recipientEmail,
        public string $subjectLabel,
        public array $mailData = [],
        public ?string $notificationLogId = null,
        public ?string $contactReplyId = null,
        public ?string $clientInvitationId = null,
        public ?string $senderKey = null,
        public ?string $purpose = null,
    ) {
        parent::__construct();
    }

    public function queueChannelCode(): string
    {
        return QueueChannel::CODE_EMAIL;
    }

    public function displayTitle(): string
    {
        return match ($this->kind) {
            self::KIND_CLIENT_EVENT => __('queues.jobs.email_client_event', ['subject' => $this->subjectLabel]),
            self::KIND_CONTACT_REPLY => __('queues.jobs.email_contact_reply', ['subject' => $this->subjectLabel]),
            self::KIND_CLIENT_INVITATION => __('queues.jobs.email_client_invitation', ['subject' => $this->subjectLabel]),
            self::KIND_ACCOUNT_VERIFICATION => __('queues.jobs.email_verification', ['recipient' => QueuePayloadSanitizer::maskEmail($this->recipientEmail) ?? 'User']),
            self::KIND_TEST_EMAIL => __('queues.jobs.email_test', ['recipient' => QueuePayloadSanitizer::maskEmail($this->recipientEmail) ?? 'User']),
            self::KIND_ERROR_ALERT => __('queues.jobs.email_error_alert', ['subject' => $this->subjectLabel]),
            default => __('queues.jobs.email_generic', ['subject' => $this->subjectLabel]),
        };
    }

    public function safePayloadSummary(): array
    {
        $resolved = $this->safeResolvedSender();

        return array_filter([
            'kind' => $this->kind,
            'purpose' => $this->purpose,
            'sender' => $resolved['label'] ?? null,
            'sender_user' => $resolved['user_name'] ?? null,
            'smtp_source' => $resolved['smtp_source'] ?? null,
            'recipient' => QueuePayloadSanitizer::maskEmail($this->recipientEmail),
            'subject' => $this->subjectLabel,
            'locale' => $this->mailData['locale'] ?? null,
            'event_code' => $this->mailData['event_code'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function subjectReference(): ?array
    {
        if (isset($this->mailData['client_project_id'])) {
            return [
                'type' => 'ClientProject',
                'id' => (string) $this->mailData['client_project_id'],
                'label' => $this->subjectLabel,
            ];
        }

        if (isset($this->mailData['contact_message_id'])) {
            return [
                'type' => 'ContactMessage',
                'id' => (string) $this->mailData['contact_message_id'],
                'label' => $this->subjectLabel,
            ];
        }

        if (filled($this->clientInvitationId)) {
            return [
                'type' => 'ClientInvitation',
                'id' => $this->clientInvitationId,
                'label' => QueuePayloadSanitizer::maskEmail($this->recipientEmail) ?? $this->subjectLabel,
            ];
        }

        return [
            'type' => 'Email',
            'label' => QueuePayloadSanitizer::maskEmail($this->recipientEmail) ?? $this->subjectLabel,
        ];
    }

    public function retrySpec(): ?array
    {
        // Never persist ephemeral single-use verification codes or invite tokens in retry_spec.
        if (in_array($this->kind, [self::KIND_ACCOUNT_VERIFICATION, self::KIND_CLIENT_INVITATION], true)) {
            return null;
        }

        return [
            'kind' => $this->kind,
            'recipient_email' => $this->recipientEmail,
            'subject_label' => $this->subjectLabel,
            'mail_data' => $this->mailData,
            'notification_log_id' => $this->notificationLogId,
            'contact_reply_id' => $this->contactReplyId,
            'client_invitation_id' => $this->clientInvitationId,
            'sender_key' => $this->senderKey,
            'purpose' => $this->purpose,
        ];
    }

    public static function fromRetrySpec(array $spec): ?static
    {
        if (! is_string($spec['kind'] ?? null) || ! is_string($spec['recipient_email'] ?? null)) {
            return null;
        }

        return new static(
            kind: $spec['kind'],
            recipientEmail: $spec['recipient_email'],
            subjectLabel: (string) ($spec['subject_label'] ?? 'Email'),
            mailData: is_array($spec['mail_data'] ?? null) ? $spec['mail_data'] : [],
            notificationLogId: is_string($spec['notification_log_id'] ?? null) ? $spec['notification_log_id'] : null,
            contactReplyId: is_string($spec['contact_reply_id'] ?? null) ? $spec['contact_reply_id'] : null,
            clientInvitationId: is_string($spec['client_invitation_id'] ?? null) ? $spec['client_invitation_id'] : null,
            senderKey: is_string($spec['sender_key'] ?? null) ? $spec['sender_key'] : null,
            purpose: is_string($spec['purpose'] ?? null) ? $spec['purpose'] : null,
        );
    }

    public function handle(MailSenderResolver $senderResolver, SiteSettings $settings): void
    {
        $this->checkCancellation();
        $this->reportProgress(15, __('queues.email_steps.configuring_smtp'), 0, 1);

        $resolved = $senderResolver->apply($this->senderKey, $this->purpose);
        if ($resolved === null) {
            $this->updateLinkedRecords(false, 'RuntimeException');
            throw new RuntimeException('SMTP host is not configured for the selected email sender.');
        }

        $this->checkCancellation();
        $this->reportProgress(55, __('queues.email_steps.sending_as', ['sender' => $resolved['label']]), 0, 1);

        try {
            $this->sendMailable($settings, $resolved);
        } catch (\Throwable $e) {
            $this->updateLinkedRecords(false, class_basename($e));
            throw $e;
        } finally {
            MailSenderResolver::restoreGlobal();
        }

        $this->updateLinkedRecords(true);
        $this->setResultSummary([
            'delivered' => true,
            'kind' => $this->kind,
            'sender' => $resolved['label'],
            'sender_user' => $resolved['user_name'],
            'smtp_source' => $resolved['smtp_source'],
            'recipient' => QueuePayloadSanitizer::maskEmail($this->recipientEmail),
        ]);
        $this->reportProgress(100, __('queues.email_steps.sent'), 1, 1);
    }

    /**
     * @param  array<string, mixed>  $resolved
     */
    private function sendMailable(SiteSettings $settings, array $resolved): void
    {
        $applyEnvelope = static function (Mailable $mailable) use ($resolved): Mailable {
            if (filled($resolved['from_address'] ?? null)) {
                $mailable->from((string) $resolved['from_address'], filled($resolved['from_name'] ?? null) ? (string) $resolved['from_name'] : null);
            }
            if (($resolved['mode'] ?? 'global') !== 'global' && filled($resolved['reply_to'] ?? null)) {
                $mailable->replyTo((string) $resolved['reply_to'], filled($resolved['user_name'] ?? null) ? (string) $resolved['user_name'] : null);
            }

            return $mailable;
        };

        if ($this->kind === self::KIND_CLIENT_EVENT) {
            $d = $this->mailData;
            $mail = $applyEnvelope(new ClientEventMail(
                eventCode: (string) ($d['event_code'] ?? 'notification'),
                locale: (string) ($d['locale'] ?? config('app.locale', 'id')),
                recipientName: (string) ($d['recipient_name'] ?? ''),
                categoryLabel: (string) ($d['category_label'] ?? ''),
                subjectLine: (string) ($d['subject_line'] ?? $this->subjectLabel),
                headingLine: (string) ($d['heading_line'] ?? $this->subjectLabel),
                bodyText: (string) ($d['body_text'] ?? ''),
                ctaLabel: is_string($d['cta_label'] ?? null) ? $d['cta_label'] : null,
                ctaUrl: is_string($d['cta_url'] ?? null) ? $d['cta_url'] : null,
                meta: is_array($d['meta'] ?? null) ? $d['meta'] : [],
                tone: (string) ($d['tone'] ?? 'primary'),
            ));
            Mail::to($this->recipientEmail)->send($mail);

            return;
        }

        if ($this->kind === self::KIND_CONTACT_REPLY) {
            $message = ContactMessage::withTrashed()->find($this->mailData['contact_message_id'] ?? null);
            if (! $message instanceof ContactMessage) {
                throw new RuntimeException('Contact message record could not be found.');
            }
            $replyTo = ($resolved['mode'] ?? 'global') !== 'global' && filled($resolved['reply_to'] ?? null)
                ? (string) $resolved['reply_to']
                : ($settings->get('contact_email') ?: null);
            $mail = new ContactReplyMail(
                contact: $message,
                replySubject: (string) ($this->mailData['reply_subject'] ?? $this->subjectLabel),
                replyBody: (string) ($this->mailData['reply_body'] ?? ''),
                replyAddress: $replyTo,
            );
            if (filled($resolved['from_address'] ?? null)) {
                $mail->from((string) $resolved['from_address'], filled($resolved['from_name'] ?? null) ? (string) $resolved['from_name'] : null);
            }
            Mail::to($this->recipientEmail)->send($mail);

            return;
        }

        if ($this->kind === self::KIND_CLIENT_INVITATION) {
            $invitation = ClientInvitation::withTrashed()->with(['inviter', 'buyerProfile'])->find($this->clientInvitationId ?? ($this->mailData['invitation_id'] ?? null));
            $plainUrl = (string) ($this->mailData['plain_url'] ?? '');
            if (! $invitation instanceof ClientInvitation || $plainUrl === '') {
                throw new RuntimeException('Client invitation record or activation URL is missing.');
            }
            $mail = $applyEnvelope(new ClientInvitationMail($invitation, $plainUrl));
            Mail::to($this->recipientEmail)->send($mail);

            return;
        }

        if ($this->kind === self::KIND_ACCOUNT_VERIFICATION) {
            $user = User::withTrashed()->find($this->mailData['user_id'] ?? null);
            $code = (string) ($this->mailData['code'] ?? '');
            $verifyUrl = (string) ($this->mailData['verify_url'] ?? '');
            $ttl = (int) ($this->mailData['ttl_minutes'] ?? 15);
            if (! $user instanceof User || $code === '' || $verifyUrl === '') {
                throw new RuntimeException('Account verification target user or challenge payload is missing.');
            }
            $mail = $applyEnvelope(new AccountVerificationMail($user, $code, $verifyUrl, $ttl));
            Mail::to($this->recipientEmail)->send($mail);

            return;
        }

        if ($this->kind === self::KIND_TEST_EMAIL) {
            $user = User::withTrashed()->find($this->mailData['user_id'] ?? null);
            if (! $user instanceof User) {
                $user = new User(['name' => $this->mailData['recipient_name'] ?? 'Admin', 'email' => $this->recipientEmail, 'locale' => $this->mailData['locale'] ?? config('app.locale', 'id')]);
            }
            $mail = $applyEnvelope(new TestEmailMail($user, $resolved));
            Mail::to($this->recipientEmail)->send($mail);

            return;
        }

        if ($this->kind === self::KIND_ERROR_ALERT) {
            $log = SystemErrorLog::withTrashed()->find($this->mailData['error_log_id'] ?? null);
            $user = User::withTrashed()->find($this->mailData['user_id'] ?? null);
            if (! $log instanceof SystemErrorLog || ! $user instanceof User) {
                throw new RuntimeException('Error alert target log or user no longer exists.');
            }
            $mail = $applyEnvelope(new SystemErrorAlertMail(
                errorLog: $log,
                recipient: $user,
                isRegression: (bool) ($this->mailData['is_regression'] ?? false),
                detailUrl: is_string($this->mailData['detail_url'] ?? null) ? $this->mailData['detail_url'] : null,
            ));
            Mail::to($this->recipientEmail)->send($mail);

            return;
        }

        $body = (string) ($this->mailData['body'] ?? '');
        Mail::raw($body, function ($message) use ($resolved): void {
            $message->to($this->recipientEmail)->subject($this->subjectLabel);
            if (filled($resolved['from_address'] ?? null)) {
                $message->from((string) $resolved['from_address'], filled($resolved['from_name'] ?? null) ? (string) $resolved['from_name'] : null);
            }
            if (filled($resolved['reply_to'] ?? null)) {
                $message->replyTo((string) $resolved['reply_to']);
            }
        });
    }

    private function updateLinkedRecords(bool $delivered, ?string $errorClass = null): void
    {
        if (filled($this->notificationLogId) && Schema::hasTable('client_notification_logs')) {
            $log = ClientNotificationLog::query()->find($this->notificationLogId);
            if ($log) {
                $log->forceFill([
                    'status' => $delivered ? ClientNotificationLog::STATUS_SENT : ClientNotificationLog::STATUS_FAILED,
                    'error_class' => $delivered ? null : ($errorClass ? mb_substr($errorClass, 0, 120) : null),
                    'sent_at' => $delivered ? now('UTC') : null,
                ])->save();
            }
        }

        if (filled($this->contactReplyId) && Schema::hasTable('contact_replies')) {
            $reply = ContactReply::withTrashed()->find($this->contactReplyId);
            if ($reply) {
                $reply->forceFill([
                    'delivered' => $delivered,
                    'sent_at' => $delivered ? now('UTC') : null,
                ])->saveQuietly();
            }
        }

        if (filled($this->clientInvitationId) && Schema::hasTable('client_invitations')) {
            $invitation = ClientInvitation::withTrashed()->find($this->clientInvitationId);
            if ($invitation) {
                $invitation->forceFill([
                    'delivery_status' => $delivered ? ClientInvitation::DELIVERY_SENT : ClientInvitation::DELIVERY_FAILED,
                ])->saveQuietly();
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function safeResolvedSender(): array
    {
        try {
            return app(MailSenderResolver::class)->resolve($this->senderKey, $this->purpose);
        } catch (\Throwable) {
            return [];
        }
    }
}
