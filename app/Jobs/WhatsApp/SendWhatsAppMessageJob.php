<?php

namespace App\Jobs\WhatsApp;

use App\Jobs\ManagedJob;
use App\Models\QueueChannel;
use App\Models\User;
use App\Services\Queue\QueuePayloadSanitizer;
use App\Services\SiteSettings;
use App\Services\WhatsAppChannel;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use RuntimeException;

/**
 * Queued outbound WhatsApp message job on the `whatsapp` channel.
 * Uses the configured WhatsAppChannel provider (Meta Cloud API or Fonnte/Wablas/WAHA HTTP gateway).
 * Tokens and OTP codes are never stored in payload summaries or retry specs; phone numbers are masked.
 */
class SendWhatsAppMessageJob extends ManagedJob implements ShouldBeEncrypted
{
    public const PURPOSE_TEST = 'test';

    public const PURPOSE_VERIFICATION_OTP = 'verification_otp';

    public const PURPOSE_NOTIFICATION = 'notification';

    public const PURPOSE_CUSTOM = 'custom';

    public function __construct(
        public string $phone,
        public string $message,
        public string $purpose = self::PURPOSE_NOTIFICATION,
        public ?string $locale = null,
        public ?string $subjectLabel = null,
        public bool $sensitive = false,
        public ?string $userId = null,
        public ?string $otpCode = null,
        public int $ttlMinutes = 15,
    ) {
        parent::__construct();
    }

    public function queueChannelCode(): string
    {
        return QueueChannel::CODE_WHATSAPP;
    }

    public function displayTitle(): string
    {
        $masked = QueuePayloadSanitizer::maskPhone($this->phone) ?? 'WhatsApp';

        return __('queues.jobs.whatsapp_message', [
            'purpose' => $this->purpose,
            'recipient' => $masked,
        ]);
    }

    public function safePayloadSummary(): array
    {
        $summary = [
            'purpose' => $this->purpose,
            'recipient' => QueuePayloadSanitizer::maskPhone($this->phone),
            'locale' => $this->locale ?? config('app.locale', 'id'),
        ];

        if (! $this->sensitive) {
            $summary['message_length'] = mb_strlen($this->message);
        }

        return $summary;
    }

    public function subjectReference(): ?array
    {
        return [
            'type' => 'WhatsApp',
            'label' => $this->subjectLabel ?: (QueuePayloadSanitizer::maskPhone($this->phone) ?? $this->purpose),
        ];
    }

    public function retrySpec(): ?array
    {
        if ($this->sensitive || $this->purpose === self::PURPOSE_VERIFICATION_OTP) {
            return null;
        }

        return [
            'phone' => $this->phone,
            'message' => $this->message,
            'purpose' => $this->purpose,
            'locale' => $this->locale,
            'subject_label' => $this->subjectLabel,
        ];
    }

    public static function fromRetrySpec(array $spec): ?static
    {
        if (! is_string($spec['phone'] ?? null) || ! is_string($spec['message'] ?? null)) {
            return null;
        }

        return new static(
            phone: $spec['phone'],
            message: $spec['message'],
            purpose: (string) ($spec['purpose'] ?? self::PURPOSE_NOTIFICATION),
            locale: is_string($spec['locale'] ?? null) ? $spec['locale'] : null,
            subjectLabel: is_string($spec['subject_label'] ?? null) ? $spec['subject_label'] : null,
        );
    }

    public function handle(WhatsAppChannel $channel, SiteSettings $settings): void
    {
        $this->checkCancellation();
        $this->reportProgress(15, __('queues.whatsapp_steps.validating'), 0, 1);

        $normalized = User::normalizePhone($this->phone);
        if ($normalized === null) {
            throw new RuntimeException('Invalid WhatsApp recipient phone number.');
        }

        if (! $channel->available()) {
            throw new RuntimeException('WhatsApp gateway is not configured in Site Settings.');
        }

        $this->checkCancellation();
        $provider = (string) $settings->get('whatsapp_provider', 'none');
        $this->reportProgress(55, __('queues.whatsapp_steps.sending', ['provider' => strtoupper($provider)]), 0, 1);

        if ($this->purpose === self::PURPOSE_VERIFICATION_OTP && filled($this->userId) && filled($this->otpCode)) {
            $user = User::withTrashed()->find($this->userId);
            if (! $user instanceof User) {
                throw new RuntimeException('Target user for WhatsApp verification no longer exists.');
            }
            $sent = $channel->sendVerificationCode($user, $normalized, $this->otpCode, $this->ttlMinutes);
        } elseif ($this->purpose === self::PURPOSE_TEST && trim($this->message) === '') {
            $sent = $channel->sendTest($normalized);
        } else {
            $sent = $channel->sendMessage($normalized, $this->message, $this->locale);
        }

        if (! $sent) {
            throw new RuntimeException('WhatsApp gateway rejected or failed to deliver the message.');
        }

        $this->setResultSummary([
            'delivered' => true,
            'provider' => $provider,
            'purpose' => $this->purpose,
            'recipient' => QueuePayloadSanitizer::maskPhone($normalized),
        ]);
        $this->reportProgress(100, __('queues.whatsapp_steps.sent'), 1, 1);
    }
}
