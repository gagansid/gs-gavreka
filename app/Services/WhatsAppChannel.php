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
        $version = preg_replace('/[^a-zA-Z0-9.]/', '', (string) $settings->get('whatsapp_meta_version', 'v21.0')) ?: 'v21.0';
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
            ->connectTimeout(5)
            ->timeout(10)
            ->post("https://graph.facebook.com/{$version}/{$phoneId}/messages", $payload);

        return $response->successful();
    }

    private function sendViaHttpGateway(SiteSettings $settings, string $token, string $phone, string $message, ?string $otpCode): bool
    {
        $url = trim((string) $settings->get('whatsapp_gateway_url', ''));
        if (! $this->isValidEndpoint($url)) {
            return false;
        }

        $preset = (string) $settings->get('whatsapp_gateway_preset', 'fonnte');
        $digits = ltrim($phone, '+');

        $request = Http::acceptJson()->connectTimeout(5)->timeout(10);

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

    private function isValidEndpoint(string $url): bool
    {
        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }
}
