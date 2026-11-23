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

## Tindak lanjut audit (22 November 2026)

- Transisi ke `published`/`scheduled` selalu memerlukan `publication.publish`, apa pun permission baris transisinya; form dan model transisi menolak kombinasi lain.
- `first_published_at` (UTC) menyimpan tanggal terbit pertama dan dipertahankan saat diarsipkan/terbit ulang atau dipulihkan dari Sampah. Tanggal publik dan urutan daftar memakai `first_published_at`, visibilitas tetap `published` + `published_at <= now UTC` + parent aktif. Cron memakai `scheduled_at` sebagai `published_at` bila diproses ≤ 60 menit setelah jadwal; lewat dari itu memakai waktu proses.
- Slug unik per bahasa hanya di antara terjemahan aktif. Terjemahan di Sampah atau dengan parent di Sampah melepas slug-nya; saat dipulihkan, slug yang sudah dipakai diberi akhiran `-2`, `-3`, dst. dan dicatat audit `slug_renamed_on_restore` tanpa membuat alias. Alias milik konten lain tetap tidak dapat diambil.
- Hapus permanen pengguna diblokir selama masih direferensikan: konten sebagai penulis, media, keanggotaan proyek, penanggung jawab pesan, riwayat versi, atau kolom audit `created_by/updated_by/deleted_by` pada tabel bisnis. Akun seperti itu dinonaktifkan. Salinan kerja privat (`editor_drafts`) ikut terhapus.
- Role Owner hanya dapat diberi/dicabut oleh pemegang Owner; role lain hanya oleh pengguna yang memiliki seluruh permission role tersebut. Owner aktif terakhir tidak dapat dinonaktifkan, dihapus, atau kehilangan role.
- Master yang dipakai (tag, kategori, status) dilindungi dari soft delete maupun hapus permanen; status kontak inti `new/in_progress/resolved` tidak dapat dihapus atau diubah kodenya.
- Profil kontributor publik hanya untuk akun aktif yang memiliki artikel/proyek terbit (penulis atau anggota) pada bahasa tersebut; selain itu 404 dan nama tampil tanpa tautan.
- SEO publik: Open Graph/Twitter, JSON-LD Organization/WebSite/BlogPosting/CreativeWork/BreadcrumbList, `hreflang` + `x-default` ke bahasa bawaan, sitemap dengan `lastmod`, alternatif bahasa, tag dan penulis berkonten terbit; sitemap kosong bila indexing dimatikan.
- Feed RSS per bahasa `/{locale}/feed.xml` (20 artikel terbit terbaru) dan pencarian `/{locale}/search` atas judul/ringkasan/isi artikel dan proyek terbit (minimal 2 karakter, throttle 30/menit, `noindex`).
- Retensi Sampah dan audit diterapkan manual: `gavreka:prune-trash` dan `gavreka:prune-audit` (pratinjau bawaan, `--force` untuk eksekusi, 0 hari = nonaktif), tidak dijadwalkan.

## Backlog admin (23 November 2026)

Keputusan pemilik K1–K6 mengikuti rekomendasi:

- **Halaman kustom (K1, K2):** halaman dapat diakses `/{locale}/{slug}` (slug per bahasa, unik di antara terjemahan aktif, daftar slug terlarang untuk route lain). Terjemahan halaman memakai workflow publikasi yang sama dengan artikel/proyek; halaman lama dimigrasikan sebagai Published dengan slug = kode. URL lewat kode atau slug bahasa lain dialihkan 301 ke slug terkini. Halaman sistem `about`/`privacy` tidak dapat dihapus atau diganti kodenya. Pencarian global tetap hanya artikel dan proyek.
- **SEO halaman:** judul/deskripsi SEO per terjemahan dan gambar share per halaman, fallback ke pengaturan situs.
- **Alias slug:** alias dapat dilepas dari editor artikel/proyek oleh pemegang izin edit + `publication.publish`, dengan audit `slug_alias_released`.
- **Status pesan kontak:** master terkelola (label, warna, urutan, aktif) dengan izin `statuses.*`; kode inti terkunci dan selalu aktif.
- **Operasional (K6):** halaman baca saja dengan izin baru `operations.view` (Owner, Admin); tanpa tombol backup/prune/migrasi.
- **Matriks permission:** baca saja dengan izin `access.view`. **Terjadwal:** antrean lintas artikel/proyek mengikuti kepemilikan.
- **Navigasi:** header dan footer "Jelajahi" dikelola dengan izin `pages.*` (rute bawaan, halaman kustom, URL http/https). Tautan halaman hanya tampil pada bahasa yang terbit. Kolom footer "Terhubung" tetap dari pengaturan kontak/sosial.
- **Unggulan (K3):** proyek dan artikel, urutan 1–3 per jenis, memerlukan `publication.publish`; beranda memakai unggulan yang terbit pada bahasa itu, fallback ke terbaru.
- **Teks alternatif:** cover dan galeri per bahasa, fallback ke judul.
- **Pustaka media (K5):** cover/galeri dapat dipilih dari Media yang boleh dilihat pengguna; media yang masih dipakai konten (termasuk di Sampah) tidak dapat dihapus.
- **Balas pesan (K4):** izin baru `messages.reply` (Owner, Admin); dikirim lewat SMTP pengaturan dengan pengirim `mail_from_address` dan reply-to `contact_email`; riwayat balasan disimpan. Tanpa SMTP, aksi nonaktif. Status pesan tidak berubah otomatis.

## Redesign website publik enterprise (22 November 2026)

Keputusan pemilik K1–K4 mengikuti rekomendasi ([prompt](prompts/PUBLIC-UI-ENTERPRISE-2026-11-22.md)):

- **Video (K1):** kolom opsional `video_url` per proyek dan baris Markdown yang hanya berisi tautan YouTube/Vimeo menjadi kartu video. Hanya host YouTube/Vimeo dengan ID valid; URL embed dibangun ulang server (youtube-nocookie, Vimeo `dnt=1`). Tidak ada request ke penyedia sebelum pengunjung menekan Putar. Halaman privasi menjelaskan video tersemat. Unggah file video tidak didukung.
- **Beranda (K2):** bila konten unggulan kurang dari 3 per jenis, slot sisa diisi konten terbit terbaru di bahasa itu, unggulan tetap di depan, tanpa duplikat.
- **Pencarian (K3):** filter jenis Semua / Artikel / Proyek dengan jumlah per jenis; nilai `type` lain diabaikan.
- **Mode gelap (K4):** belum; token semantik disiapkan.
- Artikel menampilkan maksimal tiga artikel terkait (kategori sama dulu, lalu terbaru), hanya yang terbit pada bahasa yang sama.
- Warna publik wajib menjaga kontras teks putih ≥ 4,5:1; nilai tersimpan yang tidak terbaca diganti tampilan bawaan tanpa mengubah data.
- Form publik tidak memakai validasi bawaan browser; server tetap sumber kebenaran.
