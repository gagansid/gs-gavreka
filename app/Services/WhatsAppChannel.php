<?php

namespace App\Services;

use App\Models\User;
use App\Support\Seo;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends WhatsApp OTP and test messages through either the official Meta WhatsApp Cloud API
 * or a configured HTTP gateway (Fonnte, Wablas, WAHA, or custom JSON webhook).
 * Fail-closed when unconfigured; tokens and OTP codes are never written to logs.
 */
class WhatsAppChannel
{
    public const PROVIDERS = ['none', 'meta', 'http'];

    public const HTTP_PRESETS = ['fonnte', 'wablas', 'waha', 'generic'];

    public function available(): bool
    {
        $settings = app(SiteSettings::class);
        $provider = (string) $settings->get('whatsapp_provider', 'none');
        $token = (string) $settings->get('whatsapp_token', '');

        if ($token === '') {
            return false;
        }

        if ($provider === 'meta') {
            return filled($settings->get('whatsapp_meta_phone_id'));
        }

        if ($provider === 'http') {
            $url = (string) $settings->get('whatsapp_gateway_url', '');

            return $this->isValidEndpoint($url);
        }

        return false;
    }

    public function sendVerificationCode(User $user, string $phone, string $code, int $ttlMinutes): bool
    {
        $locale = in_array($user->locale, array_keys(config('gavreka.locales', [])), true) ? $user->locale : config('app.locale');
        $brand = Seo::siteName();
        $message = __('security.whatsapp_otp_message', [
            'brand' => $brand,
            'code' => $code,
            'minutes' => $ttlMinutes,
        ], $locale);

        return $this->deliver($phone, $message, $code, $locale);
    }

    public function sendTest(string $phone): bool
    {
        $normalized = User::normalizePhone($phone);
        if ($normalized === null || ! $this->available()) {
            return false;
        }

        $message = __('security.whatsapp_test_message', ['brand' => Seo::siteName()]);

        return $this->deliver($normalized, $message);
    }

    /**
     * Send an outbound WhatsApp message through the configured provider (Meta Cloud API or HTTP gateway).
     * Never writes tokens or message secrets to logs.
     */
    public function sendMessage(string $phone, string $message, ?string $locale = null): bool
    {
        $normalized = User::normalizePhone($phone);
        if ($normalized === null || trim($message) === '' || ! $this->available()) {
            return false;
        }

        return $this->deliver($normalized, $message, null, $locale);
    }

    private function deliver(string $phone, string $message, ?string $otpCode = null, ?string $locale = null): bool
    {
        if (! $this->available()) {
            return false;
        }

        $settings = app(SiteSettings::class);
        $provider = (string) $settings->get('whatsapp_provider', 'none');
        $token = (string) $settings->get('whatsapp_token', '');

        try {
            if ($provider === 'meta') {
                return $this->sendViaMeta($settings, $token, $phone, $message, $otpCode, $locale);
            }

            if ($provider === 'http') {
                return $this->sendViaHttpGateway($settings, $token, $phone, $message, $otpCode);
            }
        } catch (\Throwable $e) {
            Log::channel('operations')->warning('WhatsApp delivery failed', [
                'provider' => $provider,
                'error' => class_basename($e),
            ]);
        }

        return false;
    }

    private function sendViaMeta(SiteSettings $settings, string $token, string $phone, string $message, ?string $otpCode, ?string $locale): bool
    {
        $phoneId = preg_replace('/[^0-9]/', '', (string) $settings->get('whatsapp_meta_phone_id', ''));
        $rawVersion = trim((string) $settings->get('whatsapp_meta_version', 'v21.0'));
        $version = preg_match('/^v\d+\.\d+$/', $rawVersion) === 1 ? $rawVersion : 'v21.0';
        $template = trim((string) $settings->get('whatsapp_meta_template', ''));
        $recipient = ltrim($phone, '+');

        if ($phoneId === '' || $recipient === '') {
            return false;
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $recipient,
        ];

        if ($template !== '' && $otpCode !== null) {
            $payload['type'] = 'template';
            $payload['template'] = [
                'name' => $template,
                'language' => ['code' => $locale === 'en' ? 'en_US' : 'id'],
                'components' => [
                    [
                        'type' => 'body',
                        'parameters' => [['type' => 'text', 'text' => $otpCode]],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'url',
                        'index' => '0',
                        'parameters' => [['type' => 'text', 'text' => $otpCode]],
                    ],
                ],
            ];
        } else {
            $payload['type'] = 'text';
            $payload['text'] = ['preview_url' => false, 'body' => $message];
        }

        $response = Http::withToken($token)
            ->acceptJson()
            ->withoutRedirecting()
            ->connectTimeout(5)
            ->timeout(10)
            ->post("https://graph.facebook.com/{$version}/{$phoneId}/messages", $payload);

        return $response->successful();
    }

    private function sendViaHttpGateway(SiteSettings $settings, string $token, string $phone, string $message, ?string $otpCode): bool
    {
        $url = trim((string) $settings->get('whatsapp_gateway_url', ''));
        $validated = $this->resolveValidatedEndpoint($url);
        if (! $validated['valid']) {
            return false;
        }

        $preset = (string) $settings->get('whatsapp_gateway_preset', 'fonnte');
        $digits = ltrim($phone, '+');

        $request = Http::acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(10);
        if ($validated['curl_resolve'] !== [] && defined('CURLOPT_RESOLVE')) {
            $request = $request->withOptions([
                'curl' => [CURLOPT_RESOLVE => $validated['curl_resolve']],
            ]);
        }

        $response = match ($preset) {
            'fonnte' => $request->withHeaders(['Authorization' => $token])->post($url, [
                'target' => $digits,
                'message' => $message,
            ]),
            'wablas' => $request->withHeaders(['Authorization' => $token])->post($url, [
                'phone' => $digits,
                'message' => $message,
            ]),
            'waha' => $request->withHeaders(['X-Api-Key' => $token])->post($url, [
                'session' => trim((string) $settings->get('whatsapp_waha_session', 'default')) ?: 'default',
                'chatId' => $digits.'@c.us',
                'text' => $message,
            ]),
            default => $request->withToken($token)->post($url, array_filter([
                'phone' => $phone,
                'message' => $message,
                'code' => $otpCode,
            ], fn ($v) => $v !== null)),
        };

        return $response->successful();
    }

    public function isValidEndpoint(string $url): bool
    {
        return $this->resolveValidatedEndpoint($url)['valid'];
    }

    /**
     * Validates the outbound WhatsApp HTTP gateway URL and returns pinned DNS resolution entries
     * (`host:port:ip`) for `CURLOPT_RESOLVE` so cURL cannot fall victim to DNS rebinding (TOCTOU).
     *
     * @return array{valid: bool, curl_resolve: list<string>}
     */
    public function resolveValidatedEndpoint(string $url): array
    {
        $invalid = ['valid' => false, 'curl_resolve' => []];

        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return $invalid;
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            return $invalid;
        }

        // Reject embedded credentials in gateway URLs.
        if (isset($parts['user']) || isset($parts['pass'])) {
            return $invalid;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), " \t\n\r\0\x0B[]"));
        if ($host === '' || ! in_array($scheme, ['http', 'https'], true)) {
            return $invalid;
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);
        if ($port < 1 || $port > 65535) {
            return $invalid;
        }

        $allowedHosts = (array) config('gavreka.whatsapp_allowed_hosts', []);
        $explicitlyAllowed = in_array($host, $allowedHosts, true);

        if (app()->isProduction() && $scheme !== 'https' && ! $explicitlyAllowed) {
            return $invalid;
        }

        if ($explicitlyAllowed) {
            return ['valid' => true, 'curl_resolve' => []];
        }

        // Reject loopback, link-local, metadata, and private/internal hostnames (SSRF defense).
        if (
            $host === 'localhost'
            || $host === 'metadata'
            || $host === 'metadata.google.internal'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || str_ends_with($host, '.home.arpa')
        ) {
            return $invalid;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $publicIp = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;

            return $publicIp ? ['valid' => true, 'curl_resolve' => []] : $invalid;
        }

        $pinnedIp = null;
        $ipv4s = @gethostbynamel($host);
        if (is_array($ipv4s)) {
            foreach ($ipv4s as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    return $invalid;
                }
                $pinnedIp ??= $ip;
            }
        }

        $aaaaRecords = @dns_get_record($host, DNS_AAAA);
        if (is_array($aaaaRecords)) {
            foreach ($aaaaRecords as $record) {
                $ipv6 = (string) ($record['ipv6'] ?? '');
                if ($ipv6 !== '' && filter_var($ipv6, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    return $invalid;
                }
                if ($pinnedIp === null && $ipv6 !== '') {
                    $pinnedIp = '['.$ipv6.']';
                }
            }
        }

        if ($pinnedIp === null && app()->isProduction()) {
            return $invalid;
        }

        return [
            'valid' => true,
            'curl_resolve' => $pinnedIp !== null ? ["{$host}:{$port}:{$pinnedIp}"] : [],
        ];
    }
}
