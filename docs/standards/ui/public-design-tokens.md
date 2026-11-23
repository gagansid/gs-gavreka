# Sistem desain website publik Gavreka

Berlaku sejak 22 November 2026 (redesign enterprise navy). Sumber: `resources/css/public/tokens.css` dan partial lain di `resources/css/public/`, komponen Blade `resources/views/components/site/`, modul `resources/js/public/`. Brief lengkap: [`docs/prompts/PUBLIC-UI-ENTERPRISE-2026-11-22.md`](../../prompts/PUBLIC-UI-ENTERPRISE-2026-11-22.md).

## Prinsip

Keterbacaan di atas dekorasi; satu set token dan satu tinggi kontrol; navy untuk identitas dan tindakan, netral dingin untuk permukaan; WCAG 2.2 AA; tanpa konten atau klaim fiktif.

## Warna

`--brand` berasal dari Pengaturan → Tema publik (`public_primary_color`, bawaan `#2D4282`). Seluruh skala navy diturunkan dengan `color-mix(in srgb, …)`, sehingga nilai bawaan tepat jatuh pada navy merek. Pengaturan menolak warna yang membuat teks putih < 4,5:1, dan layout memakai warna bawaan bila nilai tersimpan tidak terbaca (`App\Support\Color`).

| Token | Rumus | Bawaan | Pemakaian |
|---|---|---|---|
| `--navy-50` / `100` / `200` / `300` / `400` | brand 7 / 14 / 28 / 45 / 70% + putih | `#F0F2F6` … `#6C7BA8` | tint, badge, border hover, aksen gelap, bullet |
| `--navy-600` | `var(--brand)` | `#2D4282` | tautan, indikator aktif, cincin fokus |
| `--navy-700` / `800` / `900` / `950` | brand 80 / 62 / 45 / 28% + hitam | `#243568` / `#1C2951` / `#141E3B` / `#0D1224` | hover, tombol primer & hero, footer, kode & viewer |

Netral: teks `#0F1A33` (heading, 17,3:1), `#1E2633` (isi, 15,2:1), `#475467` (sekunder, 7,7:1), `#5B6678` (meta, 5,8:1); permukaan `#FFFFFF` / `#F6F8FC` / `#EEF2F8`; garis `#E3E8EF` (dekoratif), `#CDD5E0` (tombol sekunder), `#8A94A6` (input, 3,06:1). Status: sukses `#067647/#ECFDF3`, error `#B42318/#FEF3F2`, peringatan `#B54708/#FFFAEB`, info navy. Hijau/lime merek hanya aksen kecil di latar gelap.

## Tipografi

Montserrat (heading, 600/700) + Inter (teks dan kontrol). Tanpa bobot 800 dan tanpa teks < 12 px.

| Peran | ≥ 1025 | 701–1024 | ≤ 700 |
|---|---:|---:|---:|
| H1 hero | 48 | 42 | 32 |
| H1 halaman | 40 | 34 | 30 |
| H2 section | 30 | 28 | 24 |
| Judul kartu | 18 | 18 | 17 |
| Prose (line-height 1.75, maks 68ch) | 17 | 17 | 16 |
| Prose H2 / H3 | 26 / 20 | 24 / 19 | 22 / 18 |
| Isi / lead | 16 / 18 | 16 / 18 | 16 / 17 |
| Label, tombol / input | 14 / 14 | 14 / 14 | 14 / 16 |
| Meta / eyebrow | 13 / 12 | 13 / 12 | 13 / 12 |

## Kontrol: 40 px dengan mouse, 44 px di layar sentuh

Satu token `--control-h`: 40 px bawaan, 44 px pada `(max-width: 700px), (pointer: coarse)` — sama dengan token admin `resources/css/shared/controls.css`. Tombol selalu setinggi kolom form pada kondisi yang sama.

| Kontrol | Mouse | Sentuh |
|---|---|---|
| Tombol (primer, sekunder, ghost, inverse, inverse-outline), CTA hero | 40, padding 16 | 44, padding 20 |
| Tombol ikon, item pagination, tombol hapus di kolom cari | 40×40 | 44×44 |
| Input, select (radius 8) | 40, teks 14 | 44, teks 16 |
| Segmented (bahasa, filter jenis) | wrapper 40, segmen 32 | 44 / 36 |
| Thumbnail viewer | 64×40 | 70×44 |
| Chip tag (bukan tombol) | 28 | 32 (area sentuh 44) |
| Badge (non-interaktif) | 24 | 24 |
| Textarea | awal 132, minimal 112 | sama |

Pengecualian tinggi hanya chip, badge, dan textarea. Kontrol dalam satu baris memiliki tepi atas/bawah yang sama.

## Ruang dan tata letak

Skala 4–96 px. `.site-container`: maksimal 1280 px dengan gutter 40 / 32 / 20 px (tepi header, konten, dan footer identik di setiap lebar). Padding section 96 / 72 / 56 px. Kolom baca 760 px. Grid kartu 3/2/1 kolom; satu item = kartu horizontal. Radius 4/6/8/12/16; bayangan xs–lg; z-index header 100, dropdown 200, overlay 300, toast 400; gerak 120–200 ms dan dimatikan oleh `prefers-reduced-motion`.

Breakpoint: ≤ 700 (mobile), 701–1024 (tablet, header ringkas), ≥ 1025 desktop. Header ringkas juga aktif di atas 1024 px bila tautan terkelola tidak muat; keputusan diambil sebelum paint pertama (skrip inline setelah header), sehingga menu mobile tidak berkedip saat halaman dimuat. Di ≤ 420 px tombol menu hanya ikon (label tetap untuk pembaca layar).

## Komponen dan pola

- Kartu: satu tautan (judul diperluas), media 16:10, judul maks 2 baris, ringkasan maks 3 baris, hover naik 2 px. Fallback merek untuk tanpa cover/gambar rusak.
- Form: `novalidate` + `aria-required`; validasi klien (`forms.js`) memakai kunci terjemahan server; ringkasan error dengan tautan; tombol sibuk mencegah kirim ganda; penghitung karakter berformat locale.
- Media: `media-frame` 16:10 tidak memotong gambar, sisa ruang diisi salinan kabur transparan. Viewer layar penuh: penghitung = judul, zoom dibatasi ukuran asli, geser/sapu, PNG transparan di papan catur, video hanya dimuat saat diputar.
- Prose: id heading untuk daftar isi (≥ 3 H2), tabel bergulir, gambar berketerangan, kartu video untuk baris tautan YouTube/Vimeo.
- Breadcrumb terlihat sama dengan BreadcrumbList JSON-LD; satu H1 per halaman.

## Keputusan lama yang diganti

Kontrol 44 px di semua layar, tombol bahasa 28 px, CTA hero 48 px, kartu tanpa border, larangan line-clamp pada kartu, rasio kartu 16:9, kelas `.container` (bentrok dengan utilitas Tailwind; sekarang `.site-container` dan Tailwind hanya memuat preflight).
