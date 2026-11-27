# Tampilan admin Gavreka

Implementasi 31 Oktober 2026 mengadaptasi token, CSS komponen generik, dan alias Heroicons outline dari gs-point-of-sale-platform. Referensi visual: lima screenshot pemilik. Domain bisnis, data, logo, dan autentikasi POS tidak dibawa.

## Layout

- Primary dan sidebar terang `#2d4282`, aksen `#b8c0d4`, body `#f5f7fb`; dark mode memakai keluarga navy. Preset Navy dan reset tema memakai palet tersebut. Pengaturan warna tetap tersedia.
- Login dua kolom, latar navy berpola titik, identitas Gavreka, field berikon. Autentikasi, reset sandi, throttling, dan MFA tetap memakai Filament.
- Sidebar full height, logo di kiri, link ruang kerja, grup uppercase, indikator menu aktif, hamburger collapse/expand bawaan Filament.
- Desktop >=1024px: seret tepi kanan sidebar; minimum 200px, maksimum 25% viewport. Lebar tersimpan di localStorage browser. Separator mendukung panah kiri/kanan, Home/End; klik ganda mengembalikan 252px (tetap dibatasi maksimum). Mobile menggunakan drawer sampai 280px/85vw, bukan sidebar desktop 25% yang terlalu sempit.
- Header pencarian resource mengikuti scope permission dan ownership, mengecualikan trash. Tombol tema dan identitas pengguna berada dekat avatar.
- Tabel memakai header kartu, pencarian/filter bawaan, tombol tambah, ikon baris + tooltip, menu titik tiga untuk hapus/restore/permanen. Label aksesibilitas tetap ada.
- Kategori/tag tambah dan edit dalam modal. Blog/proyek memakai halaman dengan kartu informasi dan media terpisah. Semua modal memakai overlay blur, garis pembatas header/footer dan tombol kanan.
- Footer copyright kiri, versi kanan. Footer form menyatu dengan card (tidak sticky); lihat `ADMIN-UI-STANDARD.md`.

## Library badge

Blade:

```blade
<x-ui.badge label="Published" tone="success" icon="heroicon-o-check-circle" />
```

Filament:

```php
use App\Filament\Shared\BadgeColumn;
BadgeColumn::make('publicationStatus.label')
    ->label(__('admin.status'))
    ->color(fn ($record) => $record->publicationStatus?->color ?? 'gray');
```

Untuk PHP lain: `Badge::render($label, $tone)`. Tone tersedia: gray, primary, success, warning, danger, info. Tone tidak dikenal kembali ke gray; teks di-escape oleh Blade. Badge status, bahasa, dan event audit memakai library yang sama. Badge internal Filament mengikuti token ukuran yang sama.

## Lokasi

- `resources/css/filament/shared/`: token, komponen, auth, adapter Gavreka.
- `app/Filament/Shared/Icons.php`: alias ikon gs.POS.
- `app/Filament/Shared/Badge.php`, `BadgeColumn.php`, `resources/views/components/ui/badge.blade.php`: badge.
- `resources/js/admin.js`: resize sidebar (terpisah dari JS situs publik).
- `app/Filament/Shared/ListRecords.php`: header tabel, modal taxonomy, state tabel tanpa URL.
- `app/Filament/Shared/AdminDefaults.php`, `ResourceTable.php`, `ResourceFields.php`: standar komponen bersama (detail di `ADMIN-UI-STANDARD.md`).

## Verifikasi dan batas

`composer check`: 34 tes, 157 assertion lulus. `npm run test:ui`: 3 tes lulus dengan DOM stub untuk perhitungan resize, penyimpanan, keyboard, dan breakpoint. Build Vite berhasil menggunakan Node 22. Tes PHP mencakup halaman login aktual, CRUD modal dengan audit, escaping badge, serta scope pencarian.

Browser menolak izin akses ke app.pos.gagans.id. Tidak ada screenshot/browser QA baru untuk Gavreka maupun pembandingan pixel-by-pixel ke gs.POS; hasil visual/interaksi nyata desktop, mobile, collapse, theme switch dan drag masih perlu review browser. Tes DOM stub bukan pengganti review visual.

## Perapian lanjutan

Header sekarang memakai trigger akun tunggal (nama, avatar 32px, chevron) dengan gap 10px; kontrol kanan berjarak 12px. Nama panjang dipotong dan disembunyikan pada mobile. Override Blade hanya mengubah trigger; dropdown/authentication Filament tetap digunakan. Theme switcher ganda di dropdown dihilangkan; kontrol header tetap tersedia.

Navigasi diatur terpusat di `app/Filament/Shared/AdminNavigation.php` dengan urutan grup: Konten (artikel, proyek, halaman, terjadwal, media, menu navigasi), Taksonomi, Proyek Klien, Pesan & Pengunjung, Pengguna & Akses, Master Data, Sistem (pengaturan, payment gateway, operasional, log error, log aktivitas). Profil Saya tersedia di menu akun; profil bawaan Filament diberi label Keamanan akun. Pengelompokan tetap tunduk pada permission.

Spacing halaman/kartu, tipografi tabel, tombol, footer, focus ring dan ukuran target sentuh diselaraskan. Profil memiliki kartu identitas, foto, serta perubahan sandi. Label pengaturan dan password yang semula bilingual dipindahkan ke kamus terjemahan aktif. Browser QA masih belum tersedia akibat penolakan izin sebelumnya; pemeriksaan layout aktual, warna, overflow dan interaksi tetap perlu dilakukan di browser yang diizinkan.

Login: logo desktop diperbesar menjadi 260px dengan rasio asli. Outline ganda pada input dihapus; focus ring tetap pada wrapper. Link reset password berada di kanan checkbox Ingat saya dalam satu baris di bawah password. Pengujian login dengan remember=false/true memverifikasi cookie pengingat hanya dibuat ketika dicentang dan remember token tersimpan. Total 35 tes / 172 assertion lulus. Session lokal memakai database, idle lifetime 120 menit; remember memakai cookie terpisah bawaan Laravel. Belum ada verifikasi visual browser baru.
