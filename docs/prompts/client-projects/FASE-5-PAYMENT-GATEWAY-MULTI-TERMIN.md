# Prompt Fase 5 — Multiple Payment Gateway (Sandbox/Production + Panduan Setting) & Pembayaran Bertahap

> Salin seluruh isi di bawah garis ini ke agen coding yang bekerja di repository `gs-gavreka`.  
> **Urutan:** Fase **5 dari 6** · **Prasyarat:** Fase 1–4 lulus & ter-commit · **Spesifikasi:** `docs/CLIENT-PROJECTS.md` (`K1`–`K15` terkunci).

---

## 1. Peran & Tujuan Fase 5

Kamu adalah **Senior Engineer Laravel 12 + Filament 5 + Payment Security Engineer** di repository `gs-gavreka`.

Tujuan **Fase 5** adalah membangun **sistem pembayaran komprehensif yang profesional, aman, dan sangat mudah dikonfigurasi**, terdiri dari:
1. **Pengaturan Multiple Payment Gateway di Admin (`PaymentGatewayResource`, izin `settings.payment.update`, `K15`):**
   - Admin/Owner dapat menambah dan mengaktifkan **lebih dari 1 payment gateway secara bersamaan** melalui **Select Provider** (`midtrans`, `xendit`, `tripay`, `duitku`, `manual_transfer`).
   - Setiap gateway memiliki **2 mode terpisah dengan form kredensial masing-masing**:
     - **Tab / Section Mode Sandbox (Uji Coba):** Merchant ID (bila perlu), Client Key, Server/Secret Key *(terenkripsi)*, Webhook Secret *(terenkripsi)*, URL Endpoint API Sandbox (baca saja), dan tombol **Uji Koneksi Sandbox**.
     - **Tab / Section Mode Production (Live):** Merchant ID (bila perlu), Client Key, Server/Secret Key *(terenkripsi)*, Webhook Secret *(terenkripsi)*, URL Endpoint API Production (baca saja), peringatan tegas mode live, validasi kelengkapan key sebelum boleh aktif di Production, dan tombol **Uji Koneksi Production**.
   - **Webhook Callback URL & Return URL otomatis siap salin satu klik.**
   - **Panduan Cara Setting Built-in (Dinamis & Bilingual ID/EN)** langsung di halaman Admin — otomatis menampilkan langkah konfigurasi yang tepat sesuai Provider yang dipilih di Select!
2. **Payment Driver Architecture (`App\Services\Payments\*`):**
   - Memakai Laravel `Http` client bawaan (tanpa SDK eksternal wajib yang berat) dengan kontrak `PaymentGatewayDriver` + implementasi **`MidtransDriver`**, **`XenditDriver`**, **`TripayDriver`**, **`DuitkuDriver`**, dan **`ManualTransferDriver`**.
   - **Webhook Controller Server-to-Server** ber-signature kriptografis + pengecekan `order_id`, `amount`, `currency`, dan `mode` (`sandbox` tidak pernah bisa melunasi transaksi `production`!) + idempoten DB lock + log `client_payment_webhook_logs`.
3. **Nilai Proyek & Pembayaran Bertahap (Termin):**
   - Mendukung pembayaran penuh maupun bertahap (DP, Termin 1..N, Pelunasan — berbasis persentase, nominal, atau milestone), validasi tidak melebihi nilai proyek aktif, kunci edit/hapus untuk termin `paid`.
   - **Checkout Multi-Gateway di Portal Buyer (`ClientPanelProvider`):** saat klik *Bayar Sekarang*, buyer memilih dari daftar payment gateway aktif (bayar online otomatis via redirect/Snap atau unggah bukti transfer manual ke disk `client_private`).
   - **Antrean Lintas Proyek *Pembayaran & Tagihan* di `/admin`** (verifikasi/tolak bukti bayar manual, filter transaksi *Production* vs *Sandbox*, badge `[SANDBOX]` tegas).
   - **Cetak Invoice & Kwitansi Bilingual** (`@media print` bersih, tanpa dependency PDF berat sesuai `K12`).

---

## 2. Wajib Dibaca Sebelum Mengubah Apa Pun

1. `AGENTS.md` (terutama no. 3, 4, 6, 7, 8, 9, 13).
2. `docs/CLIENT-PROJECTS.md` (Bagian 2 `K4`, `K12`, `K15`, Bagian 4 & 7), `docs/ADMIN-UI-STANDARD.md`.
3. Kode Fase 1–4 (`ClientProject`, `ClientProjectPolicy`, `ClientAttachmentService`, `AuditObserver`, `LocalBackup`, `SiteSettings`, `ClientPanelProvider`).
4. Acuan pola rahasia & enkripsi: `app/Services/SiteSettings.php` dan `app/Filament/Pages/SiteSettings.php` (cara menangani secret field agar tidak terhidrasi mentah ke form dan tidak bocor ke cache/audit).

---

## 3. Batasan Keras

- Bekerja di branch kerja lanjutan dari Fase 4, **jangan push**.
- Test hanya SQLite `:memory:` (hapus `bootstrap/cache/config.php` sebelum `php artisan test`). Uji seluruh driver gateway menggunakan **`Http::fake()`** (tidak memanggil API eksternal sungguhan di PHPUnit!).
- **Kerahasiaan Kredensial Mutlak:**
  - Kolom `sandbox_server_key`, `sandbox_webhook_secret`, `production_server_key`, `production_webhook_secret` wajib menggunakan cast `encrypted`.
  - **Jangan pernah** mengisi nilai secret tersimpan ke input HTML/Livewire form edit (`dehydrateStateUsing` hanya menulis bila input baru diisi; tampilkan helper status *"Kunci sudah tersimpan — biarkan kosong jika tidak ingin mengubah"*).
  - Pastikan `AuditObserver` menyamarkan seluruh kolom key/secret menjadi `[REDACTED]` dan `LocalBackup::verify()` menyertakan tabel `payment_gateways` dalam pemeriksaan dekripsi!
- **Keamanan Webhook:**
  - **Jangan pernah** melunasi termin hanya berdasarkan *redirect return URL* dari browser buyer! Pelunasan otomatis **hanya** sah via verifikasi webhook server-to-server ber-signature valid (atau polling status server-to-server berizin) dengan pencocokan `amount`, `currency`, `order_id`, dan `mode`.
- **Isolasi Finansial Developer (`K4`):** User tanpa `client_payments.view` / `client_projects.view_financials` tidak dapat melihat atau memanggil endpoint/tab pembayaran maupun gateway.
- Bilingual penuh ID/EN (`LanguageParityTest` lulus).

---

## 4. Pekerjaan Detail Fase 5

### 4.1 Migrasi & Model Payment Gateway & Pembayaran Bertahap
Buat migrasi aditif (mis. `2026_11_25_500001_create_payment_gateways_and_billing_tables.php`):
1. `payment_gateways` (`BusinessModel`):
   - `id` UUID, `code` unique string(60) *(mis. `midtrans-utama`, `xendit-va`, `bank-bca`)*, `driver` string(40) indexed (`midtrans`, `xendit`, `tripay`, `duitku`, `manual_transfer`), `name` JSON `{id,en}`, `description` JSON `{id,en}` nullable, `mode` string(20) default `'sandbox'` (`sandbox` | `production`), `is_active` boolean default `false`, `is_default` boolean default `false`, `sort_order` integer default `0`, `supported_currencies` JSON default `["IDR"]`, `enabled_channels` JSON nullable *(mis. `["qris","va","ewallet","card"]`)*,
   - **Kolom Mode Sandbox:** `sandbox_merchant_id` string nullable, `sandbox_client_key` text nullable, `sandbox_server_key` text nullable *(encrypted)*, `sandbox_webhook_secret` text nullable *(encrypted)*, `sandbox_extra_config` text nullable *(encrypted:array — mis. instruksi uji coba)*,
   - **Kolom Mode Production:** `production_merchant_id` string nullable, `production_client_key` text nullable, `production_server_key` text nullable *(encrypted)*, `production_webhook_secret` text nullable *(encrypted)*, `production_extra_config` text nullable *(encrypted:array — untuk `manual_transfer`: `bank_name`, `account_number`, `account_holder`, `instructions_id`, `instructions_en`)*,
   - `last_tested_at` timestamp nullable, `last_test_mode` string(20) nullable, `last_test_status` string(20) nullable, audit + soft delete.
   - **Guard Model:** tidak bisa mengaktifkan `is_active = true` jika kredensial wajib untuk `mode` yang dipilih (`sandbox` atau `production`) kosong! Tidak bisa `forceDelete` jika sudah direferensikan oleh `client_payment_transactions`.
2. `client_payment_terms` (`BusinessModel`):
   - `id` UUID, `client_project_id` FK, `client_milestone_id` nullable FK, `invoice_number` unique string(40), `receipt_number` nullable unique string(40), `title`, `description` text nullable, `sort_order` integer default `0`, `percentage` decimal(5,2) nullable, `amount` BIGINT, `currency` string(3) default `'IDR'`, `issued_at` timestamp UTC, `due_date` date nullable, `payment_status_id` FK → `client_payment_statuses.id`, `paid_at` timestamp nullable, `paid_mode` string(20) nullable (`production` | `sandbox` | `manual`), `verified_by` nullable FK → `users.id`, `payment_gateway_id` nullable FK → `payment_gateways.id`, `refunded_at` timestamp nullable, `refund_reason` text nullable, audit + soft delete.
3. `client_payment_transactions` (`BusinessModel`):
   - `id` UUID, `client_payment_term_id` FK, `payment_gateway_id` FK, `initiated_by` FK → `users.id`, `order_id` unique string(80), `driver` string(40), `mode` string(20) (`sandbox` | `production`), `amount` BIGINT, `currency` string(3), `status` string(30) default `'pending'` (`pending`/`paid`/`failed`/`expired`/`cancelled`/`refunded`), `provider_reference` string(120) nullable, `payment_channel` string(60) nullable, `checkout_url` text nullable, `snap_token` text nullable *(opsional Midtrans)*, `expires_at` timestamp nullable, `paid_at` timestamp nullable, `raw_response_summary` JSON nullable *(hanya metadata aman, tanpa key)*, audit + soft delete.
4. `client_payment_submissions` (`BusinessModel` — riwayat unggah bukti transfer manual):
   - `id` UUID, `client_payment_term_id` FK, `payment_gateway_id` nullable FK, `submitted_by` FK → `users.id`, `transfer_amount` BIGINT, `transfer_date` date, `sender_bank_name`, `sender_account_name`, `reference_note` text nullable, `review_status` string(20) default `'pending'` (`pending`/`approved`/`rejected`), `reviewed_by` nullable FK → `users.id`, `reviewed_at` timestamp nullable, `rejection_reason` text nullable, audit + soft delete. *(Lampiran bukti bayar tersimpan pada `client_attachments` disk `client_private`!)*
5. `client_payment_webhook_logs` (tabel **Teknis Append-Only**, tanpa soft delete):
   - `id` UUID, `payment_gateway_id` nullable FK, `client_payment_transaction_id` nullable FK, `driver` string(40), `mode` string(20) nullable, `event_type` string(60) nullable, `external_order_id` string(100) nullable, `signature_valid` boolean default `false`, `processing_status` string(30) (`processed`/`ignored_duplicate`/`rejected_signature`/`rejected_mismatch`/`failed`), `http_status` unsignedSmallInteger, `sanitized_payload` JSON nullable, `error_message` string(255) nullable, `received_at` timestamp UTC.

- Perbarui `LocalBackup::verify()` agar tabel `payment_gateways` (4 kolom encrypted) ikut diuji dekripsinya saat backup drill.
- Perbarui `UserReferences` & `Retention::TRASH_MODELS` (lindungi termin `paid` dan `payment_gateways` yang dipakai dari `forceDelete`).

### 4.2 Arsitektur Driver Multiple Payment Gateway & Panduan Cara Setting
Buat namespace `App\Services\Payments\`:
1. `Contracts\PaymentGatewayDriver`:
   - `driverCode(): string`
   - `requiredFieldsFor(string $mode): array`
   - `endpoints(): array` (`['sandbox' => ..., 'production' => ...]`)
   - `setupGuide(string $locale, string $webhookUrl, string $returnUrl): array` *(mengembalikan panduan langkah-demi-langkah terstruktur ID/EN: judul, prasyarat, langkah Sandbox, langkah Production, pemetaan kolom kredensial, cara tempel Webhook URL, cara simulasi uji coba, dan checklist Go-Live!)*
   - `testConnection(PaymentGateway $gateway, string $mode): array` (`['ok' => bool, 'message' => string]`)
   - `createCheckout(PaymentGateway $gateway, ClientPaymentTerm $term, ClientPaymentTransaction $tx, array $urls): array`
   - `verifyAndParseWebhook(PaymentGateway $gateway, Request $request): array` (memvalidasi signature kriptografis dengan `hash_equals`, mengembalikan `order_id`, `status`, `amount`, `currency`, `channel`, `provider_reference`, `mode`).
2. Implementasikan 5 driver konkret (memakai `Illuminate\Support\Facades\Http`, tanpa SDK eksternal wajib):
   - `Drivers\MidtransDriver` (Snap API `https://app.sandbox.midtrans.com/snap/v1/transactions` vs `https://app.midtrans.com/snap/v1/transactions`; Auth Basic `server_key:`; Webhook verifikasi `hash('sha512', $order_id.$status_code.$gross_amount.$server_key)` via `hash_equals`).
   - `Drivers\XenditDriver` (Invoice API `https://api.xendit.co/v2/invoices`; Auth Basic `server_key:`; Webhook verifikasi header `x-callback-token` dengan `webhook_secret` via `hash_equals`).
   - `Drivers\TripayDriver` (`https://tripay.co.id/api-sandbox/transaction/create` vs `https://tripay.co.id/api/transaction/create`; Bearer `client_key` + HMAC-SHA256 `merchant_id + order_id + amount` dengan `server_key`; Webhook verifikasi header `X-Callback-Signature` HMAC-SHA256 raw body).
   - `Drivers\DuitkuDriver` (`https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry` vs `https://passport.duitku.com/webapi/api/merchant/v2/inquiry`; signature inquiry & callback terverifikasi `hash_equals`).
   - `Drivers\ManualTransferDriver` (mengembalikan detail rekening bank & instruksi bilingual, tidak memerlukan HTTP eksternal; buyer diarahkan ke form unggah bukti bayar privat).
3. `PaymentGatewayRegistry` (menyediakan daftar opsi Select Provider bilingual dan resolve driver berdasarkan kode).

### 4.3 Service Pembayaran & Webhook Controller (`ClientPaymentService` + `PaymentWebhookController`)
1. `ClientPaymentService`:
   - `createTerm()` / `updateTerm()`: generate `invoice_number` unik dalam DB transaction; validasi `SUM(termin aktif) <= active_total_amount` proyek; tolak edit/hapus bila termin sudah `paid`.
   - `initiateGatewayCheckout(ClientPaymentTerm $term, PaymentGateway $gateway, User $buyer)`: validasi `accessAsBuyer()`, gateway aktif, termin belum `paid`/`cancelled`; buat `ClientPaymentTransaction` dengan `mode = $gateway->mode` dan `order_id` unik; panggil driver `createCheckout()`; simpan `checkout_url`/`snap_token`/`expires_at`.
   - `handleWebhook(PaymentGateway $gateway, Request $request)`:
     - Validasi signature lewat driver. Jika invalid → catat `client_payment_webhook_logs` (`rejected_signature`) dan kembalikan HTTP `401`/`403`.
     - Lock baris `ClientPaymentTransaction` (`lockForUpdate()`): cocokkan `amount`, `currency`, `payment_gateway_id`, dan **`mode`** (bila tidak cocok → catat `rejected_mismatch` & tolak `422`).
     - Idempoten: bila transaksi/termin sudah `paid` → catat `ignored_duplicate` & kembalikan `200 OK` tanpa menggandakan kwitansi/notifikasi.
     - Bila status webhook = `paid` → tandai transaksi `paid`, perbarui termin ke master status `paid`, simpan `paid_mode = $tx->mode`, terbitkan `receipt_number` unik (untuk mode `sandbox`, tambahkan penanda/catatan uji coba jelas!), catat audit & picu event notifikasi.
   - `submitManualProof()`, `verifyManualProof()` (izin `client_payments.verify`), `rejectManualProof()` (alasan wajib), `refundTerm()` (izin `client_payments.refund` + alasan wajib).
2. `PaymentWebhookController`:
   - Rute `POST /webhooks/payments/{gateway:code}` (dikecualikan dari CSRF pada `bootstrap/app.php`, dilengkapi rate limiter `throttle:payment-webhook`).
   - Return URL Portal Buyer: `GET /payments/return/{transaction}` hanya menampilkan status pemrosesan (*"Sedang memverifikasi pembayaran..."* / *"Lunas"* bila webhook sudah masuk) dan **tidak pernah** mengubah status menjadi `paid` dari query string browser!

### 4.4 UI Panel Admin (`/admin`) — `PaymentGatewayResource` & `ClientPaymentTermResource`
Mengikuti penuh `ADMIN-UI-STANDARD.md`:
1. **`PaymentGatewayResource`** (Grup **Sistem**, izin `settings.payment.update`):
   - **Tabel:** Nama Gateway, Provider (badge), Mode Aktif (badge `warning` untuk **Sandbox**, `success` untuk **Production**), Status Aktif, Default, Urutan, Hasil Uji Koneksi Terakhir.
   - **Form Create/Edit (1 Card Terstruktur & User-Friendly):**
     - **Section 1 — Pengaturan Umum:** Select Provider (`->live()`, mendukung pembuatan lebih dari 1 gateway!), Kode unik, Nama ID/EN, Deskripsi ID/EN, Pilihan Mode Aktif (`Sandbox (Uji Coba)` vs `Production (Live)` dengan alert peringatan saat memilih Production), Toggle Aktif, Toggle Default, Urutan, Mata Uang, Pilihan Channel.
     - **Section 2 — Tabs / Form Kredensial Terpisah per Mode:**
       - **Tab "Mode Sandbox (Uji Coba)":** `sandbox_merchant_id`, `sandbox_client_key`, `sandbox_server_key` *(password/reveal-off, tidak terhidrasi mentah, badge "Tersimpan" bila sudah ada)*, `sandbox_webhook_secret` *(sama)*, info Endpoint API Sandbox baca-saja, dan tombol aksi **Uji Koneksi Sandbox**.
       - **Tab "Mode Production (Live)":** Peringatan kuning/merah bahwa transaksi nyata akan diproses, `production_merchant_id`, `production_client_key`, `production_server_key` *(terenkripsi, tidak terhidrasi mentah)*, `production_webhook_secret` *(sama)*, info Endpoint API Production baca-saja, dan tombol aksi **Uji Koneksi Production**.
       - *(Bila Provider = `manual_transfer`: form menyesuaikan menampilkan Nama Bank, Nomor Rekening, Atas Nama, dan Instruksi Transfer ID/EN secara bersih!)*
     - **Section 3 — Webhook URL & Return URL:** Menampilkan URL callback otomatis dengan tombol **Salin URL** 1-klik.
     - **Section 4 — Panduan Cara Setting (Dinamis per Provider, Bilingual ID/EN):** Komponen Blade rapi yang langsung berubah ketika admin mengganti pilihan **Select Provider**, berisi panduan langkah-demi-langkah Sandbox → Webhook → Simulasi → Production!
   - **Tab / Modal Log Webhook Terbaru** (baca saja, tanpa secret) agar admin mudah mendiagnosis callback.
2. **`ClientPaymentTermResource` (*Pembayaran & Tagihan* — Grup `Proyek Klien`) & Tab *Pembayaran & Termin* pada `ClientProjectResource`:**
   - Tersembunyi dari Developer tanpa `client_payments.view` (`K4`).
   - Filter: Status Pembayaran, Proyek, Buyer, Mode (`Production`/`Manual`/`Sandbox`), Antrean *"Menunggu Verifikasi"*, *"Jatuh Tempo"*.
   - Aksi: Buat Termin (nominal atau % otomatis menghitung dari `active_total_amount`), Modal **Verifikasi / Tolak Bukti Bayar** (dengan preview bukti dari `client_private`), **Refund**, dan **Cetak Invoice / Kwitansi**.
   - Badge tegas **`[SANDBOX]`** pada setiap transaksi uji coba.

### 4.5 UI Portal Buyer (`ClientPanelProvider` — UI Seragam Admin `gs.POS`)
1. **Menu *Tagihan & Pembayaran* (`ClientPaymentResource` — Portal Buyer)** & **Tab *Pembayaran & Invoice* pada `ViewClientProject`:**
   - 4 Kartu Ringkasan Finansial: **Nilai Proyek Aktif**, **Sudah Dibayar**, **Menunggu Verifikasi**, **Sisa Tagihan**.
   - Daftar Termin dengan tombol:
     - **Bayar Sekarang** (membuka pilihan **Multiple Payment Gateway** yang aktif: misalnya Midtrans, Xendit, Tripay, Transfer Bank BCA — buyer memilih salah satu lalu diarahkan ke halaman checkout gateway atau form unggah bukti transfer manual!).
     - **Cetak / Unduh Invoice** & **Cetak / Unduh Kwitansi** (halaman HTML bilingual siap cetak `@media print`, menampilkan cap *LUNAS* / *SANDBOX TEST* yang jujur).
   - Riwayat unggah bukti bayar manual (termasuk alasan penolakan & tombol **Unggah Ulang Bukti** bila ditolak).
2. **Perbarui Widget *"Perlu Tindakan Anda"* di `ClientDashboard`:** tampilkan termin `unpaid`/`overdue`/`rejected` dengan tombol langsung *Bayar Sekarang*.

---

## 5. Pengujian Wajib Fase 5 (PHPUnit SQLite `:memory:` + `Http::fake()`)

Buat `tests/Feature/ClientPaymentAndGatewaysTest.php`:
1. **CRUD Multiple Payment Gateway:** Admin/Owner dapat membuat & mengaktifkan **lebih dari 1 gateway sekaligus** (mis. Midtrans Sandbox + Xendit Production + Transfer Manual BCA); tanpa `settings.payment.update` ditolak 403; aktivasi mode `production` saat `production_server_key` kosong ditolak validasi server.
2. **Keamanan Kredensial & Backup:** `server_key` & `webhook_secret` tersimpan terenkripsi di DB, tidak bocor ke audit log (`[REDACTED]`), tidak terhidrasi mentah ke form edit, dan `LocalBackup` lulus verifikasi dekripsi kolom `payment_gateways`.
3. **Panduan Cara Setting & Uji Koneksi:** Setiap provider (`midtrans`, `xendit`, `tripay`, `duitku`, `manual_transfer`) mengembalikan panduan setting ID & EN yang lengkap; `testConnection` (dengan `Http::fake()`) membedakan mode Sandbox vs Production.
4. **Pembayaran Bertahap & Batas Nilai:** Buat termin DP + Termin 1 + Pelunasan; total melebihi `active_total_amount` ditolak; termin `paid` tidak dapat diubah nominalnya atau di-`forceDelete`.
5. **Checkout Multi-Gateway & Webhook Anti-Spoofing (`Http::fake()`):**
   - Buyer memilih gateway (Midtrans & Xendit) dan berhasil membuat transaksi checkout.
   - Redirect return URL browser **tidak** melunasi termin.
   - Webhook dengan signature salah ditolak (`401`/`403`) & dicatat di `client_payment_webhook_logs`.
   - Webhook dengan `amount` atau `mode` tidak cocok ditolak (`422`).
   - Webhook valid (Midtrans SHA-512 & Xendit `x-callback-token`) melunasi termin, menerbitkan `receipt_number`, mencatat `paid_mode`, dan **idempoten** saat webhook sama dikirim 2 kali.
   - Transaksi `sandbox` ditandai `paid_mode = 'sandbox'` dan tidak dihitung sebagai omzet Production.
6. **Alur Transfer Manual:** Buyer unggah bukti transfer privat → tolak dengan alasan → unggah ulang → Admin/Finance verifikasi `paid` + terbit kwitansi; Developer tanpa `client_payments.view` ditolak 403; Buyer lain ditolak 404.
7. **Cetak Invoice & Kwitansi:** Akses ID/EN 200 untuk pemilik proyek & Admin, 404 untuk buyer lain.
8. `LanguageParityTest` lulus 100%.

---

## 6. Verifikasi & Laporan Akhir Fase 5

```bash
rm -f bootstrap/cache/config.php
composer validate --strict
vendor/bin/pint --test
php artisan test
npm run test:ui
npm run build
git diff --check
```
Lakukan pemeriksaan browser QA sementara (390/768/1280/1440 px, ID/EN, Light & Dark mode) untuk: halaman Pengaturan Payment Gateway (cek tab Sandbox vs Production, perubahan dinamis **Panduan Cara Setting** saat ganti Select Provider, tombol salin Webhook URL), halaman *Pembayaran & Tagihan* + modal verifikasi bukti bayar di `/admin`, serta pilihan multi-gateway *Bayar Sekarang* & halaman cetak Invoice/Kwitansi di Portal Buyer `/client`. Commit Conventional Commits, **jangan push**, dan laporkan hasil lengkap.
