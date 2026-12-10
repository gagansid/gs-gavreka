<?php

namespace App\Services\Payments\Drivers;

use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class MidtransDriver extends AbstractPaymentDriver
{
    public const SANDBOX_SNAP_URL = 'https://app.sandbox.midtrans.com/snap/v1/transactions';

    public const PRODUCTION_SNAP_URL = 'https://app.midtrans.com/snap/v1/transactions';

    public const SANDBOX_API_BASE = 'https://api.sandbox.midtrans.com';

    public const PRODUCTION_API_BASE = 'https://api.midtrans.com';

    public function driverCode(): string
    {
        return PaymentGateway::DRIVER_MIDTRANS;
    }

    public function requiredFieldsFor(string $mode): array
    {
        $prefix = $mode === PaymentGateway::MODE_PRODUCTION ? 'production' : 'sandbox';

        return [$prefix.'_client_key', $prefix.'_server_key'];
    }

    public function endpoints(): array
    {
        return [
            PaymentGateway::MODE_SANDBOX => self::SANDBOX_SNAP_URL,
            PaymentGateway::MODE_PRODUCTION => self::PRODUCTION_SNAP_URL,
        ];
    }

    public function setupGuide(string $locale, string $webhookUrl, string $returnUrl): array
    {
        $en = $this->normalizeLocale($locale) === 'en';

        return [
            'provider' => 'Midtrans (Snap)',
            'title' => $en ? 'Midtrans Setup Guide (Sandbox & Production)' : 'Panduan Cara Setting Midtrans (Sandbox & Production)',
            'summary' => $en
                ? 'Configure Midtrans Snap for QRIS, Virtual Account, E-Wallet, and Card payments with separate Sandbox and Production credentials.'
                : 'Konfigurasi Midtrans Snap untuk QRIS, Virtual Account, E-Wallet, dan Kartu dengan kredensial Sandbox & Production yang terpisah.',
            'prerequisites' => $en
                ? [
                    'Active Midtrans Merchant account at dashboard.midtrans.com.',
                    'HTTPS enabled on your Gavreka domain for receiving Production webhooks.',
                ]
                : [
                    'Akun Midtrans Merchant aktif di dashboard.midtrans.com.',
                    'Domain Gavreka sudah menggunakan HTTPS untuk menerima webhook mode Production.',
                ],
            'sandbox_steps' => $en
                ? [
                    'Log in to Midtrans Dashboard and switch the top environment selector to "Sandbox".',
                    'Open Settings → Access Keys.',
                    'Copy Merchant ID, Client Key (SB-Mid-client-...), and Server Key (SB-Mid-server-...).',
                    'Paste them into the "Sandbox Mode (Test)" tab above and click "Test Sandbox Connection".',
                ]
                : [
                    'Masuk ke Dashboard Midtrans lalu ubah pilihan environment di kiri atas menjadi "Sandbox".',
                    'Buka menu Settings → Access Keys.',
                    'Salin Merchant ID, Client Key (SB-Mid-client-...), dan Server Key (SB-Mid-server-...).',
                    'Tempelkan pada tab "Mode Sandbox (Uji Coba)" di atas lalu klik "Uji Koneksi Sandbox".',
                ],
            'production_steps' => $en
                ? [
                    'Complete Midtrans business verification until Production mode is approved.',
                    'Switch the Midtrans Dashboard environment selector to "Production".',
                    'Open Settings → Access Keys and copy Production Merchant ID, Client Key (Mid-client-...), and Server Key (Mid-server-...).',
                    'Paste them into the "Production Mode (Live)" tab, click "Test Production Connection", then change Active Mode to Production.',
                ]
                : [
                    'Selesaikan verifikasi legalitas bisnis di Midtrans hingga akun Production disetujui.',
                    'Ubah pilihan environment Dashboard Midtrans ke "Production".',
                    'Buka Settings → Access Keys lalu salin Merchant ID, Client Key (Mid-client-...), dan Server Key (Mid-server-...) Production.',
                    'Tempelkan ke tab "Mode Production (Live)", klik "Uji Koneksi Production", lalu ubah Mode Aktif menjadi Production.',
                ],
            'field_mapping' => [
                [
                    'provider_field' => 'Merchant ID',
                    'gavreka_field' => $en ? 'Merchant ID (Sandbox / Production)' : 'Merchant ID (Sandbox / Production)',
                    'note' => $en ? 'Starts with G... (recommended for reference)' : 'Diawali G... (disarankan diisi sebagai referensi)',
                ],
                [
                    'provider_field' => 'Client Key',
                    'gavreka_field' => $en ? 'Client Key (Required)' : 'Client Key (Wajib)',
                    'note' => $en ? 'SB-Mid-client-... for Sandbox, Mid-client-... for Production' : 'SB-Mid-client-... untuk Sandbox, Mid-client-... untuk Production',
                ],
                [
                    'provider_field' => 'Server Key',
                    'gavreka_field' => $en ? 'Server / Secret Key (Required, Encrypted)' : 'Server / Secret Key (Wajib, Terenkripsi)',
                    'note' => $en ? 'Used for Snap API Basic Auth & SHA-512 webhook signature verification' : 'Dipakai untuk Basic Auth Snap API & verifikasi signature SHA-512 webhook',
                ],
            ],
            'webhook_instructions' => $en
                ? [
                    'In Midtrans Dashboard (both Sandbox and Production separately), open Settings → Configuration.',
                    'Paste the Webhook Callback URL into "Payment Notification URL": '.$webhookUrl,
                    'Paste the Return URL template into "Finish Redirect URL": '.$returnUrl,
                    'Click Update to save the webhook endpoint.',
                ]
                : [
                    'Di Dashboard Midtrans (lakukan terpisah untuk Sandbox dan Production), buka Settings → Configuration.',
                    'Tempelkan Webhook Callback URL pada kolom "Payment Notification URL": '.$webhookUrl,
                    'Tempelkan Return URL pada kolom "Finish Redirect URL": '.$returnUrl,
                    'Klik Update untuk menyimpan konfigurasi webhook.',
                ],
            'simulation_steps' => $en
                ? [
                    'Keep Active Mode set to Sandbox and activate the gateway.',
                    'Open an unpaid term in Buyer Portal, click "Pay Now", and select this Midtrans gateway.',
                    'Copy the VA number or QR code from Snap Sandbox and pay using simulator.sandbox.midtrans.com.',
                    'Verify the term transitions to Paid with the [SANDBOX] badge and a Sandbox receipt is issued.',
                ]
                : [
                    'Pastikan Mode Aktif masih Sandbox dan aktifkan gateway ini.',
                    'Buka termin belum dibayar di Portal Buyer, klik "Bayar Sekarang", lalu pilih gateway Midtrans ini.',
                    'Salin nomor VA atau QR dari halaman Snap Sandbox dan lunasi melalui simulator.sandbox.midtrans.com.',
                    'Pastikan termin otomatis menjadi Lunas dengan badge [SANDBOX] dan kwitansi uji coba terbit.',
                ],
            'go_live_checklist' => $en
                ? [
                    'HTTPS SSL certificate is valid and Webhook URL is reachable from the public internet.',
                    'Production Payment Notification URL is set in Midtrans Production Dashboard.',
                    'Test Production Connection succeeded with Production Server Key.',
                    'Switch Active Mode to Production and perform a small live verification payment.',
                ]
                : [
                    'Sertifikat SSL HTTPS aktif dan Webhook URL dapat diakses dari internet publik.',
                    'Payment Notification URL sudah diisi pada Dashboard Midtrans mode Production.',
                    'Uji Koneksi Production berhasil memakai Server Key Production.',
                    'Ubah Mode Aktif ke Production lalu lakukan satu uji transaksi nominal kecil.',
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

        $baseUrl = $mode === PaymentGateway::MODE_PRODUCTION ? self::PRODUCTION_API_BASE : self::SANDBOX_API_BASE;
        $url = $baseUrl.'/v2/gavreka-connection-check/status';

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(10)
                ->get($url);

            $status = $response->status();
            $bodyStatusCode = (string) ($response->json('status_code') ?? '');

            // Midtrans returns 404 ("Transaction doesn't exist") when Basic Auth Server Key is valid.
            if ($status === 200 || ($status === 404 && ($bodyStatusCode === '404' || $bodyStatusCode === ''))) {
                return [
                    'ok' => true,
                    'message' => __('client.gateway_test_success', ['provider' => 'Midtrans', 'mode' => strtoupper($mode)]),
                    'http_status' => $status,
                ];
            }

            if (in_array($status, [401, 403], true)) {
                return [
                    'ok' => false,
                    'message' => __('client.gateway_test_unauthorized', ['provider' => 'Midtrans', 'mode' => strtoupper($mode)]),
                    'http_status' => $status,
                ];
            }

            return [
                'ok' => false,
                'message' => __('client.gateway_test_http_error', ['provider' => 'Midtrans', 'status' => $status]),
                'http_status' => $status,
            ];
        } catch (\Throwable) {
            return [
                'ok' => false,
                'message' => __('client.gateway_test_network_error', ['provider' => 'Midtrans']),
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
        $endpoint = $this->endpoints()[$tx->mode] ?? self::SANDBOX_SNAP_URL;

        $project = $term->project;
        $buyerUser = $project?->buyerProfile?->user;

        $payload = [
            'transaction_details' => [
                'order_id' => $tx->order_id,
                'gross_amount' => (int) $tx->amount,
            ],
            'item_details' => [[
                'id' => substr($term->invoice_number, 0, 50),
                'price' => (int) $tx->amount,
                'quantity' => 1,
                'name' => mb_substr($term->title, 0, 50),
            ]],
            'customer_details' => array_filter([
                'first_name' => $buyerUser?->name ?: 'Client',
                'email' => $buyerUser?->email,
                'phone' => $project?->buyerProfile?->phone,
            ]),
            'callbacks' => [
                'finish' => $urls['return_url'],
            ],
        ];

        $response = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->asJson()
            ->timeout(15)
            ->post($endpoint, $payload);

        if (! $response->successful()) {
            $err = (string) ($response->json('error_messages.0') ?? $response->json('status_message') ?? 'HTTP '.$response->status());
            throw new \RuntimeException('Midtrans checkout failed: '.$err);
        }

        $data = (array) $response->json();

        return [
            'checkout_url' => filled($data['redirect_url'] ?? null) ? (string) $data['redirect_url'] : null,
            'snap_token' => filled($data['token'] ?? null) ? (string) $data['token'] : null,
            'provider_reference' => $tx->order_id,
            'expires_at' => now('UTC')->addHours(24),
            'summary' => $this->sanitizePayload([
                'http_status' => $response->status(),
                'has_redirect_url' => filled($data['redirect_url'] ?? null),
                'mode' => $tx->mode,
            ]),
            'is_manual' => false,
            'manual_details' => null,
        ];
    }

    public function verifyAndParseWebhook(PaymentGateway $gateway, Request $request): array
    {
        $payload = $request->all();
        $orderId = filled($payload['order_id'] ?? null) ? trim((string) $payload['order_id']) : null;
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signatureKey = strtolower(trim((string) ($payload['signature_key'] ?? '')));
        $txStatus = strtolower(trim((string) ($payload['transaction_status'] ?? '')));
        $fraudStatus = strtolower(trim((string) ($payload['fraud_status'] ?? '')));

        $matchedMode = null;
        if ($orderId !== null && $statusCode !== '' && $grossAmount !== '' && $signatureKey !== '') {
            $modesToCheck = $gateway->mode === PaymentGateway::MODE_PRODUCTION
                ? [PaymentGateway::MODE_PRODUCTION, PaymentGateway::MODE_SANDBOX]
                : [PaymentGateway::MODE_SANDBOX, PaymentGateway::MODE_PRODUCTION];

            foreach ($modesToCheck as $candidateMode) {
                $serverKey = $gateway->credentialsFor($candidateMode)['server_key'];
                if (blank($serverKey)) {
                    continue;
                }
                $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);
                if (hash_equals($expected, $signatureKey)) {
                    $matchedMode = $candidateMode;
                    break;
                }
            }
        }

        $parsedAmount = is_numeric($grossAmount) ? (int) round((float) $grossAmount) : null;
        $refundAmount = is_numeric($payload['refund_amount'] ?? null) ? (int) round((float) $payload['refund_amount']) : null;

        $normalizedStatus = match ($txStatus) {
            'settlement' => ClientPaymentTransaction::STATUS_PAID,
            'capture' => in_array($fraudStatus, ['', 'accept'], true)
                ? ClientPaymentTransaction::STATUS_PAID
                : ($fraudStatus === 'challenge' ? ClientPaymentTransaction::STATUS_PENDING : ClientPaymentTransaction::STATUS_FAILED),
            'pending' => ClientPaymentTransaction::STATUS_PENDING,
            'expire' => ClientPaymentTransaction::STATUS_EXPIRED,
            'cancel' => ClientPaymentTransaction::STATUS_CANCELLED,
            'refund', 'chargeback' => ClientPaymentTransaction::STATUS_REFUNDED,
            'partial_refund' => ($parsedAmount !== null && $refundAmount !== null && $refundAmount >= $parsedAmount)
                ? ClientPaymentTransaction::STATUS_REFUNDED
                : 'partial_refund',
            default => ClientPaymentTransaction::STATUS_FAILED,
        };

        return [
            'signature_valid' => $matchedMode !== null,
            'order_id' => $orderId,
            'status' => $normalizedStatus,
            'amount' => $parsedAmount,
            'currency' => strtoupper((string) ($payload['currency'] ?? 'IDR')),
            'channel' => filled($payload['payment_type'] ?? null) ? (string) $payload['payment_type'] : null,
            'provider_reference' => filled($payload['transaction_id'] ?? null) ? (string) $payload['transaction_id'] : $orderId,
            'mode' => $matchedMode,
            'event_type' => $txStatus !== '' ? $txStatus : 'notification',
            'sanitized_payload' => $this->sanitizePayload($payload),
            'error' => $matchedMode === null ? 'Invalid Midtrans SHA-512 signature.' : null,
        ];
    }
}
