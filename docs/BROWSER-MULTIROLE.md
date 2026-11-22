# Verifikasi browser multi-peran — 8 November 2026

Selesai pada fixture lokal port 8018. Database aplikasi SQLite :memory: dimuat ulang setiap request dan state fixture disimpan sebagai SQL privat di storage/app/private/multirole-qa. Empat akun QA dibuat hanya pada fixture: Creator, Creator kedua, Editor, Admin. Guest tidak terautentikasi. Harness memilih identitas fixture secara eksplisit; pengujian ini tidak menguji pengetikan password/login normal atau MFA.

## Hasil browser

| Alur | Hasil yang diamati |
|---|---|
| Creator membuat artikel | Form Tambah, judul/slug/ringkasan/isi → Simpan; record Draft tampil |
| Creator mengajukan review | Dalam Review tersimpan |
| Creator kedua | Daftar kosong; URL edit langsung konten milik Creator pertama menghasilkan 404 |
| Editor meminta revisi | Catatan revisi dan Perlu Revisi tersimpan |
| Creator merevisi | Ringkasan diperbaiki, diajukan ulang Dalam Review |
| Editor menjadwalkan artikel | Memilih Terjadwal dan 9 November melalui kalender; status tersimpan |
| Creator membuat proyek | Form Tambah proyek, judul/slug/ringkasan/isi → Draft → Dalam Review |
| Editor menjadwalkan proyek | Terjadwal dan tanggal tersimpan |
| Guest sebelum jadwal | Detail artikel dan proyek sama-sama 404 |
| Publisher fixture | Dijalankan melalui kontrol QA setelah jam fixture dimajukan; artikel dan proyek tampil publik |
| Editor mengubah slug | Artikel dan proyek disimpan dengan slug baru; membuka URL lama berakhir pada URL baru dan judul final |
| Editor memulihkan versi | Modal menampilkan actor/waktu/isi, versi awal dipilih; kedua konten kembali Draft, judul awal pulih dan slug terbaru dipertahankan |
| Guest setelah restore | Keempat URL (slug lama/baru, artikel/proyek) kembali 404 |
| Pengunjung mengirim kontak | Form publik menampilkan konfirmasi pesan diterima |
| Admin menangani kontak | Pesan Baru terlihat, QA Admin dipilih sebagai assignee, catatan internal disimpan, Diproses → Selesai tersimpan |
| Creator mencoba menerbitkan | Perubahan Terbit tidak tersimpan; halaman editor baru memuat Draft dari server |

Pemajuan jam dilakukan hanya pada harness QA untuk menjalankan publisher. Sesi browser setelah lompatan jam sempat terganggu; jam fixture kemudian dinormalkan dan sesi baru digunakan untuk langkah berikutnya. Timestamp terbit fixture dinormalkan agar sesuai waktu browser. Tidak ada perubahan jam OS atau database instalasi.

Seluruh pembuatan, perubahan status, perubahan slug, restore versi, dan kontak di atas dilakukan melalui UI browser. Hanya perpindahan akun fixture dan pemajuan waktu/pemanggilan publisher menggunakan kontrol harness terisolasi. Jadi hasil ini membuktikan otorisasi role dan alur UI, bukan sign-in kredensial produksi, cron hosting, atau pengiriman email.

Bukti screenshot privat: contact-completed.png dan article-restored.png di storage/app/private/multirole-qa. Harness tidak dimasukkan ke route aplikasi dan tidak boleh digunakan pada server publik.

Pemeriksaan akhir: Composer validate strict, Pint, git diff --check dan build Vite lulus; 99 test aplikasi/866 assertion serta 3 test JavaScript lulus. Database test efektif SQLite :memory: diverifikasi sebelum test dengan config cache testing terpisah. Isi tabel bisnis instalasi dibandingkan terhadap backup (bukan hanya jumlah baris): identik untuk users/posts/post_translations/projects/project_translations/contact_messages/settings.
