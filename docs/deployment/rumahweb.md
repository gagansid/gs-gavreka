# Deployment cPanel Rumahweb Medium

## Persyaratan yang dikonfirmasi

Paket Medium, PHP 8 ke atas, Terminal/SSH tersedia. Versi PHP tepat, limit resource, MySQL/MariaDB, Composer, cron, dan document root domain tetap perlu diperiksa pada akun nyata. Proyek ini memerlukan PHP **8.2+** dan ekstensi Laravel/Filament (termasuk intl, mbstring, PDO, XML/DOM, curl, fileinfo, OpenSSL, zip). PHP web dan CLI harus kompatibel.

## Persiapan lokal/CI

```bash
composer install
npm ci
npm run build
php vendor/bin/pint --test
php artisan test
```

Build memakai Node 22.12+; server tidak perlu menjalankan Node. Arsip source handover memuat `public/build`, tetapi tidak memuat vendor, node_modules, `.env`, `.git`, file unggahan, database lokal, atau kredensial.

## Menempatkan aplikasi

1. Letakkan seluruh aplikasi di folder di luar document root publik, misalnya `/home/CPANEL_USER/apps/gs-gavreka`.
2. Atur document root domain Gavreka ke `/home/CPANEL_USER/apps/gs-gavreka/public` melalui fasilitas domain cPanel/dukungan hosting.
3. Jangan membuka root proyek melalui web dan jangan memindahkan `public/index.php` ke root proyek. `.env` dan `vendor` harus berada di luar document root.
4. Buat database dan user MySQL melalui cPanel, dengan hak hanya untuk database aplikasi.
5. Siapkan `.env` produksi dengan `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://DOMAIN`, `DB_CONNECTION=mysql`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `SESSION_DOMAIN=null` (biarkan host-only, terutama bila memakai subdomain `admin.*` dan `client.*`), serta kredensial DB. Isi SMTP jika akan digunakan. Jangan menyimpan file ini di Git.

### Hardening direktori `/storage` pada server Nginx (VPS)

Pada Apache/LiteSpeed (cPanel Rumahweb), berkas `storage/app/public/.htaccess` otomatis mematikan eksekusi skrip di dalam `/storage`. Apabila aplikasi di-deploy pada server berbasis **Nginx** (yang tidak membaca `.htaccess`), wajib tambahkan blok berikut pada konfigurasi `server` Nginx sebelum blok `location ~ \.php$`:

```nginx
location ^~ /storage/ {
    add_header X-Content-Type-Options "nosniff" always;

    location ~* \.(?:php[0-9]?|phtml|phar|pl|py|jsp|asp|sh|cgi|svg|svgz|html?|xhtml)$ {
        deny all;
        return 403;
    }

    try_files $uri =404;
}
```

## Instalasi

Gunakan binary PHP yang sesuai pada setiap perintah (contoh `php` di bawah mengasumsikan versi CLI sudah benar).

```bash
composer install --no-dev --prefer-dist --optimize-autoloader
php artisan key:generate
php artisan migrate --seed --force
php artisan storage:link
php artisan gavreka:create-owner
php artisan optimize
php artisan gavreka:check
```

**`key:generate` hanya untuk instalasi baru yang belum memiliki APP_KEY.** Pada update, pertahankan APP_KEY lama; settings dan rahasia MFA dienkripsi dengan key tersebut. Jangan menjalankan `migrate:fresh` pada data produksi. Tidak perlu mengimpor database pengembangan.

## Cron

Tambahkan melalui cPanel → Cron Jobs:

```cron
* * * * * /PATH/TO/PHP /home/CPANEL_USER/apps/gs-gavreka/artisan schedule:run >> /home/CPANEL_USER/logs/gavreka-scheduler.log 2>&1
```

Ganti path dan siapkan folder log sesuai akun. Jalankan perintah manual pertama kali dan periksa log. Jadwal disimpan UTC; zona tampilan diatur pada dashboard. Cron penerbitan idempotent dan memakai lock database/lock scheduler.

Scheduler membutuhkan fungsi PHP `proc_open`, dan backup MySQL membutuhkan biner `mysqldump`. Pastikan keduanya tersedia pada akun hosting. Bila `DB_SOCKET` diisi, backup memakai socket itu dan mengabaikan `DB_HOST`/`DB_PORT`, sama seperti koneksi aplikasi.

## Memulihkan backup off-site

Simpan `APP_KEY` **dan** `GAVREKA_OFFSITE_BACKUP_ENCRYPTION_KEY` (bila dipakai) di luar server. Tanpa keduanya arsip tidak dapat dibuka atau data terenkripsi tidak dapat dibaca.

```bash
php artisan gavreka:offsite-restore backups/NAMA-ARSIP.zip.enc
```

Argumen boleh berupa object key di bucket atau path berkas lokal `.zip.enc`. Perintah ini mendekripsi arsip ke `storage/app/private/offsite-restores/`, mencocokkan setiap berkas dengan manifest, dan tidak mengubah database, media, atau `.env` yang aktif. Mengimpor dump dan menyalin media tetap langkah manual. Hapus folder hasil pemulihan setelah selesai karena berisi data asli.

## Update

Backup database, unggahan, dan `.env`/APP_KEY ke lokasi terpisah sebelum perubahan. Unggah source dan build baru; jalankan Composer, migration non-destruktif, dan `php artisan optimize`. Jangan menimpa `.env` atau `storage/app/public`.

## Pemeriksaan peluncuran

- HTTPS aktif; APP_DEBUG mati.
- `/id`, `/en`, login dashboard dan reset password berjalan.
- Buat draft: URL detail harus 404 untuk pengunjung.
- Jadwalkan konten uji: muncul setelah cron berjalan, hanya dalam bahasa terbit.
- Verifikasi writer tidak dapat mengubah karya akun lain atau menerbitkan tanpa izin.
- Uji unggahan, storage link, audit, 2FA dan kontak.
- Backup database + unggahan tersedia, dan pemulihannya diuji.
- Halaman privasi/kontak telah diisi pemilik, SMTP telah diverifikasi, indexing ditentukan sesuai kesiapan situs.

Deployment, SMTP nyata, cron hosting, dan backup hosting belum dijalankan dari sesi pengembangan ini karena akun hosting belum dihubungkan.
