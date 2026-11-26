<?php

namespace App\Services\Payments\Drivers;

use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;

class ManualTransferDriver extends AbstractPaymentDriver
{
    public function driverCode(): string
    {
        return PaymentGateway::DRIVER_MANUAL;
    }

    public function requiredFieldsFor(string $mode): array
    {
        if ($mode === PaymentGateway::MODE_PRODUCTION) {
            return [
                'production_extra_config.bank_name',
                'production_extra_config.account_number',
                'production_extra_config.account_holder',
            ];
        }

        return [];
    }

    public function endpoints(): array
    {
        return [
            PaymentGateway::MODE_SANDBOX => __('client.manual_transfer_no_endpoint'),
            PaymentGateway::MODE_PRODUCTION => __('client.manual_transfer_no_endpoint'),
        ];
    }

    public function setupGuide(string $locale, string $webhookUrl, string $returnUrl): array
    {
        $en = $this->normalizeLocale($locale) === 'en';

        return [
            'provider' => $en ? 'Manual Bank Transfer' : 'Transfer Bank Manual',
            'title' => $en ? 'Manual Bank Transfer Setup Guide' : 'Panduan Cara Setting Transfer Bank Manual',
            'summary' => $en
                ? 'Display your bank account instructions directly to buyers so they can transfer and upload private payment proofs for Admin/Finance verification.'
                : 'Tampilkan detail rekening bank dan instruksi transfer langsung ke buyer agar mereka dapat mentransfer lalu mengunggah bukti bayar privat untuk diverifikasi tim Finance/Admin.',
            'prerequisites' => $en
                ? [
                    'Official bank account name, number, and account holder name.',
                    'Finance / Admin user holding the client_payments.verify permission.',
                ]
                : [
                    'Nama bank, nomor rekening, dan nama pemilik rekening resmi.',
                    'Pengguna Finance / Admin yang memiliki izin client_payments.verify.',
                ],
            'sandbox_steps' => $en
                ? [
                    'Optional: fill dummy bank details in the Sandbox tab to test the buyer upload flow without displaying live bank numbers.',
                    'Click "Test Sandbox Connection" to validate the configuration locally.',
                ]
                : [
                    'Opsional: isi rekening simulasi di tab Sandbox untuk menguji alur unggah bukti buyer tanpa menampilkan rekening asli.',
                    'Klik "Uji Koneksi Sandbox" untuk memvalidasi kelengkapan konfigurasi lokal.',
                ],
            'production_steps' => $en
                ? [
                    'Open the "Production Mode (Live)" tab and enter Bank Name, Account Number, Account Holder, and bilingual transfer instructions.',
                    'Switch Active Mode to Production and enable Active.',
                    'You can create multiple manual transfer gateways (e.g., Bank BCA, Bank Mandiri) simultaneously.',
                ]
                : [
                    'Buka tab "Mode Production (Live)" lalu isi Nama Bank, Nomor Rekening, Atas Nama, serta instruksi transfer ID & EN.',
                    'Ubah Mode Aktif ke Production lalu aktifkan gateway.',
                    'Anda dapat membuat lebih dari satu gateway transfer manual sekaligus (mis. Bank BCA & Bank Mandiri).',
                ],
            'field_mapping' => [
                [
                    'provider_field' => $en ? 'Bank Name' : 'Nama Bank',
                    'gavreka_field' => $en ? 'Bank Name (Required in Production)' : 'Nama Bank (Wajib di Production)',
                    'note' => $en ? 'Example: BCA, Bank Mandiri, BNI' : 'Contoh: BCA, Bank Mandiri, BNI',
                ],
                [
                    'provider_field' => $en ? 'Account Number' : 'Nomor Rekening',
                    'gavreka_field' => $en ? 'Account Number (Required in Production, Encrypted)' : 'Nomor Rekening (Wajib di Production, Terenkripsi)',
                    'note' => $en ? 'Stored encrypted inside extra_config and shown to authorized buyers' : 'Disimpan terenkripsi di extra_config dan hanya tampil untuk buyer berizin',
                ],
                [
                    'provider_field' => $en ? 'Account Holder' : 'Atas Nama',
                    'gavreka_field' => $en ? 'Account Holder (Required in Production)' : 'Atas Nama (Wajib di Production)',
                    'note' => $en ? 'Official recipient name printed on invoice and checkout dialog' : 'Nama penerima resmi yang tampil di invoice dan dialog pembayaran',
                ],
            ],
            'webhook_instructions' => $en
                ? [
                    'Manual transfer does not use external webhooks; verification is handled securely inside Gavreka Admin.',
                ]
                : [
                    'Transfer bank manual tidak memerlukan webhook eksternal; verifikasi dilakukan langsung dari panel Admin Gavreka.',
                ],
            'simulation_steps' => $en
                ? [
                    'Open an unpaid term in Buyer Portal, choose this manual bank transfer option, and upload a JPG/PNG/PDF proof.',
                    'Open /admin → Payments & Billing, preview the private proof, and click Verify or Reject (with reason).',
                ]
                : [
                    'Buka termin belum dibayar di Portal Buyer, pilih opsi transfer bank manual ini, lalu unggah bukti bayar JPG/PNG/PDF.',
                    'Buka /admin → Pembayaran & Tagihan, pratinjau bukti privat, lalu klik Verifikasi atau Tolak (dengan alasan).',
                ],
            'go_live_checklist' => $en
                ? [
                    'Double-check bank account number and account holder spelling.',
                    'Confirm both Indonesian and English transfer instructions are filled.',
                    'Verify Finance/Admin staff have client_payments.verify permission.',
                ]
                : [
                    'Periksa ulang nomor rekening dan ejaan nama pemilik rekening.',
                    'Pastikan instruksi transfer bahasa Indonesia dan Inggris sudah lengkap.',
                    'Pastikan staf Finance/Admin memiliki izin client_payments.verify.',
                ],
        ];
    }

    public function testConnection(PaymentGateway $gateway, string $mode): array
    {
        $missing = $gateway->missingCredentialsFor($mode);
        if ($missing !== []) {
            return [
                'ok' => false,
                'message' => __('client.gateway_manual_incomplete', ['mode' => strtoupper($mode)]),
                'http_status' => null,
            ];
        }

        return [
            'ok' => true,
            'message' => __('client.gateway_manual_ready', ['mode' => strtoupper($mode)]),
            'http_status' => 200,
        ];
    }

    public function createCheckout(
        PaymentGateway $gateway,
        ClientPaymentTerm $term,
        ClientPaymentTransaction $tx,
        array $urls,
    ): array {
        return [
            'checkout_url' => null,
            'snap_token' => null,
            'provider_reference' => $tx->order_id,
            'expires_at' => null,
            'summary' => ['manual_transfer' => true, 'mode' => $tx->mode],
            'is_manual' => true,
            'manual_details' => $gateway->manualTransferDetails(),
        ];
    }

    public function verifyAndParseWebhook(PaymentGateway $gateway, Request $request): array
    {
        return [
            'signature_valid' => false,
            'order_id' => null,
            'status' => ClientPaymentTransaction::STATUS_FAILED,
            'amount' => null,
            'currency' => 'IDR',
            'channel' => 'bank_transfer',
            'provider_reference' => null,
            'mode' => null,
            'event_type' => 'manual_unsupported',
            'sanitized_payload' => [],
            'error' => 'Manual transfer gateway does not accept external webhooks.',
        ];
    }
}
