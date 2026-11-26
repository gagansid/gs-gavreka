<?php

namespace App\Services\Payments\Drivers;

use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class XenditDriver extends AbstractPaymentDriver
{
    public const INVOICES_URL = 'https://api.xendit.co/v2/invoices';

    public const BALANCE_URL = 'https://api.xendit.co/balance';

    public function driverCode(): string
    {
        return PaymentGateway::DRIVER_XENDIT;
    }

    public function requiredFieldsFor(string $mode): array
    {
        $prefix = $mode === PaymentGateway::MODE_PRODUCTION ? 'production' : 'sandbox';

        return [$prefix.'_server_key', $prefix.'_webhook_secret'];
    }

    public function endpoints(): array
    {
        return [
            PaymentGateway::MODE_SANDBOX => self::INVOICES_URL.' (Test API Key)',
            PaymentGateway::MODE_PRODUCTION => self::INVOICES_URL.' (Live API Key)',
        ];
    }

    public function setupGuide(string $locale, string $webhookUrl, string $returnUrl): array
    {
        $en = $this->normalizeLocale($locale) === 'en';

        return [
            'provider' => 'Xendit (Invoices API v2)',
            'title' => $en ? 'Xendit Setup Guide (Test & Live Mode)' : 'Panduan Cara Setting Xendit (Mode Test & Live)',
            'summary' => $en
                ? 'Configure Xendit Invoices API v2 supporting Virtual Accounts, QRIS, E-Wallets, Retail Outlets, and Credit Cards with separate Test and Live keys.'
                : 'Konfigurasi Xendit Invoices API v2 untuk Virtual Account, QRIS, E-Wallet, Gerai Retail, dan Kartu Kredit dengan key Test & Live terpisah.',
            'prerequisites' => $en
                ? [
                    'Active Xendit account at dashboard.xendit.co.',
                    'Secret API Key with "Invoices (Write)" and "Balance (Read)" permissions.',
                ]
                : [
                    'Akun Xendit aktif di dashboard.xendit.co.',
                    'Secret API Key dengan izin "Invoices (Write)" dan "Balance (Read)".',
                ],
            'sandbox_steps' => $en
                ? [
                    'Sign in to Xendit Dashboard and toggle the top bar to "Test Mode".',
                    'Go to Settings → Developers → API Keys and generate a Test Secret Key (xnd_development_...).',
                    'Go to Settings → Developers → Webhooks and copy the Test "Webhook Verification Token".',
                    'Enter both into the "Sandbox Mode (Test)" tab above and click "Test Sandbox Connection".',
                ]
                : [
                    'Masuk ke Dashboard Xendit lalu aktifkan sakelar "Test Mode" di bilah atas.',
                    'Buka Settings → Developers → API Keys lalu buat Test Secret Key (xnd_development_...).',
                    'Buka Settings → Developers → Webhooks lalu salin "Webhook Verification Token" mode Test.',
                    'Masukkan keduanya pada tab "Mode Sandbox (Uji Coba)" di atas lalu klik "Uji Koneksi Sandbox".',
                ],
            'production_steps' => $en
                ? [
                    'Complete Xendit KYC/business activation until Live Mode is enabled.',
                    'Switch Xendit Dashboard to "Live Mode".',
                    'Generate a Live Secret Key (xnd_production_...) and copy the Live Webhook Verification Token.',
                    'Enter them into the "Production Mode (Live)" tab, click "Test Production Connection", then switch Active Mode to Production.',
                ]
                : [
                    'Selesaikan proses KYC/aktivasi bisnis di Xendit hingga Live Mode aktif.',
                    'Pindahkan Dashboard Xendit ke "Live Mode".',
                    'Buat Live Secret Key (xnd_production_...) dan salin Live Webhook Verification Token.',
                    'Masukkan pada tab "Mode Production (Live)", klik "Uji Koneksi Production", lalu ubah Mode Aktif ke Production.',
                ],
            'field_mapping' => [
                [
                    'provider_field' => 'Public API Key (Optional)',
                    'gavreka_field' => $en ? 'Client Key (Optional)' : 'Client Key (Opsional)',
                    'note' => $en ? 'Optional reference key (xnd_public_...)' : 'Opsional sebagai referensi (xnd_public_...)',
                ],
                [
                    'provider_field' => 'Secret API Key',
                    'gavreka_field' => $en ? 'Server / Secret Key (Required, Encrypted)' : 'Server / Secret Key (Wajib, Terenkripsi)',
                    'note' => $en ? 'xnd_development_... for Sandbox, xnd_production_... for Production' : 'xnd_development_... untuk Sandbox, xnd_production_... untuk Production',
                ],
                [
                    'provider_field' => 'Webhook Verification Token',
                    'gavreka_field' => $en ? 'Webhook Secret (Required, Encrypted)' : 'Webhook Secret (Wajib, Terenkripsi)',
                    'note' => $en ? 'Compared against incoming x-callback-token header using hash_equals' : 'Dicocokkan dengan header x-callback-token secara konstan (hash_equals)',
                ],
            ],
            'webhook_instructions' => $en
                ? [
                    'Open Xendit Dashboard → Settings → Developers → Webhooks (configure separately for Test and Live).',
                    'Under "Invoices paid", paste the Webhook Callback URL: '.$webhookUrl,
                    'Save and click "Test and save" to verify HTTP delivery.',
                    'Return URL (handled automatically per invoice): '.$returnUrl,
                ]
                : [
                    'Buka Dashboard Xendit → Settings → Developers → Webhooks (atur terpisah untuk Test dan Live).',
                    'Pada bagian "Invoices paid", tempelkan Webhook Callback URL: '.$webhookUrl,
                    'Simpan dan klik "Test and save" untuk memastikan endpoint aktif.',
                    'Return URL (dikirim otomatis per invoice): '.$returnUrl,
                ],
            'simulation_steps' => $en
                ? [
                    'Activate the gateway in Sandbox mode.',
                    'From Buyer Portal, click "Pay Now" on an unpaid term and pick this Xendit gateway.',
                    'On the Xendit Test Invoice checkout page, click "Simulate Payment".',
                    'Confirm the webhook updates the term to Paid with the [SANDBOX] badge.',
                ]
                : [
                    'Aktifkan gateway dalam mode Sandbox.',
                    'Dari Portal Buyer, klik "Bayar Sekarang" pada termin belum dibayar lalu pilih gateway Xendit ini.',
                    'Pada halaman Xendit Test Invoice, klik tombol "Simulate Payment".',
                    'Pastikan webhook melunasi termin secara otomatis dengan badge [SANDBOX].',
                ],
            'go_live_checklist' => $en
                ? [
                    'Live Secret Key (xnd_production_...) and Live Webhook Verification Token are filled.',
                    'Live Webhook URL is registered under Xendit Live Mode → Webhooks → Invoices paid.',
                    'Test Production Connection returns success.',
                    'Switch Active Mode to Production and run one live test invoice.',
                ]
                : [
                    'Live Secret Key (xnd_production_...) dan Live Webhook Verification Token sudah terisi.',
                    'Webhook URL Live sudah didaftarkan di Xendit Live Mode → Webhooks → Invoices paid.',
                    'Uji Koneksi Production mengembalikan hasil berhasil.',
                    'Ubah Mode Aktif ke Production lalu uji satu transaksi live nominal kecil.',
                ],
        ];
    }

    public function testConnection(PaymentGateway $gateway, string $mode): array
    {
        $creds = $gateway->credentialsFor($mode);
        $serverKey = $creds['server_key'];

        if (blank($serverKey)) {
            return [
                'ok' => false,
                'message' => __('client.gateway_test_missing_server_key', ['mode' => strtoupper($mode)]),
                'http_status' => null,
            ];
        }

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(10)
                ->get(self::BALANCE_URL);

            $status = $response->status();
            if ($response->successful()) {
                return [
                    'ok' => true,
                    'message' => __('client.gateway_test_success', ['provider' => 'Xendit', 'mode' => strtoupper($mode)]),
                    'http_status' => $status,
                ];
            }

            if (in_array($status, [401, 403], true)) {
                return [
                    'ok' => false,
                    'message' => __('client.gateway_test_unauthorized', ['provider' => 'Xendit', 'mode' => strtoupper($mode)]),
                    'http_status' => $status,
                ];
            }

            return [
                'ok' => false,
                'message' => __('client.gateway_test_http_error', ['provider' => 'Xendit', 'status' => $status]),
                'http_status' => $status,
            ];
        } catch (\Throwable) {
            return [
                'ok' => false,
                'message' => __('client.gateway_test_network_error', ['provider' => 'Xendit']),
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
        $serverKey = (string) ($creds['server_key'] ?? '');
        $project = $term->project;
        $buyerUser = $project?->buyerProfile?->user;

        $apiAmount = $tx->currency === 'USD'
            ? round($tx->amount / 100, 2)
            : (int) $tx->amount;

        $payload = array_filter([
            'external_id' => $tx->order_id,
            'amount' => $apiAmount,
            'currency' => $tx->currency,
            'description' => $term->invoice_number.' — '.$term->title,
            'payer_email' => $buyerUser?->email,
            'success_redirect_url' => $urls['return_url'],
            'failure_redirect_url' => $urls['return_url'],
            'invoice_duration' => 86400,
        ], fn (mixed $v): bool => $v !== null);

        $response = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->asJson()
            ->timeout(15)
            ->post(self::INVOICES_URL, $payload);

        if (! $response->successful()) {
            $err = (string) ($response->json('message') ?? 'HTTP '.$response->status());
            throw new \RuntimeException('Xendit checkout failed: '.$err);
        }

        $data = (array) $response->json();
        $expiresAt = filled($data['expiry_date'] ?? null)
            ? Carbon::parse((string) $data['expiry_date'])->utc()
            : now('UTC')->addHours(24);

        return [
            'checkout_url' => filled($data['invoice_url'] ?? null) ? (string) $data['invoice_url'] : null,
            'snap_token' => null,
            'provider_reference' => filled($data['id'] ?? null) ? (string) $data['id'] : $tx->order_id,
            'expires_at' => $expiresAt,
            'summary' => $this->sanitizePayload([
                'http_status' => $response->status(),
                'invoice_id' => $data['id'] ?? null,
                'status' => $data['status'] ?? null,
                'mode' => $tx->mode,
            ]),
            'is_manual' => false,
            'manual_details' => null,
        ];
    }

    public function verifyAndParseWebhook(PaymentGateway $gateway, Request $request): array
    {
        $payload = $request->all();
        $callbackToken = trim((string) $request->header('x-callback-token', ''));

        $matchedMode = null;
        if ($callbackToken !== '') {
            $modesToCheck = $gateway->mode === PaymentGateway::MODE_PRODUCTION
                ? [PaymentGateway::MODE_PRODUCTION, PaymentGateway::MODE_SANDBOX]
                : [PaymentGateway::MODE_SANDBOX, PaymentGateway::MODE_PRODUCTION];

            foreach ($modesToCheck as $candidateMode) {
                $expectedToken = $gateway->credentialsFor($candidateMode)['webhook_secret'];
                if (blank($expectedToken)) {
                    continue;
                }
                if (hash_equals($expectedToken, $callbackToken)) {
                    $matchedMode = $candidateMode;
                    break;
                }
            }
        }

        $rawStatus = strtoupper(trim((string) ($payload['status'] ?? '')));
        $normalizedStatus = match ($rawStatus) {
            'PAID', 'SETTLED' => ClientPaymentTransaction::STATUS_PAID,
            'EXPIRED' => ClientPaymentTransaction::STATUS_EXPIRED,
            'PENDING' => ClientPaymentTransaction::STATUS_PENDING,
            default => ClientPaymentTransaction::STATUS_FAILED,
        };

        $currency = strtoupper(trim((string) ($payload['currency'] ?? 'IDR')));
        $rawAmount = $payload['paid_amount'] ?? $payload['amount'] ?? null;
        $parsedAmount = null;
        if (is_numeric($rawAmount)) {
            $parsedAmount = $currency === 'USD'
                ? (int) round((float) $rawAmount * 100)
                : (int) round((float) $rawAmount);
        }

        $channel = $payload['payment_channel'] ?? $payload['payment_method'] ?? null;

        return [
            'signature_valid' => $matchedMode !== null,
            'order_id' => filled($payload['external_id'] ?? null) ? trim((string) $payload['external_id']) : null,
            'status' => $normalizedStatus,
            'amount' => $parsedAmount,
            'currency' => $currency,
            'channel' => filled($channel) ? (string) $channel : null,
            'provider_reference' => filled($payload['id'] ?? null) ? (string) $payload['id'] : null,
            'mode' => $matchedMode,
            'event_type' => $rawStatus !== '' ? strtolower($rawStatus) : 'invoice_callback',
            'sanitized_payload' => $this->sanitizePayload($payload),
            'error' => $matchedMode === null ? 'Invalid Xendit x-callback-token header.' : null,
        ];
    }
}
