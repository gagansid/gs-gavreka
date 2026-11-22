# Spesifikasi Gavreka

## Identitas dan tujuan

Brand mandiri Gavreka; repository `gs-gavreka`. `gagans.id` terpisah untuk portofolio pribadi. Situs ini menampilkan tulisan, tentang, karya/proyek, dan kontributor. Nama legal PT maupun domain Gavreka belum dipesan atau diverifikasi melalui AHU/registrar/merek.

## Bahasa

Indonesia bawaan, Inggris tersedia. Dashboard mengikuti preferensi pengguna. URL publik `/id` dan `/en`. Konten tidak wajib memiliki dua terjemahan. Versi yang belum terbit tidak ditampilkan atau dialihkan diam-diam ke bahasa lain. Master kategori/tag/status memiliki label per bahasa.

## Konten dan proyek

Satu kategori utama per konten. Kategori blog/proyek terpisah berdasarkan jenis. Banyak tag bersama. Proyek memiliki cover, galeri, teknologi, demo/repository URL, status pengerjaan, dan anggota tim. Versi bahasa menyimpan judul, slug, ringkasan, Markdown, SEO, status, catatan review, dan tanggal penerbitan.

## Workflow

Master bawaan: `draft`, `in_review`, `needs_revision`, `scheduled`, `published`, `archived`. Ini data tabel, bukan ENUM database. Status inti tidak boleh dihapus/nonaktif/diubah kodenya; label, deskripsi, warna, urutan dapat dikelola. Status tambahan memerlukan transisi yang diatur pengelola.

Draft → Review → Revisi/Published/Scheduled. Pengguna berizin publish dapat langsung menerbitkan atau menjadwalkan dari Draft. Scheduled → Draft untuk membatalkan atau Published untuk menerbitkan sekarang. Published → Archived/Draft. Archived → Draft/Published.

Hanya kode inti `published` dengan `published_at <= now UTC` dan parent aktif yang tampil publik. Status tambahan tidak otomatis tampil publik. Scheduled tidak terlihat publik dan diproses cron setiap menit. Jadwal ditampilkan dalam zona waktu situs, disimpan UTC. Perubahan waktu jadwal harus tetap di masa depan dan memerlukan izin publish.

## Hak akses

Permission berdasarkan tindakan, bukan pemeriksaan nama role langsung untuk akses fitur. Role preset dirangkai dari permission. Owner menerima semua permission awal. Admin mengelola operasional tetapi tidak akun/role/keamanan kritis/hapus permanen. Editor melihat semua tulisan/proyek, menangani review dan penerbitan. Writer/Project Contributor/Creator dibatasi ke karya sendiri atau keanggotaan proyek.

Nama Role Owner dipertahankan dan tidak dapat dihapus. Tidak ada pendaftaran publik atau default password. SMTP dan 2FA dipisahkan permission-nya. Tema global diatur pengelola; mode light/dark dapat dipilih tiap pengguna lewat kontrol Filament.

## Penghapusan dan audit

Business records menggunakan soft delete. Sampah tersedia lewat filter tabel. Restore konten mengembalikan versinya ke Draft; tidak otomatis membuka konten lama ke publik. Hapus permanen hanya dari Sampah, dengan permission `*.force_delete` dan konfirmasi. Master yang dipakai atau status inti dilindungi. Referensi ke konten pengguna mencegah penghapusan fisik pengguna pemiliknya.

Audit berisi pelaku (nama snapshot), waktu, modul/ID, jenis aktivitas, locale, before/after, dan changed_fields. Teks dibandingkan per baris; field yang sama disembunyikan bawaan dan dapat ditampilkan. Perubahan tag, anggota proyek, role dan permission dicatat melalui audit relasi. Rahasia disamarkan, bahkan pada event perubahan. Audit tidak dapat diedit dari UI.

## Pengaturan

Identitas, tagline dan hero bilingual, kontak/sosial, logo/favicon, tema admin dan publik terpisah, preview/reset warna, zona waktu, item per halaman, ukuran media, SEO/Open Graph/indexing, mode pemeliharaan/pesan bilingual, retensi operasional, SMTP/test email, database notification, kewajiban 2FA, Cloudflare Turnstile untuk login/kontak dengan sakelar terpisah dan key/hostname terkelola.

Pendaftaran selalu tertutup. Permission unggah menerima gambar JPEG/PNG/WebP. Tidak ada SVG unggahan dari pengguna; identitas SVG bawaan merupakan aset tepercaya dalam repository. Retensi tidak menjalankan purge otomatis. Backup memakai fasilitas hosting dan salinan terpisah; konfigurasinya menunggu akses hosting.

## Ruang lingkup rilis ini

Aplikasi lokal, CRUD, tema dan logo, workflow, schedule, audit, serta test. Tidak mencakup deploy/DNS, pengajuan PT/merek/domain, API mobile, newsletter, revisi terjadwal untuk konten yang sudah terbit, atau sistem multi-tenant per organisasi.

## Tambahan yang disetujui — November 2026

Istilah tampilan Tulisan menjadi Artikel, tanpa mengganti URL blog/model/CMS. Histori kunjungan dan statistik artikel/proyek hanya tersedia di admin. IP terenkripsi, GeoIP lokal opsional (fallback belum tersedia), pengunjung unik berupa perkiraan IP/browser, bot ditandai dan dikecualikan dari total baca. Retensi default 90 hari diterapkan manual, total baca konten dipertahankan. Form kontak memiliki antispam berlapis; error HTML menggunakan identitas Gavreka bilingual. Definisi dan batas tercantum pada `docs/VISITOR-ANALYTICS.md`.

Cloudflare Turnstile opsional: verifikasi server wajib saat aktif, key privat terenkripsi/tidak diaudit, izin settings.security.update, rate limit dan MFA tetap berlaku. Kedua sakelar bawaan mati. Konfigurasi dan batas verifikasi: `docs/TURNSTILE.md`.

## Perangkat editorial (8 November 2026)

Artikel/proyek menyediakan salinan teks privat terenkripsi, perlindungan konflik editor, preview tersimpan berizin, alias slug per bahasa, serta snapshot teks dan pemulihan sebagai Draft. Pesan kontak menyediakan status tindak lanjut dari master, penanggung jawab berizin, catatan internal, filter, dan notifikasi admin setelah commit. Detail cakupan, alur, dan batas di [EDITORIAL-TOOLS.md](EDITORIAL-TOOLS.md).
