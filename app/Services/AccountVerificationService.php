<?php

namespace App\Services;

use App\Jobs\Email\SendQueuedMailJob;
use App\Jobs\WhatsApp\SendWhatsAppMessageJob;
use App\Models\AccountVerification;
use App\Models\User;
use App\Support\Seo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Issues and verifies time-limited single-use email and WhatsApp verification challenges.
 * Codes and tokens are stored only as hashes; delivery is queued via Laravel Jobs and
 * fail-closed when SMTP or WhatsApp is unconfigured.
 */
class AccountVerificationService
{
    public const TTL_MINUTES = 15;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public function emailAvailable(?string $senderKey = null): bool
    {
        return app(MailSenderResolver::class)->isAvailable($senderKey, 'verification');
    }

    public function whatsappAvailable(): bool
    {
        return app(WhatsAppChannel::class)->available();
    }

    public function sendEmailVerification(User $user, ?string $senderKey = null): void
    {
        if (! $this->emailAvailable($senderKey)) {
            throw ValidationException::withMessages(['email' => __('security.email_unavailable')]);
        }

        $this->guardRateLimit($user, 'email');

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $token = bin2hex(random_bytes(32));
        $expiresAt = now()->utc()->addMinutes(self::TTL_MINUTES);

        $challenge = DB::transaction(function () use ($user, $code, $token, $expiresAt): AccountVerification {
            AccountVerification::where('user_id', $user->id)
                ->where('channel', 'email')
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()->utc()]);

            return AccountVerification::create([
                'user_id' => $user->id,
                'channel' => 'email',
                'target' => $user->email,
                'code_hash' => Hash::make($code),
                'token_hash' => hash('sha256', $token),
                'attempts' => 0,
                'expires_at' => $expiresAt,
                'created_at' => now()->utc(),
            ]);
        });

        try {
            $verifyUrl = route('admin.verify-email-link', ['token' => $token]);
            SendQueuedMailJob::dispatch(
                kind: SendQueuedMailJob::KIND_ACCOUNT_VERIFICATION,
                recipientEmail: (string) $user->email,
                subjectLabel: __('security.mail_verify_subject', ['brand' => Seo::siteName()], $user->locale ?: config('app.locale', 'id')),
                mailData: [
                    'user_id' => $user->id,
                    'code' => $code,
                    'verify_url' => $verifyUrl,
                    'ttl_minutes' => self::TTL_MINUTES,
                    'locale' => $user->locale ?: config('app.locale', 'id'),
                ],
                senderKey: filled($senderKey) ? $senderKey : null,
                purpose: 'verification',
            );
        } catch (\Throwable $e) {
            $challenge->delete();
            Log::channel('operations')->warning('Email verification delivery failed', ['error' => class_basename($e)]);

            throw ValidationException::withMessages(['email' => __('security.email_send_failed')]);
        }

        $this->hitRateLimit($user, 'email');
    }

    public function sendWhatsAppVerification(User $user, ?string $phone = null): void
    {
        if (! $this->whatsappAvailable()) {
            throw ValidationException::withMessages(['phone' => __('security.whatsapp_unavailable')]);
        }

        $targetPhone = User::normalizePhone($phone ?? $user->phone);
        if ($targetPhone === null) {
            throw ValidationException::withMessages(['phone' => __('security.phone_invalid')]);
        }

        if ($user->phone !== $targetPhone) {
            $user->update(['phone' => $targetPhone]);
            $user->refresh();
        }

        $this->guardRateLimit($user, 'whatsapp');

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->utc()->addMinutes(self::TTL_MINUTES);

        $challenge = DB::transaction(function () use ($user, $targetPhone, $code, $expiresAt): AccountVerification {
            AccountVerification::where('user_id', $user->id)
                ->where('channel', 'whatsapp')
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()->utc()]);

            return AccountVerification::create([
                'user_id' => $user->id,
                'channel' => 'whatsapp',
                'target' => $targetPhone,
                'code_hash' => Hash::make($code),
                'attempts' => 0,
                'expires_at' => $expiresAt,
                'created_at' => now()->utc(),
            ]);
        });

        try {
            $locale = in_array($user->locale, array_keys(config('gavreka.locales', [])), true) ? $user->locale : (string) config('app.locale', 'id');
            SendWhatsAppMessageJob::dispatch(
                phone: $targetPhone,
                message: '',
                purpose: SendWhatsAppMessageJob::PURPOSE_VERIFICATION_OTP,
                locale: $locale,
                subjectLabel: __('queues.jobs.whatsapp_verification'),
                sensitive: true,
                userId: $user->id,
                otpCode: $code,
                ttlMinutes: self::TTL_MINUTES,
            );
        } catch (\Throwable) {
            $challenge->delete();

            throw ValidationException::withMessages(['phone' => __('security.whatsapp_send_failed')]);
        }

        $this->hitRateLimit($user, 'whatsapp');
    }

    public function verifyCode(User $user, string $channel, string $code): bool
    {
        $digits = preg_replace('/\D+/', '', trim($code)) ?? '';
        if (strlen($digits) !== 6) {
            return false;
        }

        $expectedTarget = $channel === 'email' ? $user->email : $user->phone;
        if (blank($expectedTarget)) {
            return false;
        }

        return DB::transaction(function () use ($user, $channel, $expectedTarget, $digits): bool {
            $challenge = AccountVerification::where('user_id', $user->id)
                ->where('channel', $channel)
                ->where('target', $expectedTarget)
                ->whereNull('consumed_at')
                ->latest('created_at')
                ->lockForUpdate()
                ->first();

            if (! $challenge || $challenge->expires_at->isPast() || $challenge->attempts >= self::MAX_ATTEMPTS) {
                return false;
            }

            if (! Hash::check($digits, $challenge->code_hash)) {
                $attempts = $challenge->attempts + 1;
                $challenge->update([
                    'attempts' => $attempts,
                    'consumed_at' => $attempts >= self::MAX_ATTEMPTS ? now()->utc() : null,
                ]);

                return false;
            }

            $challenge->update(['consumed_at' => now()->utc()]);
            $this->markVerified($user, $channel);

            return true;
        });
    }

    public function verifyEmailToken(string $token): ?User
    {
        if (! preg_match('/^[a-f0-9]{64}$/i', $token)) {
            return null;
        }

        $hash = hash('sha256', strtolower($token));

        return DB::transaction(function () use ($hash): ?User {
            $challenge = AccountVerification::where('channel', 'email')
                ->where('token_hash', $hash)
                ->whereNull('consumed_at')
                ->lockForUpdate()
                ->first();

            if (! $challenge || $challenge->expires_at->isPast()) {
                return null;
            }

            $user = User::whereKey($challenge->user_id)->where('is_active', true)->lockForUpdate()->first();
            if (! $user || $user->trashed() || $user->email !== $challenge->target) {
                return null;
            }

            $challenge->update(['consumed_at' => now()->utc()]);
            $this->markVerified($user, 'email');

            return $user;
        });
    }

    public function hasPending(User $user, string $channel): bool
    {
        $target = $channel === 'email' ? $user->email : $user->phone;
        if (blank($target)) {
            return false;
        }

        return AccountVerification::where('user_id', $user->id)
            ->where('channel', $channel)
            ->where('target', $target)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now()->utc())
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->exists();
    }

    private function markVerified(User $user, string $channel): void
    {
        $locked = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
        $column = $channel === 'email' ? 'email_verified_at' : 'phone_verified_at';
        $event = $channel === 'email' ? 'email_verified' : 'phone_verified';

        $locked->forceFill([$column => now()->utc()])->saveQuietly();

        activity('gavreka')
            ->performedOn($locked)
            ->causedBy(auth()->user() ?? $locked)
            ->event($event)
            ->withProperties([
                'channel' => $channel,
                'actor_name' => auth()->user()?->name ?? $locked->name,
            ])
            ->log('User: '.$event);
    }

    private function guardRateLimit(User $user, string $channel): void
    {
        $cooldownKey = "gavreka:verify:{$channel}:cooldown:{$user->id}";
        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            throw ValidationException::withMessages([
                $channel => __('security.resend_cooldown', ['seconds' => RateLimiter::availableIn($cooldownKey)]),
            ]);
        }

        $windowKey = "gavreka:verify:{$channel}:window:{$user->id}";
        if (RateLimiter::tooManyAttempts($windowKey, 3)) {
            throw ValidationException::withMessages([
                $channel => __('security.verify_throttled', ['seconds' => RateLimiter::availableIn($windowKey)]),
            ]);
        }
    }

    private function hitRateLimit(User $user, string $channel): void
    {
        RateLimiter::hit("gavreka:verify:{$channel}:cooldown:{$user->id}", self::RESEND_COOLDOWN_SECONDS);
        RateLimiter::hit("gavreka:verify:{$channel}:window:{$user->id}", 600);
    }
}
