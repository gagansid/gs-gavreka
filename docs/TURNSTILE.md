# Cloudflare Turnstile

Pengaturan berada di **Admin → Pengaturan → Keamanan → Cloudflare Turnstile**, memakai Section, Toggle, TextInput, Textarea dan tombol Filament yang sama dengan pengaturan lain. Permission yang diperlukan: `settings.security.update`.

## Konfigurasi

- `turnstile_login_enabled`: proteksi login admin, bawaan mati.
- `turnstile_contact_enabled`: proteksi kirim kontak, bawaan mati; tidak bergantung pada sakelar login.
- `turnstile_site_key`: kunci publik widget, dipakai kedua form.
- `turnstile_secret_key`: kunci privat widget, tersimpan sebagai setting terenkripsi/secret. Tidak dimuat ke form, cache pengaturan publik, atau audit. Kosongkan saat menyimpan untuk mempertahankan key lama.
- `turnstile_hostnames`: daftar hostname lengkap, dipisahkan koma/baris baru. Tanpa protokol, port, path, atau wildcard. Hostname respons verifikasi harus persis salah satu entri (case-insensitive).

Buat widget Turnstile di dashboard Cloudflare, daftarkan domain situs, lalu salin pasangan Site Key/Secret Key. Client ID, Account ID dan Cloudflare API Token tidak diperlukan. Isi hostname yang sama di Gavreka. Disarankan menguji kontak lebih dahulu, kemudian mengaktifkan login setelah konfigurasi domain dan pasangan key terbukti benar. Domain pengembangan dan produksi memakai widget/key terpisah. Key dummy hanya untuk QA, bukan proteksi produksi.

Menyalakan salah satu sakelar memerlukan ketiga isian. Menyimpan pengaturan hanya memvalidasi format/kelengkapan; kecocokan key dan domain dibuktikan oleh verifikasi form sebenarnya. Key tidak diubah atau diaktifkan pada instalasi oleh implementasi ini. Tidak ada migrasi baru.

## Perilaku

`Turnstile` memanggil Siteverify di server (connect timeout 3 detik, total 8 detik), memeriksa HTTP sukses, boolean `success`, hostname, dan action `login`/`contact`. Token kosong, terlalu panjang, tidak valid, kadaluwarsa, duplikat, respons malformed atau gangguan jaringan ditolak. Tidak ada retry otomatis server karena token sekali pakai. Error tidak menyertakan respons layanan atau secret. `remoteip` opsional tidak dikirim aplikasi; widget Cloudflare tetap memproses informasi jaringan/browser pengunjung. Password dan isi pesan tidak dikirim ke Siteverify.

Login menjalankan rate limit Filament dan validasi field sebelum Siteverify, lalu autentikasi asli. State MFA terenkripsi Filament untuk akun yang sama melanjutkan tantangan tanpa memakai ulang token CAPTCHA. Perubahan akun memerlukan CAPTCHA baru. Token dibersihkan dan widget di-reset setelah percobaan login, termasuk error validasi/password. Rate limit MFA, recovery code dan pengecekan akses panel tetap milik Filament.

Kontak memverifikasi setelah validasi field, sebelum penyimpanan. Honeypot, CSRF, waktu isi, token sesi sekali pakai, deduplikasi dan throttle tetap aktif. Token Turnstile tidak di-flash ke old input. Jika sakelar mati, tidak ada widget atau panggilan Cloudflare pada form terkait.

Widget dimuat eksplisit lewat modul JavaScript bersama; mendukung Livewire, reset, expiry/error, tombol ulangi, kembali dari cache browser, status aksesibel, dan ukuran fleksibel. Tidak memakai animasi tambahan. Pemberitahuan privasi bilingual ditampilkan pada halaman privasi ketika Turnstile aktif.

## Verifikasi 5 November 2026

- Preflight efektif: `APP_ENV=testing`, SQLite `:memory:`, DB URL kosong, cache konfigurasi testing terpisah; guard TestCase menghentikan test jika koneksi tidak aman.
- 76 test aplikasi / 698 assertion lulus, termasuk 9 test Turnstile: independensi sakelar, validasi hostname/action/token, timeout/gagal koneksi, kontak tidak tersimpan sebelum verifikasi, token tidak di-flash, native login/rate limit/MFA, izin pengaturan, kelengkapan key, enkripsi/cache/audit, dan preservasi secret lama.
- Composer strict, Pint, 3 test JavaScript sidebar, build Vite Node 22 dan `git diff --check` lulus. Logika sidebar dipisah ke modul sendiri agar entry admin dapat memuat widget bersama tanpa mengubah perilaku sidebar.
- Browser memeriksa login, kontak, dan tab keamanan ID/EN pada 390/768/1280/1440: **24 kasus, tidak ada overflow horizontal**. Input/tombol kontak tetap 44px; input mobile 16px. Secret tersimpan tidak muncul dalam field. Widget dummy resmi Cloudflare berhasil tampil; submit login kosong menampilkan error native dan widget memperoleh token baru setelah reset.
- QA memakai database SQLite in-memory terisolasi, pengguna sementara, serta key dummy resmi. Fixture awal statis tidak mendukung request Livewire; pemeriksaan akhir memakai aplikasi QA lokal dengan sesi file terpisah, database in-memory baru per request. Persistensi setting, login, kontak dan MFA diverifikasi melalui integration test Livewire/HTTP. Tidak mengubah data/kredensial instalasi.
- Screenshot dan ukuran tersimpan lokal (diabaikan Git) pada `storage/app/private/turnstile-qa/`: `settings-desktop-1440.png`, `settings-mobile-390.png`, `login-mobile-390.png`, `contact-desktop-1440.png`, `contact-mobile-390.png`, `browser-checks.json`.

**Batas:** pasangan key/domain asli belum tersedia, sehingga verifikasi end-to-end dengan Cloudflare produksi belum dilakukan. Respons Siteverify diuji dengan HTTP fake; widget browser memakai key dummy Cloudflare. Uji SMTP tetap menunggu konfigurasi admin (mailer efektif masih `log`, host dan kredensial kosong). Database GeoIP lokal masih opsional dan belum dipasang; fallback yang disetujui tetap berlaku.

Referensi resmi: [validasi server](https://developers.cloudflare.com/turnstile/get-started/server-side-validation/), [widget](https://developers.cloudflare.com/turnstile/get-started/client-side-rendering/widget-configurations/), [key pengujian](https://developers.cloudflare.com/turnstile/troubleshooting/testing/).
