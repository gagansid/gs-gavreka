# Standarisasi admin — 31 Oktober 2026

## Implementasi

- Form bersama: validasi server dengan `novalidate`, focus wrapper, non-sticky card footer, Batal/Simpan, tanpa create-another.
- Select/date: select custom dan kalender non-native; suffix ikon kalender.
- Tabel bersama: panel filter collapsible/deferred, pagination 5/10/25/50/100, extreme links, pencarian, padding baris lebih padat.
- ListRecords: properti filter tidak membawa atribut URL; tidak menyimpan filter dalam session bersama.
- Taxonomy modal: schema langsung di body, tanpa frame section bersarang.
- Permission: satu relationship CheckboxList dengan view grouped. Global select-all mencakup semua opsi, pencarian tidak membuang state; Owner disabled. Label modul dan tindakan diterjemahkan. State checkbox partial menggunakan indeterminate.
- Audit: checkbox aplikasi, line diff tanpa blank line tambahan, tabel rapat dan wrapping. Secret redaction tetap di model.
- Pengaturan: preview di footer dihapus karena berada di luar konteks pemilihan tema.
- Upload: dropzone dan label hover distandarkan lewat CSS bersama.
- Beranda: nama menu diganti, statistik konten induk dan versi bahasa dipisahkan. Grafik bar pembuatan harian 7/30/90 hari, distribusi status, review queue, schedule, pesan belum dibaca dan aktivitas terakhir sesuai izin. Perbandingan periode menghitung record baru, bukan menyatakan persentase perubahan stok total. Baseline nol memakai tanda —. Tidak ada analytics pengunjung fiktif.

## Matriks penerapan

| Modul | Form/card | Table/search/pagination | Filter |
|---|---|---|---|
| Tulisan/proyek | Shared create/edit, informasi/media | Shared scoped query | Kategori, penulis jika view_all, tanggal, sampah; proyek: status pengerjaan |
| Terjemahan | Shared create/edit | Shared | Bahasa, status penerbitan, tanggal, sampah |
| Halaman/media | Shared create/edit/upload | Shared | Tanggal, sampah |
| Kategori/tag | Modal tanpa frame tambahan | Label id/en + slug | Jenis kategori, tanggal, sampah |
| Status | Shared create/edit | Label id/en + code | Aktif, tanggal, sampah |
| Transisi status | Shared create/edit | Shared | Tanggal, sampah |
| Pengguna | Shared create/edit | Shared | Aktif, role, tanggal, sampah |
| Role | Grouped permissions | Shared | Tanggal, sampah |
| Pesan | Shared | Shared | Tanggal, sampah |
| Aktivitas | Modal audit | Shared table defaults | Event, modul, tanggal |
| Profil/pengaturan | Form actions bersama | Tidak relevan | Tidak relevan |

## Verifikasi

39 tes PHP / 201 assertion dan 3 tes JS lulus sebelum finalisasi build. Tes tambahan memeriksa scope Beranda, baseline nol, relationship permission, pencarian master, pilihan per halaman, layout/deferred filter, dan tidak adanya atribut URL pada filter list. Build Vite menggunakan Node 22.

## Batas verifikasi dan tindak lanjut visual

Akses browser sebelumnya ditolak; tidak dicoba lewat jalur lain. Tidak ada screenshot baru desktop/mobile. Tes backend tidak membuktikan stacking dropdown, urutan visual tombol modal, hover upload, kalender atau focus trap di browser. Select-all/indeterminate permission memakai Alpine; persistence relationship teruji, interaksi checkbox perlu pemeriksaan browser. Nomor halaman dan positioning footer juga harus ditinjau secara visual. Label audit memakai kamus admin jika tersedia dan humanized field name sebagai fallback.

Implementasi adalah dasar bersama yang dapat ditinjau. Jangan mengklaim seluruh acceptance visual telah lulus sampai diuji di browser yang diizinkan.

## Koreksi dari screenshot filter

Header tabel memakai flex dengan wrapper display:contents. Panel `.fi-ta-filters` kini memiliki order 10 dan flex-basis 100%, sehingga toolbar tetap pada baris pertama dan panel mendapat baris penuh. Date filter dibuat full-span dengan dua kolom; grid filter responsif 1/2/3 kolom. Reset dipindahkan ke footer. TrashedFilter eksplisit non-native agar sama dengan select status. Focus outline global dipersempit ke button/link; input kalender memakai focus wrapper. Cursor kalender, hover action, padding td, serta hover/focus FilePond diperbaiki. Tes 39/201 assertion dan build lulus; visual browser masih belum terverifikasi.

## Single frame untuk card form

Frame dimiliki form luar. Semua section di dalam shared create/edit, profil, dan pengaturan tidak lagi memiliki border luar, radius, shadow, atau background card tambahan. Padding schema luar dihapus supaya header dan body menyatu dengan footer. Header tetap memiliki separator horizontal. Frame tab pengaturan juga dilepas dalam card form. Pengujian 39 tes / 201 assertion lulus; build berhasil; tampilan langsung browser belum terverifikasi.
