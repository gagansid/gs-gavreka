# Prompt: Tindak lanjut audit Gavreka — 22 November 2026

> Salin seluruh isi di bawah garis ini ke agen coding (Claude Code / Codex) yang bekerja di repository `gs-gavreka`.

---

## Peran dan konteks

Kamu adalah engineer senior Laravel 12 + Filament 5 + Blade yang bekerja di repository `gs-gavreka` (monolit, SQLite lokal, PHP 8.3, Node 22). Audit tanggal 22 November 2026 menemukan bahwa inti SPEC sudah terpenuhi dan seluruh pemeriksaan lulus (composer validate --strict, Pint, 103 test / 898 assertion, 3 test JS, build Vite). Namun ada daftar celah di bawah yang **semuanya** harus ditangani. Jangan melewatkan satu poin pun. Untuk tiap poin: perbaiki, tambahkan test, lalu catat hasilnya.

## Wajib dibaca sebelum mengubah apa pun

1. `AGENTS.md` (aturan kerja — mengikat, terutama no. 3, 5, 6, 7, 8, 9, 11, 12, 13).
2. `docs/SPEC.md`, `docs/architecture/README.md`, `docs/PROGRESS.md`, `docs/READINESS-STATUS.md`, `docs/EDITORIAL-TOOLS.md`, `docs/VISITOR-ANALYTICS.md`, `docs/ADMIN-UI-STANDARD.md`, `docs/standards/ui/public-design-tokens.md`.

## Batasan keras (jangan dilanggar)

- Jangan menjalankan `migrate:fresh`, `db:wipe`, `db:seed` ulang yang menimpa data, menghapus data pengguna, mengganti `APP_KEY`, `git push`, deploy, atau mengubah DNS.
- Test **hanya** memakai SQLite `:memory:` (sudah dipaksa `phpunit.xml`). Sebelum `php artisan test`, pastikan tidak ada `bootstrap/cache/config.php` yang bisa membuat test membaca database instalasi (pernah terjadi insiden data terhapus).
- Migrasi baru harus **aditif** dan aman untuk data yang ada. Jangan menjalankan migrasi pada database lokal instalasi kecuali sudah membuat backup (`php artisan gavreka:backup`) dan membandingkan jumlah record sebelum/sesudah; jika ragu, jangan jalankan dan laporkan.
- Pertahankan arsitektur: tanpa API baru, tanpa daemon/dependency baru kecuali benar-benar perlu dan dijelaskan.
- Status berasal dari tabel master, bukan ENUM. Tidak ada bypass global Owner. Permission dicek di server dan di persistence layer.
- Semua string baru untuk pengguna wajib ada di `lang/id` **dan** `lang/en`.
- Audit tidak boleh mencatat password, token, recovery code, secret 2FA, SMTP password, Turnstile secret.
- Jangan commit `.env`, database lokal, kredensial, log, `vendor`, `node_modules`, `storage/app/private`.

## Tahap 0 — Amankan pekerjaan yang belum di-commit (lakukan pertama)

Kondisi: branch `codex/public-frontend-redesign` memiliki 147 file berubah/baru yang belum di-commit (Turnstile, analytics, editorial tools, backup/health/ops command, 6 file test, 3 migrasi `2026_11_04_000001`, `2026_11_04_000002`, `2026_11_07_000001`, lang baru, view baru, docs, aset build). `main` lokal dan `origin/main` hanya berisi "Initial commit".

- Periksa `git status` dan `git diff`; pastikan tidak ada file rahasia/lokal yang ikut (cek `.gitignore`, `storage/`, `*.sqlite`, `replica-destination.json`, screenshot QA privat).
- Commit pekerjaan yang ada ke branch kerja saat ini dalam beberapa commit logis (misalnya: analytics + migrasi; Turnstile; editorial tools; operasional/backup; frontend; docs; build aset). Gunakan Conventional Commits.
- **Jangan push.** Laporkan daftar commit yang dibuat. Semua perbaikan berikutnya juga dibuat sebagai commit terpisah per poin/kelompok.

## Tahap 1 — Prioritas tinggi

### 1. Lengkapi terjemahan validasi Indonesia
- `lang/id/validation.php` hanya ±35 aturan; `lang/en/validation.php` ±200 kunci. Fallback locale `en` (`config/app.php:83`) membuat pengguna Indonesia melihat pesan Inggris.
- Lengkapi **semua** kunci yang ada di `lang/en/validation.php` (termasuk aturan bersarang seperti `between.*`, `gt.*`, `gte.*`, `lt.*`, `lte.*`, `size.*`, `password.*`, `lowercase`, `uppercase`, `current_password`, `prohibited*`, `required_*`, `accepted*`, `decimal`, `enum`, `extensions`, dll.) dengan bahasa Indonesia yang wajar. Pertahankan `attributes`.
- Tambahkan test (atau skrip di test) yang membandingkan kunci bertitik semua file `lang/id/*.php` vs `lang/en/*.php` dan gagal jika ada selisih, agar tidak terulang.

### 2. Izin publish harus dicek dari status tujuan, bukan hanya dari baris transisi
- `app/Services/Publishing.php:36-38` hanya memeriksa `$transition->permission`. `app/Filament/Shared/ResourceFields.php:186-187` mengizinkan membuat transisi ke `published`/`scheduled` dengan permission apa pun berawalan `publication.` (mis. `publication.submit`), sehingga Writer bisa menerbitkan tanpa izin publish.
- Perbaikan di persistence layer: jika status tujuan berkode `published` atau `scheduled`, wajib `publication.publish` selain permission transisi (kecuali proses sistem tanpa user, yaitu cron publish).
- Perbaikan di form/model transisi: tolak penyimpanan transisi menuju `published`/`scheduled` dengan permission selain `publication.publish` (validasi form + pengecekan pada event saving model `PublicationStatusTransition`).
- Pastikan saat `$transition` tidak ditemukan tidak terjadi akses properti pada null (saat ini `$fail` melempar exception, pertahankan perilaku itu dan tambahkan test).
- Test: transisi kustom Draft→Published dengan `publication.submit` tetap tidak bisa dipakai Writer; form transisi menolak kombinasi tersebut; seed bawaan tetap valid.

### 3. Pengaman hapus permanen pengguna belum lengkap
- `app/Models/User.php:35-37` hanya memeriksa author Post/Project dan owner Media.
- Tambahkan pemeriksaan untuk: keanggotaan proyek (`project_user`), `contact_messages.assigned_to`, `editor_drafts`/`content_revisions` milik user, serta kolom audit `created_by`/`updated_by`/`deleted_by` pada tabel bisnis yang mereferensikan user (tentukan pendekatan: blokir, atau set null jika FK `nullOnDelete` — periksa definisi FK di migrasi dan pilih yang konsisten; dokumentasikan keputusan).
- Pesan error bilingual. Test untuk tiap jenis referensi.

### 4. Batasi penugasan role Owner
- Select `roles` pada form user (`ResourceFields.php:209`) dibatasi `access.update`, tetapi tidak memfilter role Owner. Pastikan hanya pengguna yang sudah memiliki role Owner (atau permission khusus yang didefinisikan jelas, bukan nama role untuk akses fitur — cek konsistensi dengan aturan no. 6 AGENTS.md) yang dapat memberi/mencabut role Owner, dan Owner terakhir tidak bisa kehilangan role tersebut.
- Pastikan role tidak bisa diberi permission yang tidak dimiliki pemberinya (cek `PermissionGrants` sudah berlaku pada jalur ini).
- Test: pemegang `access.update` non-Owner tidak dapat menetapkan Owner; Owner terakhir terlindungi.

### 5. Lock scheduler bisa macet 24 jam
- `routes/console.php`: `withoutOverlapping()` default kedaluwarsa 1440 menit. Jika proses crash, `gavreka:publish-scheduled` bisa berhenti sampai 24 jam.
- Beri batas wajar: `publish-scheduled` dan `heartbeat` → `withoutOverlapping(5)`; `health --store` → `withoutOverlapping(10)`; `backup` → sesuai durasi wajar (mis. 120). Pertimbangkan `onOneServer()` hanya jika cache driver mendukung; jangan menambah dependency.
- Tambahkan pemeriksaan di `OperationalHealth` bila ada scheduled translation yang `scheduled_at` sudah lewat > N menit tetapi belum terbit (indikasi scheduler macet), tampil sebagai WARN tanpa secret.

## Tahap 2 — Perlu diperbaiki

### 6. Tanggal terbit asli hilang
- `Publishing.php:57-67`: status selain published/scheduled (termasuk Archived) mengosongkan `published_at`; Archived→Published memberi `published_at = now()`.
- `app/Console/Commands/PublishScheduled.php` mengisi `published_at = now()` bukan `scheduled_at`.
- Perbaikan: tambahkan kolom aditif `first_published_at` (nullable, UTC) pada `post_translations` dan `project_translations` yang diisi sekali saat pertama terbit (backfill dari `published_at` yang ada di migrasi). Cron publish memakai `scheduled_at` sebagai `published_at` (bukan now) bila masih dalam toleransi; tampilkan tanggal publik dari `first_published_at` atau tetapkan aturan yang jelas dan dokumentasikan di SPEC/EDITORIAL-TOOLS.
- Pastikan aturan visibilitas tetap: hanya `published` + `published_at <= now UTC` + parent aktif.
- Test: archive lalu publish ulang mempertahankan tanggal terbit pertama; cron memakai waktu jadwal.

### 7. Profil kontributor dan tautan ke akun nonaktif
- `SiteController.php:81-86`: halaman penulis tampil untuk semua akun aktif walau tanpa konten terbit (memungkinkan enumerasi akun via UUID).
- Perbaikan: `author()` mengembalikan 404 jika user tidak aktif **atau** tidak memiliki artikel/proyek terbit (sebagai author atau anggota) pada locale itu. Jangan membocorkan email atau data draft.
- `resources/views/website/show.blade.php:7` dan `resources/views/website/project-facts.blade.php`: tampilkan nama tanpa tautan bila profil tidak tersedia (akun nonaktif / tanpa konten terbit).
- Test untuk ketiganya.

### 8. Favicon unggahan selalu bertipe SVG
- `resources/views/website/layout.blade.php:9` menetapkan `type="image/svg+xml"` permanen. Tentukan MIME sesuai file (PNG/JPEG/WebP untuk unggahan, SVG hanya untuk aset bawaan `brand/favicon.svg`). Periksa juga favicon panel admin Filament.

### 9. Slug di Sampah memblokir slug baru
- Unique index `(locale, slug)` di `database/migrations/*create_gavreka_tables.php:90` ikut menghitung baris soft-deleted.
- Pilih solusi yang portabel (SQLite lokal, MySQL/MariaDB hosting): mis. validasi keunikan hanya di antara record aktif + tangani konflik saat restore (restore ditolak dengan pesan jelas atau slug diberi akhiran unik dan dicatat audit), lalu sesuaikan indeks melalui migrasi aditif yang aman. Jangan merusak `content_slug_aliases` (`2026_11_07_000001_add_editorial_tools.php:40`); slug lama milik konten lain tetap tidak boleh diambil alih.
- Test: buat → soft delete → buat slug sama → restore yang lama.

### 10. Locale di-hardcode
- Ganti `['id','en']` / regex `id|en` di `app/Http/Controllers/Website/DiscoveryController.php`, `resources/views/website/layout.blade.php:10-13`, `routes/web.php:8,11,16` dan tempat lain (grep `'id','en'`, `id|en`) dengan `config('gavreka.locales')`.

### 11. Daftar publik tanpa batas/pagination
- `SiteController.php:85` (author) dan `:104` (tag) memakai `->get()` tanpa batas → paginasi dengan `posts_per_page` dari pengaturan dan komponen `website/pagination.blade.php` yang sudah ada.
- `SiteController.php:30` `limit(3)` di beranda: jadikan konstanta/konfigurasi yang jelas (atau setting bila disetujui).

### 12. Index database untuk query publik
- Tambahkan migrasi aditif berisi indeks untuk pola `published()` (`PostTranslation.php:28-31`, sama untuk Project): mis. komposit `(locale, publication_status_id, published_at)` pada `post_translations` dan `project_translations`, serta `post_id`/`project_id` bila belum. Periksa indeks yang sudah ada agar tidak duplikat.
- Tinjau N+1 di `cards.blade.php` dan `project-facts.blade.php` (cover, status proyek, anggota): tambahkan eager load yang diperlukan; buktikan dengan test hitung query atau `Model::preventLazyLoading()` di lingkungan non-produksi.
- Perbaiki escaping LIKE di `SiteController.php:39` agar benar juga di SQLite (gunakan `ESCAPE '\'` eksplisit atau pendekatan portabel). Test pencarian dengan `%` dan `_`.

### 13. Ukuran CSS tema admin 760 KB (82 KB gzip)
- Analisis `public/build/assets/theme-*.css` dari `resources/css/filament/admin/theme.css`: pastikan sumber `@source` Tailwind tidak memindai folder yang tidak perlu (vendor penuh, dll.), hapus CSS duplikat/tidak dipakai. Jangan mengubah tampilan; bandingkan visual sebelum/sesudah. Laporkan ukuran akhir.

### 14. Kebersihan kode kecil
- `app/Models/Tag.php:22-27`: hapus cabang mati `class_basename === 'Category'`; periksa pola salin-tempel serupa di `app/Models/PublicationStatus.php:30-34` dan `Category.php`.
- Pastikan pemeriksaan "master sedang dipakai" diterapkan sesuai SPEC (melindungi hapus permanen; tentukan apakah soft delete juga diblokir dan dokumentasikan).
- `resources/views/website/contact.blade.php:34`: label honeypot "Website" — gunakan kunci lang atau pastikan tersembunyi dari pembaca layar dengan benar.

## Tahap 3 — Fitur yang belum ada

### 15. SEO publik
- Open Graph per konten: `og:type=article` untuk artikel (dan tipe yang sesuai untuk proyek), `og:image` dari cover konten (fallback share image situs), `og:locale` + `og:locale:alternate`, `article:published_time`/`modified_time`, `og:site_name`.
- Twitter card (`summary_large_image`).
- JSON-LD: `Organization`/`WebSite` di layout; `Article`/`BlogPosting` untuk artikel; `CreativeWork` untuk proyek; `BreadcrumbList` untuk halaman detail. Escape aman (`@json` / `JSON_HEX_TAG`).
- `hreflang="x-default"` (mengarah ke `/id` atau sesuai keputusan) dan pastikan alternates hanya untuk terjemahan yang terbit.
- Default `og:title` (`layout.blade.php:7`) harus memakai nama situs dari setting, bukan literal "Gavreka".
- Sitemap (`DiscoveryController.php:17-37`, `sitemap.blade.php`): tambahkan `<lastmod>`, `xhtml:link` hreflang antarbahasa, halaman tag dan penulis yang memiliki konten terbit; tetap hanya konten terbit dan parent aktif; hormati pengaturan indexing.
- Test untuk meta di halaman detail, sitemap, dan bahwa draft tidak bocor.

### 16. RSS/Atom feed
- Route `/{locale}/feed.xml` (atau `/blog/feed`) untuk artikel terbit per bahasa, dengan `<link rel="alternate" type="application/rss+xml">` di layout. Konten diambil dari renderer Markdown yang sudah aman (`ContentRenderer`). Tidak membocorkan draft/scheduled. Hormati mode pemeliharaan dan indexing. Test.

### 17. Pencarian situs
- Saat ini hanya filter `q` di daftar blog/proyek (`SiteController.php:37-40`) yang mencocokkan judul dan ringkasan.
- Tambahkan halaman pencarian global `/{locale}/search` yang mencari artikel + proyek terbit pada locale aktif, mencakup judul, ringkasan, dan isi (body), dengan pagination, validasi input, throttle wajar, empty state bilingual, dan desain sesuai token publik. Tanpa dependency/daemon baru (cukup query database). Pastikan tidak tercatat sebagai bocoran draft dan tidak diindeks (`noindex` untuk halaman hasil). Test.

### 18. Setting retensi yang belum dipakai
- `trash_retention_days` dan `audit_retention_days` (`app/Filament/Pages/SiteSettings.php:119-120`) tersimpan tetapi tidak dipakai. SPEC: retensi **tidak** purge otomatis.
- Buat perintah manual seperti `PruneWebsiteVisits` (dry-run bawaan, `--force` untuk eksekusi, ringkasan jumlah, log operasional): `gavreka:prune-trash` (hapus permanen record di Sampah lebih tua dari N hari dengan aturan yang sama seperti hapus permanen UI: master terpakai/status inti/user dengan referensi tetap dilindungi) dan `gavreka:prune-audit`. Jangan dijadwalkan otomatis. Tampilkan informasi di health report. Test.

## Tahap 4 — Test yang belum ada (wajib ditambahkan)

Selain test per poin di atas, tambahkan:
- Mode pemeliharaan: pengunjung melihat pesan bilingual, pengguna berizin `settings.general.update` dapat bypass, status HTTP benar.
- `robots.txt` mengikuti setting indexing; header `X-Robots-Tag`.
- Batasan role Admin sesuai `database/seeders/AccessSeeder.php:28`: tidak bisa mengelola user/role/keamanan kritis/hapus permanen.
- Jalur hapus permanen: hanya dari Sampah, wajib `*.force_delete`, record sistem/status inti/master terpakai/Owner/diri sendiri terlindungi.
- Transisi kustom tanpa izin publish (poin 2) dan penugasan role Owner (poin 4).
- Paritas kunci lang id/en (poin 1).

## Di luar cakupan (jangan dikerjakan, cukup pastikan tercatat di READINESS-STATUS.md)

SMTP nyata & reset sampai inbox, verifikasi mailbox `info@gavreka.co.id`, backup ke perangkat berbeda, aktivasi MFA (ditunda pemilik), hosting/domain/TLS/cron produksi, push/deploy.

## Verifikasi sebelum menyerahkan (AGENTS.md no. 13)

Jalankan dan laporkan hasil aktual (bukan perkiraan):

```bash
composer validate --strict
vendor/bin/pint --test
php artisan test
npm run test:ui
npm run build
git diff --check
```

- Jumlah test/assertion sebelum (103/898) dan sesudah.
- Jika ada perubahan tampilan publik/admin: pemeriksaan browser pada 390/768/1280/1440 px, ID/EN, tanpa overflow horizontal; catat jujur bila pemeriksaan visual tidak tersedia.
- Jika ada migrasi: sebutkan nama file, apakah sudah dijalankan pada database lokal (hanya setelah backup), dan perbandingan jumlah record.

## Dokumentasi

- Perbarui `docs/PROGRESS.md` dengan bagian baru bertanggal, ringkas, mengikuti gaya yang ada.
- Perbarui `docs/SPEC.md` hanya jika aturan berubah (mis. `first_published_at`, perilaku slug di Sampah, feed, pencarian, perintah retensi manual) dan `docs/architecture/README.md` bila ada komponen baru.
- Perbarui `docs/READINESS-STATUS.md` bila status kesiapan berubah.

## Format laporan akhir

Tabel dengan kolom: No. poin (0–18 + test), status (selesai / sebagian / tidak dikerjakan + alasan), file utama yang diubah, test yang ditambahkan, commit. Lalu hasil verifikasi, migrasi, dan hal yang belum terverifikasi. Jangan mengklaim selesai tanpa bukti output perintah.
