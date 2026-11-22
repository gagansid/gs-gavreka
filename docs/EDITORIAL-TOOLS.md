# Perangkat editorial — poin 7–11

Implementasi lokal: 8 November 2026. Laravel, Blade, dan komponen Filament yang sudah ada tetap digunakan.

## 7. Perlindungan editor dan salinan kerja

- Form create/edit memperingatkan perubahan belum disimpan. Editor artikel/proyek menyimpan salinan **teks** privat setiap 30 detik saat halaman aktif, atau melalui **Simpan salinan kerja**.
- Salinan dipisahkan per akun, jenis konten, dan record; payload terenkripsi. Form baru memiliki satu slot per akun/jenis. Maksimum payload 2 MB.
- Saat editor dibuka kembali, pilih Pulihkan, Lihat salinan, atau Buang salinan. Salinan yang masih menunggu keputusan tidak ditimpa autosave.
- Pemulihan menyalin teks ke form tanpa menerbitkan konten. Bahasa baru memakai status Draft. Gambar, relasi, jadwal, dan status publikasi harus diperiksa kembali.
- Penyimpanan konten berhasil membersihkan salinan. Jika konten berubah sejak salinan dibuat, pemulihan langsung ditolak; teks tetap dapat dibaca untuk penggabungan manual.
- Fingerprint terkunci mencakup terjemahan, atribut, tag dan anggota proyek, tanpa counter kunjungan. Pemeriksaan dijalankan sebelum repeater menyimpan relasi, di dalam transaksi dengan row lock.

## 8. Preview privat

Tombol **Preview tersimpan ID/EN** membuka desain publik untuk versi yang sudah disimpan. Akses memerlukan akun aktif, akses dashboard, dan izin melihat konten terkait. Bahasa harus cocok; parent terhapus ditolak. Respons `private, no-store` dan `X-Robots-Tag: noindex, nofollow, noarchive`. Preview tidak masuk statistik kunjungan. Perubahan form yang belum disimpan tidak ditampilkan. Tautan ini bukan tautan publik untuk dibagikan ke orang tanpa izin.

## 9. Histori slug

Perubahan slug menyimpan alias per jenis konten/bahasa. URL lama mengarah 301 langsung ke slug terkini hanya jika terjemahan masih terbit dan parent tidak terhapus. Rantai perubahan tidak menghasilkan rantai redirect; slug lama milik konten lain tidak dapat diambil. URL bahasa lain, draft, dan konten terhapus tetap 404. Respons redirect memakai no-store agar perubahan status tidak dipertahankan cache aplikasi.

Sejak 22 November 2026 slug di Sampah (atau dengan parent di Sampah) tidak lagi memblokir slug baru. Pemulihan yang bertabrakan memberi akhiran angka, dicatat audit `slug_renamed_on_restore`, dan tidak menambah alias karena slug lama sudah milik konten lain.

## 10. Tindak lanjut kontak

Pesan Masuk memiliki status Baru/Diproses/Selesai dari master database, penanggung jawab, catatan internal, serta filter status. Waktu penyelesaian otomatis diisi/dikosongkan ketika status berubah. Penanggung jawab harus aktif dan memiliki izin dashboard, melihat pesan, serta mengubah pesan. Form memakai gaya Filament yang sudah ada dan perubahan tercatat dalam audit bisnis.

Pesan baru menghasilkan notifikasi database setelah transaksi berhasil untuk admin aktif yang berizin melihat pesan. Penulisan notifikasi dilakukan langsung tanpa worker tambahan; tidak mengirim email eksternal. Notifikasi dapat dibaca melalui bel admin yang sudah ada.

## 11. Riwayat versi

Perubahan judul, ringkasan, isi, dan SEO artikel/proyek menyimpan snapshot terenkripsi per terjemahan dengan waktu UTC dan actor. Modal **Riwayat versi** menampilkan pilihan versi serta isi yang akan dipulihkan. Pemulihan memeriksa izin, kepemilikan, dan konflik editor, lalu mengembalikan bahasa terpilih menjadi Draft melalui workflow yang sama, dengan audit eksplisit. Slug, gambar, relasi, serta bahasa lain dipertahankan.

Riwayat mulai direkam sejak fitur aktif. Konten lama memperoleh snapshot baseline saat pertama kali teks diubah. Versi/slug historis sebelum aktivasi tidak dapat direkonstruksi tanpa sumber data sebelumnya. Tidak tersedia pemulihan biner gambar atau seluruh relasi melalui snapshot teks.

## Migrasi lokal

Migrasi aditif `2026_11_07_000001_add_editorial_tools` sudah diterapkan setelah backup SQLite konsisten (`VACUUM INTO`) dalam direktori privat yang diabaikan Git. Tidak ada migrate:fresh, db:wipe, penggantian APP_KEY, push, atau deploy.

Jumlah sebelum/sesudah: pengguna 1/1, artikel 0/0, terjemahan artikel 0/0, proyek 6/6, terjemahan proyek 12/12, pesan 1/1. Pesan lama diberi status Baru; isi pesan dipertahankan. Tabel salinan, versi, dan alias adalah tabel teknis; contact_statuses menggunakan UUID v7, audit actor/timestamps, serta soft delete.

## Verifikasi

Hasil akhir: `composer validate --strict`, Pint, `git diff --check`, 90 test aplikasi / 808 assertion, 3 test JavaScript, dan build Vite lulus.

- Preflight konfigurasi efektif: testing, SQLite `:memory:`, DB_URL kosong, cache konfigurasi testing terpisah dan tidak aktif. Semua test aplikasi hanya menggunakan in-memory.
- Browser memakai fixture privat lokal pada port 8014 dengan SQLite in-memory per request; state QA dipertahankan sebagai dump SQL privat. Tidak memakai/mengubah konten instalasi untuk skenario uji.
- Browser: menyimpan salinan, membuka ulang editor, memulihkan dan menyimpan teks; memilih snapshot, melihat isi, memulihkan versi Indonesia dengan Inggris tetap; mengubah status/penanggung jawab/catatan kontak, membuka ulang dalam Inggris; filter Selesai menghasilkan empty state.
- Preview artikel/proyek ID/EN pada 390, 768, 1280, 1440px: 16 kombinasi, semuanya tanpa overflow horizontal. Form kontak dan modal versi juga diukur pada empat lebar; screenshot modal desktop/mobile diperiksa. Preview bahasa yang salah menghasilkan halaman 404 khusus.
- Pilihan versi menggunakan select native berstyling Filament setelah browser menemukan nilai pada select searchable tidak bertahan. Tidak ada framework atau tema baru.
- Screenshot: `storage/app/private/editorial-qa/screenshots/versions-desktop.png`, `versions-mobile.png`, `preview-desktop.png`, `preview-mobile.png`, `contact-admin-desktop.png`.

Batas: verifikasi browser pada mesin lokal, bukan lintas perangkat fisik/browser atau beban database produksi paralel. Test konflik memodelkan dua editor dengan state usang; kontensi MySQL/PostgreSQL nyata belum diuji. SMTP nyata dan key Turnstile produksi berada di luar cakupan poin 7–11 ini.
