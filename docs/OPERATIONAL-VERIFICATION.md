# Verifikasi operasional lokal — 5 November 2026

Pemilik memilih pengujian lokal terlebih dahulu. Tidak menguji atau mengirim beban ke produksi/staging.

## SMTP

Preflight konfigurasi efektif setelah middleware WebsiteContext: mailer/transport `log`, host SMTP belum diisi, username/password belum diisi, alamat pengirim masih contoh. Tidak menampilkan atau menyalin kredensial. Penerima uji telah diberikan melalui percakapan, tetapi email belum dikirim karena transport SMTP nyata belum tersedia.

Langkah yang masih dibutuhkan: pengelola mengisi host, port, skema SMTP/SMTPS, username, password, dan alamat pengirim melalui Pengaturan → Email. Setelah konfigurasi tersedia, kirim satu email uji ke penerima yang sudah ditentukan. Keberhasilan transport hanya membuktikan server SMTP menerima pesan; penerimaan inbox/spam perlu dikonfirmasi penerima. Tidak mengganti provider, membuat kredensial, atau memakai akun lain secara otomatis.

## Baseline beban aplikasi

Pengukuran lokal memakai empat proses PHP, setiap proses mempunyai database SQLite `:memory:` tersendiri. Guard memeriksa environment testing, database in-memory, URL database kosong, dan config cache testing terpisah sebelum migrasi/seed pada memori. Tidak menyalin atau mengubah database instalasi.

Per proses: 30 artikel dan 30 proyek, masing-masing ID/EN. Menjalankan 120 request melalui HTTP kernel Laravel, meliputi home, daftar artikel/proyek, pencarian, pagination, detail, kontak GET, dan privasi. Analytics aktif; semua request tercatat pada database sementara. Tidak melakukan POST kontak atau mengirim email.

| Metrik | Hasil |
|---|---:|
| Proses paralel | 4 |
| Total request | 480 |
| Status 200 | 480 |
| Error respons | 0 |
| p50 pemrosesan | 16,17 ms |
| p95 pemrosesan | 50,38 ms |
| p99 pemrosesan | 80,41 ms |
| Maksimum | 138,41 ms |
| Peak alokasi memori PHP per proses | 64,5 MiB |
| Waktu dinding termasuk setup | 3,991 detik |
| Histori tercatat pada memori | 480 |

Ini baseline sintetis HTTP kernel dalam proses yang tetap hidup, bukan kapasitas server HTTP/hosting. Tidak mencakup TCP/TLS, PHP-FPM bootstrap per request, asset/browser, CDN, kontensi satu database bersama, SMTP, atau tekanan trafik berkelanjutan. Tidak dapat dijadikan janji requests-per-second produksi. Data dan filesystem cache pada pengujian ini juga berbeda dari deployment sebenarnya.

Bukti lokal yang diabaikan Git: `storage/app/private/operational-qa/benchmark-result.json`, `benchmark-workers.json`, skrip benchmark dan runner, serta `application-tests.log`. Konfigurasi SMTP hanya diperiksa; kata sandi tidak dicatat pada artefak hasil.
