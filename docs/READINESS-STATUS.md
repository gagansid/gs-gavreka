# Status kesiapan Gavreka — 8 November 2026 (pembaruan 22 November 2026)

> **22 November 2026:** tiga migrasi aditif tindak lanjut audit sudah diterapkan pada database instalasi setelah backup terverifikasi; jumlah record identik. Lihat PROGRESS.md.

**Siap dipakai lokal.** Tidak ada pekerjaan implementasi inti yang masih terbuka dalam cakupan yang telah disepakati. Status ini tidak sama dengan kesiapan layanan publik produksi.

## Selesai dan terverifikasi

- Instalasi check: APP_KEY, database, master status, aset, storage link, izin tulis, Owner aktif lulus.
- Login akun operasional nyata: pemilik memasukkan kredensial sendiri; dashboard teramati, reload bertahan, /admin/login mengarah kembali /admin. Tidak mengganti password.
- Browser multi-peran terisolasi: create/review/revisi/jadwal/publikasi/slug/restore artikel dan proyek, kontrol akses, kontak Guest hingga Selesai oleh Admin.
- Konten ID/EN disetujui pemilik dengan catatan email kontak/repository; tautan eksternal diperiksa.
- Backup lokal otomatis dan salinan otomatis folder dev: agent launchd aktif, last exit 0, backup/health/replica exit 0. Backup terbaru 20261108-135320-2rihvewd; checksum, restore :memory:, dan dekripsi data terverifikasi.
- Pemeriksaan penutup: database/migrasi/Owner/storage/ruang disk/aset/storage link/key/heartbeat/backup OK. Tidak ada migrasi tertunda.
- Audit dependensi penutup: Composer dan npm tidak menemukan advisori yang diketahui. Suite terakhir 100 test/871 assertion dan 3 test JS lulus; Composer/Pint/build lulus. Penutup ini hanya pemeriksaan read-only dan dokumentasi, tanpa perubahan kode aplikasi.

## Terbuka dengan alasan spesifik

| Hal | Mengapa belum selesai | Kebutuhan berikutnya |
|---|---|---|
| Email SMTP dan reset password sampai inbox | SMTP host/akun/password/pengirim belum tersedia; transport log | Pengelola mengisi layanan email yang benar, kemudian uji kirim dan penerimaan inbox serta reset akun uji |
| Kepemilikan/penerimaan info@gavreka.co.id | Tidak dapat dibuktikan melalui pengujian lokal aplikasi | Pemilik memverifikasi mailbox/domain; tidak menyimpulkan dari persetujuan konten |
| Backup luar perangkat | Proyek dan folder dev berada pada filesystem/perangkat yang sama | Disk eksternal atau layanan penyimpanan tujuan yang ditentukan pemilik |
| MFA | Ditunda pemilik | Tidak diaktifkan; sakelar tersedia di Pengaturan → Keamanan |
| Hosting/domain/TLS/cron produksi | Ditunda pemilik | Konfigurasi dan uji di lingkungan tujuan setelah diberi akses/otorisasi |
| Push/deploy | Belum diotorisasi | Instruksi pemilik |

WARN MFA pada health report sesuai keputusan penundaan. WARN debug sesuai lingkungan local; tidak dimatikan diam-diam. Tidak ada klaim monitoring eksternal 24/7: agent membutuhkan pengguna macOS login dan mesin terjaga. SMTP nyata, kepemilikan email, dan salinan beda perangkat tidak dapat diselesaikan dengan berpura-pura menggunakan folder lain di disk yang sama.

Repository publik masih hanya README saat pemeriksaan terakhir; tidak menghambat penggunaan lokal. Push dan deploy belum diotorisasi. Persetujuan konten tidak mengklaim repository sudah memuat kode lokal.

## Backlog admin (dicatat 22 November 2026, belum dikerjakan)

**Status 23 November 2026: poin 1–12 sudah diimplementasikan di branch `codex/admin-backlog`** (lihat PROGRESS.md). Pengiriman balasan sampai inbox nyata (poin 10) tetap menunggu SMTP. Sebelumnya: ditampung atas arahan pemilik; dikerjakan setelah ada instruksi. Prompt pengerjaan terstruktur: [docs/prompts/ADMIN-BACKLOG-2026-11-22.md](prompts/ADMIN-BACKLOG-2026-11-22.md).

1. **Menu Status Pesan Kontak** — kelola label/urutan status tindak lanjut (Baru/Diproses/Selesai) seperti Status Publikasi; kode inti tetap terkunci, izin `statuses.*`, string ID/EN.
2. **Halaman Operasional (baca saja)** — tampilkan hasil health report, backup terverifikasi terakhir, dan kandidat retensi Sampah/audit. Backup dan prune tetap dijalankan lewat perintah CLI, tanpa tombol hapus massal di UI.
3. **Alias slug pada editor artikel/proyek** — daftar URL lama yang di-redirect dan tombol lepas alias (izin publish, audit eksplisit), agar slug lama dapat dipakai ulang tanpa mengubah database langsung.
4. **Halaman kustom (celah nyata)** — menu Halaman menerima kode apa pun, tetapi route publik hanya `about` dan `privacy`, sehingga halaman baru tidak tampil. Pilih: halaman dapat diakses lewat slug per bahasa, atau pembuatan kode dibatasi ke kode yang punya route.
5. **Menu navigasi dan footer** — urutan tautan header/footer dikelola dari admin per bahasa, termasuk tautan ke halaman kustom dan tautan eksternal (saat ini ditulis di template).
6. **Konten unggulan** — penanda unggulan/pin untuk memilih proyek atau artikel yang tampil di beranda (saat ini otomatis yang terbaru).
7. **SEO per halaman statis** — judul/deskripsi SEO dan gambar share untuk halaman Tentang/Privasi/kustom (saat ini memakai deskripsi bawaan situs).
8. **Matriks role × permission (baca saja)** — perbandingan seluruh role dan permission dalam satu layar; pengubahan tetap lewat menu Role.
9. **Antrean konten terjadwal** — daftar jadwal terbit lintas artikel dan proyek dalam zona waktu situs (saat ini lewat filter status di tiap tabel).
10. **Balas pesan kontak dari admin** — bergantung pada SMTP nyata; balasan tercatat pada pesan dan audit.
11. **Teks alternatif cover dan galeri** — field alt per gambar (ID/EN) untuk aksesibilitas dan SEO gambar; saat ini alt diisi dari judul.
12. **Pustaka media yang dapat dipakai ulang** — memilih cover/galeri dari menu Media, bukan unggah ulang per konten; tetap JPEG/PNG/WebP dan aturan kepemilikan media.

## Mulai penggunaan lokal

Gunakan server Gavreka pada http://127.0.0.1:8019/admin (selama server berjalan); port 8000 diketahui dipakai aplikasi lain pada sesi pemeriksaan. Ikuti ADMIN.md, BROWSER-MULTIROLE.md dan LOCAL-OPERATIONS.md. Tidak perlu menambahkan fitur baru hanya untuk mengubah status kesiapan lokal yang sudah terpenuhi.

Pembaruan: alur reset aplikasi kini diuji terisolasi melalui form Filament hingga login akun fixture, termasuk token sekali pakai/kedaluwarsa/salah. Notifikasi memakai fake; penerimaan email SMTP/inbox tetap membutuhkan layanan email nyata. Suite terbaru: 102 test/895 assertion, 3 test JS, Composer/Pint/build lulus.
