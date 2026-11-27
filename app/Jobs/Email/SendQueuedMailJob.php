<?php

namespace App\Jobs\Email;

use App\Jobs\ManagedJob;
use App\Mail\ClientEventMail;
use App\Mail\ContactReplyMail;
use App\Mail\SystemErrorAlertMail;
use App\Models\ClientNotificationLog;
use App\Models\ContactMessage;
use App\Models\ContactReply;
use App\Models\QueueChannel;
use App\Models\SystemErrorLog;
use App\Models\User;
use App\Services\MailRuntimeConfig;
use App\Services\Queue\QueuePayloadSanitizer;
use App\Services\SiteSettings;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Queued outbound SMTP email delivery job on the `email` channel.
 * Credentials are always resolved at runtime from SiteSettings via MailRuntimeConfig::apply()
 * and are never stored inside job payloads or retry specs.
 */
class SendQueuedMailJob extends ManagedJob
{
    public const KIND_CLIENT_EVENT = 'client_event';

    public const KIND_CONTACT_REPLY = 'contact_reply';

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
            self::KIND_ERROR_ALERT => __('queues.jobs.email_error_alert', ['subject' => $this->subjectLabel]),
            default => __('queues.jobs.email_generic', ['subject' => $this->subjectLabel]),
        };
    }

    public function safePayloadSummary(): array
    {
        return [
            'kind' => $this->kind,
            'recipient' => QueuePayloadSanitizer::maskEmail($this->recipientEmail),
            'subject' => $this->subjectLabel,
            'locale' => $this->mailData['locale'] ?? null,
            'event_code' => $this->mailData['event_code'] ?? null,
        ];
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

        return [
            'type' => 'Email',
            'label' => QueuePayloadSanitizer::maskEmail($this->recipientEmail) ?? $this->subjectLabel,
        ];
    }

    public function retrySpec(): ?array
    {
        return [
            'kind' => $this->kind,
            'recipient_email' => $this->recipientEmail,
            'subject_label' => $this->subjectLabel,
            'mail_data' => $this->mailData,
            'notification_log_id' => $this->notificationLogId,
            'contact_reply_id' => $this->contactReplyId,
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
        );
    }

    public function handle(SiteSettings $settings): void
    {
        $this->checkCancellation();
        $this->reportProgress(15, __('queues.email_steps.configuring_smtp'), 0, 1);

        if (! MailRuntimeConfig::apply($settings)) {
            $this->updateLinkedRecords(false, 'RuntimeException');
            throw new RuntimeException('SMTP host is not configured in Site Settings.');
        }

        $this->checkCancellation();
        $this->reportProgress(55, __('queues.email_steps.sending'), 0, 1);

        try {
            $this->sendMailable($settings);
        } catch (\Throwable $e) {
            $this->updateLinkedRecords(false, class_basename($e));
            throw $e;
        }

        $this->updateLinkedRecords(true);
        $this->setResultSummary([
            'delivered' => true,
            'kind' => $this->kind,
            'recipient' => QueuePayloadSanitizer::maskEmail($this->recipientEmail),
        ]);
        $this->reportProgress(100, __('queues.email_steps.sent'), 1, 1);
    }

    private function sendMailable(SiteSettings $settings): void
    {
        if ($this->kind === self::KIND_CLIENT_EVENT) {
            $d = $this->mailData;
            Mail::to($this->recipientEmail)->send(new ClientEventMail(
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

            return;
        }

        if ($this->kind === self::KIND_CONTACT_REPLY) {
            $message = ContactMessage::withTrashed()->find($this->mailData['contact_message_id'] ?? null);
            if (! $message instanceof ContactMessage) {
                throw new RuntimeException('Contact message record could not be found.');
            }
            Mail::to($this->recipientEmail)->send(new ContactReplyMail(
                contact: $message,
                replySubject: (string) ($this->mailData['reply_subject'] ?? $this->subjectLabel),
                replyBody: (string) ($this->mailData['reply_body'] ?? ''),
                replyToAddress: $settings->get('contact_email') ?: null,
            ));

            return;
        }

        if ($this->kind === self::KIND_ERROR_ALERT) {
            $log = SystemErrorLog::withTrashed()->find($this->mailData['error_log_id'] ?? null);
            $user = User::withTrashed()->find($this->mailData['user_id'] ?? null);
            if (! $log instanceof SystemErrorLog || ! $user instanceof User) {
                throw new RuntimeException('Error alert target log or user no longer exists.');
            }
            Mail::to($this->recipientEmail)->send(new SystemErrorAlertMail(
                errorLog: $log,
                recipient: $user,
                isRegression: (bool) ($this->mailData['is_regression'] ?? false),
                detailUrl: is_string($this->mailData['detail_url'] ?? null) ? $this->mailData['detail_url'] : null,
            ));

            return;
        }

        $body = (string) ($this->mailData['body'] ?? '');
        Mail::raw($body, function ($message): void {
            $message->to($this->recipientEmail)->subject($this->subjectLabel);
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
    }
}
