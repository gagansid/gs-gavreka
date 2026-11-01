# Standarisasi admin — catatan pengerjaan

Standar yang berlaku: [`ADMIN-UI-STANDARD.md`](ADMIN-UI-STANDARD.md). Dokumen ini mencatat temuan audit, perubahan, dan bukti verifikasi putaran 31 Oktober–1 November 2026.

## Temuan audit (penyebab, bukan gejala)

1. **Beranda error 500** saat ada data: Blade widget lama memuat loop sebaris di dalam slot `x-filament::section`, sehingga compiled wire-keys Livewire 4 gagal. Tes lama tidak menangkapnya karena hanya merender kondisi kosong. Widget ditulis ulang dan diberi tes render berisi data.
2. **CSS mati dari gs.POS**: `components.css` membawa ±27 selector `gs-*` yang markup-nya (override pagination, panel filter, header akun, card-tab, row-actions, konfirmasi) tidak pernah ada di Gavreka. Akibatnya pagination dan filter tidak bergaya, lalu ditambal di `gavreka.css` dengan 15 `!important`. Selector mati dipangkas (39 aturan); override pagination dan filter Gavreka dibuat agar primitif yang tersisa benar-benar berlaku. `gavreka.css` ditulis ulang per seksi tanpa `!important`.
3. **Sticky action bar lama** di `components.css` masih aktif walaupun `stickyFormActions(false)` sudah diset. Aturan dihapus di sumbernya; footer kini menjadi bagian card.
4. **Footer rata kiri / urutan terbalik**: Filament merealisasikan rata kanan dengan `flex-row-reverse`, dan aturan lokal yang menambah `justify-content:flex-end` mendorong tombol ke kiri.
5. **Padding sel ganda** (baris 73px), **label JSON tampil dobel** ("QA Tag 14, QA Tag 14"), dan **koma di antara badge**.
6. **Closure Filament dengan nama parameter salah** (`$q`, `$submit`) disuntik objek yang keliru: filter query memakai Builder kosong (error 500 saat menerapkan filter), dan tombol konfirmasi hapus menjadi ikon.
7. **Preferensi dark mode tidak tersimpan**: tombol tema mengubah `$store.theme` langsung, bukan event `theme-changed` milik Filament.
8. Pesan masuk bisa "ditambah" dari admin, status baca tampil sebagai placeholder, dan UUID tampil di baris log.

## Matriks modul × komponen (diperiksa di browser)

Legenda: ✅ diperiksa visual + interaksi · ◐ diperiksa render/HTTP 200 (tanpa interaksi detail) · — tidak relevan.

| Modul | Tabel/cari | Filter | Pagination | Form/footer | Modal | Mobile | Dark |
|---|---|---|---|---|---|---|---|
| Beranda | ✅ (antrean) | — | — | — | — | ✅ | ✅ |
| Tulisan | ✅ | ✅ (status, tanggal, sampah, chip, URL bersih) | ✅ | ✅ (tambah, validasi) | ✅ hapus | ✅ | ✅ |
| Versi bahasa tulisan/proyek | ◐ | ◐ | ◐ | ◐ | ◐ | — | — |
| Proyek | ◐ | ◐ | ◐ | ◐ | ◐ | — | — |
| Halaman / isi halaman | ◐ | ◐ | ◐ | ◐ | — | — | — |
| Media | ◐ | ◐ | ◐ | ◐ (upload kosong) | — | — | — |
| Kategori | ✅ | ◐ | ✅ | — | ✅ tambah + dropdown | — | ✅ |
| Tag | ✅ | ◐ | ✅ | — | ✅ edit, hapus | — | — |
| Status penerbitan | ✅ | ◐ | ✅ | ◐ | — | — | — |
| Transisi status | ✅ | ◐ | ✅ | ◐ | — | — | — |
| Status proyek | ◐ | ◐ | ◐ | ◐ | — | — | — |
| Pesan masuk | ✅ | ◐ | ✅ | — | ✅ detail | — | — |
| Pengguna | ◐ | ◐ | ◐ | ✅ edit (Hapus kiri), dropdown dekat footer + sidebar lebar | — | — | — |
| Role & Permission | ◐ | ◐ | ◐ | ✅ cari, pilih semua global/modul, indeterminate | — | — | — |
| Log aktivitas | ✅ | ◐ | ✅ (ellipsis) | — | ✅ Detail perubahan + tampilkan semua | — | — |
| Pengaturan | — | — | — | ✅ tab, section, pratinjau live | — | — | — |
| Profil | — | — | — | ✅ | — | — | — |
| Login | — | — | — | ✅ (fokus tunggal, Ingat saya) | — | — | — |

## Hasil pemeriksaan

- `composer validate --strict`: valid.
- `vendor/bin/pint`: lulus. Pint juga merapikan spasi di 5 berkas lama (WebsiteContext, DiscoveryController, SiteSettings service, RelationAudit, CheckInstallation); perubahannya whitespace saja.
- `php artisan test`: **51 tes / 318 assertion lulus** (SQLite in-memory; dijalankan dengan `APP_CONFIG_CACHE` diarahkan ke file kosong karena `bootstrap/cache/config.php` ada).
- `npm run test:ui`: 3 tes lulus.
- `npm run build`: lulus dengan **Node 20.18** (Vite memberi peringatan karena meminta ≥20.19/22.12). Node 22 tidak terpasang di mesin ini, dan unduhan lewat `npx node@22` ditolak izin; tidak dicari jalan lain.

Tes baru (`tests/Feature/AdminUiStandardTest.php`): state tabel tanpa URL, pencarian master dua bahasa/slug/kode, pencarian dan filter yang tetap ber-scope, reset halaman saat cari/filter/jumlah baris berubah, pagination valid setelah record terakhir dihapus, pilih semua permission tanpa mengubah permission terkunci (termasuk pengosongan), perlindungan Owner, metrik Beranda (induk vs versi, periode pembanding, baseline nol), scope Beranda, render Beranda berisi data dan ganti periode, validasi aplikasi, label standar, serta presentasi audit dan penyamaran.

## Cara verifikasi visual dilakukan

Browser pane aplikasi Claude memakai server terpisah di port 8010 dengan database QA `storage/qa/qa.sqlite` (git-ignored, data berlabel "QA …", akun uji `qa-owner@gavreka.test`). Server dev pemilik di port 8000 dan database lokal tidak dipakai. Viewport 1366×900 dan 375×812; light dan dark.

## Belum terverifikasi

- Unggah berkas sungguhan: state uploading, berhasil, gagal, dan pratinjau gambar (hanya state kosong yang diperiksa). Hover dropzone hanya diperiksa lewat CSS.
- Kalender `DateTimePicker` jadwal terbit di form versi bahasa, dan dropdown di modal yang panjang (belum ada modal panjang yang memuat select).
- Focus trap/Escape/pengembalian fokus dengan keyboard penuh, dan pembaca layar.
- Modul bertanda ◐ pada matriks: rendernya lolos (HTTP 200 + tes), tetapi tidak semua interaksi diklik.
- Dark mode dan mobile untuk modul selain yang dicentang.
- Halaman keamanan akun bawaan Filament (MFA): hanya status HTTP 200.
