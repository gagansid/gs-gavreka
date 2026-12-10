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

## 4. Referensi Perintah Operasional `core:*`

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
