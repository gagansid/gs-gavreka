# Gavreka — Modular Business & Editorial Core Platform

Monolit bisnis bilingual (Indonesia & Inggris) berbasis **Laravel 12 + Blade + Filament 5** yang dirancang sekaligus sebagai **Core System (Starter Kit)** siap kloning untuk membangun sistem baru (ERP internal, portal klien B2B & penagihan, maupun platform web/editorial perusahaan). Repository: `gagansid/gs-gavreka`.

## Stack Inti

- PHP 8.3+, Laravel 12, Filament 5, Livewire 4.
- MySQL/MariaDB untuk produksi (kompatibel shared hosting maupun VPS); SQLite (WAL) untuk pengembangan lokal & pengujian `:memory:`.
- Tailwind CSS 4 dan Vite 7 (Node.js 22.12+ saat build aset).
- Spatie Laravel Permission & Activitylog dengan primary/foreign key **UUID v7**, audit aktor (`created_by`, `updated_by`, `deleted_by`), dan `SoftDeletes` pada seluruh model bisnis (`BusinessModel`).
- Tanpa ketergantungan Redis atau proses daemon khusus untuk fitur inti — antrean terkelola, pengingat tagihan, penerbitan terjadwal, serta backup berjalan melalui cron Laravel standar.

## Jalankan Secara Lokal

```bash
composer install
cp .env.example .env
php artisan core:initialize
```

Pilih database di `.env` (buat `database/database.sqlite` kosong untuk SQLite, atau database kosong MySQL/MariaDB dan isi `DB_*`):

```bash
php artisan migrate --seed
php artisan storage:link
npm ci
npm run build
php artisan core:create-owner
php artisan core:check
php artisan serve
```

- Website Publik: `http://127.0.0.1:8000/id` dan `/en` (saat `FEATURE_CMS_WEBSITE=true`).
- Panel Admin: `http://127.0.0.1:8000/admin`.
- Portal Klien / Buyer: `http://127.0.0.1:8000/client` (saat `FEATURE_CLIENT_PROJECTS=true`).
- Tidak ada akun atau password bawaan dalam source code.

## Pakai Sebagai Core System (Clone Proyek Baru)

Saat memulai sistem baru dari repositori ini, jalankan `core:init` untuk mengganti identitas merek, warna tema, kode prefiks dokumen, serta memilih modul yang ingin diaktifkan, lalu gunakan `core:make-module` untuk men-scaffold modul domain baru tanpa mengedit file inti:

```bash
php artisan core:init --name="Nama Sistem Baru" --prefix=NSB --cms=false --client-projects=true
php artisan core:make-module WorkOrder --group=content
```

Panduan lengkap preset modul, `ModelRegistry`, dan daftar perintah `core:*` tersedia di [docs/CORE-STARTER-KIT.md](docs/CORE-STARTER-KIT.md).

## Kapabilitas Utama

- **Fondasi Core & Keamanan:** RBAC berbasis permission & kepemilikan tanpa bypass global `Owner`, MFA aplikasi (TOTP + recovery code) & verifikasi kanal email/WhatsApp OTP dengan persistent Livewire guard, manajemen perangkat/sesi aktif & audit login (`ActiveSessionManager` + `AuthSecuritySubscriber`), enkripsi sesi, sanitasi EXIF/polyglot unggahan gambar (`PublicImageSanitizer`), anti-SSRF + DNS pinning pada webhook/WhatsApp/custom SMTP, self-hosted webfonts bebas CDN eksternal (`public/fonts/local-fonts.css`), serta Cloudflare Turnstile opsional.
- **White-Label, Feature Flags, & Core Engines (`config/platform.php`):** Sakelar runtime `FEATURE_CMS_WEBSITE`, `FEATURE_ANALYTICS`, `FEATURE_PAYMENTS`, dan `FEATURE_CLIENT_PROJECTS`, identitas merek terpusat (`App\Support\Brand`), auto-discovery `App\Support\ModelRegistry`, engine penomoran dokumen atomik (`SequenceGenerator`), kontrak checkout lintas-domain (`App\Contracts\Payable` + `PayableCheckoutService`), state-machine workflow & *Maker-Checker* (`HasStatusWorkflow` + `WorkflowTransitionAction`), ekspor/impor CSV massal berbasis antrean (`TabularCsv` + `ProcessCsvImportJob`), engine cetak dokumen A4 + verifikasi QR HMAC (`PrintableDocument`), serta banner pengumuman sistem terjadwal (`SystemAnnouncement`).
- **Operasional, Antrean, & Log Error:** Monitor Antrean multi-channel (`/admin/queues`, `core:queue-tick`), Pelacakan Log Error ter-deduplikasi + diagnostik lokal (`/admin/error-logs`), Multi-User Pengirim Email (`/admin/mail-senders`), kesehatan sistem (`/admin/operations`, `core:health`), backup lokal privat SQLite/`mysqldump --no-tablespaces` dengan drill verifikasi dekripsi + replikasi cloud S3/Cloudflare R2 terenkripsi `AES-256-GCM` (`core:backup`), serta retensi manual eksplisit (`core:prune-*`).
- **Workspace Proyek Klien & Portal Buyer (`/client`):** Siklus hidup proyek B2B dari estimasi/RAB, persetujuan addendum, milestone, checklist, diskusi, lampiran privat (`client_private`), hingga moderasi testimoni publik berizin buyer.
- **Mesin Pembayaran & Dokumen Finansial:** Integrasi Sandbox/Production terenkripsi untuk Midtrans, Xendit, Duitku, TriPay, dan Transfer Manual, rekonsiliasi webhook ber-tanda tangan, ekspor CSV aman dari formula injection, serta cetak Invoice/Kwitansi A4 & halaman legal ToS/Refund siap KYC.
- **CMS Bilingual & Perangkat Editorial:** Artikel, portofolio proyek, halaman kustom & legal, pustaka media, menu navigasi, working copy privat anti-konflik, riwayat revisi terenkripsi, alias slug, SEO/JSON-LD/Sitemap/RSS, serta analitik kunjungan ramah privasi.

## Verifikasi

```bash
composer validate --strict
./vendor/bin/pint --test
./vendor/bin/phpunit
npm run test:ui
npm run build
php artisan core:check
```

Seluruh test PHPUnit berjalan terisolasi menggunakan SQLite `:memory:` tanpa menyentuh database lokal.

## Dokumentasi Rujukan

- [Panduan Core System / Starter Kit](docs/CORE-STARTER-KIT.md)
- [Arsitektur](docs/architecture/README.md) & [Spesifikasi](docs/SPEC.md)
- [Proyek Klien & Pembayaran](docs/CLIENT-PROJECTS.md)
- [Manajemen Antrean](docs/QUEUE-MANAGEMENT.md) & [Pelacakan Log Error](docs/ERROR-TRACKING.md)
- [Operasional Lokal & Backup](docs/LOCAL-OPERATIONS.md) & [Deployment VPS](docs/deployment/vps.md) & [Deployment Rumahweb](docs/deployment/rumahweb.md)
- [Panduan Admin](docs/ADMIN.md), [Standar UI Admin](docs/ADMIN-UI-STANDARD.md), & [Identitas Brand](docs/BRAND.md)
