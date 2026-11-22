<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class Turnstile
{
    public function __construct(private SiteSettings $settings) {}

    public function enabled(string $surface): bool
    {
        return in_array($surface, ['login', 'contact'], true)
            && (bool) $this->settings->get('turnstile_'.$surface.'_enabled', false);
    }

    public function siteKey(): string
    {
        return (string) $this->settings->get('turnstile_site_key', '');
    }

    public static function hostnames(string $value): array
    {
        return array_values(array_unique(preg_split('/[\s,]+/', strtolower(trim($value)), -1, PREG_SPLIT_NO_EMPTY)));
    }

    public function verify(string $surface, #[\SensitiveParameter] mixed $token, string $field): void
    {
        if (! $this->enabled($surface)) {
            return;
        }

        $fail = fn () => throw ValidationException::withMessages([$field => __('turnstile.failed')]);
        $secret = $this->settings->get('turnstile_secret_key');
        $hosts = self::hostnames((string) $this->settings->get('turnstile_hostnames', ''));
        if (! is_string($token) || blank($token) || strlen($token) > 2048 || blank($secret) || blank($this->siteKey()) || ! $hosts) {
            $fail();
        }

        try {
            // No retries: tokens are single-use. Never report HTTP exceptions containing credentials.
            $response = Http::asForm()->acceptJson()->connectTimeout(3)->timeout(8)->post(
                'https://challenges.cloudflare.com/turnstile/v0/siteverify',
                ['secret' => $secret, 'response' => $token],
            );
            $result = $response->json();
        } catch (\Throwable) {
            $fail();
        }

        if (! $response->successful() || ! is_array($result)
            || ($result['success'] ?? false) !== true
            || ($result['action'] ?? '') !== $surface
            || ! in_array(strtolower((string) ($result['hostname'] ?? '')), $hosts, true)) {
            $fail();
        }
    }
}
