# Panduan Pengelola

## Mulai

Jalankan `php artisan gavreka:create-owner` setelah migrate/seed. Masuk ke `/admin/login`. Tidak ada default password dalam repository. Akun lokal yang disiapkan untuk handover didokumentasikan secara terpisah dari repository.

## Membuat tulisan

1. Buka **Tulisan → Buat**.
2. Pilih pembuat (pengelola), kategori Blog, cover, dan tag yang tersedia.
3. Pada **Bahasa & Penerbitan**, isi versi Indonesia: judul, slug dengan huruf kecil/tanda hubung, ringkasan, dan Markdown.
4. Pilih Draft atau Dalam Review. Pengguna berizin publish boleh memilih Terbit/Terjadwal.
5. Untuk Inggris, tambahkan satu item bahasa kedua. Slug dan statusnya boleh berbeda.
6. Simpan. Versi terbit akan tersedia pada daftar bahasa terkait.

Proyek memakai alur serupa, dengan status pengerjaan, galeri, teknologi, tautan demo/repository, dan anggota tim. Anggota yang memiliki permission proyek dapat mengelola proyek bersama.

## Review dan jadwal

Editor membuka konten, mengisi catatan revisi, dan memilih Perlu Revisi bila perlu. Penulis memperbaiki lalu mengajukan lagi. Pengguna berizin publish memilih Terjadwal dan waktu dalam zona situs. Cron berjalan tiap menit; jadwal tidak memiliki jaminan ketelitian detik.

Penulis tanpa izin publish tidak boleh mengubah versi terbit/terjadwal. Editor dapat membatalkan jadwal ke Draft. Versi terbit yang diedit oleh pengguna berizin publish berubah langsung setelah disimpan; belum ada snapshot revisi yang menunggu persetujuan terpisah.

## Master data

Kategori memakai jenis Blog atau Proyek, sedangkan tag bersama. Buat label Indonesia/Inggris. Status tambahan dibuat melalui Master Data dan dihubungkan melalui Transisi Penerbitan beserta permission. Status khusus yang baru tidak otomatis menjadi publik.

## Sampah

Pilih filter Sampah pada daftar modul. Restore dan hapus permanen muncul menurut permission. Status inti dan data master yang masih dirujuk tidak bisa dihapus. Menghapus induk tulisan/proyek menyembunyikan semua bahasanya. Restore mengembalikan versi aktif ke Draft.

## Audit

Buka **Log Aktivitas**. Filter tanggal/modul/aktivitas atau cari nama pelaku/ID. Pilih **Before & After**. Hijau menunjukkan tambahan/perubahan nilai baru; merah menunjukkan nilai lama yang berubah. Teks yang sama tetap netral. Aktifkan “Tampilkan semua field” untuk konteks snapshot.

## Tema dan akun

Pada Pengaturan → Tampilan, ubah warna utama/sidebar/aksen, preview, lalu simpan. Aset CSS tidak perlu di-build ulang untuk mengganti warna. Reset mengembalikan palet Gavreka. Mode light/dark tersedia di menu pengguna. Profil Saya mengelola nama, bahasa, bio, avatar, tautan, dan password (memerlukan password saat ini).

Autentikasi dua faktor dikelola dari profil akun bawaan Filament; pengelola bisa mewajibkan penyiapannya melalui Pengaturan → Keamanan. Simpan kode pemulihan yang diberikan ke tempat aman milik pengguna.

## Sebelum peluncuran

Isi halaman Tentang/Privasi, kontak, dan konten yang benar-benar dimiliki. Atur SMTP, jalankan tes email bila siap mengirim, aktifkan cron, dan uji backup/restore. Aktifkan indexing hanya setelah domain dan isi situs siap. Jangan mengunggah database lokal beserta akun handover ke produksi.
