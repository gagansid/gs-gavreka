<?php

namespace App\Services\Payments\Drivers;

use App\Services\Payments\Contracts\PaymentGatewayDriver;

abstract class AbstractPaymentDriver implements PaymentGatewayDriver
{
    private const MAX_SANITIZE_DEPTH = 5;

    private const MAX_SANITIZE_KEYS = 100;

    /**
     * Recursively redacts secret/signature keys from payloads before logging,
     * with depth and key-count caps to prevent webhook log bloat.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function sanitizePayload(array $payload, int $depth = 0): array
    {
        if ($depth >= self::MAX_SANITIZE_DEPTH) {
            return ['_truncated' => true];
        }

        $clean = [];
        $count = 0;
        foreach ($payload as $key => $value) {
            if ($count >= self::MAX_SANITIZE_KEYS) {
                $clean['_truncated'] = true;
                break;
            }
            $count++;

            if (is_string($key) && preg_match('/signature|secret|token|password|server_key|api_key|private_key|authorization|card_number|cvv/i', $key)) {
                $clean[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $clean[$key] = $this->sanitizePayload($value, $depth + 1);
            } elseif (is_scalar($value) || $value === null) {
                $clean[$key] = is_string($value) ? mb_substr($value, 0, 500) : $value;
            }
        }

        return $clean;
    }

    protected function normalizeLocale(string $locale): string
    {
        return strtolower($locale) === 'en' ? 'en' : 'id';
    }
}
