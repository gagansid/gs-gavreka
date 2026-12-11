<?php

namespace App\Services\Payments;

use App\Contracts\Payable;
use App\Models\ClientPaymentTransaction;
use App\Models\PaymentGateway;
use App\Support\Brand;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Reusable domain-agnostic coordinator for initiating multi-gateway checkouts and
 * verifying webhooks for any model implementing App\Contracts\Payable — without
 * requiring the B2B Client Projects module to be enabled.
 */
class PayableCheckoutService
{
    public function __construct(private PaymentGatewayRegistry $registry) {}

    public static function isTrustedCheckoutUrl(?string $url, string $driver): bool
    {
        if ($url === null || trim($url) === '') {
            return false;
        }

        $parts = parse_url(trim($url));
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '') {
            return false;
        }

        $allowedSuffixes = match ($driver) {
            PaymentGateway::DRIVER_MIDTRANS => ['midtrans.com', 'veritrans.co.id'],
            PaymentGateway::DRIVER_XENDIT => ['xendit.co'],
            PaymentGateway::DRIVER_TRIPAY => ['tripay.co.id'],
            PaymentGateway::DRIVER_DUITKU => ['duitku.com'],
            default => [],
        };

        foreach ($allowedSuffixes as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return true;
            }
        }

        return false;
    }

    public static function generateOrderId(string $mode): string
    {
        return sprintf(
            '%s-%s-%s-%s',
            Brand::codePrefix(),
            $mode === PaymentGateway::MODE_PRODUCTION ? 'LV' : 'SB',
            now('UTC')->format('YmdHis'),
            strtoupper(Str::random(6)),
        );
    }

    /**
     * @return Collection<int, PaymentGateway>
     */
    public function activeGatewaysForCurrency(string $currency): Collection
    {
        $normalized = Money::normalizeCurrency($currency);

        return PaymentGateway::query()
            ->active()
            ->get()
            ->filter(fn (PaymentGateway $gw): bool => $gw->supportsCurrency($normalized))
            ->values();
    }

    /**
     * Initiates a checkout session for any Payable entity with full gateway & HTTPS host validation.
     *
     * @param  array{return_url: string, webhook_url?: string}  $urls
     * @return array{
     *   order_id: string,
     *   driver: string,
     *   mode: string,
     *   amount: int,
     *   currency: string,
     *   is_manual: bool,
     *   checkout_url: ?string,
     *   snap_token: ?string,
     *   provider_reference: ?string,
     *   expires_at: ?Carbon,
     *   manual_details: ?array<string, mixed>,
     *   summary: array<string, mixed>
     * }
     */
    public function createCheckout(
        Payable $payable,
        PaymentGateway $gateway,
        array $urls,
        ?string $orderId = null,
    ): array {
        if (! $gateway->is_active || $gateway->trashed()) {
            throw ValidationException::withMessages([
                'payment_gateway_id' => __('client.gateway_inactive_error'),
            ]);
        }

        $currency = Money::normalizeCurrency($payable->getPayableCurrency());
        if (! $gateway->supportsCurrency($currency)) {
            throw ValidationException::withMessages([
                'payment_gateway_id' => __('client.gateway_currency_unsupported', ['currency' => $currency]),
            ]);
        }

        $amount = $payable->getPayableAmount();
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => __('client.payment_term_amount_required'),
            ]);
        }

        $mode = $gateway->mode;
        $resolvedOrderId = $orderId ?: self::generateOrderId($mode);

        if ($gateway->isManual()) {
            return [
                'order_id' => $resolvedOrderId,
                'driver' => $gateway->driver,
                'mode' => $mode,
                'amount' => $amount,
                'currency' => $currency,
                'is_manual' => true,
                'checkout_url' => null,
                'snap_token' => null,
                'provider_reference' => $resolvedOrderId,
                'expires_at' => null,
                'manual_details' => $gateway->manualTransferDetails(),
                'summary' => ['manual_transfer' => true, 'mode' => $mode],
            ];
        }

        if (! $gateway->hasRequiredCredentialsFor($mode)) {
            throw ValidationException::withMessages([
                'payment_gateway_id' => __('client.gateway_credentials_incomplete'),
            ]);
        }

        $txEnvelope = new ClientPaymentTransaction;
        $txEnvelope->forceFill([
            'payment_gateway_id' => $gateway->id,
            'order_id' => $resolvedOrderId,
            'driver' => $gateway->driver,
            'mode' => $mode,
            'amount' => $amount,
            'currency' => $currency,
            'status' => ClientPaymentTransaction::STATUS_PENDING,
        ]);

        $driver = $this->registry->driver($gateway->driver);
        $resolvedUrls = [
            'return_url' => $urls['return_url'],
            'webhook_url' => $urls['webhook_url'] ?? $gateway->webhookUrl(),
        ];

        $result = $driver->createCheckout($gateway, $payable, $txEnvelope, $resolvedUrls);

        if (filled($result['checkout_url']) && ! self::isTrustedCheckoutUrl((string) $result['checkout_url'], $gateway->driver)) {
            throw new RuntimeException('Untrusted checkout URL returned by gateway.');
        }

        return [
            'order_id' => $resolvedOrderId,
            'driver' => $gateway->driver,
            'mode' => $mode,
            'amount' => $amount,
            'currency' => $currency,
            'is_manual' => (bool) $result['is_manual'],
            'checkout_url' => $result['checkout_url'],
            'snap_token' => $result['snap_token'],
            'provider_reference' => $result['provider_reference'],
            'expires_at' => $result['expires_at'],
            'manual_details' => $result['manual_details'],
            'summary' => $result['summary'],
        ];
    }

    /**
     * Verifies a webhook request cryptographically and validates amount, currency, and mode against expected values.
     *
     * @return array{
     *   valid: bool,
     *   http_status: int,
     *   status: string,
     *   order_id: ?string,
     *   provider_reference: ?string,
     *   channel: ?string,
     *   mode: ?string,
     *   event_type: ?string,
     *   sanitized_payload: array<string, mixed>,
     *   error: ?string
     * }
     */
    public function verifyWebhookForExpectedOrder(
        PaymentGateway $gateway,
        Request $request,
        int $expectedAmount,
        string $expectedCurrency,
        ?string $expectedMode = null,
    ): array {
        $driver = $this->registry->driver($gateway->driver);
        $parsed = $driver->verifyAndParseWebhook($gateway, $request);

        if (! $parsed['signature_valid']) {
            return [
                'valid' => false,
                'http_status' => 401,
                'status' => ClientPaymentTransaction::STATUS_FAILED,
                'order_id' => $parsed['order_id'],
                'provider_reference' => $parsed['provider_reference'],
                'channel' => $parsed['channel'],
                'mode' => $parsed['mode'],
                'event_type' => $parsed['event_type'],
                'sanitized_payload' => $parsed['sanitized_payload'],
                'error' => $parsed['error'] ?: 'Invalid webhook signature.',
            ];
        }

        $targetMode = $expectedMode ?? $gateway->mode;
        $modeMismatch = $parsed['mode'] === null || $parsed['mode'] !== $targetMode;
        $amountMismatch = $parsed['amount'] === null || (int) $parsed['amount'] !== $expectedAmount;
        $currencyMismatch = strtoupper((string) $parsed['currency']) !== strtoupper($expectedCurrency);

        if ($modeMismatch || $amountMismatch || $currencyMismatch) {
            return [
                'valid' => false,
                'http_status' => 422,
                'status' => ClientPaymentTransaction::STATUS_FAILED,
                'order_id' => $parsed['order_id'],
                'provider_reference' => $parsed['provider_reference'],
                'channel' => $parsed['channel'],
                'mode' => $parsed['mode'],
                'event_type' => $parsed['event_type'],
                'sanitized_payload' => $parsed['sanitized_payload'],
                'error' => 'Mode, amount, or currency mismatch.',
            ];
        }

        return [
            'valid' => true,
            'http_status' => 200,
            'status' => $parsed['status'],
            'order_id' => $parsed['order_id'],
            'provider_reference' => $parsed['provider_reference'],
            'channel' => $parsed['channel'],
            'mode' => $parsed['mode'],
            'event_type' => $parsed['event_type'],
            'sanitized_payload' => $parsed['sanitized_payload'],
            'error' => null,
        ];
    }
}
