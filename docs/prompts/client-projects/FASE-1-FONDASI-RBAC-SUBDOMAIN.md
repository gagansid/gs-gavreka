# Prompt Fase 1 — Fondasi, Dual-Routing Subdomain, Master Status, RBAC, Disk Privat & Pengaturan

> Salin seluruh isi di bawah garis ini ke agen coding yang bekerja di repository `gs-gavreka`.  
> **Urutan:** Fase **1 dari 6** · **Spesifikasi:** `docs/CLIENT-PROJECTS.md` (`K1`–`K15` terkunci).

---

## 1. Peran & Tujuan Fase 1

Kamu adalah **Senior Engineer Laravel 12 + Filament 5** di repository `gs-gavreka` (monolit, SQLite lokal, PHP 8.3, Node 22).

Tujuan **Fase 1** adalah menyiapkan seluruh **fondasi infrastruktur, keamanan, master data, dan otorisasi** untuk modul **Manajemen Proyek Klien & Portal Buyer** tanpa merusak satu pun fitur atau test eksisting:
1. Dual-routing 3 permukaan (`gavreka.id`, `admin.gavreka.id`, `client.gavreka.id`) via `.env` dengan fallback otomatis ke path mode lokal (`/id`, `/admin`, `/client`).
2. Disk penyimpanan privat `client_private` (`'serve' => false`) + perluasan `LocalBackup` & `OperationalHealth`.
3. Lima tabel **Master Status** non-ENUM beserta guard proteksi kode inti dan Filament Resource pengelolaannya.
4. Migrasi **Permission & Preset Role** baru (termasuk `settings.payment.update` dan `client_portal.access`) + `PermissionCatalog` + `AccessSeeder`.
5. Penyempurnaan `AuditObserver` (masking key/secret payment gateway & kondisional `publication_status_id` saat restore) + `RelationAudit`.
6. Tab baru **Proyek Klien & Billing** pada halaman `SiteSettings`.

**Batas Fase 1:** Jangan dulu membuat CRUD Buyer, Portal Buyer, Proyek Klien, Progres, atau Payment Gateway — fokus pada fondasi kokoh yang teruji 100%.

---

## 2. Wajib Dibaca Sebelum Mengubah Apa Pun

1. `AGENTS.md` (seluruh 13 aturan wajib).
2. `docs/CLIENT-PROJECTS.md` (Bagian 1, 2, 5, 7, 8), `docs/SPEC.md`, `docs/ADMIN-UI-STANDARD.md`.
3. Berkas kode acuan:
   - `config/gavreka.php`, `config/filesystems.php`, `routes/web.php`
   - `app/Providers/Filament/AdminPanelProvider.php`
   - `app/Models/{BusinessModel,ProjectStatus,PageTranslation,User}.php`
   - `app/Filament/Shared/{RecordResource,ResourceFields,ResourceTable,PermissionCatalog,AdminDefaults}.php`
   - `app/Filament/Resources/ProjectStatusResource.php`, `app/Filament/Pages/SiteSettings.php`
   - `app/Observers/AuditObserver.php`, `app/Services/{RelationAudit,LocalBackup,OperationalHealth,SiteSettings}.php`
   - `database/seeders/AccessSeeder.php` & contoh migrasi `database/migrations/2026_11_04_000002_add_analytics_permission.php`

---

## 3. Batasan Keras

- Buat branch kerja baru dari HEAD bersih (mis. `feat/client-projects-phase-1`), **jangan push**.
- Jangan menjalankan `migrate:fresh`, `db:wipe`, mengganti `APP_KEY`, atau menjalankan migrasi pada `database/database.sqlite` tanpa persetujuan eksplisit pemilik + backup terverifikasi.
- Test **hanya** memakai SQLite `:memory:`; pastikan `bootstrap/cache/config.php` dihapus sebelum `php artisan test`.
- Semua model bisnis turunan `BusinessModel` (UUID v7, `created_by/updated_by/deleted_by`, soft delete). Tanpa ENUM database. Tanpa Owner bypass global.
- Seluruh string baru wajib lengkap di `lang/id` dan `lang/en` (`LanguageParityTest` harus lulus).

---

## 4. Pekerjaan Detail Fase 1

### 4.1 Dual-Routing Subdomain (`K14`)
1. Tambahkan konfigurasi pada `config/gavreka.php`:
   ```php
   'domains' => [
       'public' => env('GAVREKA_PUBLIC_DOMAIN') ?: null,
       'admin' => env('GAVREKA_ADMIN_DOMAIN') ?: null,
       'client' => env('GAVREKA_CLIENT_DOMAIN') ?: null,
   ],
   ```
   Tambahkan contoh komentarnya di `.env.example` (tanpa mengubah `.env` lokal atau mengaktifkan subdomain secara default).
2. Perbarui `AdminPanelProvider`:
   - Bila `config('gavreka.domains.admin')` terisi → `->domain(config('gavreka.domains.admin'))->path('')`.
   - Bila kosong (lokal/testing) → tetap `->path('admin')`.
   - Tambahkan grup navigasi `'admin.client_projects'` pada `->navigationGroups(...)` tepat setelah `'admin.content'`.
3. Perbarui `routes/web.php` & tambah middleware domain ringan:
   - Pada mode subdomain aktif:
     - Grup rute publik terikat ke `GAVREKA_PUBLIC_DOMAIN`.
     - Rute `editor.preview` (`/{locale}/preview/{kind}/{translation}`) dipetakan ke `GAVREKA_ADMIN_DOMAIN` agar tetap memakai host-only cookie sesi admin.
     - Permintaan `/robots.txt` pada `GAVREKA_ADMIN_DOMAIN` dan `GAVREKA_CLIENT_DOMAIN` mengembalikan `User-agent: *\nDisallow: /` (`text/plain`).
     - Middleware menambahkan header `X-Robots-Tag: noindex, nofollow` pada seluruh respons host admin & client.
     - Permintaan rute publik/sitemap pada host admin/client dan `/admin` pada host publik mengembalikan `404`.
   - Pada mode path (lokal/testing, domain `null`): perilaku seluruh rute publik, preview, sitemap, dan `/admin` tetap 100% kompatibel dengan test eksisting!
4. Tambahkan `'client'` dan `'webhooks'` ke daftar slug terlarang pada `PageTranslation` (validasi di event model `saving` + pesan validasi bilingual).

### 4.2 Disk Privat `client_private`, Backup & Health Check
1. Tambahkan disk `client_private` di `config/filesystems.php`:
   - `driver => 'local'`, `root => storage_path('app/private/client-projects')`, `'serve' => false`, `'visibility' => 'private'`.
2. Perluas `App\Services\LocalBackup`:
   - Pada `create()`: jika direktori `client_private` ada, salin seluruh file di dalamnya (tanpa symlink!) ke `$dir/client-private/...` dengan permission `0700`/`0600` dan masukkan hash SHA-256 ke `manifest.json` (`client-private/...`).
   - Pada `verify()`: manifest sudah memverifikasi semua hash di `$manifest['files']`; tambahkan dukungan array kolom terenkripsi baru nanti (`payment_gateways` bila tabelnya sudah ada).
3. Perluas `App\Services\OperationalHealth`:
   - Tambahkan check `client_private_storage` (memastikan parent/folder disk privat dapat ditulis dan bukan symlink).

### 4.3 Lima Tabel Master Status (Non-ENUM) + Resource Admin
Buat migrasi aditif (mis. `2026_11_25_100001_create_client_project_status_masters.php`) dengan `down()` lengkap:
1. `client_invitation_statuses`: `id` UUID, `code` unique, `name` JSON, `color`, `sort_order`, `is_active`, `is_system`, audit + soft delete. Seed inti (`is_system = true`): `pending`, `accepted`, `expired`, `revoked`.
2. `client_project_statuses`: kolom sama + `description` JSON nullable + `is_visible_to_buyer` boolean default `true`. Seed 8 kode inti (`is_system = true`): `draft` (`is_visible_to_buyer = false`), `estimation`, `in_progress`, `in_review`, `revision`, `completed`, `on_hold`, `cancelled`.
3. `client_project_status_transitions`: `id` UUID, `from_status_id` FK, `to_status_id` FK, `permission` string, `allowed_actor` string (`internal`/`buyer`/`both`), audit + soft delete, unique `(from_status_id, to_status_id)`. Seed seluruh transisi resmi sesuai diagram `docs/CLIENT-PROJECTS.md`.
4. `client_milestone_statuses`: kolom sama. Seed 5 kode inti: `pending`, `in_progress`, `ready_for_review`, `revision_requested`, `approved`.
5. `client_payment_statuses`: kolom sama. Seed 7 kode inti: `unpaid`, `pending_verification`, `paid`, `rejected`, `overdue`, `cancelled`, `refunded`.

- Buat model `BusinessModel` untuk kelimanya lengkap dengan guard `updating`/`deleting`:
  - Status `is_system = true` tidak bisa dihapus, dinonaktifkan, atau diubah kodenya.
  - Status yang sedang dipakai (cek kondisional `Schema::hasTable` / relasi) tidak bisa dihapus.
- Buat Filament Resource di grup Publikasi (`statuses.*`, mengikuti `ProjectStatusResource` & `ADMIN-UI-STANDARD.md`):
  - `ClientProjectStatusResource`
  - `ClientProjectStatusTransitionResource`
  - `ClientPaymentStatusResource`
  (Sertakan seeder terpisah `ClientProjectMastersSeeder` yang idempoten dengan `firstOrCreate` dan dipanggil juga dari migrasi backfill / `DatabaseSeeder`).

### 4.4 Migrasi Permission, Preset Role & `PermissionCatalog`
Buat migrasi aditif (mis. `2026_11_25_100002_add_client_project_permissions_and_roles.php`):
1. Buat seluruh permission baru (`guard_name = 'web'`):
   - `client_portal.access`
   - `settings.payment.update`
   - `buyers.{view, view_all, create, update, delete, restore, force_delete, assign_team}`
   - `client_invitations.{view, view_all, create, resend, revoke}`
   - `client_projects.{view, view_all, create, update, delete, restore, force_delete, collaborate_all, assign_team, transition, view_financials}`
   - `client_progress.{view, create, update, delete, comment, internal_note}`
   - `client_payments.{view, view_all, create, update, delete, verify, refund}`
   - `client_reviews.{view, view_all, reply, moderate}`
2. Berikan permission operasional baru ke `Owner` (semua kecuali `client_portal.access`) dan `Admin` (semua operasional klien termasuk `client_projects.create`, `*.view_all`, `client_projects.collaborate_all`, `*.assign_team`, `client_invitations.*`, `client_payments.verify`, `client_reviews.moderate`, `settings.payment.update`; **tanpa** `*.force_delete` dan tanpa `client_portal.access`), catat audit relasi.
3. Buat preset role baru bila belum ada (tanpa menimpa role eksisting yang sudah dikustomisasi):
   - `Account / Lead PIC` (tanpa `client_projects.create`, tanpa `*.view_all`, tanpa `client_invitations.create` — configurable di UI Role!)
   - `Project Developer` (fokus `client_projects.view`, `client_progress.*`, `client_reviews.view` — tanpa akses finansial `K4`)
   - `Finance / Billing`
   - `Buyer` (hanya `client_portal.access`)
4. Perbarui `AccessSeeder` (untuk instalasi baru), `PermissionCatalog` (urutan modul & kolom aksi baru), dan `lang/{id,en}/{modules,permissions}.php`.
5. Perbarui `User::canAccessPanel(Panel $panel)`:
   - Panel `'admin'` mewajibkan `dashboard.access`.
   - Panel `'client'` (siap dipakai Fase 2) mewajibkan `client_portal.access`.

### 4.5 Penyempurnaan `AuditObserver` & `RelationAudit`
1. Pada `AuditObserver::record()`: perluas regex penyamaran rahasia menjadi `/password|token|secret|recovery|two_factor|server_key|api_key|private_key/i` agar seluruh kredensial payment gateway otomatis `[REDACTED]`.
2. Pada `AuditObserver::restored()`: masukkan `'publication_status_id'` ke `changed_fields` **hanya** jika `array_key_exists('publication_status_id', $m->getAttributes())`.
3. Pada `RelationAudit::snapshot()`: tambahkan dukungan relasi `['tags', 'members', 'roles', 'permissions', 'handlers', 'assignees', 'buyers']` (dengan snapshot atribut pivot relevan seperti `is_primary`, `project_role_label`, `revoked_at` bila ada).

### 4.6 Tab Pengaturan Proyek Klien & Billing (`SiteSettings`)
Tambahkan tab **"Proyek Klien & Billing"** di `app/Filament/Pages/SiteSettings.php` (izin `settings.general.update`):
- `client_project_code_prefix` (default `GVR`)
- `client_invoice_prefix` (default `INV/GVR`)
- `client_receipt_prefix` (default `KW/GVR`)
- `client_default_currency` (`IDR` / `USD`, default `IDR`)
- `client_invitation_ttl_days` (integer 1–30, default `7`)
- `client_payment_reminder_enabled` (boolean, default `true`)
- `client_payment_reminder_days_before` (integer 1–14, default `3`)
- Sakelar notifikasi email per kategori: `client_notify_email_invitations`, `client_notify_email_estimation`, `client_notify_email_progress`, `client_notify_email_payments`, `client_notify_email_reviews` (default `true`).

---

## 5. Pengujian Wajib Fase 1 (PHPUnit SQLite `:memory:`)

Buat `tests/Feature/ClientProjectFoundationTest.php` yang membuktikan:
1. Dual-routing: mode path default tidak merusak rute eksisting; mode subdomain aktif memisahkan host publik, admin (`robots.txt` Disallow, `noindex`, `editor.preview` di host admin), dan menolak `/admin` di host publik serta slug terlarang `client` pada `PageTranslation`.
2. Kelima master status ter-seed benar; status inti (`is_system`) tidak bisa dihapus, dinonaktifkan, atau diubah kodenya; CRUD status non-inti berjalan sesuai izin `statuses.*`.
3. Permission & preset role baru sesuai spesifikasi (`Account / Lead PIC` tidak punya `client_projects.create` awalnya; `Project Developer` tidak punya `view_financials`/`client_payments.view`; `Buyer` ditolak `canAccessPanel('admin')` dan lolos `canAccessPanel('client')`).
4. `AuditObserver` menyamarkan kolom `server_key`/`webhook_secret`/`token_hash` menjadi `[REDACTED]` dan event `restored` pada model non-publikasi tidak memunculkan `publication_status_id`.
5. `LocalBackup` membackup dan memverifikasi SHA-256 berkas di disk `client_private`.
6. Tab Pengaturan Proyek Klien & Billing tersimpan & terbaca melalui `SiteSettings`.
7. `LanguageParityTest` lulus 100%.

---

## 6. Verifikasi & Laporan Akhir Fase 1

Jalankan dan laporkan output aktual:
```bash
rm -f bootstrap/cache/config.php
composer validate --strict
vendor/bin/pint --test
php artisan test
npm run test:ui
npm run build
git diff --check
```
Commit perubahan Fase 1 secara rapi (Conventional Commits, mis. `feat(client-projects): phase 1 foundation, subdomain routing, masters, and rbac`), **jangan push**, dan laporkan tabel file, migrasi, permission, jumlah test/assertion sebelum vs sesudah, serta catatan bahwa migrasi database instalasi menunggu persetujuan pemilik.
