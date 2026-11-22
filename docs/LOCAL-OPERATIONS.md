# Operasional lokal Gavreka

Implementasi dan verifikasi: 8 November 2026. Tidak memasang service OS, mengubah kredensial, mengganti APP_KEY, deploy, atau mengubah DNS.

## Backup dan uji pemulihan

```sh
php artisan gavreka:backup
php artisan gavreka:backup --verify=storage/backups/NAMA-BACKUP
```

Perintah pertama membuat snapshot SQLite konsisten (termasuk WAL yang sudah commit), salinan seluruh disk media publik lokal, `.env`, kunci enkripsi efektif beserta previous keys, manifest SHA-256, dan hasil verifikasi. Penyimpanan di `storage/backups` di luar public disk dan diabaikan Git. Direktori menggunakan mode 0700; file 0600. Backup ini mengandung data sensitif dan kunci pemulihan dalam bentuk yang dapat dibaca pemilik OS. Jangan unggah sebagai aset publik atau membagikannya melalui chat. Salinan luar perangkat perlu media/penyimpanan terenkripsi yang dikendalikan pengelola.

`--verify` memeriksa setiap checksum, memulihkan snapshot ke SQLite **:memory:** terpisah, menjalankan integrity_check dan foreign_key_check, menghitung record, dan mendekripsi nilai settings, MFA/recovery code, IP analytics, salinan kerja dan snapshot editorial menggunakan kunci dari backup. Nilai rahasia tidak dicetak. Database instalasi tidak ditimpa; opsi restore in-place sengaja tidak disediakan. Verifikasi gagal mengembalikan exit code nonzero, tanpa mengklaim backup berhasil.

Backup sudah diuji terhadap instalasi lokal: **29 file**, **155 nilai terenkripsi**, hasil pemulihan pengguna 1, artikel 0, proyek 6, pesan 1, media 0. Media publik tetap disalin meskipun tidak terdaftar sebagai record Media. Fixture test membuktikan backup rusak ditolak dan database aktif tetap.

Batas konsistensi: SQLite disnapshot konsisten, tetapi filesystem media tidak mempunyai transaksi bersama database. Hindari pengeditan/unggahan/penghapusan media selama backup; untuk salinan sebelum pemindahan instalasi, gunakan jendela pemeliharaan. Perubahan file selama penyalinan terdeteksi melalui hash. Backup hanya mendukung SQLite dan disk media publik lokal; storage remote/private tambahan dan database lain membutuhkan strategi tersendiri. Backup bukan salinan source code: simpan versi kode rilis terpisah. Tidak ada penghapusan backup otomatis.

### Prosedur pemulihan insiden

1. Hentikan perubahan konten dan buat salinan instalasi yang bermasalah sebelum tindakan pemulihan.
2. Pilih backup lengkap, jalankan `--verify`; berhenti jika gagal.
3. Siapkan direktori instalasi terpisah dengan versi source code dan dependencies yang sesuai. Jangan menjalankan `key:generate` pada pemulihan.
4. Salin `database.sqlite` dan isi `media/` ke lokasi yang sesuai di instalasi terpisah. Gunakan konfigurasi dan effective key/previous keys dari backup secara privat; sesuaikan path/URL lingkungan. Jangan menimpa `.env` instalasi aktif secara buta.
5. Jalankan `gavreka:check`, `gavreka:health`, lalu periksa login, draft/publikasi, media, dan data terenkripsi. Baru rencanakan pergantian instalasi setelah verifikasi dan otorisasi pengelola.

Uji pada pekerjaan ini adalah pemulihan database ke memori dan integritas media/kunci, bukan penggantian instalasi aktif maupun simulasi bencana hosting.

## Pengamanan akun

```sh
php artisan gavreka:secure-accounts
php artisan gavreka:secure-accounts --enforce
```

Pemeriksaan bersifat agregat dan tidak menampilkan email, password, secret autentikator atau recovery code. `--enforce` hanya mengaktifkan kebijakan wajib MFA apabila seluruh admin aktif memiliki autentikator dan recovery code, serta ada Owner aktif dengan akses dashboard. Jika belum siap, konfigurasi tidak diubah. Perintah tidak mendaftarkan autentikator, menghasilkan password atau mengubah permission.

Audit instalasi menemukan **1 Owner aktif, belum mempunyai MFA**; kebijakan wajib MFA masih mati. Aktivasi autentikator harus dilakukan pemilik melalui menu **Keamanan akun** di admin dan recovery code disimpan privat. Jangan menyerahkan kode/secret ke agen. Setelah semua akun siap, jalankan perintah enforce dan uji login sendiri. Pengujian otomatis mencakup penolakan akun belum siap, keberhasilan saat siap, serta regresi login/MFA/rate-limit/permission yang sudah ada.

## Health check dan monitoring lokal

```sh
php artisan gavreka:health
php artisan gavreka:health --json
php artisan gavreka:health --strict
php artisan gavreka:health --store
php artisan gavreka:heartbeat
php artisan schedule:list
```

Pemeriksaan: koneksi DB, migrasi tertunda, Owner aktif, cakupan MFA/recovery code, kebijakan MFA, akses tulis storage/cache, ruang disk (peringatan di bawah 512 MiB), manifest build, storage link, keberadaan APP_KEY, debug, heartbeat scheduler (batas 180 detik), serta umur pembuatan backup terverifikasi (batas 24 jam). Memverifikasi ulang backup lama tidak membuat umur backup menjadi baru.

Exit code: 0 jika tidak ada kegagalan; 1 jika ada kegagalan, atau jika `--strict` menemukan peringatan. JSON menggunakan nama check stabil, tanpa identitas/secret. `--store` menyimpan `storage/app/operations/health.json` privat dan menulis nama pemeriksaan bermasalah ke log harian `storage/logs/operations-YYYY-MM-DD.log` (rotasi 14 hari). Ini monitoring lokal; tidak mengirim alert eksternal atau email.

Jadwal terdaftar: heartbeat setiap menit, health report setiap 5 menit, backup harian pukul 02:00 mengikuti timezone scheduler aplikasi. Jadwal hanya berjalan ketika scheduler Laravel dijalankan. Untuk sesi lokal:

```sh
php artisan schedule:work
```

Komputer harus menyala dan proses tetap berjalan. Tidak memasang startup otomatis atau cron hosting pada pekerjaan ini. Heartbeat diuji langsung, termasuk deteksi heartbeat kedaluwarsa; ini tidak membuktikan scheduler hosting sudah aktif. Debug aktif pada lingkungan local dilaporkan WARN, bukan diubah diam-diam.

### Respons gangguan

- Database/migrasi gagal: periksa koneksi dan `migrate:status`; jangan menjalankan fresh/wipe. Backup sebelum migrasi aditif yang diperlukan.
- Ruang disk rendah: pindahkan salinan backup terverifikasi ke penyimpanan aman; jangan menghapus backup tunggal atau data pengguna otomatis.
- Backup tua/gagal: jalankan backup manual, periksa disk/izin/SQLite; jangan menganggap folder tanpa verification.json sebagai backup berhasil.
- Scheduler usang: periksa proses scheduler; verifikasi publikasi terjadwal secara terpisah. Jangan menjalankan semua pekerjaan terjadwal tanpa memahami mutasinya.
- MFA belum siap: minta pemilik menyelesaikan enrollment; jangan menonaktifkan proteksi atau mengganti secret untuk melewati masalah.
- Gangguan aplikasi: periksa log lokal dengan akses terbatas; jangan menyalin log mentah/kredensial ke kanal publik.

## Yang masih memerlukan pemilik/hosting

Enrollment MFA pemilik dan penyimpanan recovery code; salinan backup terpisah dari perangkat; cron persisten dan pemantauan eksternal; SMTP nyata; key Turnstile produksi; uji restore pada infrastruktur tujuan. Tidak ada klaim bahwa perlindungan 24/7 atau pemulihan hosting sudah aktif.

## Hasil akhir dan keputusan pemilik

Pemilik memilih menunda aktivasi MFA pada 8 November 2026. Enrollment dan kebijakan akun tidak diubah. Composer strict, Pint, build Vite, 94 test aplikasi/831 assertion serta 3 test JavaScript lulus. Perbaikan terakhir membatalkan verification.json sebelum verifikasi ulang, sehingga backup yang rusak tidak mempertahankan penanda sehat; 4 test operasional diuji ulang setelah perubahan tersebut. Tidak ada perubahan UI pada tahap ini; pemeriksaan dilakukan melalui CLI/integration test, bukan klaim browser baru.

## Otomatisasi macOS lokal — pembaruan

LaunchAgent `id.gavreka.local-operations` dipasang untuk akun macOS saat ini melalui `python3 scripts/install-local-operations.py`. Agent berjalan ketika login dan setiap 60 detik tanpa terminal terbuka. Perintah `gavreka:local-operations` menggunakan file lock agar tidak tumpang tindih, memperbarui heartbeat/health, membuat backup pertama otomatis lalu backup ketika yang terakhir berumur 24 jam. Backup gagal dicoba kembali paling cepat satu jam; kondisi backup tua dilaporkan health check. Tidak menjalankan publish-scheduled dan tidak mengubah MFA.

Bukti lokal: `storage/app/operations/local-run.json`, `automatic-backup.json`, `health.json`, dan `storage/backups/*/verification.json`. Agent tidak memakai stdout/stderr log tak terbatas; health memakai log operations berotasi. Backup tidak dihapus otomatis. Tetap periksa ruang disk dan salin backup ke perangkat lain secara aman.

Agent hanya aktif selama akun macOS login dan komputer menyala/terjaga. Tidak menjamin pemeriksaan saat sleep atau logout; setelah aktif kembali, putaran berikutnya mengejar backup yang sudah lewat 24 jam. Ini bukan monitoring eksternal 24/7. PHP dan path proyek harus tetap tersedia; setelah pindah proyek/PHP, jalankan installer kembali. Jangan menjalankan scheduler backup Laravel dan agent lokal bersamaan pada instalasi ini agar tidak membuat backup ganda.

Status: `launchctl print gui/$(id -u)/id.gavreka.local-operations`.
Hentikan otomatisasi: `launchctl bootout gui/$(id -u)/id.gavreka.local-operations`, kemudian pindahkan plist keluar dari `~/Library/LaunchAgents` agar tidak aktif pada login berikutnya. Pasang kembali melalui script installer.

MFA tetap mempunyai sakelar Admin → Pengaturan → Keamanan → wajib MFA. Aktivasi tetap ditunda sesuai keputusan pemilik.

## Salinan tambahan pada folder dev

Sesuai arahan pemilik “disk aja dev”, salinan backup dibuat pada `/Users/gagans/dev/gavreka-backups/20261108-061420-6bqskzz9`. Seluruh 29 file manifest cocok SHA-256; database dari salinan dipulihkan ke SQLite :memory: dan integrity/foreign-key check lulus. Direktori 0700 dan file 0600. Bukti salinan berada di direktori tujuan sebagai `20261108-061420-6bqskzz9-copy-verification.json`.

Lokasi dev berada pada perangkat/filesystem yang sama dengan proyek. Ini salinan tambahan di luar direktori proyek, bukan backup luar perangkat. Tidak melindungi kehilangan atau kerusakan perangkat. Salinan tambahan ini dibuat sekali; otomatisasi backup proyek tetap berjalan sesuai pengaturan sebelumnya. Tidak memasang sinkronisasi otomatis baru ke folder dev.

## Salinan dev otomatis

Salinan dev kini menjadi bagian `gavreka:local-operations` pada LaunchAgent yang sudah aktif. Tujuan disimpan dalam file privat `storage/app/operations/replica-destination.json` dengan path `/Users/gagans/dev/gavreka-backups`. Tidak memerlukan terminal terbuka. Setiap putaran mencari backup terverifikasi terbaru; backup baru disalin melalui direktori staging, diperiksa checksum dan dipulihkan ke SQLite :memory: termasuk dekripsi, kemudian dipindahkan secara atomik ke nama final. Tidak menghapus backup lama atau menimpa salinan rusak secara otomatis.

Putaran berikutnya tidak menggandakan salinan. Salinan yang sama diverifikasi ulang maksimal setiap jam; hilangnya verification.json memicu verifikasi segera. Kegagalan salinan menghasilkan `replica_exit: 1` pada `local-run.json`, exit code proses gagal dan peringatan pada log operations; proses mencoba kembali pada putaran berikutnya. Laporan sukses disimpan privat pada `storage/app/operations/replica.json`. Izin direktori 0700 dan file 0600. Tujuan dev tetap satu perangkat, bukan perlindungan terhadap kehilangan perangkat.

Untuk menghentikan hanya salinan dev, pindahkan `replica-destination.json` keluar dari folder operations. Backup utama dan monitoring tetap berjalan. Konfigurasi file ini tidak disimpan di Git dan tidak berisi password.

## Batas unggah PHP lokal (23 November 2026)

PHP CLI bawaan membatasi unggahan 2 MB, sedangkan pengaturan media mengizinkan 5 MB; akibatnya galeri sempat "gagal diunggah". Server lokal (`php artisan serve` lewat konfigurasi preview) dijalankan dengan `PHP_INI_SCAN_DIR` yang menambahkan `scripts/php/local-uploads.ini` (`upload_max_filesize=16M`, `post_max_size=64M`). Hosting wajib menyetel batas setara di konfigurasi PHP-nya; health check `upload_limit` memperingatkan bila batas server di bawah pengaturan. Tanpa itu, form otomatis menurunkan batas ke batas server dan menolak berkas besar di browser dengan pesan yang jelas.
