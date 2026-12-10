<?php

namespace App\Services\Payments\Drivers;

use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class DuitkuDriver extends AbstractPaymentDriver
{
    public const SANDBOX_INQUIRY_URL = 'https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry';

    public const PRODUCTION_INQUIRY_URL = 'https://passport.duitku.com/webapi/api/merchant/v2/inquiry';

    public const SANDBOX_METHODS_URL = 'https://sandbox.duitku.com/webapi/api/merchant/paymentmethod/getpaymentmethod';

    public const PRODUCTION_METHODS_URL = 'https://passport.duitku.com/webapi/api/merchant/paymentmethod/getpaymentmethod';

    public const PRODUCTION_STATUS_URL = 'https://passport.duitku.com/webapi/api/merchant/transactionStatus';

    public function driverCode(): string
    {
        return PaymentGateway::DRIVER_DUITKU;
    }

    public function requiredFieldsFor(string $mode): array
    {
        $prefix = $mode === PaymentGateway::MODE_PRODUCTION ? 'production' : 'sandbox';

        return [$prefix.'_merchant_id', $prefix.'_server_key'];
    }

    public function endpoints(): array
    {
        return [
            PaymentGateway::MODE_SANDBOX => self::SANDBOX_INQUIRY_URL,
            PaymentGateway::MODE_PRODUCTION => self::PRODUCTION_INQUIRY_URL,
        ];
    }

    public function setupGuide(string $locale, string $webhookUrl, string $returnUrl): array
    {
        $en = $this->normalizeLocale($locale) === 'en';

        return [
            'provider' => 'Duitku (Merchant API v2)',
            'title' => $en ? 'Duitku Setup Guide (Sandbox & Production)' : 'Panduan Cara Setting Duitku (Sandbox & Production)',
            'summary' => $en
                ? 'Configure Duitku Inquiry API v2 with Merchant Code and API Key for Virtual Accounts, QRIS, E-Wallets, and Retail payments.'
                : 'Konfigurasi Duitku Inquiry API v2 memakai Kode Merchant dan API Key untuk Virtual Account, QRIS, E-Wallet, dan Retail.',
            'prerequisites' => $en
                ? [
                    'Active Duitku account at sandbox.duitku.com (Sandbox) and passport.duitku.com (Production).',
                    'Project created inside Duitku Dashboard with payment channels activated.',
                ]
                : [
                    'Akun Duitku aktif di sandbox.duitku.com (Sandbox) dan passport.duitku.com (Production).',
                    'Proyek sudah dibuat di Dashboard Duitku dengan kanal pembayaran aktif.',
                ],
            'sandbox_steps' => $en
                ? [
                    'Log in to sandbox.duitku.com and open Projects → Detail.',
                    'Copy Sandbox Merchant Code (DS...) and API Key.',
                    'Paste them into the "Sandbox Mode (Test)" tab above and click "Test Sandbox Connection".',
                ]
                : [
                    'Masuk ke sandbox.duitku.com lalu buka Proyek → Detail.',
                    'Salin Kode Merchant Sandbox (DS...) dan API Key.',
                    'Tempelkan pada tab "Mode Sandbox (Uji Coba)" di atas lalu klik "Uji Koneksi Sandbox".',
                ],
            'production_steps' => $en
                ? [
                    'Log in to passport.duitku.com after business verification is approved.',
                    'Open Projects → Detail and copy Production Merchant Code (D...) and Production API Key.',
                    'Paste them into the "Production Mode (Live)" tab, click "Test Production Connection", then switch Active Mode to Production.',
                ]
                : [
                    'Masuk ke passport.duitku.com setelah verifikasi bisnis disetujui.',
                    'Buka Proyek → Detail lalu salin Kode Merchant Production (D...) dan API Key Production.',
                    'Tempelkan ke tab "Mode Production (Live)", klik "Uji Koneksi Production", lalu ubah Mode Aktif ke Production.',
                ],
            'field_mapping' => [
                [
                    'provider_field' => 'Kode Merchant (Merchant Code)',
                    'gavreka_field' => $en ? 'Merchant ID (Required)' : 'Merchant ID (Wajib)',
                    'note' => $en ? 'DS... in Sandbox, D... in Production' : 'DS... di Sandbox, D... di Production',
                ],
                [
                    'provider_field' => 'API Key',
                    'gavreka_field' => $en ? 'Server / Secret Key (Required, Encrypted)' : 'Server / Secret Key (Wajib, Terenkripsi)',
                    'note' => $en ? 'Used for inquiry and callback cryptographic signature verification' : 'Dipakai untuk tanda tangan kriptografis inquiry dan callback',
                ],
            ],
            'webhook_instructions' => $en
                ? [
                    'In Duitku Project Settings (Sandbox & Production separately), set "Callback URL" to: '.$webhookUrl,
                    'Set "Return URL" to: '.$returnUrl,
                    'Gavreka also passes callbackUrl and returnUrl dynamically on each inquiry.',
                ]
                : [
                    'Pada Pengaturan Proyek Duitku (Sandbox & Production terpisah), isi "Callback URL": '.$webhookUrl,
                    'Isi "Return URL": '.$returnUrl,
                    'Gavreka juga mengirim callbackUrl dan returnUrl secara otomatis di setiap inquiry.',
                ],
            'simulation_steps' => $en
                ? [
                    'Initiate a checkout from Buyer Portal while this gateway is in Sandbox mode.',
                    'Follow the Duitku Sandbox payment page and click Simulate Payment.',
                    'Confirm the callback marks the term Paid with the [SANDBOX] badge.',
                ]
                : [
                    'Mulai checkout dari Portal Buyer saat gateway ini berada pada mode Sandbox.',
                    'Ikuti halaman pembayaran Duitku Sandbox lalu klik Simulasi Pembayaran.',
                    'Pastikan callback melunasi termin dengan badge [SANDBOX].',
                ],
            'go_live_checklist' => $en
                ? [
                    'Production Merchant Code and API Key are filled and verified.',
                    'Callback URL in Duitku Production points to your HTTPS domain.',
                    'Active Mode switched to Production after successful Sandbox simulation.',
                ]
                : [
                    'Kode Merchant dan API Key Production sudah terisi dan lulus uji koneksi.',
                    'Callback URL di Duitku Production mengarah ke domain HTTPS Anda.',
                    'Mode Aktif diubah ke Production setelah simulasi Sandbox berhasil.',
                ],
        ];
    }

    public function testConnection(PaymentGateway $gateway, string $mode): array
    {
        $creds = $gateway->credentialsFor($mode);
        if (blank($creds['merchant_id']) || blank($creds['server_key'])) {
            return [
                'ok' => false,
                'message' => __('client.gateway_test_missing_credentials', ['mode' => strtoupper($mode)]),
                'http_status' => null,
            ];
        }

        $url = $mode === PaymentGateway::MODE_PRODUCTION ? self::PRODUCTION_METHODS_URL : self::SANDBOX_METHODS_URL;
        $datetime = now('UTC')->format('Y-m-d H:i:s');
        $signature = hash('sha256', $creds['merchant_id'].'10000'.$datetime.$creds['server_key']);

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout(10)
                ->post($url, [
                    'merchantcode' => $creds['merchant_id'],
                    'amount' => 10000,
                    'datetime' => $datetime,
                    'signature' => $signature,
                ]);

            $status = $response->status();
            $code = (string) ($response->json('responseCode') ?? '');
            if ($response->successful() && ($code === '00' || is_array($response->json('paymentFee')))) {
                return [
                    'ok' => true,
                    'message' => __('client.gateway_test_success', ['provider' => 'Duitku', 'mode' => strtoupper($mode)]),
                    'http_status' => $status,
                ];
            }

            if (in_array($status, [401, 403], true)) {
                return [
                    'ok' => false,
                    'message' => __('client.gateway_test_unauthorized', ['provider' => 'Duitku', 'mode' => strtoupper($mode)]),
                    'http_status' => $status,
                ];
            }

            return [
                'ok' => false,
                'message' => __('client.gateway_test_http_error', ['provider' => 'Duitku', 'status' => $status]),
                'http_status' => $status,
            ];
        } catch (\Throwable) {
            return [
                'ok' => false,
                'message' => __('client.gateway_test_network_error', ['provider' => 'Duitku']),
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
        $apiKey = (string) ($creds['server_key'] ?? '');
        $endpoint = $this->endpoints()[$tx->mode] ?? self::SANDBOX_INQUIRY_URL;

        $project = $term->project;
        $buyerUser = $project?->buyerProfile?->user;
        $channels = (array) ($gateway->enabled_channels ?? []);
        $paymentMethod = match ($channels[0] ?? 'qris') {
            'va' => 'I1',
            'ewallet' => 'OV',
            'retail' => 'FT',
            default => 'SP',
        };

        $amount = (int) $tx->amount;
        $signature = md5($merchantCode.$tx->order_id.$amount.$apiKey);

        $payload = [
            'merchantCode' => $merchantCode,
            'paymentAmount' => $amount,
            'paymentMethod' => $paymentMethod,
            'merchantOrderId' => $tx->order_id,
            'productDetails' => $term->invoice_number.' - '.$term->title,
            'email' => $buyerUser?->email ?: 'client@example.com',
            'customerVaName' => $buyerUser?->name ?: 'Client',
            'callbackUrl' => $urls['webhook_url'],
            'returnUrl' => $urls['return_url'],
            'expiryPeriod' => 1440,
            'signature' => $signature,
        ];

        $response = Http::acceptJson()
            ->asJson()
            ->timeout(15)
            ->post($endpoint, $payload);

        if (! $response->successful() || (string) ($response->json('statusCode') ?? '') !== '00') {
            $err = (string) ($response->json('statusMessage') ?? $response->json('Message') ?? 'HTTP '.$response->status());
            throw new \RuntimeException('Duitku checkout failed: '.$err);
        }

        $data = (array) $response->json();

        return [
            'checkout_url' => filled($data['paymentUrl'] ?? null) ? (string) $data['paymentUrl'] : null,
            'snap_token' => null,
            'provider_reference' => filled($data['reference'] ?? null) ? (string) $data['reference'] : $tx->order_id,
            'expires_at' => now('UTC')->addHours(24),
            'summary' => $this->sanitizePayload([
                'http_status' => $response->status(),
                'reference' => $data['reference'] ?? null,
                'status_code' => $data['statusCode'] ?? null,
                'mode' => $tx->mode,
            ]),
            'is_manual' => false,
            'manual_details' => null,
        ];
    }

    public function verifyAndParseWebhook(PaymentGateway $gateway, Request $request): array
    {
        $payload = $request->all();
        $merchantCode = trim((string) ($payload['merchantCode'] ?? ''));
        $amountStr = trim((string) ($payload['amount'] ?? ''));
        $orderId = filled($payload['merchantOrderId'] ?? null) ? trim((string) $payload['merchantOrderId']) : null;
        $incomingSig = strtolower(trim((string) ($payload['signature'] ?? '')));

        $matchedMode = null;
        if ($merchantCode !== '' && $amountStr !== '' && $orderId !== null && $incomingSig !== '') {
            $modesToCheck = $gateway->mode === PaymentGateway::MODE_PRODUCTION
                ? [PaymentGateway::MODE_PRODUCTION, PaymentGateway::MODE_SANDBOX]
                : [PaymentGateway::MODE_SANDBOX, PaymentGateway::MODE_PRODUCTION];

            foreach ($modesToCheck as $candidateMode) {
                $creds = $gateway->credentialsFor($candidateMode);
                if (blank($creds['merchant_id']) || blank($creds['server_key'])) {
                    continue;
                }
                if (! hash_equals((string) $creds['merchant_id'], $merchantCode)) {
                    continue;
                }
                $expected = md5($merchantCode.$amountStr.$orderId.$creds['server_key']);
                if (hash_equals($expected, $incomingSig)) {
                    $matchedMode = $candidateMode;
                    break;
                }
            }
        }

        $resultCode = trim((string) ($payload['resultCode'] ?? ''));
        $normalizedStatus = match ($resultCode) {
            '00' => ClientPaymentTransaction::STATUS_PAID,
            '02' => ClientPaymentTransaction::STATUS_CANCELLED,
            default => ClientPaymentTransaction::STATUS_FAILED,
        };

        $parsedAmount = is_numeric($amountStr) ? (int) round((float) $amountStr) : null;
        $signatureValid = $matchedMode !== null;
        $errorMessage = $matchedMode === null ? 'Invalid Duitku callback signature.' : null;

        // Defense-in-depth against MD5 weakness in Production: verify settlement directly against Duitku's status API.
        if (
            $signatureValid
            && $matchedMode === PaymentGateway::MODE_PRODUCTION
            && $normalizedStatus === ClientPaymentTransaction::STATUS_PAID
            && $orderId !== null
            && $parsedAmount !== null
        ) {
            if (! $this->verifyProductionTransactionStatus($gateway, $merchantCode, $orderId, $parsedAmount)) {
                $signatureValid = false;
                $errorMessage = 'Duitku Production server-to-server transactionStatus verification failed.';
            }
        }

        return [
            'signature_valid' => $signatureValid,
            'order_id' => $orderId,
            'status' => $normalizedStatus,
            'amount' => $parsedAmount,
            'currency' => 'IDR',
            'channel' => filled($payload['paymentCode'] ?? null) ? (string) $payload['paymentCode'] : null,
            'provider_reference' => filled($payload['reference'] ?? null) ? (string) $payload['reference'] : null,
            'mode' => $matchedMode,
            'event_type' => 'callback_'.$resultCode,
            'sanitized_payload' => $this->sanitizePayload($payload),
            'error' => $errorMessage,
        ];
    }

    private function verifyProductionTransactionStatus(
        PaymentGateway $gateway,
        string $merchantCode,
        string $orderId,
        int $expectedAmount,
    ): bool {
        $apiKey = (string) ($gateway->credentialsFor(PaymentGateway::MODE_PRODUCTION)['server_key'] ?? '');
        if ($apiKey === '') {
            return false;
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout(10)
                ->post(self::PRODUCTION_STATUS_URL, [
                    'merchantCode' => $merchantCode,
                    'merchantOrderId' => $orderId,
                    'signature' => md5($merchantCode.$orderId.$apiKey),
                ]);

            if (! $response->successful()) {
                return false;
            }

            $statusCode = trim((string) ($response->json('statusCode') ?? ''));
            $remoteAmount = $response->json('amount');

            return $statusCode === '00'
                && is_numeric($remoteAmount)
                && (int) round((float) $remoteAmount) === $expectedAmount;
        } catch (\Throwable) {
            return false;
        }
    }
}
