<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Standalone single-use account recovery codes.
 * Plaintext codes are returned once on generation and never stored or audited.
 */
class AccountRecoveryCodes
{
    public const COUNT = 8;

    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** @return array<int, string> */
    public function generate(User $user): array
    {
        $codes = [];
        for ($i = 0; $i < self::COUNT; $i++) {
            $codes[] = $this->randomCode();
        }

        $hashed = array_map(fn (string $code): string => Hash::make($code), $codes);

        DB::transaction(function () use ($user, $hashed): void {
            $locked = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'account_recovery_codes' => $hashed,
                'account_recovery_codes_generated_at' => now()->utc(),
            ])->saveQuietly();

            activity('gavreka')
                ->performedOn($locked)
                ->causedBy(auth()->user() ?? $locked)
                ->event('recovery_codes_generated')
                ->withProperties([
                    'count' => count($hashed),
                    'actor_name' => auth()->user()?->name ?? $locked->name,
                ])
                ->log('User: recovery_codes_generated');
        });

        return $codes;
    }

    public function consume(User $user, string $code): bool
    {
        $normalized = $this->normalize($code);
        if ($normalized === null) {
            return false;
        }

        return DB::transaction(function () use ($user, $normalized): bool {
            $locked = User::whereKey($user->getKey())->lockForUpdate()->first();
            if (! $locked || ! $locked->is_active || $locked->trashed()) {
                return false;
            }

            $stored = $locked->account_recovery_codes ?? [];
            if (! is_array($stored) || $stored === []) {
                return false;
            }

            $remaining = [];
            $matched = false;

            foreach ($stored as $hash) {
                if (! $matched && is_string($hash) && Hash::check($normalized, $hash)) {
                    $matched = true;

                    continue;
                }
                $remaining[] = $hash;
            }

            if (! $matched) {
                return false;
            }

            $locked->forceFill(['account_recovery_codes' => $remaining])->saveQuietly();

            activity('gavreka')
                ->performedOn($locked)
                ->causedBy($locked)
                ->event('recovery_code_used')
                ->withProperties([
                    'remaining' => count($remaining),
                    'actor_name' => $locked->name,
                ])
                ->log('User: recovery_code_used');

            return true;
        });
    }

    public function recoverPassword(string $email, string $code, #[\SensitiveParameter] string $newPassword, string $ip): void
    {
        $normalizedEmail = strtolower(trim($email));
        $ipKey = 'gavreka:account-recovery:'.hash('sha256', $normalizedEmail.'|'.$ip);
        $emailKey = 'gavreka:account-recovery-email:'.hash('sha256', $normalizedEmail);

        if (RateLimiter::tooManyAttempts($ipKey, 5)) {
            throw ValidationException::withMessages([
                'data.recovery_code' => __('security.recovery_throttled', ['seconds' => RateLimiter::availableIn($ipKey)]),
            ]);
        }
        if (RateLimiter::tooManyAttempts($emailKey, 10)) {
            throw ValidationException::withMessages([
                'data.recovery_code' => __('security.recovery_throttled', ['seconds' => RateLimiter::availableIn($emailKey)]),
            ]);
        }
        RateLimiter::hit($ipKey, 600);
        RateLimiter::hit($emailKey, 900);

        $user = User::whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->where('is_active', true)
            ->first();

        if (! $user || ! $user->can('dashboard.access') || ! $this->consume($user, $code)) {
            throw ValidationException::withMessages([
                'data.recovery_code' => __('security.recovery_invalid'),
            ]);
        }

        DB::transaction(function () use ($user, $newPassword): void {
            $locked = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'password' => $newPassword,
                'remember_token' => Str::random(60),
            ])->saveQuietly();

            // Evict all active database sessions so stolen sessions cannot remain valid after recovery.
            $sessionTable = (string) config('session.table', 'sessions');
            if (config('session.driver') === 'database' && $sessionTable !== '' && Schema::hasTable($sessionTable)) {
                DB::table($sessionTable)->where('user_id', $locked->getKey())->delete();
            }

            activity('gavreka')
                ->performedOn($locked)
                ->causedBy($locked)
                ->event('account_recovered')
                ->withProperties(['actor_name' => $locked->name])
                ->log('User: account_recovered');
        });

        RateLimiter::clear($ipKey);
        RateLimiter::clear($emailKey);
    }

    public function normalize(string $code): ?string
    {
        $clean = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
        if (strlen($clean) !== 12) {
            return null;
        }

        return substr($clean, 0, 4).'-'.substr($clean, 4, 4).'-'.substr($clean, 8, 4);
    }

    private function randomCode(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $chars = '';
        for ($i = 0; $i < 12; $i++) {
            $chars .= self::ALPHABET[random_int(0, $max)];
        }

        return substr($chars, 0, 4).'-'.substr($chars, 4, 4).'-'.substr($chars, 8, 4);
    }
}
