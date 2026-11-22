# Histori kunjungan, antispam, dan penyempurnaan publik

Implementasi 4–5 November 2026 pada branch `codex/public-frontend-redesign`.

## Penggunaan admin

- Menu **Sistem → Histori Kunjungan** (`/admin/website-visits`), membutuhkan permission `analytics.view` dan akun aktif dengan akses dashboard. Migrasi menambahkan permission ini ke Owner/Admin secara aditif, tanpa mengganti permission kustom lainnya. Tidak ada bypass Owner global.
- Histori bersifat baca saja. Filter periode (zona waktu situs), artikel/proyek, bahasa, negara, perangkat, bot, dan kunjungan yang dihitung. Pencarian mencakup path/judul, negara/browser dan kecocokan IP lengkap.
- Ringkasan mengikuti filter: kunjungan halaman, perkiraan pengunjung unik, dan baca konten. Modal detail memuat waktu, path, judul, IP, browser/versi, OS, perangkat, bahasa browser, negara/wilayah/kota, zona waktu lokasi, sumber domain, status GeoIP, user-agent, status bot dan hitungan baca.
- Daftar Artikel/Proyek memiliki kolom **Total baca** dan kolom opsional **Pengunjung unik**. Tidak ada angka kunjungan pada beranda atau halaman publik.

## Definisi dan perlindungan data

Pencatatan hanya untuk GET halaman `site.*` yang berhasil (200 HTML), tanpa pengguna login, JSON, HEAD atau prefetch. Aset, admin, draft dan halaman error tidak dihitung. Deteksi bot berdasarkan user-agent merupakan perkiraan, bukan jaminan deteksi semua bot.

Setiap request memenuhi syarat menjadi histori. Satu baca konten dihitung per gabungan HMAC IP + user-agent + konten induk dalam **jendela UTC tetap 30 menit**, dengan unique constraint database untuk menangani refresh bersamaan. Dua bahasa dari konten induk yang sama berbagi hitungan. Melintasi batas jendela dapat menambah hitungan meskipun jarak antarkunjungan kurang dari 30 menit.

Total baca disimpan pada konten sejak pelacakan aktif, tanpa mengubah `updated_at` editorial. Pengunjung unik adalah jumlah identifier IP/browser berbeda pada histori tersimpan; bukan jumlah orang teridentifikasi. Shared IP/browser dan perubahan IP dapat memengaruhi perkiraan. Statistik tidak mengisi kunjungan historis sebelum fitur aktif. Kunjungan QA lokal juga dapat masuk histori.

Tabel teknis `website_visits` memakai UUID v7; tidak menggunakan soft delete/audit bisnis per request. IP memakai encrypted cast, identifier memakai HMAC. Query URL, fragmen, cookie/session ID, body form, password dan token tidak dicatat. Referer hanya menyimpan domain. Header proxy tidak dipercaya secara otomatis. Bila hosting memakai reverse proxy, konfigurasi trusted proxy harus sesuai infrastruktur sebelum mengandalkan IP klien. Kegagalan recorder tidak menggagalkan halaman dan log kegagalan tidak berisi SQL binding/IP.

Halaman privasi mendapat penjelasan data kunjungan tanpa mengganti isi CMS.

## GeoIP lokal

Reader `maxmind-db/reader` digunakan tanpa layanan lookup eksternal. Default berkas:

`storage/app/private/geoip/GeoLite2-City.mmdb`

Atau tetapkan `GEOIP_DATABASE` ke path absolut privat. Sediakan database City yang berlisensi sesuai penggunaan, lalu perbarui secara berkala. Jangan simpan di public atau commit database GeoIP. Database belum terpasang pada lingkungan ini: lookup publik menampilkan **Belum tersedia**; IP privat/loopback menampilkan **Jaringan lokal**. Lokasi bersifat perkiraan. Reader tidak mengunduh database atau mengirim IP ke pihak ketiga.

Referensi parser: [MaxMind DB Reader PHP](https://github.com/maxmind/MaxMind-DB-Reader-php). Konfigurasi `ANALYTICS_ENABLED=false` menonaktifkan pencatatan baru.

## Retensi

Pengaturan umum memiliki retensi histori, default 90 hari, rentang 1–3650. Sesuai SPEC, tidak ada purge otomatis. Operator meninjau dengan:

```sh
php artisan gavreka:prune-visits
```

Perintah tersebut hanya menampilkan jumlah record kedaluwarsa. Tambahan `--execute` menerapkan penghapusan permanen histori yang melewati retensi dan mencatat jumlah penghapusan di audit. Total baca konten dipertahankan. Jangan menjalankan opsi execute tanpa keputusan operasional yang sesuai. Tidak ada histori instalasi yang dihapus pada pekerjaan ini.

## Kontak dan error

CSRF Laravel tetap aktif. Form memakai token terenkripsi terikat sesi, jeda minimum 3 detik, kedaluwarsa 2 jam, nonce sekali pakai, honeypot, limit IP 5/menit dan 20/hari, limit email 3/jam, deduplikasi pesan 24 jam, validasi panjang dan maksimum lima tautan. Cache limiter menggunakan cache aplikasi; gunakan store bersama/persisten pada hosting. Ini mitigasi berlapis, bukan jaminan seluruh spam terblokir. Tidak menambahkan CAPTCHA eksternal.

Error HTML 401/403/404/405/410/419/422/429/500/503 memakai tampilan Gavreka ID/EN, status HTTP tetap, Retry-After tetap, noindex/no-store, tanpa detail exception. Tampilan tidak bergantung database atau manifest Vite. Respons JSON/Livewire tetap mengikuti protokolnya. Mekanisme mengikuti [Laravel exception responses](https://laravel.com/docs/12.x/errors).

## UI

Label sistem Tulisan menjadi Artikel (EN Articles); URL `/blog`, model dan isi CMS tetap. Ikon discovery kini sejajar baris label (24px). Galeri memakai fade/scale 200ms, panggung gambar adaptif, thumbnail, status loading/error, panah, Escape, native focus trap dan pengembalian fokus. Reduced motion menonaktifkan animasi. Tombol bahasa tidak diubah.

## Verifikasi 5 November 2026

- Preflight: testing, SQLite `:memory:`, DB_URL kosong, config cache testing terpisah dan tidak tercache. Route cache dan Filament component cache testing juga dipisahkan.
- Composer strict, Pint, PHPUnit **67 test / 585 assertion**, tiga test JS, Vite Node 22, dan `git diff --check` lulus.
- Test baru: enkripsi IP, deduplikasi hitungan, timestamp editorial tetap, draft/bot/login/prefetch/HEAD/JSON, kegagalan recorder, UA/GeoIP fallback, permission admin, modal/filter/kolom/statistik Livewire, token form terlalu cepat/kedaluwarsa/beda sesi/replay, pesan duplikat, limit email/IP/tautan, error bilingual dengan status/header aman, dan dry-run retensi serta total baca tetap.
- Browser: 56 pengukuran halaman publik ID/EN pada viewport aktual 390/768/1280/1440; tidak ada overflow horizontal, semua kontrol form/toolbar yang diukur 44px. Terdapat pengukuran ulang saat memindahkan viewport, sehingga distribusi jumlah per lebar tidak sama. 48 pemeriksaan fixture error (enam status × dua bahasa × empat lebar), tanpa overflow.
- Ikon/label discovery sejajar. Menu mobile sebelum/sesudah buka memiliki bounding rect sama. Switch bahasa mobile tetap 36px/font 11px dan navigasi ID→EN berhasil. Galeri thumbnail/panah/Escape dan fokus diuji pada browser.
- Dua migrasi aditif diterapkan lokal setelah backup SQLite privat. Jumlah record pengguna, artikel, proyek, terjemahan, halaman dan pesan sama sebelum/sesudah; tidak mengirim pesan valid ke instalasi. Histori baru terkonfirmasi tersimpan.
- Bukti lokal (diabaikan Git): `storage/app/private/visitor-qa/`, termasuk `browser-matrix.json`, `error-matrix.json`, `tests.log`, `admin-history-desktop.jpg`, `error-desktop.jpg`, `error-mobile.jpg`, `gallery-mobile.jpg`.

## Batas pemeriksaan

Sesi admin browser tidak terautentikasi: screenshot admin berasal dari HTML aplikasi dengan data fixture SQLite in-memory, bukan histori pengguna nyata. Transport Livewire tidak dijalankan pada server snapshot; interaksinya diuji lewat test Livewire. GeoIP dengan database City nyata belum diverifikasi karena berkas belum tersedia. Tidak menguji perangkat fisik/swipe iOS, preferensi reduced-motion OS, SMTP nyata, atau beban trafik produksi. Tidak push/deploy, mengganti APP_KEY, menghapus data instalasi, atau menambah UI framework.
