# Panduan kerja Gavreka

1. Baca `docs/SPEC.md`, `docs/architecture/README.md`, dan `docs/PROGRESS.md` sebelum mengubah fitur.
2. Pertahankan monolit Laravel + Blade + Filament. Jangan menambah API atau ketergantungan daemon tanpa kebutuhan yang disetujui.
3. Semua model bisnis memakai UUID v7, audit actor/timestamp, dan soft delete. Tabel teknis serta pivot sederhana dikecualikan dari soft delete/audit kolom.
4. Status berasal dari master database, tidak dari ENUM database. Kode status inti stabil; label bisa diterjemahkan.
5. Status, jadwal UTC, dan waktu terbit dimiliki terjemahan. Jangan membocorkan draft lewat detail, daftar, sitemap, pencarian, atau profil kontributor.
6. Cek permission serta kepemilikan di server. Jangan memberi Owner bypass global. Role Owner dilindungi untuk menjaga akses pemulihan.
7. Audit tidak boleh mencatat nilai password, token, recovery code, secret autentikator, atau SMTP password. Mutasi relasi perlu audit eksplisit.
8. Gunakan form/validation dan transaksi untuk perubahan dashboard. Aturan workflow tetap diperiksa pada persistence layer.
9. Semua string baru untuk pengguna disiapkan dalam bahasa Indonesia dan Inggris. Zona waktu tampilan diambil dari pengaturan; penyimpanan tetap UTC.
10. Gaya admin merujuk `gs-point-of-sale-platform`, tetapi jangan membawa domain bisnis POS atau multi-tenant POS ke Gavreka.
11. Jangan menjalankan `migrate:fresh`, `db:wipe`, menghapus data pengguna, mengganti APP_KEY instalasi yang sudah berjalan, push, deploy, atau mengubah DNS tanpa instruksi terkait. Test hanya memakai database in-memory.
12. Jangan commit `.env`, database lokal, kredensial, log, vendor, atau node_modules. Perubahan dilakukan di branch kerja.
13. Sebelum menyerahkan, jalankan `composer validate --strict`, Pint, test aplikasi, dan build aset. Catat pemeriksaan visual yang belum tersedia secara jujur.
