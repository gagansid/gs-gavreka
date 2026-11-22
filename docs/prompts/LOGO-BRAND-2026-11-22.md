# Prompt: Logo Gavreka dan PT Mirga Reka Teknologi — disusun 22 November 2026

> Salin prompt di dalam blok kode ke AI image generator (ChatGPT/GPT Image, Midjourney, Ideogram, Recraft, Gemini, dan sejenisnya) untuk membuat logo **Gavreka** (sistem/produk) dan **PT Mirga Reka Teknologi** (perusahaan induk). Semua ketentuan diturunkan dari identitas yang sudah berjalan di sistem: [`docs/BRAND.md`](../BRAND.md), aset `public/brand/`, token `resources/css/app.css` dan `resources/css/filament/shared/gavreka.css`, serta palet `app/Filament/Shared/Theme.php`.
>
> Prompt ditulis dalam bahasa Inggris karena generator paling akurat dengan bahasa Inggris. Boleh diterjemahkan, tetapi teks logo di dalam tanda kutip jangan diubah.

---

## 1. Cara pakai

1. **Eksplorasi simbol** (E1–E6): buat 4–8 variasi per prompt, lalu pilih satu arah per merek dengan checklist di bagian 11.
2. **Produksi varian** (G1–G7, M1–M8, K1–K4): pakai simbol terpilih. Lampirkan gambar simbol itu sebagai referensi agar bentuknya sama di semua varian.
3. **Gambar ulang sebagai vektor**: hasil AI berupa raster dan tidak presisi. Rapikan di Figma/Illustrator/Inkscape mengikuti spesifikasi bagian 2, pasang teks dengan font asli, lalu ubah ke outline.
4. **Ekspor dan pasang** sesuai daftar berkas di bagian 10.
5. **Cek legal** (bagian 11) sebelum logo dipakai resmi.

| Alat | Kekuatan | Tips |
|---|---|---|
| ChatGPT (GPT Image) | Mengikuti instruksi panjang, teks cukup akurat, menerima gambar referensi | Lampirkan `public/brand/icon-512.png` untuk E1; revisi dengan prompt di bagian 10.4; minta latar transparan bila tersedia. |
| Midjourney | Eksplorasi bentuk paling cepat | Teks sering salah, jadi pakai untuk simbol lalu pasang wordmark manual. Hapus kalimat `Avoid …` dari prompt dan gunakan parameter `--no`, karena Midjourney membaca kata dalam kalimat larangan sebagai kata kunci positif. |
| Ideogram | Teks paling andal untuk logo + nama | Pilih gaya *Design*; matikan penulisan ulang prompt otomatis (*Magic Prompt*). |
| Recraft | Bisa menghasilkan vektor (SVG) | Pilih gaya vektor/ikon; tetap rapikan node dan warna secara manual. |

Parameter Midjourney (tempel di akhir prompt):

- Simbol/ikon: `--ar 1:1 --style raw --s 50 --no gradient, shadow, 3d, mockup, texture, words`
- Logo dengan teks: `--ar 3:1 --style raw --s 50 --no gradient, shadow, 3d, mockup, texture`
- Lembar logo/mockup: `--ar 3:2 --style raw --s 50`

Generator jarang menghasilkan warna HEX yang persis; warna final selalu disetel ulang di vektor. Jika kode warna ikut tertulis di gambar, tambahkan `Do not write color codes in the image.`

## 2. Ketentuan dari sistem

### 2.1 Konsep yang sudah berjalan

- **Mark Gavreka**: huruf G geometris yang membentuk jalur dari ide menuju karya, dengan **titik gagasan** hijau di awal jalur.
- **Wordmark**: `Gavreka.` — titik di akhir berwarna aksen. Motif titik juga dipakai pada judul situs (`.title-dot`).
- **Tagline**: *Gagasan dirangkai. Karya diwujudkan.* / *Ideas connected. Work brought to life.*
- **Karakter visual**: datar dan bersih, bayangan hanya bila perlu, sudut membulat (kontrol 6–8 px, kartu 12 px), navy dominan dengan aksen lime/hijau.

### 2.2 Konstruksi mark (grid 100 × 100, dari `public/brand/mark.svg`)

| Elemen | Nilai |
|---|---|
| Jalur | `M75 23H40L18 50l22 27h35V49H49` — satu garis tak terputus |
| Tebal garis | 10 unit (±1/6 tinggi simbol) |
| Sambungan / ujung | Round join / ujung rata (butt) |
| Diagonal chevron | ±51° terhadap horizontal (22 : 27) |
| Titik gagasan | Lingkaran solid r 6 (Ø 12 ≈ 1,2× tebal garis) tepat di awal jalur (75, 23) |
| Kotak ikon | 100 × 100, radius sudut 22; mark diskalakan 0,88 dan digeser (6, 6), sehingga simbol mengisi ±60% bidang |
| Wordmark saat ini | Arial Bold, letter-spacing ±−4% — fallback teknis agar SVG tidak memuat font; versi final sebaiknya outline dari font brand |

Simbol baru untuk PT memakai grid, tebal garis, sudut, dan titik yang sama agar kedua merek terlihat sekeluarga.

### 2.3 Palet

| Peran | HEX | Aturan di logo |
|---|---|---|
| Navy — identitas | `#1B2A55` | Simbol dan teks di latar terang; bidang kotak ikon; latar versi negatif |
| Biru — tindakan | `#2D4282` | Warna UI/tombol, bukan warna utama logo |
| Hijau — aksen terang | `#7E9D43` | Titik gagasan dan titik wordmark **di latar terang** (±3,1:1 terhadap putih: aksen grafis, bukan teks) |
| Lime — aksen gelap | `#D6EF9C` | Titik gagasan **di latar navy** (±11:1). Jangan dipakai di latar terang (±1,3:1) |
| Mist | `#B8C0D4` | Teks deskriptor di latar navy (±7,6:1), garis pembatas |
| Muted | `#626D7D` | Teks deskriptor/endorsement di latar terang (±5,3:1) |
| Paper | `#F5F7FB` | Latar terang dan presentasi |
| Ink mono | `#17263A` | Versi satu warna (`mark-mono.svg`) |
| Putih | `#FFFFFF` | Simbol dan teks di latar navy (±13,9:1) |

Skala navy (palet admin di `Theme.php`): 50 `#F2F5FB` · 100 `#E3E9F6` · 200 `#C8D3EC` · 300 `#A1B3DC` · 400 `#6F86C2` · 500 `#4B65A8` · 600 `#2D4282` · 700 `#25386F` · 800 `#1B2A55` · 900 `#152145` · 950 `#0D152D`.

Untuk cetak, jangan mengandalkan konversi otomatis HEX → CMYK; cocokkan ke Pantone terdekat lewat proof fisik di percetakan.

### 2.4 Tipografi

- Sistem memakai **Montserrat** (heading situs publik), **Inter** (teks situs), dan **Plus Jakarta Sans** (admin). Ketiganya berlisensi SIL Open Font License sehingga aman untuk logo komersial.
- Wordmark kedua merek: **Montserrat Bold/ExtraBold**, tracking −2% s.d. −4%. Alternatif: Plus Jakarta Sans ExtraBold. Pilih satu font untuk keduanya.
- Deskriptor (`TEKNOLOGI`, endorsement): huruf kapital, SemiBold/Medium, tracking +20% s.d. +30%.
- Berkas final: teks diubah menjadi outline, menggantikan Arial pada SVG saat ini.

### 2.5 Titik pakai logo di sistem

| Lokasi | Aset | Ketentuan |
|---|---|---|
| Header situs publik | `brand/logo.svg` atau logo unggahan | Kotak 200 × 48 px (176 × 43 px pada ≤900 px), `object-fit: contain`, rata kiri, sehingga rasio ideal ±4,2:1 |
| Footer situs (navy) | `brand/logo-white.svg` | Logo unggahan ditaruh di kotak putih |
| Login admin (navy berpola titik) | `brand/logo-white.svg` | Lebar 260 px |
| Sidebar admin | `brand/mark.svg` 30 × 30 + teks `Gavreka.` | Mark diubah **putih penuh** oleh filter CSS; saat sidebar diciutkan hanya mark yang tampil. Logo unggahan: tinggi 32 px, lebar maks. 190 px |
| Unggah logo/favicon (Pengaturan) | — | Panel logo 3:1, favicon 1:1; hanya JPEG/PNG/WebP (SVG ditolak); mengikuti batas unggah (bawaan 5 MB); sisi terpanjang diperkecil ke 1920 px |
| Favicon dan ikon aplikasi | `favicon.svg`, `favicon.ico`, `icon-32/180/192/512.png` | Simbol putih di kotak navy radius 22% |
| Logo organisasi SEO (JSON-LD) | `icon-512.png` | Persegi |
| Halaman error | `brand/logo.svg` | 200 × 48 px |
| Kartu berbagi | `social-card.svg` / `.png` | 1200 × 630 px, latar navy |

Konsekuensi untuk desain:

1. Simbol harus jelas di **16 px** (favicon) dan **30 px** (sidebar).
2. Simbol harus tetap utuh saat **seluruhnya satu warna**; titik gagasan dibedakan oleh bentuk, bukan hanya oleh warna.
3. Logo horizontal ±**4:1** agar mengisi kotak header; versi putih wajib ada untuk footer dan login.
4. Ruang kosong minimal **¼ lebar simbol** di sekeliling logo; rasio tidak boleh diregangkan.
5. Ukuran minimum (usulan): simbol 16 px / 6 mm cetak; logo horizontal tinggi 24 px / lebar 25 mm cetak.

## 3. Arsitektur merek

| | PT Mirga Reka Teknologi | Gavreka |
|---|---|---|
| Peran | Induk / badan usaha | Produk / platform |
| Dipakai di | Kop surat, invoice, kontrak, profil perusahaan, LinkedIn | Situs dan dashboard Gavreka, favicon, media sosial produk |
| Karakter | Stabil, tepercaya, terekayasa | Dinamis, kreatif, editorial |
| Simbol | Monogram M (E4–E6) | G geometris (E1–E3) |
| Benang merah | Navy `#1B2A55`, monoline grid 100 (tebal 10, round join, diagonal ±51°), titik gagasan lime/hijau, font yang sama | Sama |

- Kata **Reka** (merancang, merekayasa) dimiliki keduanya: Gav**reka** ↔ Mirga **Reka**.
- Logo perusahaan memakai **Mirga Reka** + deskriptor **TEKNOLOGI**. Nama lengkap **PT Mirga Reka Teknologi** dipakai pada lockup legal (M4).
- Titik huruf "i" pada "Mirga" menjadi titik gagasan, signature yang sama dengan titik pada `Gavreka.`.
- Hindari monogram **MRT** karena mudah dikaitkan dengan MRT Jakarta.
- Hubungan produk dan perusahaan ditampilkan dengan lockup endorsement "oleh Mirga Reka" / "by Mirga Reka" (K1).

## 4. Blok gaya untuk prompt buatan sendiri

Prompt di dokumen ini sudah memuat versi ringkas blok berikut. Tempelkan di akhir bila menulis prompt baru:

```text
Style: professional minimal flat vector logo, geometric monoline construction on a strict grid, one consistent stroke weight, rounded line joins, flat line ends, crisp clean edges, solid flat colors only, timeless modern technology identity, optically balanced, legible at 16 px, centered with generous empty margin, plain solid background.
Avoid: gradients, shadows, glow, bevel, 3D, glossy or metallic effects, textures, noise, photorealism, mockups, extra words, slogans, misspelled or random letters, color codes written in the image, watermark, clip-art, mascot.
```

## 5. Peta prompt

| ID | Merek | Format | Rasio | Dipakai untuk |
|---|---|---|---|---|
| E1 | Gavreka | Simbol — penyempurnaan mark saat ini (**disarankan**) | 1:1 | Arah utama |
| E2 | Gavreka | Simbol — rangkaian simpul | 1:1 | Alternatif |
| E3 | Gavreka | Simbol — dari titik ke kotak | 1:1 | Alternatif |
| E4 | Mirga Reka | Simbol — jalur M (**disarankan**) | 1:1 | Arah utama |
| E5 | Mirga Reka | Simbol — ligatur MR | 1:1 | Alternatif |
| E6 | Mirga Reka | Simbol — tanduk Mirga (opsional) | 1:1 | Alternatif bersyarat |
| G1 / M1 | Masing-masing | **Kotak ikon** (logo saja dalam kotak) | 1:1 | Favicon, ikon aplikasi, avatar |
| G2 / M2 | Masing-masing | **Horizontal** (logo + nama), versi utama | ±4:1 | Header situs, dokumen, presentasi |
| G3 / M3 | Masing-masing | Vertikal / bertumpuk | 1:1 | Profil media sosial, cetak persegi |
| M4 | Mirga Reka | Lockup legal `PT Mirga Reka Teknologi` | ±6:1 | Kop surat, invoice, kontrak |
| G4 / M5 | Masing-masing | Wordmark saja | ±4:1 | Ruang sempit, watermark |
| G5 / M6 | Masing-masing | Negatif (latar navy) | ±4:1 | Footer, login, slide gelap |
| G6 / M7 | Masing-masing | Satu warna | 3:2 | Stempel, emboss, cetak satu warna |
| G7 / M8 | Masing-masing | Lembar logo | 3:2 | Review dan presentasi |
| K1 | Gabungan | Endorsement Gavreka oleh Mirga Reka | ±4:1 | Halaman Tentang, footer, materi produk |
| K2 | Gabungan | Keluarga merek | 3:2 | Presentasi |
| K3 | Gavreka | Mockup digital | 3:2 | Presentasi saja |
| K4 | PT | Mockup alat tulis kantor | 3:2 | Presentasi saja |

Untuk alat yang tidak mendukung rasio 3:1 atau 4:1, pakai 16:9 atau 3:2 lalu potong.

## 6. Eksplorasi simbol

### E1 · Gavreka — penyempurnaan mark saat ini (disarankan)

Mempertahankan mark yang sudah dipakai di seluruh sistem (favicon, header, login, kartu berbagi) dan hanya merapikan optiknya. Jika alat menerima gambar, lampirkan `public/brand/icon-512.png` dan awali prompt dengan: *"Use the attached image as the exact reference shape; keep its geometry and only refine optical balance."*

```text
Refined logo symbol for "Gavreka", a bilingual publishing and portfolio platform for ideas, articles and creative projects. The symbol is a geometric capital letter G drawn as one continuous thick monoline stroke with rounded corner joins and flat ends: the stroke starts at the top right, runs left as a straight horizontal bar, turns into a sharp chevron pointing left like a "<" bracket with diagonals at about 50 degrees, continues as a straight horizontal bottom bar, rises on the right side to the vertical middle, then turns inward as a short horizontal crossbar. A small solid circle, the "idea dot", sits exactly on the starting point of the stroke at the top right, slightly wider than the stroke. Stroke thickness about one sixth of the symbol height. Meaning: a path that turns an idea into finished work. Colors: stroke deep navy #1B2A55, idea dot olive green #7E9D43, plain white background. Symbol only, no text. Professional minimal flat vector logo, strict grid, optically balanced, crisp edges, legible at 16 px, centered with generous margin. Avoid gradients, shadows, 3D, glossy effects, textures, mockups, extra elements.
```

### E2 · Gavreka — rangkaian simpul

Visual "gagasan dirangkai": jalur G menghubungkan tiga simpul, selaras dengan alur kerja sistem (draf → tinjau → terbit).

```text
Logo symbol for "Gavreka", a publishing and portfolio platform: a geometric capital letter G formed by a thick monoline path that connects three solid round nodes, like a minimal transit map of an idea becoming published work. The path keeps an angular G shape with a left-pointing chevron, rounded joins and flat ends. Node one sits at the top-right start of the path and is the idea dot in olive green #7E9D43; node two sits at the chevron point and node three at the inner end of the crossbar, both deep navy #1B2A55 like the path. All nodes equal in size, slightly wider than the stroke. Meaning: ideas connected step by step, from draft to review to publish. Plain white background, symbol only, no text. Professional minimal flat vector logo, strict geometric grid, crisp edges, legible at small sizes, centered with generous margin. Avoid gradients, shadows, 3D, textures, circuit-board clichés, extra nodes, mockups.
```

### E3 · Gavreka — dari titik ke kotak

Tagline divisualkan langsung: jalur diawali titik (gagasan) dan diakhiri kotak kecil (karya yang diwujudkan).

```text
Logo symbol for "Gavreka", a publishing and portfolio platform: a geometric capital letter G drawn as one continuous thick monoline stroke with rounded joins, flat ends and a sharp chevron pointing left. The stroke begins at the top right with a small solid circle, the idea, and ends at the center of the G with a small solid rounded square, the finished work, so the letter reads as a journey from idea to realized work. Stroke and square deep navy #1B2A55, circle olive green #7E9D43; circle and square similar in visual weight, both slightly wider than the stroke. Plain white background, symbol only, no text. Professional minimal flat vector logo, strict grid, optically balanced, crisp edges, legible at 16 px, centered with generous margin. Avoid gradients, shadows, 3D, textures, mockups, extra shapes.
```

### E4 · Mirga Reka — jalur M (disarankan)

Kembaran konstruksi G Gavreka: tebal garis, sudut, dan titik gagasan sama. Titik di pangkal garis menjadi benih gagasan yang tumbuh menjadi struktur.

```text
Corporate logo symbol for "Mirga Reka", an Indonesian technology company. The symbol is a geometric capital letter M drawn as one continuous thick monoline stroke with rounded corner joins and flat ends: the stroke starts at the bottom left, rises vertically, descends diagonally to a sharp V point slightly below the vertical center with diagonals at about 50 degrees, rises again and descends vertically on the right. A small solid circle, the "idea dot", sits exactly on the starting point of the stroke at the bottom left, slightly wider than the stroke, like a seed from which the structure grows. Stroke thickness about one sixth of the symbol height. It must look like a sibling of a geometric monoline G logo with the same stroke weight, angles and dot. Colors: stroke deep navy #1B2A55, idea dot olive green #7E9D43, plain white background. Symbol only, no text. Professional minimal flat vector logo, stable and trustworthy, strict grid, crisp edges, legible at 16 px, centered with generous margin. Avoid gradients, shadows, 3D, glossy effects, textures, mockups, mountain imagery.
```

### E5 · Mirga Reka — ligatur MR

M dan R berbagi satu batang. Mangkuk R berbentuk chevron ">" yang menjadi pasangan chevron "<" pada G Gavreka. Periksa hasilnya agar tidak terbaca "MRT".

```text
Corporate logo symbol for "Mirga Reka", an Indonesian technology company: a ligature monogram of the capital letters M and R sharing one vertical stem. The left part is an M with a sharp V-shaped middle at about 50 degrees; the right stem of the M is also the stem of the R; the R has an angular bowl shaped like a ">" chevron, mirroring the "<" chevron of a sister G logo, and a straight leg kicking diagonally down to the baseline. One consistent thick monoline stroke, rounded joins, flat ends. A small solid olive green #7E9D43 idea dot marks the starting point of the stroke at the bottom left; all strokes deep navy #1B2A55. Plain white background, symbol only. Professional minimal flat vector logo, engineered and precise, strict grid, crisp edges, legible at small sizes, centered with generous margin. Avoid gradients, shadows, 3D, textures, mockups, serif letterforms, additional letters.
```

### E6 · Mirga Reka — tanduk Mirga (opsional)

Pakai hanya bila nama "Mirga" memang merujuk pada makna Sanskerta/Jawa Kuno *mṛga* (rusa). Rusa melambangkan kegesitan dan kewaspadaan; tanduknya tumbuh dan berganti sebagai simbol pembaruan. Cabang tanduk dibaca sebagai jaringan solusi.

```text
Corporate logo symbol for "Mirga Reka", an Indonesian technology company: a minimal geometric pair of deer antlers built only from straight monoline segments with rounded joins and flat ends, perfectly symmetrical, branching like a network; the two main beams and inner tines together form the silhouette of a capital letter M. One upper tine ends in a small solid olive green #7E9D43 idea dot; all strokes deep navy #1B2A55 with one consistent weight. Abstract and architectural: no deer head, no face, no eyes, no realistic animal details. Plain white background, symbol only, no text. Professional minimal flat vector logo, calm and trustworthy, strict grid, crisp edges, legible at small sizes, centered with generous margin. Avoid gradients, shadows, 3D, textures, mockups, hunting or rustic style.
```

## 7. Varian produksi — Gavreka

Prompt G1–G7 memakai simbol E1. Untuk E2/E3, ganti kalimat yang diawali `Symbol:` dengan salah satu kalimat berikut:

```text
Symbol (E2): a geometric capital G formed by a thick monoline path with a left-pointing chevron that connects three solid round nodes, the first node at the top right being the idea dot, the others at the chevron point and at the inner end of the crossbar.
Symbol (E3): a geometric capital G drawn as one continuous thick monoline stroke with rounded joins, flat ends and a left-pointing chevron, beginning at the top right with a small solid idea dot and ending at the center with a small solid rounded square.
```

### G1 · Kotak ikon — logo saja dalam kotak

Untuk favicon, ikon aplikasi (32/180/192/512 px), avatar media sosial, dan sidebar admin yang diciutkan. Variasi kotak terang: ganti bagian warna menjadi *"navy symbol on a white tile with a thin light grey #E6E7EB border, idea dot olive green #7E9D43"*.

```text
App icon for "Gavreka". Symbol: a geometric capital G drawn as one continuous thick monoline stroke with rounded joins and flat ends (top bar, a left-pointing chevron like "<", bottom bar, right side rising to the middle, short inward crossbar), with a small solid idea dot on the stroke's starting point at the top right. Place the symbol in white, centered on a rounded square tile filled with deep navy #1B2A55; tile corner radius about 22% of its width; the symbol fills about 60% of the tile and stays inside the central circle so it survives circular avatar crops. Idea dot in soft lime #D6EF9C. Flat solid colors, no gloss, no border, no inner shadow. One tile centered on a plain white background with a small margin. No text. Professional minimal flat vector icon, crisp edges, legible at 16 px.
```

### G2 · Logo horizontal — logo + nama (utama)

Untuk header situs (kotak 200 × 48 px), halaman error, dokumen, dan presentasi.

```text
Primary horizontal logo for "Gavreka". On the left, the symbol: a geometric capital G drawn as one continuous thick monoline stroke with rounded joins and flat ends (top bar, a left-pointing chevron like "<", bottom bar, right side rising to the middle, short inward crossbar), with a small solid idea dot on the stroke's starting point at the top right. On the right, the wordmark reading exactly "Gavreka." (capital G, lowercase "avreka", then a period) in a bold geometric sans-serif similar to Montserrat ExtraBold with slightly tight letter spacing. Symbol and letters deep navy #1B2A55; the idea dot and the period olive green #7E9D43, echoing each other. Symbol height about 1.8 times the capital height of the text, vertically centered with it; gap between symbol and text about half the symbol height; overall proportion about 4 to 1. Plain white background, generous margin. No tagline, no other text. Professional minimal flat vector logo, crisp edges, precise kerning, perfectly spelled.
```

### G3 · Logo vertikal / bertumpuk

Untuk profil media sosial, layar pembuka, merchandise, dan bidang cetak persegi.

```text
Stacked vertical logo for "Gavreka", the symbol centered above the wordmark. Symbol: a geometric capital G drawn as one continuous thick monoline stroke with rounded joins and flat ends (top bar, a left-pointing chevron like "<", bottom bar, right side rising to the middle, short inward crossbar), with a small solid idea dot on the stroke's starting point at the top right. Below it, the wordmark reading exactly "Gavreka." (capital G, lowercase "avreka", then a period) in a bold geometric sans-serif similar to Montserrat ExtraBold with slightly tight letter spacing. Symbol width about 45% of the wordmark width; space between symbol and wordmark about one third of the symbol height. Symbol and letters deep navy #1B2A55, idea dot and period olive green #7E9D43. Centered on a plain white square canvas with generous margin. No other text. Professional minimal flat vector logo, crisp edges, perfectly spelled.
```

### G4 · Wordmark saja

Untuk ruang horizontal sempit, watermark, atau ketika simbol sudah tampil di dekatnya. Opsional untuk wordmark kustom: tambahkan *"the G subtly echoes the angular chevron of the brand symbol"*.

```text
Wordmark logo for "Gavreka" without any symbol: the word "Gavreka." (capital G, lowercase "avreka", then a period) in a refined bold geometric sans-serif similar to Montserrat ExtraBold, slightly tight but even letter spacing. Letters deep navy #1B2A55; the period is a perfect circle in olive green #7E9D43. Centered on a plain white background with generous margin. No other text. Professional minimal flat vector typography, precise kerning, crisp edges, perfectly spelled.
```

### G5 · Versi negatif — latar navy

Untuk footer situs, halaman login admin, kartu berbagi, dan slide gelap.

```text
Reversed horizontal logo for "Gavreka" on a solid deep navy #1B2A55 background. On the left, the symbol in pure white: a geometric capital G drawn as one continuous thick monoline stroke with rounded joins and flat ends (top bar, a left-pointing chevron like "<", bottom bar, right side rising to the middle, short inward crossbar), with a small solid idea dot on the stroke's starting point at the top right. On the right, the wordmark "Gavreka." in pure white, bold geometric sans-serif similar to Montserrat ExtraBold, slightly tight letter spacing. The idea dot and the period in soft lime #D6EF9C. Symbol height about 1.8 times the capital height, gap about half the symbol height, proportion about 4 to 1, generous navy margin. No other text. Professional minimal flat vector logo, crisp edges, perfectly spelled.
```

### G6 · Versi satu warna

Untuk stempel, emboss, cetak satu warna, dan sidebar admin (mark diubah putih penuh oleh CSS).

```text
One-color logo variations for "Gavreka", three versions side by side on one board with equal spacing: (1) the full horizontal logo entirely in deep navy #1B2A55 on white, idea dot and period included; (2) the same logo entirely in black on white; (3) the same logo entirely in white on a deep navy #1B2A55 panel. Symbol: a geometric capital G drawn as one continuous thick monoline stroke with rounded joins and flat ends (top bar, a left-pointing chevron like "<", bottom bar, right side rising to the middle, short inward crossbar), with a small solid idea dot on the stroke's starting point at the top right. Wordmark "Gavreka." in a bold geometric sans-serif similar to Montserrat ExtraBold. The idea dot stays clearly visible as a distinct round shape without relying on color. Flat, no gradients, no shadows, no other text. Professional minimal flat vector logo sheet, crisp edges, perfectly spelled.
```

### G7 · Lembar logo

Untuk menilai konsistensi semua varian dalam satu gambar.

```text
Brand identity logo sheet for "Gavreka" on a light #F5F7FB background, clean modular grid with generous white space. Top row: large primary horizontal logo, the symbol plus the wordmark "Gavreka." in deep navy #1B2A55 with an olive green #7E9D43 idea dot and period. Second row: the stacked logo, the symbol alone, and the app icon with a white symbol on a navy rounded square and a soft lime #D6EF9C dot. Third row: the reversed logo on a navy panel and the one-color black version. Bottom row: six plain color swatch circles with thin outlines and no labels in #1B2A55, #2D4282, #7E9D43, #D6EF9C, #B8C0D4, #F5F7FB. Symbol: a geometric capital G drawn as one continuous thick monoline stroke with rounded joins and flat ends (top bar, a left-pointing chevron like "<", bottom bar, right side rising to the middle, short inward crossbar), with a small solid idea dot on the stroke's starting point at the top right. Flat vector presentation, no mockups, no photos, no text other than the logos, perfectly spelled.
```

## 8. Varian produksi — PT Mirga Reka Teknologi

Prompt M1–M8 memakai simbol E4. Untuk E5/E6, ganti kalimat yang diawali `Symbol:` dengan salah satu kalimat berikut:

```text
Symbol (E5): a ligature monogram of the capital letters M and R sharing one vertical stem, the M with a sharp V middle, the R with an angular ">"-shaped bowl and a diagonal leg, one consistent thick monoline stroke with rounded joins and flat ends, with a small solid idea dot on the stroke's starting point at the bottom left.
Symbol (E6): a minimal symmetrical pair of geometric deer antlers built from straight monoline segments with rounded joins, together forming the silhouette of a capital M, one upper tine ending in a small solid idea dot; abstract, no animal head.
```

### M1 · Kotak ikon — logo saja dalam kotak

Untuk avatar LinkedIn/media sosial, favicon situs perusahaan, dan ikon dokumen.

```text
App icon and profile avatar for "Mirga Reka", an Indonesian technology company. Symbol: a geometric capital M drawn as one continuous thick monoline stroke with rounded joins and flat ends and a sharp V middle at about 50 degrees, with a small solid idea dot on the stroke's starting point at the bottom left. Place the symbol in white, centered on a rounded square tile filled with deep navy #1B2A55; tile corner radius about 22% of its width; the symbol fills about 60% of the tile and stays inside the central circle so it survives circular avatar crops. Idea dot in soft lime #D6EF9C. Flat solid colors, no gloss, no border, no shadow. One tile centered on a plain white background with a small margin. No text. Professional minimal flat vector icon, crisp edges, legible at 16 px.
```

### M2 · Logo horizontal — logo + nama (utama)

Untuk situs perusahaan, profil perusahaan, proposal, dan presentasi.

```text
Primary horizontal corporate logo for "Mirga Reka", an Indonesian technology company. On the left, the symbol: a geometric capital M drawn as one continuous thick monoline stroke with rounded joins and flat ends and a sharp V middle at about 50 degrees, with a small solid idea dot on the stroke's starting point at the bottom left. On the right, a two-line text block aligned left: first line the brand name reading exactly "Mirga Reka" (capital M, lowercase "irga", space, capital R, lowercase "eka") in a bold geometric sans-serif similar to Montserrat Bold, where the dot of the letter "i" is a perfect circle in olive green #7E9D43 matching the idea dot; second line the descriptor reading exactly "TEKNOLOGI" in small uppercase semibold letters with wide letter spacing, the same width as the brand name. Symbol, brand name and descriptor deep navy #1B2A55. Symbol height equal to the height of the two-line text block; gap between symbol and text about half the symbol height; overall proportion about 4 to 1. Plain white background, generous margin. No other text. Professional, trustworthy, minimal flat vector corporate logo, precise kerning, perfectly spelled.
```

### M3 · Logo vertikal / bertumpuk

Untuk sampul profil perusahaan, spanduk vertikal, plakat, dan merchandise.

```text
Stacked vertical corporate logo for "Mirga Reka", an Indonesian technology company. On top, centered, the symbol: a geometric capital M drawn as one continuous thick monoline stroke with rounded joins and flat ends and a sharp V middle at about 50 degrees, with a small solid idea dot on the stroke's starting point at the bottom left. Below it, the brand name reading exactly "Mirga Reka" in a bold geometric sans-serif similar to Montserrat Bold, the dot of the "i" a perfect olive green #7E9D43 circle; under that, the descriptor reading exactly "TEKNOLOGI" in small uppercase semibold letters with wide letter spacing, spanning the same width as the brand name. Symbol width about 40% of the brand name width. Everything deep navy #1B2A55 except the olive green dots. Centered on a plain white square canvas with generous margin. No other text. Professional minimal flat vector corporate logo, perfectly spelled.
```

### M4 · Lockup legal — PT Mirga Reka Teknologi

Untuk kop surat, invoice, kontrak, penawaran, dan footer dokumen. Pakai setelah badan hukum PT sah (bagian 11).

```text
Formal legal-name logo lockup for letterheads and invoices. On the left, the symbol of "Mirga Reka": a geometric capital M drawn as one continuous thick monoline stroke with rounded joins and flat ends and a sharp V middle at about 50 degrees, with a small solid idea dot on the stroke's starting point at the bottom left. On the right, one line of text reading exactly "PT Mirga Reka Teknologi" in a bold geometric sans-serif similar to Montserrat Bold, the dot of the "i" in "Mirga" a perfect olive green #7E9D43 circle. Symbol and text deep navy #1B2A55, idea dot olive green #7E9D43. Symbol height about twice the capital height of the text, vertically centered; gap about half the symbol height; long horizontal proportion about 6 to 1. Plain white background, generous margin. No other text. Professional, formal, minimal flat vector corporate logo, precise kerning, perfectly spelled.
```

### M5 · Wordmark saja

Untuk ruang sempit, tanda tangan email, dan watermark dokumen.

```text
Corporate wordmark for "Mirga Reka" without any symbol: the brand name reading exactly "Mirga Reka" in a bold geometric sans-serif similar to Montserrat Bold with even letter spacing, the dot of the letter "i" a perfect circle in olive green #7E9D43; directly below, the descriptor reading exactly "TEKNOLOGI" in small uppercase semibold letters with wide letter spacing, the same width as the name. Text deep navy #1B2A55, centered on a plain white background with generous margin. No other text. Professional minimal flat vector typography, precise kerning, perfectly spelled.
```

### M6 · Versi negatif — latar navy

Untuk sampul gelap, slide, dan latar foto gelap.

```text
Reversed horizontal corporate logo for "Mirga Reka" on a solid deep navy #1B2A55 background. On the left, the symbol in pure white: a geometric capital M drawn as one continuous thick monoline stroke with rounded joins and flat ends and a sharp V middle at about 50 degrees, with a small solid idea dot on the stroke's starting point at the bottom left. On the right, the brand name "Mirga Reka" in pure white bold geometric sans-serif similar to Montserrat Bold, and below it the descriptor "TEKNOLOGI" in small uppercase semibold letters with wide letter spacing in mist #B8C0D4. The idea dot and the dot of the "i" in soft lime #D6EF9C. Proportion about 4 to 1, generous navy margin. No other text. Professional minimal flat vector corporate logo, crisp edges, perfectly spelled.
```

### M7 · Versi satu warna

Untuk stempel perusahaan, emboss, fotokopi, dan cetak satu warna.

```text
One-color logo variations for "Mirga Reka", three versions side by side on one board with equal spacing: (1) the horizontal logo with the symbol, "Mirga Reka" and "TEKNOLOGI" entirely in deep navy #1B2A55 on white, dots included; (2) entirely black on white; (3) entirely white on a deep navy #1B2A55 panel. Symbol: a geometric capital M drawn as one continuous thick monoline stroke with rounded joins and flat ends and a sharp V middle at about 50 degrees, with a small solid idea dot on the stroke's starting point at the bottom left. Brand name in a bold geometric sans-serif similar to Montserrat Bold, descriptor in small wide-spaced uppercase. The idea dot stays clearly visible as a distinct round shape without relying on color. Flat, no gradients, no shadows, no other text. Professional minimal flat vector logo sheet, perfectly spelled.
```

### M8 · Lembar logo

```text
Brand identity logo sheet for "Mirga Reka", an Indonesian technology company, on a light #F5F7FB background in a clean modular grid with generous white space. Top row: the large horizontal logo, the symbol plus "Mirga Reka" and "TEKNOLOGI" in deep navy #1B2A55 with olive green #7E9D43 dots. Second row: the stacked logo, the symbol alone, and the app icon with a white symbol on a navy rounded square and a soft lime #D6EF9C dot. Third row: the legal lockup "PT Mirga Reka Teknologi" and the reversed logo on a navy panel. Bottom row: plain color swatch circles with thin outlines and no labels in #1B2A55, #2D4282, #7E9D43, #D6EF9C, #B8C0D4, #F5F7FB. Symbol: a geometric capital M drawn as one continuous thick monoline stroke with rounded joins and flat ends and a sharp V middle at about 50 degrees, with a small solid idea dot on the stroke's starting point at the bottom left. Flat vector presentation, no mockups, no photos, no text other than the logos, perfectly spelled.
```

## 9. Gabungan dan presentasi

### K1 · Endorsement — Gavreka oleh Mirga Reka

Untuk halaman Tentang, footer, dan materi produk. Versi Inggris: ganti `oleh Mirga Reka` dengan `by Mirga Reka`. Untuk dokumen resmi setelah PT sah: `Sebuah produk PT Mirga Reka Teknologi` / `A product of PT Mirga Reka Teknologi`.

```text
Endorsed product logo lockup. The horizontal "Gavreka" logo: on the left a geometric capital G drawn as one continuous thick monoline stroke with rounded joins and flat ends (top bar, a left-pointing chevron like "<", bottom bar, right side rising to the middle, short inward crossbar), with a small solid idea dot on the stroke's starting point at the top right; on the right the wordmark "Gavreka." in a bold geometric sans-serif similar to Montserrat ExtraBold; deep navy #1B2A55 with an olive green #7E9D43 idea dot and period. Directly below the wordmark, aligned to its left edge, a small endorsement line reading exactly "oleh Mirga Reka" in a medium-weight sans-serif, muted slate grey #626D7D, about 30% of the wordmark height. Plain white background, generous margin. No other text. Professional minimal flat vector logo, perfectly spelled.
```

### K2 · Keluarga merek

```text
Brand family presentation board on a light #F5F7FB background. Left: the corporate logo of "Mirga Reka", a geometric monoline capital M with a sharp V middle and a small idea dot at the bottom left, next to the text "Mirga Reka" with the descriptor "TEKNOLOGI". Right: the product logo, a geometric monoline capital G with a left-pointing chevron and a small idea dot at the top right, next to the wordmark "Gavreka.". The two logos are separated by a thin vertical mist #B8C0D4 line. Both in deep navy #1B2A55 with olive green #7E9D43 idea dots, the same stroke weight, the same angles and the same bold geometric sans-serif typeface, clearly one family. Below them, the two app icons side by side: white symbols on deep navy rounded squares with soft lime #D6EF9C dots. Flat vector, clean grid, generous margin, no other text, perfectly spelled.
```

### K3 · Mockup digital Gavreka (presentasi saja)

```text
Photorealistic brand presentation mockup for "Gavreka": a modern laptop on a clean light desk showing a minimal website header with the horizontal logo "Gavreka." on white, next to a smartphone whose home screen shows the app icon, a white geometric monoline G with a soft lime dot on a deep navy #1B2A55 rounded square. Soft natural daylight, neutral palette with navy accents, shallow depth of field, high-end product photography. Logos sharp, flat and undistorted. No other brand names, no readable body text.
```

### K4 · Mockup alat tulis kantor PT (presentasi saja)

```text
Photorealistic corporate stationery mockup for "PT Mirga Reka Teknologi": the front of a business card in deep navy #1B2A55 with the white geometric monoline M symbol and a soft lime #D6EF9C dot, the back of the card in white with the horizontal "Mirga Reka" logo, an A4 letterhead with the legal lockup "PT Mirga Reka Teknologi" at the top left, and an envelope, neatly arranged on a light grey surface with soft shadows. Premium matte paper, clean top-down composition, professional brand photography. Logos sharp and undistorted. No other brand names; placeholder lines instead of readable body text.
```

## 10. Finalisasi dan berkas keluaran

### 10.1 Vektorisasi

1. Gambar ulang di grid 100 × 100: tebal garis 10, round join, ujung rata, diagonal ±51°, titik gagasan Ø 12. Simpan master dengan stroke yang masih bisa diedit, lalu ekspor versi yang stroke-nya sudah di-*outline*.
2. Ketik wordmark dengan font terpilih, atur kerning manual, lalu ubah ke outline.
3. Setel warna ke HEX persis dari bagian 2.3.
4. Uji pada 16, 32, dan 48 px, dalam versi satu warna, dan di latar navy.

### 10.2 Berkas Gavreka

Ganti berkas di `public/brand/` dengan **nama dan proporsi yang sama** agar sistem langsung memakainya tanpa perubahan kode.

| Berkas | Isi | Catatan |
|---|---|---|
| `logo.svg` | Horizontal berwarna, latar terang | Proporsi ±4,15:1 (kanvas saat ini 332 × 80) |
| `logo-white.svg` | Horizontal putih + lime | Footer, login |
| `logo-mono.svg` | Horizontal satu warna | |
| `mark.svg`, `mark-white.svg`, `mark-mono.svg` | Simbol saja | viewBox `0 0 100 100`. `mark.svg` saat ini memakai `#2D4282`, sedangkan `logo.svg` memakai `#1B2A55`; samakan ke navy saat mengganti |
| `favicon.svg` | Simbol putih di kotak navy radius 22 | |
| `icon-32.png`, `icon-180.png`, `icon-192.png`, `icon-512.png` | Ekspor dari kotak ikon | 180 untuk apple-touch, 512 untuk SEO |
| `public/favicon.ico` | 16 + 32 + 48 px | |
| `social-card.svg` + `social-card.png` | 1200 × 630, latar navy | Susun ulang dengan logo baru |
| Unggahan via Pengaturan (opsional) | PNG/WebP transparan: logo ±1200 × 290 px, favicon 512 × 512 px | Form unggah tidak menerima SVG; logo unggahan juga dipakai di footer dengan kotak putih |

### 10.3 Berkas PT Mirga Reka Teknologi

Simpan di folder aset perusahaan yang terpisah. Masukkan ke Gavreka hanya bila dipakai, misalnya untuk endorsement K1.

- `mirga-reka-logo.svg`, `mirga-reka-logo-white.svg`, `mirga-reka-logo-mono.svg`
- `mirga-reka-mark.svg`, `mirga-reka-mark-white.svg`, `mirga-reka-mark-mono.svg`
- `mirga-reka-stacked.svg`, `mirga-reka-legal.svg` (lockup PT)
- `mirga-reka-icon-512.png`, `mirga-reka-avatar-1024.png`
- PDF vektor untuk percetakan (kop surat, kartu nama, stempel)

### 10.4 Prompt revisi cepat

Pakai di percakapan yang sama setelah hasil pertama keluar:

```text
Keep the exact same design and layout; only change the text so it reads exactly "Gavreka." with a period.
Keep the exact same design; make every stroke exactly the same thickness and make all corners rounded joins.
Keep the exact same design; recolor the strokes to #1B2A55, the idea dot to #7E9D43 and the background to pure white.
Keep the exact same design on a fully transparent background, without shadow.
Same symbol simplified for 16 px: remove fine details, keep only the main stroke and the idea dot.
Create four more variations of option 2, changing only proportions and spacing.
```

## 11. Checklist penilaian dan catatan legal

Checklist memilih konsep:

- [ ] Simbol jelas di 16 px (favicon) dan 30 px (sidebar admin).
- [ ] Tetap utuh dalam satu warna: putih penuh (sidebar admin) dan hitam (stempel).
- [ ] Ejaan tepat: `Gavreka.`, `Mirga Reka`, `TEKNOLOGI`, `PT Mirga Reka Teknologi`.
- [ ] Tebal garis dan sudut konsisten; titik gagasan ±1,2× tebal garis.
- [ ] Logo horizontal ±4:1 mengisi kotak header 200 × 48 px dengan baik.
- [ ] Kedua merek terlihat sekeluarga tetapi tetap mudah dibedakan.
- [ ] Hijau hanya di latar terang, lime hanya di latar navy.
- [ ] Tidak menyerupai logo lain (cek reverse image search dan basis data merek PDKI) dan tidak terbaca sebagai "MRT".

Catatan legal:

- `docs/SPEC.md` dan `docs/BRAND.md` mencatat bahwa nama PT, domain, dan merek **belum** dipesan atau diverifikasi. Cek ketersediaan nama PT di AHU Online dan kemiripan merek di PDKI (DJKI) sebelum logo dipakai resmi. Kelas yang lazim untuk perangkat lunak/jasa TI adalah 9 dan 42, ditambah 41 bila mencakup penerbitan konten; pastikan dengan konsultan kekayaan intelektual.
- Jangan memakai simbol ® sebelum merek terdaftar.
- Tampilkan "PT Mirga Reka Teknologi" di situs publik atau dokumen setelah badan hukumnya sah; sebelum itu cukup "Mirga Reka".
- Simpan berkas kerja vektor dari desainer. Perlindungan hak cipta atas gambar yang murni dihasilkan AI belum pasti di banyak yurisdiksi; vektor yang digambar ulang oleh manusia memperkuat posisi saat pendaftaran merek.
