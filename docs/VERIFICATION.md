# Verifikasi — 31 Oktober 2026

## Lulus

- `composer validate --strict`: valid.
- `composer audit --no-dev`: tidak ada advisory kerentanan yang dilaporkan.
- `npm audit --audit-level=high`: 0 vulnerabilities.
- `php vendor/bin/pint --test`: passed.
- `php artisan test --compact`: **30 tests, 131 assertions**, tanpa failed/risky test.
- Suite dijalankan dengan route cache aktif; pengaturan wajib 2FA tetap berlaku.
- `npm run build` melalui runtime Node 22: build Vite berhasil (website dan tema admin).
- `php artisan optimize`: cache konfigurasi, route, view, ikon, dan komponen Filament berhasil.
- `php artisan gavreka:check`: 7 pemeriksaan instalasi lokal berstatus OK.
- Migrasi dan seed diuji dari database kosong melalui SQLite in-memory pada suite.
- Logo diekspor SVG/PNG dan brand board diperiksa secara visual dari file hasil render.

## Cakupan pengujian

Halaman publik bilingual, locale tidak valid, perlindungan draft/jadwal/konten terhapus, penerbitan per bahasa, UUID dan relasi permission, ownership scope, larangan publish tanpa izin, cron due-only dan idempotent, audit before/after/soft delete/relasi, enkripsi dan redaksi rahasia, restore ke Draft, kategori dan status inti, kontak, sanitasi Markdown, render halaman dashboard, form tulisan dan proyek, pengaturan berdasarkan permission, 2FA, login, sitemap, serta modal perbandingan perubahan.

## Belum diverifikasi pada lingkungan nyata

- Pemeriksaan visual website/admin dalam browser desktop/mobile: gerbang izin browser menolak akses localhost; tidak dilakukan bypass.
- Migrasi/integrasi pada MySQL/MariaDB Rumahweb dan resource limit paket Medium.
- SMTP eksternal, cron cPanel, backup hosting, HTTPS/domain publik, dan deployment.
- Workflow GitHub Actions belum dijalankan di GitHub; file konfigurasinya sudah disiapkan.

Tidak ada deployment atau perubahan DNS yang dilakukan. File `.env`, database lokal, dan kredensial tidak disertakan dalam Git/arsip source.

## Pembaruan tampilan admin — 31 Oktober 2026

- Composer validate, Pint, dan 34 tes PHP / 157 assertion: lulus.
- 3 tes JS resize sidebar (DOM stub): lulus.
- Build Vite dengan Node 22: lulus.
- Login kustom, modal create/edit kategori, badge escaping dan global search scope: teruji.
- Browser gs.POS ditolak gerbang izin; tidak ada verifikasi visual browser baru. Lihat `ADMIN-DESIGN.md`.

## Standarisasi UI admin — 1 November 2026

- Composer validate, Pint: lulus. 51 tes PHP / 318 assertion dan 3 tes JS: lulus. Build Vite: lulus dengan Node 20.18 (peringatan versi; Node 22 tidak tersedia).
- Verifikasi visual browser dilakukan di server QA terpisah (port 8010, database `storage/qa`): desktop 1366×900, mobile 375×812, light/dark. Matriks per modul dan bagian yang belum terverifikasi ada di `ADMIN-STANDARDIZATION.md`.
