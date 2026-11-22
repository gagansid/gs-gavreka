# Pemeriksaan kesiapan lokal — 8 November 2026

## Hasil pemulihan

Backup dipulihkan sebagai aplikasi terpisah di storage/app/private/readiness-qa/restored-app. Source/config/view/media disalin, vendor dibaca dari dependencies yang sama, class App diarahkan ke salinan, database dimuat ke SQLite :memory: setiap request. Key berasal dari backup tanpa dicetak. Mail array dan cookie/cache/session terpisah; tidak mengirim email. Halaman proyek hasil pemulihan dan pergantian ID/EN diperiksa browser; media tampil. Bukan pemulihan kredensial/login Owner asli. Data asli tidak ditimpa.

## Keamanan

Audit Composer menemukan advisori pada html-sanitizer, http-foundation, http-kernel, routing dan yaml. Kelimanya diperbarui dari Symfony 7.4.22 ke 7.4.23 beserta dependencies yang diperlukan. Audit ulang Composer dan npm: nol advisori. Ini pemeriksaan dependensi yang diketahui, bukan jaminan bebas semua kerentanan.

HTTP pada salinan: recovery.json/restored.sql tidak tersedia; storage privat/backup ditolak; .env dan vendor diarahkan ke halaman publik tanpa membocorkan file. Admin anonim diarahkan login. Test aplikasi mencakup izin/kepemilikan, draft/sitemap, preview/revision, XSS Markdown, CSRF/antispam, serta penolakan SVG dan executable yang disamarkan sebagai gambar.

## Kegagalan otomatisasi

Test terisolasi membuktikan penolakan backup rusak, penolakan overlap, kegagalan penulisan yang diinjeksi, backoff, serta retry berhasil. Ditemukan dan diperbaiki status gagal yang hilang selama backoff: backup-last-exit kini dipertahankan sampai retry berhasil. Simulasi permission menggunakan fault injection; bukan perubahan izin storage instalasi. Tidak menguji sleep/logout mesin secara fisik.

## Workflow

Browser fixture port 8017 membuktikan Draft → Dalam Review → Terjadwal, validasi jadwal kosong, dan status Terbit setelah waktu fixture dimajukan serta publisher dijalankan. Test integration membuktikan rangkaian lengkap artikel dan proyek dengan peran Creator/Editor: draft → review → jadwal → terbit → perubahan slug/redirect → restore sebagai Draft. Test kontak mencakup assignee/status/resolved/reopen/notifikasi. Seluruh rangkaian multi-peran belum dijalankan dari awal sampai akhir melalui browser; jangan menyamakan test integration dengan browser E2E lengkap.

## Konten dan serah terima

Crawler salinan memeriksa 64 URL internal ID/EN: semua 200, semua memiliki meta description. Memeriksa 27 URL gambar tanpa gambar rusak. Angka URL mencakup variasi filter/halaman, bukan 64 konten berbeda. Artikel masih kosong pada snapshot; empty state berfungsi. Konten proyek memuat status pengembangan dan klaim teknis dari CMS; kebenaran dan persetujuan editorial tetap milik pengelola. Tidak mengubah isi CMS asli. Tautan eksternal belum divalidasi crawler ini.

### Panduan pengelola

1. Buat artikel/proyek sebagai Draft, lengkapi judul, slug, ringkasan, isi, gambar/alt dan SEO. Bahasa tidak wajib dua, tetapi setiap versi mempunyai status sendiri.
2. Simpan, gunakan Preview tersimpan, lalu ajukan Dalam Review. Reviewer memeriksa isi, tautan, gambar, metadata dan izin.
3. Untuk jadwal, isi waktu mendatang dalam zona waktu situs. Publisher harus dijalankan oleh scheduler. Agent backup/monitoring lokal tidak menjalankan publikasi.
4. Setelah terbit, periksa URL publik dan bahasa lain. Perubahan slug otomatis menyimpan alias. Riwayat versi mengembalikan teks sebagai Draft; periksa ulang sebelum terbit.
5. Pesan Masuk: pilih penanggung jawab, isi catatan internal, ubah Diproses/Selesai. Catatan internal tidak untuk publik.
6. Periksa health report dan backup terverifikasi. Gunakan LOCAL-OPERATIONS.md untuk pemulihan insiden. Jangan membagikan backup/key/log mentah.

Sebelum dipakai rutin, pengelola menyetujui isi CMS dan identitas/kontak yang sebenarnya. MFA, SMTP nyata dan hosting tetap ditunda. Bukti privat berada di storage/app/private/readiness-qa; screenshot restored-final.png. Lingkungan QA tidak boleh dipublikasikan.

## Pembaruan browser multi-peran

Batas browser pada laporan sebelumnya sudah ditindaklanjuti. Browser kini menyelesaikan pembuatan artikel/proyek oleh Creator, revisi lintas Creator/Editor, penjadwalan/publikasi fixture, redirect slug, pemulihan sebagai Draft, penolakan akses lintas pemilik/publikasi tanpa izin, dan pengiriman/tindak lanjut kontak oleh Guest/Admin. Rincian serta batas harness/login/waktu tersedia di [BROWSER-MULTIROLE.md](BROWSER-MULTIROLE.md). Persetujuan editorial isi asli tetap milik pengelola.
