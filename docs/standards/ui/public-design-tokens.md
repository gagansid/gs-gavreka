# Sistem ukuran website publik Gavreka

Berlaku sejak 4 November 2026. Sumber: `resources/css/app.css`, token `--public-*` pada `.public-site`. CSS publik tidak lagi mengimpor skala kontrol admin. `public_primary_color` tetap memasok `--brand` dari pengaturan situs.

## Tipografi menurut peran

Montserrat untuk heading, Inter untuk body dan kontrol. Font Google Fonts memakai `display=swap` dan fallback sans-serif.

| Peran | Desktop | Mobile ≤700px | Weight / line-height |
|---|---:|---:|---|
| H1 hero | 48px | 32px | 800 / 1.2 |
| H1 halaman | 36px | 30px | 700 / 1.25 |
| Heading section / prose H1–H2 | 28px | 24px | 700 / 1.3 |
| Judul kartu | 20px | 18px | 600 / 1.4 |
| Judul sidebar / dialog | 18px | 18px | 700 / 1.3 |
| Body | 16px | 16px | 400 / 1.75; prose 1.8 |
| Deskripsi hero | 18px | 17px | 400 / 1.75 |
| Label / tombol | 14px | 14px | 500 / 600, line-height 20px |
| Metadata | 12–13px | 12–13px | 400–500 / 1.5–1.75 |
| Eyebrow | 12px | 11px | 600 / 1.5, tracking 0.6px |

Ukuran tidak diterapkan pada seluruh H2 secara global. `.section-heading`, `.prose`, `.related-projects`, `.project-details-header`, dan `.gallery-toolbar` menentukan peran masing-masing.

## Kontrol dan ruang

- Input/select/tombol: tinggi luar 44px dengan border-box, padding horizontal 16px, radius 8px. Tombol hero 48px, padding horizontal 24px.
- Input/select/textarea 14px desktop dan minimal 16px pada viewport ≤700px atau pointer coarse. Font tombol tetap 14px/600.
- Ikon kontrol 18px, gap ikon/label 8px. Tombol ikon dan galeri 44×44px.
- Textarea: padding 12px 14px, tinggi awal 132px, minimum 112px, bisa diubah tinggi oleh pengguna.
- Label ke field 8px, antarfield 16px. Padding kartu/form 24px desktop, 20px mobile.
- Skala spacing: 4, 8, 12, 16, 24, 32, 48, 64, 80px. Gap grid 24px desktop/20px mobile.
- Section 80px desktop lebar, 64px tablet/desktop kecil, 48px mobile. Radius kartu/gambar 12px.
- Container maksimum 1280px; gutter total 80px desktop, 48px ≤1100px, 40px mobile. Detail proyek menggunakan container yang sama, grid 2:1 dengan gap 48px. Sidebar menjadi baris setelah konten pada ≤900px.
- Kolom prose maksimum 68ch. Kartu memiliki gambar 16:9 dan tidak mengandalkan line-clamp yang memotong baris teks.
- Badge/chip memakai padding 4px 8px dan font 12px, tanpa tinggi kontrol. Tautan paragraf mewarisi ukuran paragraf.
- Bayangan hanya untuk kebutuhan tertentu; kartu konten dan sidebar tidak memakai shadow/panel bertumpuk.

## Pengecualian bahasa dan navigasi mobile

Tombol bahasa dipertahankan persis: tinggi 28px desktop/36px mobile, padding 3px 7px/3px 10px, font Inter 11px/600 dengan line-height 16.5px, radius 6px, bendera 16×11px. Wrapper desktop 34px dan mobile 40px. Warna, border, shadow, serta pseudo-element area klik dipertahankan. Jangan memasukkannya ke skala kontrol 44px.

Logo tetap 200×48px desktop dan 176×43px ≤900px. Header mobile tetap 73px termasuk border. Dengan JavaScript, dropdown ditempatkan absolut di bawah header; membuka menu tidak mengubah geometri header/logo/tombol/main. Fade + translateY 8px berlangsung 200ms. Tinggi dropdown dibatasi viewport dan dapat discroll pada layar pendek. Menu tertutup memakai `inert` dan `aria-hidden`; Escape mengembalikan fokus. Perpindahan desktop menghapus kondisi inert/hidden. Tanpa JavaScript, navigasi tetap terlihat dalam alur halaman.

`prefers-reduced-motion: reduce` menonaktifkan transition/animation dengan prioritas eksplisit agar tidak dikalahkan specificity selector menu. Fokus keyboard terlihat di latar terang maupun gelap.
