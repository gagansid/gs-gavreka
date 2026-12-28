# Panduan Core System (Starter Kit)

Dokumen ini menjelaskan cara mengkloning repositori ini sebagai **Core System** untuk membangun aplikasi bisnis baru (ERP internal, portal klien B2B, sistem manajemen operasional, maupun platform web perusahaan) tanpa merombak ulang fondasi autentikasi, RBAC, audit, antrean, log error, atau backup.

---

## 1. Alur Clone untuk Proyek Baru

```bash
git clone <repo-core-anda> nama-sistem-baru
cd nama-sistem-baru

composer install
cp .env.example .env
```

Inisialisasi identitas merek, kode prefiks dokumen, serta modul yang ingin diaktifkan menggunakan `core:init` (tidak akan menimpa `APP_KEY` yang sudah terisi):

```bash
php artisan core:init \
  --name="Nusantara ERP" \
  --prefix=NERP \
  --primary-color="#1d4ed8" \
  --cms=false \
  --analytics=false \
  --payments=true \
  --client-projects=false
```

> Anda juga dapat menjalankan `php artisan core:init` tanpa argumen untuk menjawab wizard interaktif.

Selanjutnya siapkan database (SQLite `database/database.sqlite` atau MySQL/MariaDB di `.env`), jalankan migrasi, aset frontend, dan akun `Owner` pertama:

```bash
php artisan migrate --seed
php artisan storage:link
npm ci
npm run build
php artisan core:create-owner
php artisan core:init
php artisan core:check
```

*(Menjalankan ulang `php artisan core:init` setelah `migrate --seed` menyinkronkan nama situs, warna merek, dan prefiks dokumen langsung ke tabel `settings`.)*

---

## 2. Preset Sakelar Modul (`config/platform.php`)

Seluruh modul domain bawaan dapat dimatikan atau dinyalakan melalui `.env` tanpa menghapus kode:

| Variabel `.env` | Bawaan | Cakupan Modul |
| --- | --- | --- |
| `FEATURE_CMS_WEBSITE` | `true` | Website publik bilingual (`/{locale}`), Artikel, Portofolio, Halaman, Media, Menu Navigasi, Sitemap/RSS. Saat `false`, `/` otomatis mengarah ke `/admin` (atau `/client` bila portal klien aktif). |
| `FEATURE_ANALYTICS` | `true` | Pencatatan kunjungan ramah privasi (`RecordWebsiteVisit`) dan menu *Histori Kunjungan*. Otomatis nonaktif bila `FEATURE_CMS_WEBSITE=false`. |
| `FEATURE_PAYMENTS` | `true` | Mesin pembayaran multi-gateway (Midtrans, Xendit, Duitku, TriPay, Transfer Manual), webhook `/webhooks/payments/*`, serta cetak Invoice/Kwitansi A4. |
| `FEATURE_CLIENT_PROJECTS` | `true` | Workspace Proyek Klien B2B, Buyer, Undangan, Milestone/Progres, Review, serta panel `/client`. |

Contoh kombinasi preset:

- **Internal Backoffice / ERP Murni:** `FEATURE_CMS_WEBSITE=false`, `FEATURE_ANALYTICS=false`, `FEATURE_CLIENT_PROJECTS=false`, `FEATURE_PAYMENTS=false`.
- **Portal Klien & Billing B2B (Tanpa Blog/CMS Publik):** `FEATURE_CMS_WEBSITE=false`, `FEATURE_ANALYTICS=false`, `FEATURE_CLIENT_PROJECTS=true`, `FEATURE_PAYMENTS=true`.
- **Company Profile & Editorial (Tanpa Portal Klien):** `FEATURE_CMS_WEBSITE=true`, `FEATURE_ANALYTICS=true`, `FEATURE_CLIENT_PROJECTS=false`, `FEATURE_PAYMENTS=false`.

---

## 3. Membuat Modul Bisnis Baru (`core:make-module`)

Seluruh model bisnis mewarisi `App\Models\BusinessModel` (UUID v7, `created_by`/`updated_by`/`deleted_by`, `SoftDeletes`, dan jejak audit perubahan kolom).

Berkat `App\Support\ModelRegistry`, penambahan modul bisnis baru **tidak lagi** menuntut pengeditan manual ke banyak file inti (`UserReferences`, `Retention`, `LocalBackup`, `RecordPolicy`, `AppServiceProvider`, `AccessSeeder`, maupun `AdminNavigation`).

Gunakan generator satu perintah:

```bash
php artisan core:make-module WorkOrder --group=content
```

Perintah di atas menghasilkan 8 berkas standar Core System:

1. `app/Models/WorkOrder.php` — turunan `BusinessModel` dengan `permissionPrefix()` mandiri.
2. `database/migrations/*_create_work_orders_table.php` — skema UUID v7 aditif lengkap dengan kolom aktor audit dan `softDeletes()`.
3. `database/factories/WorkOrderFactory.php` — factory siap pakai untuk pengujian.
4. `app/Filament/Resources/WorkOrderResource.php` — resource Filament mandiri (`form()`, `table()`, `TrashedFilter`, tombol aksi ikon standar, dan penempatan grup sidebar melalui `adminNavigationGroupKey()`).
5. `app/Filament/Resources/WorkOrderHandlers/{ListRecords,CreateRecord,EditRecord}.php` — handler halaman CRUD bertransaksi.
6. `tests/Feature/WorkOrderModuleTest.php` — pengujian integrasi in-memory untuk UUID v7, audit, soft delete, dan otorisasi `Gate`.

Setelah menyesuaikan kolom pada migrasi, model, dan resource:

```bash
php artisan migrate
php artisan db:seed --class=AccessSeeder
./vendor/bin/phpunit tests/Feature/WorkOrderModuleTest.php
```

`AccessSeeder` secara otomatis membaca `WorkOrder::permissionPrefix()` dari `ModelRegistry`, membuat 7 permission CRUD (`work_orders.{view,view_all,create,update,delete,restore,force_delete}`), dan memberikannya kepada role `Owner` tanpa menimpa kustomisasi role lain.

### Opsi Kustomisasi pada `BusinessModel`

Pada subclass `BusinessModel`, Anda dapat menimpa metode opsional berikut:

- `public static function permissionPrefix(): ?string` — menentukan prefix permission CRUD di `RecordPolicy` dan `AccessSeeder`.
- `public static function participatesInTrashRetention(): bool` — kembalikan `false` bila tabel bisnis tidak boleh ikut dibersihkan oleh `core:prune-trash` (mis. `Setting`).
- `public static function trashRetentionPriority(): int` — urutan penghapusan permanen di Sampah (`< 50` untuk tabel anak/detail, `50` bawaan, `> 50` untuk tabel induk/master).
- Cast kolom `encrypted` / `encrypted:array` / `encrypted:json` otomatis dideteksi `ModelRegistry::encryptedColumns()` untuk ikut diverifikasi dekripsinya pada restore drill `core:backup`.

---

## 4. Core Engines Lintas-Sistem (Siap Pakai di Modul Baru)

### A. Penomoran Dokumen Otomatis (`App\Services\SequenceGenerator`)

Menghasilkan nomor dokumen berurutan bebas duplikat menggunakan `lockForUpdate()` pada tabel `document_sequences` dan menghormati zona waktu situs di `SiteSettings`:

```php
use App\Services\SequenceGenerator;

// Contoh hasil: "NERP/PO/XII/2026/0001" (reset otomatis setiap pergantian bulan)
$poNumber = app(SequenceGenerator::class)->next(
    scopeKey: 'procurement.purchase_order',
    pattern: '{PREFIX}/PO/{ROMAN_MM}/{YYYY}/{SEQ:4}',
    reset: SequenceGenerator::RESET_MONTHLY,
);
```

Placeholder yang tersedia: `{PREFIX}` (otomatis dari `Brand::codePrefix()`), `{YYYY}`, `{YY}`, `{MM}`, `{DD}`, `{ROMAN_MM}` (`I`–`XII`), `{SEQ}` / `{SEQ:N}` (`1`–`12` digit). Mode reset: `RESET_YEARLY`, `RESET_MONTHLY`, `RESET_DAILY`, `RESET_NEVER`. Gunakan `peek(...)` untuk pratinjau tanpa menaikkan counter.

### B. Checkout Multi-Gateway Lintas Domain (`App\Contracts\Payable`)

Seluruh 5 driver pembayaran (`Midtrans`, `Xendit`, `Duitku`, `TriPay`, `ManualTransfer`) menerima kontrak `App\Contracts\Payable`. Model baru seperti `Order`, `Booking`, atau `Subscription` cukup mengimplementasikan `Payable` lalu memanggil `App\Services\Payments\PayableCheckoutService` (bahkan ketika `FEATURE_CLIENT_PROJECTS=false`):

```php
use App\Contracts\Payable;
use App\Services\Payments\PayableCheckoutService;

$checkout = app(PayableCheckoutService::class)->createCheckout(
    payable: $order,
    gateway: $activeGateway,
    urls: ['return_url' => route('orders.payment.return', $order)],
);
```

`PayableCheckoutService` otomatis memvalidasi status aktif gateway, mata uang, kelengkapan kredensial Sandbox/Production, allowlist domain HTTPS resmi `checkout_url`, serta verifikasi tanda tangan & nominal webhook melalui `verifyWebhookForExpectedOrder(...)`.

### C. Workflow Status Master DB & *Maker-Checker* (`HasStatusWorkflow`)

Untuk modul bisnis yang membutuhkan perpindahan status berizin dan pemisahan pengaju vs penyetuju (*Maker-Checker*):

1. Tambahkan `use App\Models\Concerns\HasStatusWorkflow;` pada subclass `BusinessModel`.
2. Definisikan `workflowStatusModel()` (menunjuk ke tabel master status non-ENUM) serta `workflowTransitionModel()` atau `workflowTransitionsMap()`:

```php
public static function workflowTransitionsMap(): array
{
    return [
        'draft' => ['submitted' => 'purchase_requests.submit'],
        'submitted' => [
            'approved' => ['permission' => 'purchase_requests.approve', 'maker_checker' => true],
            'rejected' => ['permission' => 'purchase_requests.approve', 'requires_note' => true],
        ],
    ];
}
```

3. Pasang tombol Filament siap pakai `App\Filament\Shared\Actions\WorkflowTransitionAction::make()` pada `recordActions()` atau header halaman detail. Aturan transisi, permission server-side (tanpa bypass `Owner`), larangan self-approval, dan kewajiban catatan penolakan ditegakkan hingga ke event Eloquent `saving`.

### D. Ekspor & Impor CSV Massal Berbasis Antrean (`TabularCsv`)

- **Ekspor CSV Aman:** Pasang `App\Filament\Shared\Actions\CsvExportAction::make('work-orders', ['code', 'name'], fn ($actor) => ...)` pada `headerActions()`. Seluruh sel disanitasi dari OWASP CSV Formula Injection (`=`, `+`, `-`, `@`, `\t`, `\r`) dan dikirim ber-UTF-8 BOM.
- **Impor CSV Terkelola:** Buat class yang mengimplementasikan `App\Contracts\CsvImportHandler`, lalu pasang `App\Filament\Shared\Actions\QueuedCsvImportAction::make(WorkOrderImportHandler::class)`. Berkas disimpan terisolasi di `storage/app/private/imports` (`0600`), mendukung pemisah `,` maupun `;` (Excel Indonesia), diproses lewat `ProcessCsvImportJob` dengan progress bar `0–100%` di `/admin/queues`, mengirim notifikasi lonceng saat selesai, dan menghapus berkas sementara otomatis.

### E. Manajemen Sesi/Perangkat Aktif & Self-Hosted Webfonts

- **Perangkat Aktif & Riwayat Login:** Halaman `Profil & Keamanan` di `/admin` dan `/client` menampilkan daftar perangkat aktif (`ActiveSessionManager`, menggunakan token HMAC sehingga ID cookie `sessions.id` tidak pernah diekspos ke HTML/Livewire), aksi *Putuskan* per perangkat, *Keluar dari Perangkat Lain* (merotasi `remember_token`), riwayat login/gagal login ber-throttle (`AuthSecuritySubscriber`), serta aksi *Cabut Semua Sesi* pada daftar `Pengguna`.
- **Self-Hosted Webfonts:** `public/fonts/local-fonts.css` dan `NonBlockingFontProvider` menyajikan WOFF2 variabel lokal tanpa pemanggilan ke `fonts.googleapis.com` maupun `fonts.bunny.net` (100% siap jaringan intranet tertutup).

### F. Cetak Dokumen A4 Korporat & Verifikasi QR (`PrintableDocument`)

Untuk mencetak dokumen bisnis apa pun (*Purchase Order, Surat Jalan, Penawaran/Quotation, SPK, BAST, Kwitansi*) lengkap dengan kop badan usaha dari `SiteSettings`, kolom tanda tangan, dan kode QR SVG terverifikasi tanda tangan kriptografis HMAC (`/verify/document`):

```php
use App\Support\PrintableDocument;

return PrintableDocument::make('Purchase Order', 'NERP/PO/XII/2026/0009')
    ->stamp('APPROVED', 'success')
    ->recipient('Kepada Vendor', 'PT Mitra Teknologi', ['Jl. Sudirman Kav. 10, Jakarta'])
    ->metadata('Rincian PO', ['Tanggal Terbit' => '11 Des 2026', 'Gudang' => 'Utama'])
    ->table(
        columns: [
            ['key' => 'item', 'label' => 'Uraian', 'align' => 'left'],
            ['key' => 'qty', 'label' => 'Qty', 'align' => 'right'],
            ['key' => 'total', 'label' => 'Jumlah', 'align' => 'right'],
        ],
        rows: [
            ['item' => ['title' => 'Server Rack 2U', 'subtitle' => 'Garansi 3 tahun'], 'qty' => '2', 'total' => 'Rp 48.000.000'],
        ],
        totals: [
            ['label' => 'Total PO', 'value' => 'Rp 48.000.000', 'emphasis' => true],
        ],
    )
    ->signatures([
        ['role' => 'Dibuat Oleh', 'name' => 'Budi Santoso', 'title' => 'Procurement'],
        ['role' => 'Disetujui Oleh', 'name' => 'Siti Rahma', 'title' => 'Finance'],
    ])
    ->withSignedVerification('11 Des 2026', 'APPROVED')
    ->toResponse();
```

### G. System Announcement Banner & Sinkronisasi Backup S3/Cloudflare R2

- **Banner Pengumuman Internal Terjadwal (`App\Services\SystemAnnouncement`):** Dikelola langsung dari **Pengaturan → Pengumuman sistem terjadwal** (`settings.general.update`), mendukung pemilihan panel (`/admin` dan/atau `/client`), jendela waktu mulai/berakhir UTC, konten bilingual, tautan aksi tervalidasi, serta tombol tutup per pengumuman di browser.
- **Replikasi Backup Terenkripsi ke S3 / Cloudflare R2 (`OffsiteBackupReplicator`):** Setel `GAVREKA_OFFSITE_BACKUP_ENABLED=true` beserta kredensial bucket HTTPS di `.env` (atau jalankan `php artisan core:backup --offsite`). Hanya bundel lokal yang sudah lolos uji pemulihan yang diarsipkan (tanpa menyertakan `recovery.json` dan `.env`), dienkripsi chunked **`AES-256-GCM`** di sisi server sebelum diunggah dengan AWS Signature V4, dirotasi sesuai `GAVREKA_OFFSITE_BACKUP_KEEP_COUNT`, dan dipantau di `OperationalHealth` (`offsite_backup`).

---

## 5. Referensi Perintah Operasional `core:*`

Seluruh perintah CLI operasional menyediakan nama generik `core:*` (dengan tetap mempertahankan kompatibilitas mundur `gavreka:*`):

| Perintah `core:*` | Fungsi |
| --- | --- |
| `php artisan core:init` | Konfigurasi nama merek, warna tema, prefiks kode, dan feature flags. |
| `php artisan core:make-module {Nama}` | Scaffold modul bisnis lengkap sesuai standar UUID v7 + Filament + Test. |
| `php artisan core:initialize` | Menghasilkan `APP_KEY` hanya bila masih kosong. |
| `php artisan core:create-owner` | Membuat akun `Owner` interaktif tanpa password bawaan di kode. |
| `php artisan core:check` | Pemeriksaan cepat kesiapan instalasi (key, DB, status master, aset, storage, Owner). |
| `php artisan core:health --strict` | Pemeriksaan kesehatan operasional, keamanan sesi, antrean, log error, dan backup. |
| `php artisan core:backup` | Backup privat SQLite / `mysqldump --no-tablespaces` + media + lampiran privat + drill verifikasi. |
| `php artisan core:offsite-restore {arsip}` | Dekripsi arsip off-site (object key atau berkas `.zip.enc`) ke folder privat + cek manifest; data aktif tidak diubah. |
| `php artisan core:queue-tick` | Pemroses antrean terprioritas ramah cron shared hosting + heartbeat worker. |
| `php artisan core:client-project-tick` | Pemeliharaan terjadwal undangan, jatuh tempo tagihan, dan pengingat pembayaran. |
| `php artisan core:publish-scheduled` | Menerbitkan konten terjadwal yang sudah jatuh tempo UTC. |
| `php artisan core:secure-accounts` | Memeriksa kesiapan MFA seluruh admin aktif sebelum mengunci kewajiban 2FA. |
| `php artisan core:prune-trash` | Pratinjau / eksekusi (`--force`) retensi Sampah sesuai aturan proteksi model. |
| `php artisan core:prune-audit` | Pratinjau / eksekusi (`--force`) retensi `activity_log`. |
| `php artisan core:prune-error-logs` | Pratinjau / eksekusi (`--force`) retensi rekap `system_error_logs`. |
| `php artisan core:prune-queues` | Pratinjau / eksekusi (`--force`) retensi riwayat terminal `queue_job_runs`. |
| `php artisan core:prune-technical-logs` | Pratinjau / eksekusi (`--force`) retensi log webhook/notifikasi/verifikasi/failed jobs. |
| `php artisan core:prune-visits` | Pratinjau / eksekusi (`--force`) retensi histori kunjungan publik. |
