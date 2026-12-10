<?php

namespace App\Services\Payments\Drivers;

use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class TripayDriver extends AbstractPaymentDriver
{
    public const SANDBOX_CREATE_URL = 'https://tripay.co.id/api-sandbox/transaction/create';

    public const PRODUCTION_CREATE_URL = 'https://tripay.co.id/api/transaction/create';

    public const SANDBOX_CHANNELS_URL = 'https://tripay.co.id/api-sandbox/merchant/payment-channel';

    public const PRODUCTION_CHANNELS_URL = 'https://tripay.co.id/api/merchant/payment-channel';

    public function driverCode(): string
    {
        return PaymentGateway::DRIVER_TRIPAY;
    }

    public function requiredFieldsFor(string $mode): array
    {
        $prefix = $mode === PaymentGateway::MODE_PRODUCTION ? 'production' : 'sandbox';

        return [$prefix.'_merchant_id', $prefix.'_client_key', $prefix.'_server_key'];
    }

    public function endpoints(): array
    {
        return [
            PaymentGateway::MODE_SANDBOX => self::SANDBOX_CREATE_URL,
            PaymentGateway::MODE_PRODUCTION => self::PRODUCTION_CREATE_URL,
        ];
    }

    public function setupGuide(string $locale, string $webhookUrl, string $returnUrl): array
    {
        $en = $this->normalizeLocale($locale) === 'en';

        return [
            'provider' => 'Tripay (Closed Payment API)',
            'title' => $en ? 'Tripay Setup Guide (Sandbox & Production)' : 'Panduan Cara Setting Tripay (Sandbox & Production)',
            'summary' => $en
                ? 'Configure Tripay Closed Payment API with Bearer API Key and HMAC-SHA256 Private Key signing.'
                : 'Konfigurasi Tripay Closed Payment API menggunakan Bearer API Key dan tanda tangan HMAC-SHA256 Private Key.',
            'prerequisites' => $en
                ? [
                    'Active Tripay Merchant account (tripay.co.id).',
                    'Server IP whitelisted inside Tripay Merchant → Options if IP whitelist is enabled.',
                ]
                : [
                    'Akun Merchant Tripay aktif di tripay.co.id.',
                    'IP server sudah didaftarkan di Whitelist Tripay Merchant → Opsi bila diaktifkan.',
                ],
            'sandbox_steps' => $en
                ? [
                    'Log in to tripay.co.id/simulator (Sandbox Dashboard) and open Merchant → Detail.',
                    'Copy Sandbox Merchant Code, API Key, and Private Key.',
                    'Paste them into the "Sandbox Mode (Test)" tab above and click "Test Sandbox Connection".',
                ]
                : [
                    'Masuk ke Dashboard Sandbox Tripay (tripay.co.id/simulator) lalu buka Merchant → Detail.',
                    'Salin Kode Merchant, API Key, dan Private Key Sandbox.',
                    'Tempelkan ke tab "Mode Sandbox (Uji Coba)" di atas lalu klik "Uji Koneksi Sandbox".',
                ],
            'production_steps' => $en
                ? [
                    'Switch to Tripay Production Dashboard and open your verified Merchant detail page.',
                    'Copy Production Merchant Code, API Key, and Private Key.',
                    'Paste them into the "Production Mode (Live)" tab, click "Test Production Connection", then switch Active Mode to Production.',
                ]
                : [
                    'Buka Dashboard Production Tripay pada halaman detail Merchant terverifikasi.',
                    'Salin Kode Merchant, API Key, dan Private Key Production.',
                    'Tempelkan ke tab "Mode Production (Live)", klik "Uji Koneksi Production", lalu ubah Mode Aktif ke Production.',
                ],
            'field_mapping' => [
                [
                    'provider_field' => 'Kode Merchant (Merchant Code)',
                    'gavreka_field' => $en ? 'Merchant ID (Required)' : 'Merchant ID (Wajib)',
                    'note' => $en ? 'Used to sign HMAC-SHA256 transaction creation requests' : 'Dipakai pada perhitungan signature HMAC-SHA256 transaksi',
                ],
                [
                    'provider_field' => 'API Key',
                    'gavreka_field' => $en ? 'Client Key (Required)' : 'Client Key (Wajib)',
                    'note' => $en ? 'Sent as Authorization: Bearer header' : 'Dikirim sebagai header Authorization: Bearer',
                ],
                [
                    'provider_field' => 'Private Key',
                    'gavreka_field' => $en ? 'Server / Secret Key (Required, Encrypted)' : 'Server / Secret Key (Wajib, Terenkripsi)',
                    'note' => $en ? 'Used for HMAC-SHA256 request signing and X-Callback-Signature verification' : 'Dipakai untuk signature pembuatan transaksi & verifikasi X-Callback-Signature',
                ],
            ],
            'webhook_instructions' => $en
                ? [
                    'In Tripay Merchant settings (Sandbox & Production separately), open Opsi → Edit Merchant.',
                    'Paste the Webhook Callback URL into "URL Callback": '.$webhookUrl,
                    'Return URL (sent per transaction): '.$returnUrl,
                ]
                : [
                    'Di pengaturan Merchant Tripay (Sandbox & Production terpisah), buka Opsi → Edit Merchant.',
                    'Tempelkan Webhook Callback URL ke kolom "URL Callback": '.$webhookUrl,
                    'Return URL (dikirim per transaksi): '.$returnUrl,
                ],
            'simulation_steps' => $en
                ? [
                    'Create a Sandbox checkout from Buyer Portal using this Tripay gateway.',
                    'Open Tripay Sandbox Callback Tester / Simulator and mark the reference as PAID.',
                    'Verify the term is marked Paid with the [SANDBOX] badge.',
                ]
                : [
                    'Buat transaksi uji coba dari Portal Buyer memakai gateway Tripay ini.',
                    'Buka Simulator / Callback Tester Sandbox Tripay lalu tandai referensi sebagai PAID.',
                    'Pastikan termin otomatis Lunas dengan badge [SANDBOX].',
                ],
            'go_live_checklist' => $en
                ? [
                    'Production Merchant Code, API Key, and Private Key are saved and tested.',
                    'Production Callback URL is saved in Tripay Production Merchant settings.',
                    'Server outbound IP is whitelisted in Tripay Production.',
                ]
                : [
                    'Kode Merchant, API Key, dan Private Key Production tersimpan dan lulus uji koneksi.',
                    'URL Callback Production sudah disimpan di pengaturan Merchant Tripay Production.',
                    'IP server sudah masuk daftar whitelist Tripay Production.',
                ],
        ];
    }

    public function testConnection(PaymentGateway $gateway, string $mode): array
    {
        $creds = $gateway->credentialsFor($mode);
        if (blank($creds['client_key']) || blank($creds['server_key']) || blank($creds['merchant_id'])) {
            return [
                'ok' => false,
                'message' => __('client.gateway_test_missing_credentials', ['mode' => strtoupper($mode)]),
                'http_status' => null,
            ];
        }

        $url = $mode === PaymentGateway::MODE_PRODUCTION ? self::PRODUCTION_CHANNELS_URL : self::SANDBOX_CHANNELS_URL;

        try {
            $response = Http::withToken((string) $creds['client_key'])
                ->acceptJson()
                ->timeout(10)
                ->get($url);

            $status = $response->status();
            if ($response->successful() && (bool) ($response->json('success') ?? true)) {
                return [
                    'ok' => true,
                    'message' => __('client.gateway_test_success', ['provider' => 'Tripay', 'mode' => strtoupper($mode)]),
                    'http_status' => $status,
                ];
            }

            if (in_array($status, [401, 403], true)) {
                return [
                    'ok' => false,
                    'message' => __('client.gateway_test_unauthorized', ['provider' => 'Tripay', 'mode' => strtoupper($mode)]),
                    'http_status' => $status,
                ];
            }

            return [
                'ok' => false,
                'message' => __('client.gateway_test_http_error', ['provider' => 'Tripay', 'status' => $status]),
                'http_status' => $status,
            ];
        } catch (\Throwable) {
            return [
                'ok' => false,
                'message' => __('client.gateway_test_network_error', ['provider' => 'Tripay']),
                'http_status' => null,
            ];
        }
    }

    public function createCheckout(
        PaymentGateway $gateway,
        ClientPaymentTerm $term,
        ClientPaymentTransaction $tx,
        array $urls,
    ): array {
        $creds = $gateway->credentialsFor($tx->mode);
        $merchantCode = (string) ($creds['merchant_id'] ?? '');
        $apiKey = (string) ($creds['client_key'] ?? '');
        $privateKey = (string) ($creds['server_key'] ?? '');
        $endpoint = $this->endpoints()[$tx->mode] ?? self::SANDBOX_CREATE_URL;

        $project = $term->project;
        $buyerUser = $project?->buyerProfile?->user;
        $channels = (array) ($gateway->enabled_channels ?? []);
        $method = match ($channels[0] ?? 'qris') {
            'va' => 'BRIVA',
            'ewallet' => 'OVO',
            'retail' => 'ALFAMART',
            default => 'QRIS',
        };

        $amount = (int) $tx->amount;
        $signature = hash_hmac('sha256', $merchantCode.$tx->order_id.$amount, $privateKey);

        $payload = [
            'method' => $method,
            'merchant_ref' => $tx->order_id,
            'amount' => $amount,
            'customer_name' => $buyerUser?->name ?: 'Client',
            'customer_email' => $buyerUser?->email ?: 'client@example.com',
            'customer_phone' => $project?->buyerProfile?->phone ?: '081234567890',
            'order_items' => [[
                'sku' => $term->invoice_number,
                'name' => $term->title,
                'price' => $amount,
                'quantity' => 1,
            ]],
            'callback_url' => $urls['webhook_url'],
            'return_url' => $urls['return_url'],
            'expired_time' => now('UTC')->addHours(24)->timestamp,
            'signature' => $signature,
        ];

        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->asJson()
            ->timeout(15)
            ->post($endpoint, $payload);

        if (! $response->successful() || ! (bool) ($response->json('success') ?? false)) {
            $err = (string) ($response->json('message') ?? 'HTTP '.$response->status());
            throw new \RuntimeException('Tripay checkout failed: '.$err);
        }

        $data = (array) ($response->json('data') ?? []);
        $expiresAt = is_numeric($data['expired_time'] ?? null)
            ? Carbon::createFromTimestampUTC((int) $data['expired_time'])
            : now('UTC')->addHours(24);

        return [
            'checkout_url' => filled($data['checkout_url'] ?? null) ? (string) $data['checkout_url'] : null,
            'snap_token' => null,
            'provider_reference' => filled($data['reference'] ?? null) ? (string) $data['reference'] : $tx->order_id,
            'expires_at' => $expiresAt,
            'summary' => $this->sanitizePayload([
                'http_status' => $response->status(),
                'reference' => $data['reference'] ?? null,
                'payment_method' => $data['payment_method'] ?? $method,
                'mode' => $tx->mode,
            ]),
            'is_manual' => false,
            'manual_details' => null,
        ];
    }

    public function verifyAndParseWebhook(PaymentGateway $gateway, Request $request): array
    {
        $rawBody = $request->getContent();
        $payload = $request->all();
        $incomingSig = strtolower(trim((string) $request->header('X-Callback-Signature', '')));

        $matchedMode = null;
        if ($incomingSig !== '' && $rawBody !== '') {
            $modesToCheck = $gateway->mode === PaymentGateway::MODE_PRODUCTION
                ? [PaymentGateway::MODE_PRODUCTION, PaymentGateway::MODE_SANDBOX]
                : [PaymentGateway::MODE_SANDBOX, PaymentGateway::MODE_PRODUCTION];

            foreach ($modesToCheck as $candidateMode) {
                $privateKey = $gateway->credentialsFor($candidateMode)['server_key'];
                if (blank($privateKey)) {
                    continue;
                }
                $expected = hash_hmac('sha256', $rawBody, $privateKey);
                if (hash_equals($expected, $incomingSig)) {
                    $matchedMode = $candidateMode;
                    break;
                }
            }
        }

        $rawStatus = strtoupper(trim((string) ($payload['status'] ?? '')));
        $normalizedStatus = match ($rawStatus) {
            'PAID' => ClientPaymentTransaction::STATUS_PAID,
            'EXPIRED' => ClientPaymentTransaction::STATUS_EXPIRED,
            'UNPAID' => ClientPaymentTransaction::STATUS_PENDING,
            'REFUND' => ClientPaymentTransaction::STATUS_REFUNDED,
            default => ClientPaymentTransaction::STATUS_FAILED,
        };

        $parsedAmount = null;
        if (is_numeric($payload['total_amount'] ?? null)) {
            $customerFee = is_numeric($payload['fee_customer'] ?? null) ? (float) $payload['fee_customer'] : 0.0;
            $parsedAmount = (int) round((float) $payload['total_amount'] - $customerFee);
        } elseif (is_numeric($payload['amount_received'] ?? null)) {
            $merchantFee = is_numeric($payload['fee_merchant'] ?? null) ? (float) $payload['fee_merchant'] : 0.0;
            $parsedAmount = (int) round((float) $payload['amount_received'] + $merchantFee);
        }

        return [
            'signature_valid' => $matchedMode !== null,
            'order_id' => filled($payload['merchant_ref'] ?? null) ? trim((string) $payload['merchant_ref']) : null,
            'status' => $normalizedStatus,
            'amount' => $parsedAmount,
            'currency' => 'IDR',
            'channel' => filled($payload['payment_method_code'] ?? $payload['payment_method'] ?? null)
                ? (string) ($payload['payment_method_code'] ?? $payload['payment_method'])
                : null,
            'provider_reference' => filled($payload['reference'] ?? null) ? (string) $payload['reference'] : null,
            'mode' => $matchedMode,
            'event_type' => (string) ($request->header('X-Callback-Event') ?: strtolower($rawStatus ?: 'payment_status')),
            'sanitized_payload' => $this->sanitizePayload($payload),
            'error' => $matchedMode === null ? 'Invalid Tripay HMAC-SHA256 X-Callback-Signature.' : null,
        ];
    }
}
