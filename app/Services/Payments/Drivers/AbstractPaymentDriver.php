<?php

namespace App\Services\Payments\Drivers;

use App\Services\Payments\Contracts\PaymentGatewayDriver;

abstract class AbstractPaymentDriver implements PaymentGatewayDriver
{
    /**
     * Recursively redacts secret/signature keys from payloads before logging.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function sanitizePayload(array $payload): array
    {
        $clean = [];
        foreach ($payload as $key => $value) {
            if (is_string($key) && preg_match('/signature|secret|token|password|server_key|api_key|private_key|authorization|card_number|cvv/i', $key)) {
                $clean[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $clean[$key] = $this->sanitizePayload($value);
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
