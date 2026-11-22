# Gavreka

Platform bilingual untuk tulisan, proyek, dan kontributor. Website publik memakai Blade; dashboard memakai Filament. Repository: `gagansid/gs-gavreka`.

## Stack

- PHP 8.2+, Laravel 12, Filament 5, Livewire 4.
- MySQL/MariaDB untuk hosting; SQLite tersedia untuk pengembangan dan pengujian.
- Tailwind CSS 4 dan Vite 7. Gunakan Node.js 22.12+ saat build.
- Spatie Laravel Permission dan Activitylog, dengan model serta relasi UUID.
- Tanpa Redis atau proses queue daemon untuk fitur inti. Penerbitan terjadwal melalui cron.

## Jalankan secara lokal

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Pilih database di `.env`. Untuk SQLite, buat file `database/database.sqlite`. Untuk MySQL, buat database kosong dan isi `DB_*`.

```bash
php artisan migrate --seed
php artisan storage:link
npm ci
npm run build
php artisan gavreka:create-owner
php artisan gavreka:check
php artisan serve
```

- Website: `http://127.0.0.1:8000/id` dan `/en`.
- Dashboard: `http://127.0.0.1:8000/admin`.
- Tidak ada akun/password default dalam source code. Perintah pembuatan Owner menanyakan password secara tersembunyi.
- `php artisan schedule:work` menjalankan scheduler lokal; hosting memakai cron setiap menit.

## Fitur

- Website responsif: beranda, Tentang, tulisan, proyek, pencarian/filter, topik, profil kontributor, kontak, sitemap, dan robots.txt.
- Tulisan/proyek: kategori terpisah, tag bersama, media, serta terjemahan Indonesia/Inggris.
- Setiap terjemahan memiliki slug, SEO, status, catatan revisi, dan jadwal penerbitan sendiri.
- Master status dan aturan transisi berupa tabel, tanpa ENUM status database.
- Permission berdasarkan tindakan dan kepemilikan; role awal Owner, Admin, Editor, Content Writer, Project Contributor, Creator.
- Soft delete, Sampah di filter daftar, restore ke Draft untuk konten, dan hapus permanen dengan permission terpisah.
- Audit before/after, snapshot konteks, sorotan per baris untuk teks, dan audit perubahan relasi.
- Tema admin terinspirasi `gs-point-of-sale-platform`: sidebar, layout, tabel, form, light/dark, serta warna dinamis.
- Pengaturan situs, tema, zona waktu, penerbitan, batas media, SEO, SMTP, notifikasi dashboard, dan kewajiban 2FA.
- Logo SVG berwarna, putih, monokrom, favicon, dan social card di `public/brand/`.

## Navigasi dashboard

- **Konten:** Tulisan, Proyek, Media, Halaman. Versi bahasa dikelola dalam form tulisan/proyek/halaman. Aksi Bahasa & Penerbitan pada daftar memberi akses ke versi terjemahan secara terpisah.
- **Master Data:** Kategori, Tag, Status Penerbitan, Status Proyek, Transisi Status.
- **Pengelolaan:** Pengguna, Role & Permission, Pesan Masuk, Log Aktivitas, Pengaturan, Profil Saya.

Menu dan tindakan dibatasi permission. Editor melihat semua konten yang diizinkan; kontributor melihat miliknya atau proyek yang diikutinya.

## Verifikasi

```bash
composer validate --strict
php vendor/bin/pint --test
php artisan test
npm run build
php artisan gavreka:check
```

Test memakai database SQLite in-memory tersendiri; tidak menghapus database lokal. Pengujian meliputi akses, workflow, jadwal, bilingual, audit, sanitasi, pengaturan, MFA, dan form Filament.

## Batas operasional

- Belum di-deploy ke Rumahweb dan belum mengubah domain/DNS.
- Versi awal tidak memisahkan revisi dari konten yang telah terbit. Pengguna dengan izin publish dapat mengubah versi terbit langsung; penulis tanpa izin publish tidak dapat mengubah salinan terbit/terjadwal.
- Retensi disimpan sebagai kebijakan operasional; tidak ada penghapusan sampah/log otomatis. Penghapusan permanen selalu tindakan eksplisit.
- Media unggahan berada di disk publik. Lampiran tidak ditujukan untuk berkas rahasia.
- Notifikasi workflow dikirim dalam dashboard. SMTP digunakan untuk reset password dan tes email yang dipicu pengelola; belum ada newsletter.
- Backup database dan file harus dijadwalkan melalui fasilitas hosting atau mekanisme terpisah. Tidak ada klaim bahwa backup hosting telah dikonfigurasi.
- Draft awal halaman privasi tersedia dan perlu ditinjau pengelola sesuai praktik operasional sebenarnya. Tidak ada status PT, klien, atau portofolio fiktif yang ditambahkan.
- API terpisah belum dibuat, sesuai keputusan versi awal.
- Laravel 12 dipilih untuk kompatibilitas PHP 8.2; dukungan keamanan berakhir 24 Februari 2027. Rencanakan upgrade setelah PHP hosting dikonfirmasi (Laravel 13 membutuhkan PHP 8.3+).

Lihat [arsitektur](docs/architecture/README.md), [spesifikasi](docs/SPEC.md), [panduan pengelola](docs/ADMIN.md), [deployment Rumahweb](docs/deployment/rumahweb.md), dan [brand](docs/BRAND.md).

## Operasional lokal

Backup dan drill pemulihan aman: `php artisan gavreka:backup`. Audit keamanan/kesehatan: `php artisan gavreka:health --strict`. Pemeriksaan kesiapan MFA: `php artisan gavreka:secure-accounts`. Backup disimpan privat dan mengandung key/config sensitif. Panduan, jadwal, prosedur pemulihan, serta batas operasional ada di [LOCAL-OPERATIONS.md](docs/LOCAL-OPERATIONS.md).
