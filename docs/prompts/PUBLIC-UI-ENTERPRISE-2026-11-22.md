# Prompt: Redesign UI/UX website publik Gavreka — kelas enterprise, aksen navy — disusun 22 November 2026

> Salin seluruh isi di bawah garis ini ke agen coding (Claude Code / Codex) yang bekerja di repository `gs-gavreka`.
>
> **Cakupan:** seluruh website publik `/{locale}` (contoh `http://localhost:8023/id/` dan `/en/`): semua menu header dan footer, semua jenis halaman, semua state (kosong, tanpa hasil, error, memuat, sukses), popup gambar/video, serta halaman error. Panel admin Filament di luar cakupan, kecuali dua tambahan kecil yang disebut eksplisit: validasi kontras warna publik di Pengaturan, dan field video proyek bila K1 = A.
>
> **Sumber temuan:** audit langsung di browser pada 22 November 2026 terhadap server QA port 8023 (database QA di scratchpad, bukan database instalasi): 34 URL ID beserta padanan EN, lebar 375–1440 px, ukuran kontrol diukur dari computed style, CSS hasil build diperiksa.

---

## 1. Peran, target, dan prinsip

Kamu adalah senior product designer sekaligus frontend engineer Laravel 12 (Blade), Tailwind CSS v4 (Vite), dan JavaScript vanilla. Kamu bekerja di repository `gs-gavreka` (monolit, SQLite lokal, PHP 8.3, Node 22). Tugasmu: mendesain ulang dan mengimplementasikan **seluruh website publik** Gavreka sehingga tampil seperti situs perusahaan besar — profesional, enterprise, rapi, konsisten, dan nyaman dilihat lama tanpa membuat mata lelah — dengan aksen **navy**.

Permintaan pemilik (semua wajib):

1. Semua menu dan halaman rapi dan lengkap, tanpa ada yang terlewat (daftar halaman di bagian 11, matriks QA di bagian 17).
2. Aksen warna navy.
3. Ukuran tombol seragam dengan ukuran kontrol form.
4. Tidak ada validasi bawaan browser di form mana pun.
5. Popup gambar dan video sangat rapi, dengan aksen transparan pada sisa ruang ketika media tidak memenuhi bingkai.
6. Header, body, konten, dan footer enak dilihat, tidak melelahkan mata, profesional.

Prinsip desain (urut prioritas bila bertentangan):

1. Keterbacaan dan kejelasan di atas dekorasi.
2. Konsistensi total: satu set token, satu tinggi kontrol, satu pola per komponen, identik di ID dan EN.
3. Navy untuk identitas dan tindakan; netral dingin untuk permukaan; warna status hanya untuk status.
4. Ruang putih lega dengan ritme vertikal teratur; tidak ada area kosong yang tidak disengaja maupun bagian yang sesak.
5. WCAG 2.2 AA; keyboard, mouse, dan layar sentuh setara; gerak halus, singkat, dan menghormati `prefers-reduced-motion`.
6. Jujur: tidak menambah klaim bisnis, statistik, klien, testimoni, atau konten fiktif. Isi tetap dari CMS, pengaturan, dan berkas bahasa.

Keputusan pemilik sebelumnya yang **tetap berlaku**: logo header 200×48 px (≤ 900 px: 176×43 px); hero beranda minimal setinggi layar pertama dikurangi header; font Montserrat (heading) + Inter (teks/kontrol); navigasi header/footer dikelola dari admin; `public_primary_color` mengatur warna publik.

Keputusan lama yang **diganti** oleh prompt ini (catat di standar baru): kontrol 44 px di semua layar (kini 40 px dengan mouse dan 44 px di layar sentuh), pengecualian tombol bahasa 28 px, CTA hero 48 px, kartu tanpa border, larangan line-clamp pada kartu, dan rasio kartu 16:9.

Baseline saat prompt disusun (`docs/PROGRESS.md`): 163 test / 1522 assertion, 3 test JS; Composer strict, Pint, `git diff --check`, dan build Vite lulus. Node di shell: v22.23.

## 2. Wajib dibaca sebelum mengubah apa pun

1. `AGENTS.md` — mengikat, terutama no. 2, 5, 6, 8, 9, 11, 12, 13.
2. `docs/SPEC.md`, `docs/architecture/README.md`, `docs/PROGRESS.md`.
3. `docs/FRONTEND-REDESIGN.md` (riwayat keputusan publik dan cara QA), `docs/standards/ui/public-design-tokens.md` (standar lama yang akan ditulis ulang), `docs/BRAND.md` (palet, logo, tagline).
4. `docs/TURNSTILE.md`, `docs/VISITOR-ANALYTICS.md` (isi tambahan halaman privasi), `docs/EDITORIAL-TOOLS.md` (pratinjau memakai view publik).
5. Kode publik:
   - View: `resources/views/website/{layout,home,index,show,cards,project-facts,lightbox,page,contact,search,tag,author,pagination}.blade.php`; komponen `resources/views/components/site/{icon,flag}.blade.php` dan `resources/views/components/turnstile.blade.php`.
   - Halaman error: `resources/views/errors/{public,styles}.blade.php` — dirender **tanpa database** oleh `PublicError`; pesan 503 berasal dari atribut request `maintenance_message`.
   - Gaya dan skrip: `resources/css/app.css`, `resources/css/shared/turnstile.css`, `resources/js/app.js` (menu mobile + galeri), `resources/js/turnstile.js`.
   - Logika: `app/Http/Controllers/Website/{SiteController,DiscoveryController,PreviewController}.php`, `app/Http/Requests/ContactRequest.php`, `app/Services/{NavigationMenu,ContentRenderer,PublicProfiles,ContactProtection}.php`, `app/Support/{Seo,Locales}.php`, `app/Models/Concerns/HasPresentation.php`, `app/Filament/Pages/SiteSettings.php` (warna publik).
   - String: `lang/{id,en}/{site,errors,validation,pagination,turnstile,editor}.php`.
   - Test: `tests/Feature/{PublicContentTest,DiscoveryTest,VisitorAndContactTest,TurnstileTest,BacklogPagesTest,BacklogPresentationTest,GavrekaTest,LanguageParityTest}.php` dan `tests/Js/*.test.mjs`. Catatan: `BacklogPresentationTest` memeriksa `>About</a>` dan `>Articles</a>`, jadi label tautan navigasi internal tetap menjadi isi terakhir elemen `<a>`.

## 3. Batasan keras (jangan dilanggar)

- Jangan menjalankan `migrate:fresh`, `db:wipe`, `db:seed` yang menimpa data, menghapus data pengguna, mengganti `APP_KEY`, `git push`, deploy, atau mengubah DNS.
- Test hanya SQLite `:memory:` (dipaksa `phpunit.xml` dan `tests/TestCase.php`). Sebelum `php artisan test`, pastikan `bootstrap/cache/config.php` tidak ada — cache konfigurasi pernah membuat test mengosongkan database instalasi.
- Pemeriksaan browser memakai **database QA** baru (migrate + seed + Owner QA lewat `php artisan gavreka:create-owner` + `php artisan db:seed --class=ShowcaseSeeder` + fixture tambahan) di scratchpad atau `storage/qa`, **bukan** `database/database.sqlite`. Pola server QA yang sudah terbukti (port 8023): `APP_CONFIG_CACHE=<path file yang tidak ada> DB_CONNECTION=sqlite DB_DATABASE=<path qa.sqlite> DB_URL= SESSION_COOKIE=gavreka_ui_qa ANALYTICS_ENABLED=false php artisan serve --host=127.0.0.1 --port=<port kosong>`. Hentikan server setelah selesai.
- Migrasi hanya bila K1 = A dan harus aditif. **Berhenti dan tanya pemilik** sebelum menjalankannya pada database instalasi. Setelah disetujui: `php artisan gavreka:backup` (verifikasi lulus) → catat jumlah record semua tabel → `php artisan migrate` → bandingkan jumlah record, `PRAGMA integrity_check`, `PRAGMA foreign_key_check`, dan `php artisan gavreka:health`.
- Pertahankan monolit Laravel + Blade. **Tanpa dependency frontend baru**: tanpa React/Vue/Alpine di website publik, jQuery, library slider/lightbox (Swiper, GLightbox, PhotoSwipe, Fancybox, dan sejenisnya), icon font, atau framework CSS tambahan. Tailwind v4 yang ada boleh tetap dipakai untuk preflight; gaya komponen ditulis sebagai CSS bertoken.
- Tanpa font baru dan tanpa file font tambahan. Bobot Montserrat 800 tidak dipakai lagi, jadi boleh dihapus dari URL Google Fonts.
- `public_primary_color` tetap berfungsi dan menjadi sumber skala navy. Jangan mengubah nilai pengaturan pada database instalasi.
- Konten yang tidak terbit tidak boleh bocor lewat halaman, daftar, beranda, navigasi, pencarian, artikel terkait, feed, sitemap, JSON-LD, atau profil kontributor. Setiap query publik baru memakai scope terbit + locale + parent aktif dan memiliki test "tidak bocor".
- Semua string baru untuk pengguna ada di `lang/id` **dan** `lang/en` (`LanguageParityTest` tetap lulus). Tanggal memakai zona waktu dan format dari pengaturan; penyimpanan tetap UTC.
- SEO yang ada dipertahankan: meta, Open Graph/Twitter, JSON-LD, `hreflang` + `x-default`, canonical, sitemap, feed, `noindex` pada pencarian dan pratinjau. Satu `<h1>` per halaman.
- Keamanan form tidak dilemahkan: `ContactRequest`, CSRF, `form_token`, honeypot, throttle, Turnstile. Validasi klien hanya lapisan UX; server tetap sumber kebenaran.
- Tidak memakai `!important` kecuali di blok `prefers-reduced-motion`. Tidak ada warna/ukuran hard-coded di luar token, kecuali `errors/styles.blade.php` yang harus mandiri tanpa build (salin nilai token secara literal dan beri komentar sumbernya).
- Jangan commit `.env`, database, kredensial, log, `vendor`, `node_modules`, `storage/app/private`, `storage/qa`, atau screenshot QA. Jangan menyentuh berkas tak terlacak milik pemilik, misalnya `docs/prompts/LOGO-BRAND-2026-11-22.md`.

## 4. Tahap 0 — Persiapan dan keputusan pemilik (lakukan pertama)

1. Pastikan working tree bersih selain berkas tak terlacak milik pemilik. Buat branch baru **dari HEAD `codex/admin-backlog`** — bukan dari `main`, karena halaman kustom, navigasi terkelola, dan konten unggulan baru ada di branch ini — misalnya `codex/public-ui-enterprise`. Jangan push.
2. Jalankan baseline lengkap (bagian 17) dan catat angkanya.
3. Siapkan database QA dan server QA. Tambahkan fixture **hanya di database QA**:
   - ≥ 12 artikel terbit ID/EN: satu artikel panjang berisi H2/H3, daftar, kutipan, kode inline dan blok, tabel lebar, gambar, URL panjang, dan baris tautan video; satu artikel tanpa cover.
   - ≥ 10 proyek terbit agar pagination muncul: satu tanpa cover/galeri/teknologi/tim; satu dengan judul dan daftar teknologi sangat panjang; satu dengan galeri berisi gambar 1600×1000, 1000×1600, 1000×1000, dan PNG transparan.
   - Satu kontributor dengan avatar dan bio, satu tanpa keduanya; satu halaman kustom sangat pendek; 8 item navigasi header untuk menguji overflow.
4. Ambil screenshot **sebelum** untuk semua URL matriks QA pada 390 px dan 1440 px ke `storage/app/private/public-ui-qa/before/`.
5. Ajukan keputusan K1–K4 **sekali** dalam satu pesan beserta rekomendasinya. Kerjakan tahap lain sambil menunggu; jangan mengerjakan bagian yang bergantung pada keputusan sebelum dijawab. Jika pemilik menjawab "ikuti rekomendasi", pakai rekomendasi dan catat di `docs/SPEC.md`.

| Kode | Pertanyaan | Pilihan | Rekomendasi |
|---|---|---|---|
| K1 | Dari mana video di popup media berasal? | **A.** URL YouTube/Vimeo: kolom opsional `video_url` pada proyek (sejajar `demo_url`), ditambah baris Markdown yang hanya berisi satu tautan YouTube/Vimeo dirender sebagai kartu video. Facade privasi: tidak ada request ke pihak ketiga sebelum pengunjung menekan Putar. **B.** Unggah MP4/WebM sendiri (mengubah SPEC tipe unggahan, batas ukuran, dan beban hosting). **C.** Belum ada sumber video; viewer tetap mendukung video dan hanya diuji dengan fixture QA. | **A** |
| K2 | Beranda bila konten unggulan kurang dari 3 per jenis | **A.** Lengkapi sampai 3 dengan konten terbit terbaru, tanpa duplikat, unggulan tetap di depan. **B.** Tampilkan apa adanya; layout menyesuaikan jumlah. | **A** |
| K3 | Filter jenis di halaman Pencarian | **A.** Kontrol segmen Semua / Artikel / Proyek dengan jumlah per jenis (parameter `type` tervalidasi). **B.** Tanpa filter, hanya badge jenis pada kartu. | **A** |
| K4 | Mode gelap website publik | **A.** Tidak pada tahap ini; token semantik disiapkan agar mudah ditambah. **B.** Mengikuti preferensi sistem tanpa tombol. **C.** Mengikuti sistem + tombol pilihan yang tersimpan. | **A** |

Bila K1 = B: tambahkan `video/mp4` dan `video/webm` ke tipe unggahan terkelola dengan batas ukuran terpisah, poster wajib, `<video controls playsinline preload="metadata">` tanpa autoplay bersuara, dan perbarui SPEC. Bila K1 = C: viewer tetap mendukung jenis video dan diuji dengan berkas MP4 kecil yang hanya ada di QA.

Bila K4 = B/C: petakan token gelap (permukaan `--navy-950`/`--navy-900`, teks `#E6EAF2`/`#B6BFD0`, garis putih 12%, header `rgb(13 18 36 / .88)`, logo `logo-white.svg`; logo kustom diletakkan di chip putih seperti footer saat ini), cek ulang semua kontras, dan uji semua halaman di kedua mode. Untuk C, simpan pilihan di `localStorage` (bungkus try/catch) dan terapkan sebelum paint pertama.

## 5. Kondisi saat ini — temuan audit yang wajib tuntas

| # | Temuan | Bukti | Arah perbaikan |
|---|---|---|---|
| F1 | Kelas `.container` bentrok dengan utilitas `container` Tailwind v4, yang dibangkitkan karena `@source` memindai view publik. | CSS build berisi `.container{width:100%}` dan `max-width` 40/48/64/80rem per breakpoint. Pada viewport 997 px header dan footer hanya 768 px; `.contact-grid` (punya `max-width` sendiri) mulai di x = 24 px sementara logo di x = 115 px. | Ganti nama menjadi `.site-container` di seluruh view publik dan halaman error. Pastikan tidak ada utilitas Tailwind lain yang bertabrakan dengan nama kelas publik (periksa CSS build). |
| F2 | Tinggi kontrol tidak seragam. | Segmen bahasa 28 px (wrapper 34 px), CTA hero 48 px, tombol lain 44 px. Kelas `button-small` dipakai di header tetapi tidak didefinisikan; `button-light` tidak terpakai. | Satu token tinggi kontrol: 40 px dengan mouse, 44 px di layar sentuh (bagian 6.6). |
| F3 | Menu mobile berkedip saat halaman dimuat. | Di 375 px, item menu tampak transparan di atas hero lalu memudar: kelas `js` baru ditambahkan modul yang ditunda, sehingga transisi 200 ms berjalan dari terlihat ke tersembunyi. | Keadaan tertutup berlaku sebelum paint pertama (bagian 7.2). |
| F4 | Popup galeri tidak rapi. | Gambar terpotong di bawah (kotak img 883×552 px di dalam stage 899×494 px; `height:100%` pada item grid tidak terselesaikan sehingga `object-fit: contain` tidak bekerja). Sisa ruang berupa blok gelap polos. Judul "gs.POS Platform — 1" tidak sesuai penghitung "2 / 4" (nomor alt fallback dihitung dari galeri, padahal cover adalah item pertama). Petunjuk keyboard tampil di perangkat sentuh. Popup berupa kartu kecil; di mobile gambar landscape kecil di dalam stage yang tinggi. | Viewer baru (bagian 10). |
| F5 | Validasi bawaan browser masih aktif. | Form kontak (`required`, `minlength`, `type=email`) dan pencarian global (`required minlength=2`) tanpa `novalidate`. Bubble tampil dalam bahasa browser ("Please fill out this field.") walaupun halaman berbahasa Indonesia. | Bagian 9. |
| F6 | Beranda timpang. | Satu proyek unggulan menghasilkan satu kartu di grid 3 kolom. Bagian Artikel menampilkan state kosong. Hero memakai screenshot produk (berisi teks) sebagai latar penuh sehingga ramai dan kontras turun, terutama di mobile. | Bagian 11.1 dan K2. |
| F7 | Kartu kurang rapi. | Kartu tanpa batas di latar putih sehingga teks "melayang"; tinggi kartu tidak seragam; rasio 16:9 memotong cover 16:10 (1600×1000) yang berisi teks. | Bagian 8.5–8.6. |
| F8 | Daftar kosong tetap menampilkan toolbar. | `/id/blog` menampilkan pencarian, "0 hasil", dan state kosong sekaligus. | Bagian 11.3 dan 11.5. |
| F9 | Bagian kosong di Topik dan Kontributor. | Bagian "Artikel" kosong tetap tampil; profil tanpa avatar/bio tidak memiliki fallback. | Bagian 11.11–11.12. |
| F10 | Halaman pendek tampak kosong dan footer melayang. | `/id/layanan` hanya berisi satu baris; ada area putih di bawah footer. | Sticky footer (7.3) dan template halaman (11.7). |
| F11 | Footer tipis. | Kolom "Terhubung" hanya berisi "Kontak" bila sosial kosong; email kontak tidak tampil; tidak ada tombol kembali ke atas; tautan RSS membuka XML mentah. | Bagian 7.4 dan 11.15. |
| F12 | Hasil pencarian tidak membedakan jenis. | Kartu artikel dan proyek identik. | Badge jenis dan K3. |
| F13 | Header belum setara enterprise. | Tidak sticky, tidak ada akses pencarian di header, dan navigasi akan membungkus dua baris bila item bertambah atau label EN lebih panjang. | Bagian 7.1–7.2. |
| F14 | Tipografi konten. | Kode inline tanpa latar, heading prose berat, tidak ada daftar isi, gambar di dalam isi tidak bisa diperbesar. | Bagian 8.12–8.13. |
| F15 | Halaman error memakai gaya terpisah. | `errors/styles.blade.php` memakai nilai sendiri. | Selaraskan dengan token tanpa kehilangan sifat bebas-database (11.14). |
| F16 | Breadcrumb hanya ada di JSON-LD. | Halaman detail hanya punya tautan "← Proyek". | Breadcrumb terlihat di semua halaman dalam (8.2). |

## 6. Tahap 1 — Fondasi sistem desain

### 6.1 Struktur berkas

- `resources/css/app.css` menjadi entry: `@import './shared/turnstile.css'`, `@import 'tailwindcss'`, lalu partial di `resources/css/public/`: `tokens.css`, `base.css`, `layout.css`, `header.css`, `footer.css`, `buttons.css`, `forms.css`, `cards.css`, `content.css` (prose, breadcrumb, daftar isi), `media.css` (bingkai media dan viewer), `pages.css`, `print.css`. Hasil build tetap satu bundle.
- `resources/js/app.js` menjadi entry yang mengimpor `./public/{header,menu,forms,media-viewer,share,back-to-top,toc}.js` di samping `./turnstile` dan `./bootstrap`. Fungsi murni (aturan validasi, parsing URL video, perhitungan indeks viewer, format penghitung karakter) diekspor dan dites di `tests/Js/*.test.mjs` dengan `node --test`.
- Komponen Blade anonim di `resources/views/components/site/`: `button`, `icon-button`, `field`, `search-field`, `select`, `segmented`, `badge`, `chip`, `avatar`, `card`, `card-grid`, `section-heading`, `page-header`, `breadcrumbs`, `empty-state`, `alert`, `media-frame`, `media-trigger`, `video-card` (K1), `toc`, `share`, dan `pagination` (menggantikan `website/pagination.blade.php`). Ukuran dan variasi kontrol **hanya** didefinisikan di komponen ini; view tidak menulis ulang gaya kontrol.

### 6.2 Warna

Skala navy diturunkan dari `--brand` (nilai `public_primary_color`, bawaan `#2D4282`) dengan `color-mix(in srgb, …)`. Dengan begitu pengaturan warna publik tetap bekerja, dan nilai bawaan tepat jatuh pada navy merek.

| Token | Rumus | Nilai bawaan | Pemakaian |
|---|---|---|---|
| `--navy-50` | brand 7% + putih | `#F0F2F6` | latar tint, hover ghost |
| `--navy-100` | brand 14% + putih | `#E2E5EE` | badge, sorotan `<mark>` |
| `--navy-200` | brand 28% + putih | `#C4CADC` | border hover kartu |
| `--navy-300` | brand 45% + putih | `#A0AAC7` | aksen di latar gelap |
| `--navy-400` | brand 70% + putih | `#6C7BA8` | bullet daftar, ikon sekunder |
| `--navy-600` | `var(--brand)` | `#2D4282` | tautan, indikator aktif, cincin fokus |
| `--navy-700` | brand 80% + hitam | `#243568` | hover tombol primer, teks badge |
| `--navy-800` | brand 62% + hitam | `#1C2951` (≈ navy merek `#1B2A55`) | tombol primer, hero, band CTA |
| `--navy-900` | brand 45% + hitam | `#141E3B` | footer, gradasi hero |
| `--navy-950` | brand 28% + hitam | `#0D1224` | blok kode, latar viewer |

| Token | Nilai | Pemakaian | Kontras |
|---|---|---|---|
| `--text-strong` | `#0F1A33` | heading | 17,3:1 di putih |
| `--text` | `#1E2633` | teks isi | 15,2:1 |
| `--text-secondary` | `#475467` | deskripsi, ringkasan | 7,7:1 |
| `--text-muted` | `#5B6678` | metadata, placeholder | 5,8:1 di putih; 5,2:1 di `--surface-muted` |
| `--text-inverse` / `--text-inverse-muted` | `#FFFFFF` / `#C3CAD9` | teks di navy | 16,4:1 / 10,0:1 di `--navy-900` |
| `--surface` | `#FFFFFF` | latar utama, kartu | — |
| `--surface-subtle` | `#F6F8FC` | section selang-seling, pita judul halaman | — |
| `--surface-muted` | `#EEF2F8` | chip, kode inline, placeholder gambar | — |
| `--border` | `#E3E8EF` | pembatas dan kartu (dekoratif) | — |
| `--border-strong` | `#CDD5E0` | tombol sekunder, toolbar | — |
| `--border-input` | `#8A94A6` | batas input/select/textarea | 3,06:1 (memenuhi WCAG 1.4.11) |
| `--success-*` | teks `#067647`, latar `#ECFDF3`, garis `#ABEFC6` | sukses | 5,4:1 |
| `--error-*` | teks `#B42318`, latar `#FEF3F2`, garis `#FECDCA` | error | 6,05:1 |
| `--warning-*` | teks `#B54708`, latar `#FFFAEB`, garis `#FEDF89` | peringatan, banner pratinjau | 5,2:1 |
| `--info-*` | `--navy-700` / `--navy-50` / `--navy-200` | informasi | 10,5:1 |

Pemetaan semantik: tombol primer `--navy-800` (hover `--navy-700`, tekan `--navy-900`); tautan `--navy-600` (hover `--navy-800` + garis bawah); indikator aktif dan cincin fokus `--navy-600` (di latar gelap: putih). Teks putih di `--navy-800` = 14,1:1, di `--navy-700` = 11,8:1, tautan `--navy-600` di putih = 9,5:1. Semua rasio di tabel dihitung dari nilai bawaan. Hijau merek `#7E9D43` dan lime `#D6EF9C` hanya untuk titik logo dan aksen dekoratif kecil di latar gelap — tidak untuk teks di latar putih (3,09:1).

Pengaman: tambahkan validasi di `SiteSettings` agar `public_primary_color` menghasilkan kontras teks putih ≥ 4,5:1 (pesan ID/EN + test). Nilai yang sudah tersimpan tidak diubah.

### 6.3 Tipografi

| Peran | ≥ 1025 px | 701–1024 px | ≤ 700 px | Font / berat | Line-height | Tracking |
|---|---:|---:|---:|---|---|---|
| H1 hero | 48 | 42 | 32 | Montserrat 700 | 1.15 | -0.02em |
| H1 halaman | 40 | 34 | 30 | Montserrat 700 | 1.2 | -0.02em |
| H2 section | 30 | 28 | 24 | Montserrat 700 | 1.25 | -0.015em |
| H3 kartu | 18 | 18 | 17 | Montserrat 600 | 1.4 | -0.005em |
| Judul panel / sidebar / dialog | 16 | 16 | 16 | Montserrat 600 | 1.4 | 0 |
| Lead | 18 | 18 | 17 | Inter 400 | 1.65 | 0 |
| Isi | 16 | 16 | 16 | Inter 400 | 1.7 | 0 |
| Prose | 17 | 17 | 16 | Inter 400 | 1.75 | 0 |
| Prose H2 / H3 / H4 | 26 / 20 / 17 | 24 / 19 / 17 | 22 / 18 / 16 | Montserrat 700 / 600 / 600 | 1.3–1.4 | -0.01em |
| Label | 14 | 14 | 14 | Inter 500 | 20px | 0 |
| Tombol | 14 | 14 | 14 | Inter 600 | 20px | 0.005em |
| Input | 14 | 14 | 16 (juga pada pointer coarse) | Inter 400 | 20px | 0 |
| Meta | 13 | 13 | 13 | Inter 400/500, `tabular-nums` | 1.5 | 0 |
| Eyebrow | 12 | 12 | 12 | Inter 600, huruf kapital | 1.4 | 0.08em |
| Caption | 12 | 12 | 12 | Inter 400 | 1.5 | 0 |

Aturan: ukuran minimal 12 px; tanpa bobot 800; tanpa paragraf rata tengah yang panjang; heading `text-wrap: balance`, paragraf `text-wrap: pretty`; panjang baris prose maksimal 68ch; kata/URL panjang dibungkus (`overflow-wrap: anywhere`); angka tanggal, penghitung, dan pagination memakai `tabular-nums`.

### 6.4 Ruang, container, grid

- Skala ruang: 4, 8, 12, 16, 20, 24, 32, 40, 48, 64, 80, 96 px. Tidak ada nilai di luar skala.
- `.site-container`: `width: min(1280px, 100% - 2 * var(--gutter))` dengan `--gutter` 40 px (≥ 1025), 32 px (701–1024), dan 20 px (≤ 700). Tepi kiri/kanan header, konten, dan footer **identik** di setiap lebar (toleransi 1 px).
- `--header-h`: 80 px (≥ 701) dan 72 px (≤ 700), termasuk garis bawah. Dipakai header, panel menu, `scroll-padding-top`, dan sidebar sticky.
- Kolom baca `--measure: 68ch`; container sempit 760 px untuk artikel dan form.
- Grid 12 kolom; gap kolom 24 px (≥ 701) / 16 px (≤ 700); gap baris kartu 32 / 24 px.
- Padding section: 96 / 72 / 56 px. Pita judul halaman: atas 56 / 48 / 36 px, bawah 48 / 40 / 32 px.
- Ritme: eyebrow → judul 12 px, judul → deskripsi 12–16 px, antarblok 24 px, antarkomponen 32–48 px.

### 6.5 Radius, garis, bayangan, lapisan, gerak

- Radius: 4 (kode inline), 6 (badge, segmen dalam), 8 (kontrol), 12 (kartu, gambar, panel), 16 (dialog, bingkai media hero/cover, band CTA), 999 (avatar, chip, kontrol bulat di atas media).
- Garis 1 px. Pengecualian hanya indikator aktif navigasi (2 px) dan garis kutipan (3 px).
- Bayangan: `--shadow-xs: 0 1px 2px rgb(16 24 40 / .05)`; `--shadow-sm: 0 1px 3px rgb(16 24 40 / .08), 0 1px 2px rgb(16 24 40 / .04)`; `--shadow-md: 0 12px 24px -8px rgb(16 24 40 / .12), 0 2px 4px rgb(16 24 40 / .04)`; `--shadow-lg: 0 24px 48px -12px rgb(16 24 40 / .20)`; `--ring: 0 0 0 3px color-mix(in srgb, var(--brand) 28%, transparent)`.
- Lapisan: `--z-header: 100`, `--z-dropdown: 200`, `--z-overlay: 300`, `--z-toast: 400`. Dialog memakai top layer `<dialog>`, bukan z-index besar.
- Gerak: 120 ms (hover), 200 ms (menu, dialog), maksimal 280 ms; easing `cubic-bezier(.2, 0, 0, 1)`. Yang dianimasikan hanya opacity, transform, warna, border, dan bayangan. `prefers-reduced-motion: reduce` mematikan transisi dan animasi.

### 6.6 Kontrol seragam: 40 px dengan mouse, 44 px di layar sentuh

Semua tombol setinggi kolom form pada setiap kondisi. Satu token `--control-h`: **40 px** secara bawaan (desktop dengan mouse) dan **44 px** pada `@media (max-width: 700px), (pointer: coarse)` (HP, tablet, dan laptop layar sentuh). Nilai ini sama dengan token admin di `resources/css/shared/controls.css`; definisikan ulang di `resources/css/public/tokens.css` dengan nilai identik tanpa mengubah berkas admin. Semua ukuran turunan ikut berpasangan; di tabel ditulis "mouse / sentuh".

| Kontrol | Tinggi (px) | Padding horizontal (px) | Radius (px) | Teks | Catatan |
|---|---|---|---|---|---|
| Tombol primer, sekunder, ghost, inverse, inverse-outline | 40 / 44 | 16 / 20 (sisi berikon 14 / 16) | 8 | 14/600 | ikon 18, jarak 8; CTA hero ikut ukuran ini |
| Tombol ikon | 40×40 / 44×44 | — | 8; bulat untuk overlay media dan kembali ke atas | — | `aria-label` wajib |
| Input teks/email/cari | 40 / 44 | 12 / 14 (cari: 40 / 44 di kiri untuk ikon) | 8 | 14 / 16 | tombol hapus kata kunci 40×40 / 44×44 transparan di ujung kanan field |
| Select | 40 / 44 | kiri 12 / 14, kanan 36 / 40 | 8 | 14 / 16 | chevron 18, 12 dari kanan |
| Textarea | awal 132, minimal 112 | 12 × 14 | 8 | 14 / 16 | resize vertikal |
| Item pagination | 40×40 / 44×44; prev/next setinggi kontrol | 12 | 8 | 14/600 tabular | — |
| Segmented (bahasa, filter jenis) | wrapper 40 / 44, segmen 32 / 36 | 12 | 8 / 6 | 13/600 | — |
| Toggle menu | 40 / 44 | 14 | 8 | 14/600 | — |
| Chip tautan (tag) | 28 / 32 (area sentuh 44 lewat pseudo-element pada pointer coarse) | 12 | 999 | 13/500 | bukan tombol |
| Badge status (non-interaktif) | 24 | 8 | 6 | 12/600 | — |

Pengecualian tinggi hanya chip dan badge. Semua kontrol dalam satu baris (toolbar, header, aksi form) memiliki koordinat atas dan bawah yang sama. Varian tombol: primer (`--navy-800`, teks putih), sekunder (putih, border `--border-strong`, teks `--text-strong`; hover `--surface-subtle` + border `--navy-300`), ghost (transparan, teks `--navy-700`; hover `--navy-50`), inverse (putih, teks `--navy-800`; untuk latar navy), inverse-outline (border putih 40%, latar putih 6%, teks putih; hover latar putih 12%), dan text-link (setinggi kontrol, teks `--navy-600`, garis bawah saat hover, ikon panah bergeser 2 px). Hapus kelas lama `button-small` dan `button-light`. Teks input 16 px di layar sentuh sekaligus mencegah Safari iOS memperbesar halaman saat kolom difokuskan.

### 6.7 State interaktif dan fokus

- Hover hanya pada `(hover: hover) and (pointer: fine)`. Transform (naik 2 px, zoom gambar 1.03) hanya di sana.
- Fokus: `:focus-visible` → `outline: 2px solid var(--navy-600); outline-offset: 2px` (di latar gelap: putih). Input/select/textarea memakai border `--navy-600` + `--ring` tanpa outline ganda. Fokus tidak pernah dihapus tanpa pengganti.
- Disabled: latar `--surface-muted`, teks `#98A2B3`, border `--border`, `cursor: not-allowed` — bukan sekadar opacity.
- Loading: spinner 16 px menggantikan ikon, `aria-busy="true"`, label berubah, lebar tombol tetap.
- Pressed: satu tingkat lebih gelap, tanpa bayangan inset.

### 6.8 Ikon dan gambar

- Tambahkan ikon di `x-site.icon` (stroke 1.5, viewBox 24, `currentColor`, `aria-hidden`): chevron-left/right/down/up, external, play, zoom-in, zoom-out, alert-circle, check-circle, info, eye, link, copy, clock, calendar, user, tag, rss, filter, x-circle, github, linkedin, instagram, arrow-up. Ukuran 18 px di kontrol, 20 px di tile, 16 px di dalam teks.
- Semua `<img>` memiliki `width`/`height` atau `aspect-ratio`, `decoding="async"`, dan `loading="lazy"` kecuali media LCP (media hero dan cover detail memakai `fetchpriority="high"`). Alt konten memakai alt CMS dengan fallback judul; gambar dekoratif `alt=""`.
- Rasio bawaan 16:10 (cover, kartu, media hero, thumbnail terkait) dan 1:1 (avatar). Gambar rusak diganti art merek (event `error` → kelas fallback).

## 7. Tahap 2 — Kerangka halaman: header, body, footer

### 7.1 Header (desktop > 1024 px)

- `position: sticky; top: 0; z-index: var(--z-header)`; tinggi 80 px termasuk garis bawah; latar `rgb(255 255 255 / .92)` + `backdrop-filter: saturate(160%) blur(12px)` (latar putih solid bila tidak didukung). Setelah halaman digulir > 8 px, tambahkan `--shadow-xs` lewat kelas `is-scrolled` (IntersectionObserver pada elemen penanda, bukan listener scroll tanpa `passive`). Header tidak berubah tinggi.
- Kiri: logo 200×48 (logo kustom dari pengaturan memakai `object-fit: contain`).
- Tengah: navigasi terkelola. Tautan setinggi kontrol, padding 0 12 px, 15/500, warna `--text-secondary`. Hover: `--text-strong` + latar `--navy-50` radius 8. Aktif: `--text-strong` + indikator 2 px `--navy-600` yang menempel pada garis bawah header, dengan `aria-current="page"`. Tautan eksternal: ikon 14 px dan `rel="noopener noreferrer"`; tab baru hanya bila diatur.
- Kanan (semua setinggi kontrol dan sejajar tengah dengan logo): tombol ikon cari (menaut ke `/{locale}/search`, label "Cari"), segmented bahasa (segmen 32 / 36, bendera 16×11 + kode 13/600; terpilih latar `--navy-800` teks putih; bahasa tanpa terjemahan `aria-disabled` dengan penjelasan `site.unavailable` yang terlihat saat hover/fokus), dan tombol primer "Kontak" dengan ikon panah. Di halaman Kontak, tombol ini tetap tampil dengan `aria-current="page"` dan gaya aktif. Jarak navigasi–alat 24 px, antaralat 12 px.

### 7.2 Header ringkas dan menu mobile (≤ 1024 px atau saat navigasi tidak muat)

- Tinggi 80 px (701–1024) / 72 px (≤ 700), logo 176×43 di ≤ 900 px. Kanan: tombol ikon cari + toggle menu (setinggi kontrol, ikon + label "Menu"/"Tutup").
- Mode ringkas juga aktif di atas 1024 px bila tautan tidak muat (ResizeObserver membandingkan lebar; tanpa layout thrash). Navigasi tidak boleh membungkus dua baris. Uji dengan 8 item dan label EN.
- Panel: tepat di bawah header selebar layar, tinggi `calc(100dvh - header)`, latar putih, gulir internal, padding 16 / 20 / 24. Isi: tautan navigasi (setinggi kontrol, jarak 4), pembatas, segmented bahasa selebar panel, tombol primer "Kontak" selebar panel.
- Buka/tutup: fade + translateY(-8px) 200 ms; scroll body terkunci; `inert` pada `main` dan `footer` selama terbuka; fokus pindah ke tautan pertama; Escape, tombol tutup, klik di luar, atau klik tautan menutup panel; fokus kembali ke toggle; perubahan ke lebar desktop menutup panel dan menghapus `inert`.
- **Tanpa kedipan saat memuat (F3):** keadaan tertutup harus berlaku sebelum paint pertama. Letakkan `<script>document.documentElement.classList.add('js')</script>` di awal `<head>` sebelum stylesheet, dan aktifkan transisi hanya setelah inisialisasi (misalnya kelas `menu-ready` lewat `requestAnimationFrame`). Bukti: screenshot tepat setelah navigasi di 375 px tidak menampilkan menu.
- Tanpa JavaScript: navigasi tetap terlihat dalam alur halaman.

### 7.3 Body

- `html { scroll-padding-top: calc(var(--header-h) + 16px); scrollbar-gutter: stable; }` agar anchor (daftar isi, ringkasan error) tidak tertutup header sticky.
- `body` flex kolom dengan `min-height: 100svh`; `main` `flex: 1`, sehingga footer selalu di dasar layar pada halaman pendek (F10).
- Latar halaman `--surface`; selang-seling section memakai `--surface-subtle`; band navy hanya untuk hero, CTA, dan footer. Maksimal dua nada latar terang per halaman.
- Seleksi teks `--navy-100` dengan teks `--navy-900`. Scrollbar tipis bernuansa navy hanya untuk area gulir internal (blok kode, tabel, thumbnail, panel menu).
- Skip link terlihat saat fokus di kiri atas, bergaya tombol primer.

### 7.4 Footer

- Latar `--navy-900`, garis atas putih 8%, cahaya radial `--navy-800` yang sangat halus di kanan atas. Padding atas 64 px, bawah 32 px (mobile 48 / 24).
- Grid 12 kolom di desktop: merek (5 kolom: logo putih, tagline 16/1.6 putih, `site.footer` 13 px `--text-inverse-muted`); "Jelajahi" (3 kolom: item footer terkelola); "Terhubung" (4 kolom: Kontak, email kontak bila diisi, akun sosial yang terisi dengan ikon). Judul kolom 14/600 putih. Kolom tanpa isi tidak dirender; kolom yang tersisa tetap seimbang.
- Tautan 14 px `--text-inverse-muted`, tinggi minimal 32 px (44 px di mobile); hover putih + garis bawah offset 4.
- Bar bawah (garis putih 10%): kiri "© {tahun} {nama situs}. {hak cipta}"; kanan Privasi, RSS (ikon), dan tombol ikon bulat "Kembali ke atas". Teks 13 px.
- Tablet: merek selebar penuh lalu dua kolom tautan. Mobile: merek, lalu grup tautan dua kolom, lalu bar bawah bertumpuk.
- Logo kustom tetap di chip putih (perilaku `brand-custom` saat ini).

### 7.5 Tombol kembali ke atas

Muncul setelah digulir 1,5 tinggi layar; kanan bawah 24 px (mobile 16 px + safe area); tombol ikon bulat setinggi kontrol, latar `--navy-800` dengan ikon putih dan `--shadow-md`; fade 200 ms; tersembunyi saat menu atau viewer terbuka; mengembalikan fokus ke skip target `#main`.

## 8. Tahap 3 — Komponen konten bersama

### 8.1 Pita judul halaman (`x-site.page-header`)

Dipakai di semua halaman dalam: latar `--surface-subtle`, garis bawah `--border`. Isi: breadcrumb, eyebrow, H1, lead/deskripsi (maks 640 px, `--text-secondary`), dan slot meta/aksi opsional.

### 8.2 Breadcrumb

`<nav aria-label="…">` berisi `<ol>`: teks 13 px `--text-muted`, pemisah chevron 14 px, item terakhir `aria-current="page"` berwarna `--text-strong` dan dipotong dengan elipsis (maks 40ch). Di ≤ 700 px hanya tautan induk dengan ikon chevron-left (target 44 px). Label dan urutan harus sama dengan `BreadcrumbList` JSON-LD.

### 8.3 Section heading

Eyebrow (12 px, `--navy-600`, garis 24 px), H2, deskripsi (maks 640 px), dan tautan "Lihat semua →" setinggi kontrol, rata kanan sejajar baris dasar judul. Di mobile bertumpuk.

### 8.4 Tile jelajah

Kartu bergaris 1 px radius 12 berisi ikon 40 px di kotak `--navy-50` radius 8, judul 16/600, deskripsi 14 `--text-secondary`, dan panah. Tinggi sama dalam satu baris. Hover: border `--navy-200`, `--shadow-md`.

### 8.5 Kartu konten (`x-site.card`)

- Wadah: latar putih, border 1 px `--border`, radius 12, `overflow: hidden`, kolom flex, `height: 100%`.
- Media: rasio 16:10, `object-fit: cover`, latar `--surface-muted`. Fallback tanpa cover: gradasi `--navy-50` → `--navy-100`, mark 48 px, label jenis 12 px huruf kapital.
- Badan (padding 20 / 24 px, jarak 12): baris meta (badge kategori latar `--navy-50` teks `--navy-700`; tanggal 13 tabular; badge jenis pada daftar campuran), judul 18/600 maksimal 2 baris, ringkasan 15/1.6 `--text-secondary` maksimal 3 baris, baris bawah (`margin-top: auto`): avatar inisial 28 + nama penulis 13, dan teks "Selengkapnya" dengan panah.
- Satu tautan per kartu: tautan judul diperluas (`::after` menutup seluruh kartu). Tidak ada tautan bersarang, tidak ada tab stop ganda; elemen `aria-hidden` dengan tautan dihapus.
- Hover: border `--navy-200`, `--shadow-md`, naik 2 px, gambar zoom 1.03 (300 ms), judul `--navy-700`. `:focus-within` menampilkan cincin fokus pada kartu.

### 8.6 Grid berdasarkan jumlah item

1 item: kartu horizontal (media 7/12 di kiri, badan di kanan) pada ≥ 900 px. 2 item: dua kolom. ≥ 3 item: tiga kolom. Tablet: dua kolom. Mobile: satu kolom. Tinggi kartu sama per baris.

### 8.7 Badge, chip, tag, teknologi

- Badge status proyek memakai warna dari master (`project_statuses.color`), dipetakan ke pasangan latar/teks/garis yang lolos kontras, dengan titik 6 px + label. Tinggi 24, tidak interaktif.
- Chip tag (tautan ke topik): 28 px (32 px di layar sentuh), radius 999, latar `--surface-muted`, teks 13/500 `--text-secondary`, awalan `#` berwarna `--text-muted`; hover latar `--navy-50` teks `--navy-700`; area sentuh 44 px di pointer coarse.
- Chip teknologi (non-interaktif): 28 px, latar putih, border `--border`, teks 13/500.

### 8.8 Avatar

Foto bulat dengan `object-fit: cover`, atau inisial (latar `--navy-100`, teks `--navy-800` 600). Ukuran 28 (kartu), 40 (penulis artikel), 96 (profil). Tumpukan avatar tim maksimal 4 + "+N".

### 8.9 Alert dan toast

- Alert: ikon 18 + judul opsional + teks 14; radius 8; padding 12 × 16; border 1 px; varian sukses/error/peringatan/info sesuai token. `role="status"` untuk sukses/info, `role="alert"` untuk error.
- Toast (salin tautan/email): kanan bawah di desktop, tengah bawah di mobile; latar `--navy-900`, teks putih, tinggi minimal 44 px, hilang setelah 3 detik, `role="status"`.

### 8.10 Empty state

Tiga varian: koleksi kosong, filter tanpa hasil, dan pencarian tanpa hasil. Isi: ikon 24 px di lingkaran 48 px `--navy-50`, judul 18/600, deskripsi 15 `--text-secondary` (maks 48ch), dan aksi berukuran tombol standar (tautan ke koleksi lain, atau "Atur ulang"). Rata tengah di areanya dengan padding 48 px.

### 8.11 Pagination

Prev/next dengan ikon dan label (label disembunyikan di ≤ 700 px, tetap terbaca pembaca layar); nomor 40×40 (44×44 di layar sentuh), halaman aktif latar `--navy-800` teks putih dengan `aria-current="page"`; disabled sesuai 6.7. Di ≤ 700 px tampilkan prev/next + "Halaman 2 dari 5". Query filter tetap terbawa (perilaku saat ini).

### 8.12 Prose (isi Markdown)

- Heading memiliki `id` stabil dan unik (CommonMark bawaan Laravel — `HeadingPermalinkExtension` atau post-processing aman; tanpa dependency baru) dengan `scroll-margin-top` sesuai header.
- Paragraf 17/1.75, jarak antarparagraf 1.1em; tautan `--navy-600` bergaris bawah 1 px offset 3, hover `--navy-800`.
- Daftar dengan bullet `--navy-400`; kutipan dengan garis kiri 3 px `--navy-600`, latar `--navy-50`, teks 18 `--text-strong`, tanpa huruf miring.
- Kode inline: latar `--surface-muted`, radius 4, padding 2 × 6, 0.9em. Blok kode: latar `--navy-950`, teks `#E6EBF4`, radius 12, padding 20, 14 px monospace, gulir horizontal di dalam kotak.
- Tabel: lebar penuh di dalam wrapper yang bisa digulir horizontal, kepala `--surface-subtle`, 14 px, garis `--border`.
- Gambar: radius 12, keterangan dari judul Markdown (13 px `--text-muted`), dapat dibuka di viewer.
- `hr`: 1 px `--border` dengan jarak 48 px. Isi tetap dirender dengan `html_input => strip` dan `allow_unsafe_links => false`.

### 8.13 Daftar isi (`x-site.toc`)

Muncul bila isi memiliki ≥ 3 H2. Pada ≥ 1200 px: rail sticky di samping kolom baca dengan penanda bagian aktif (IntersectionObserver, `aria-current="location"`). Di bawahnya: blok `<details>` sebelum isi. Tautan menggulir dengan offset header.

### 8.14 Bagikan

Tombol sekunder "Salin tautan" (Clipboard API, fallback memilih teks) + toast. Tanpa skrip atau tombol berbagi pihak ketiga.

### 8.15 Banner pratinjau

Sticky di bawah header pada mode pratinjau: latar `--warning-bg`, garis `--warning-border`, ikon mata, teks `editor.preview_notice`, tinggi minimal 44.

### 8.16 Band CTA

Kotak `--navy-800` radius 16 di dalam container (padding 48 / 40 / 32 px): eyebrow `site.cta_label`, H2 `site.contact_heading`, teks `site.contact_desc` (`--text-inverse-muted`), tombol inverse "Mari berdiskusi". Tombol selebar penuh di mobile. Hanya di beranda.

### 8.17 Cetak (`print.css`)

Sembunyikan header, menu, footer navigasi, viewer, tombol kembali ke atas, bagikan, dan toolbar. Teks hitam di latar putih, URL tautan prose ditampilkan setelah teks, gambar/kode/tabel tidak terpotong antarhalaman (`break-inside: avoid`). Uji cetak satu artikel dan halaman Privasi.

## 9. Tahap 4 — Form tanpa validasi bawaan browser

1. Semua `<form>` publik — filter daftar (`index`), pencarian global, kontak, dan form publik lain yang ada — memakai atribut `novalidate`.
2. Hapus atribut yang memicu constraint validation: `required`, `minlength`, `pattern`, `min`, `max`. Ganti `required` dengan `aria-required="true"`. `maxlength` boleh tetap (batas ketik tanpa bubble). Pertahankan `type="email"` + `inputmode="email"` + `autocomplete="email"` untuk keyboard mobile, dan `type="search"` + `enterkeyhint="search"`.
3. Netralkan gaya bawaan: `:invalid`, `:user-invalid`, dan `:-moz-ui-invalid` tanpa bayangan/outline; sembunyikan `::-webkit-search-cancel-button` dan `::-webkit-search-decoration` (diganti tombol hapus kustom); autofill memakai `box-shadow: 0 0 0 1000px var(--surface) inset` dan `-webkit-text-fill-color: var(--text)` agar tidak berwarna kuning/biru.
4. Pesan validasi klien dirender Blade ke atribut data dari kunci bahasa yang **sama** dengan server (`validation.required`, `validation.email`, `validation.min.string`, `validation.max.string`, `site.contact_links`, `site.search_too_short`) dengan `:attribute` = label field. Teks klien identik dengan teks server dalam bahasa halaman.
5. Modul `resources/js/public/forms.js` memvalidasi saat submit (semua field), saat blur (field yang sudah disentuh), dan saat mengetik setelah field pernah error (error hilang begitu valid). Aturan meniru `ContactRequest`: nama wajib, ≤ 150; email wajib, format email, ≤ 254; subjek wajib, ≤ 200, tanpa baris baru; pesan wajib, 10–10.000 karakter, ≤ 5 tautan. Pencarian global minimal 2 karakter setelah trim; filter daftar ≤ 150.
6. Tampilan error: border `--error-text` dan ring error 3 px (20%) saat fokus; ikon alert-circle 16 + teks 13 `--error-text` di bawah field; `aria-invalid="true"` dan `aria-describedby` menunjuk id error (beserta hint/penghitung). Markup error klien sama dengan error server agar satu gaya.
7. Ringkasan error di atas form ketika submit gagal (klien maupun server): judul `site.error_summary` + daftar tautan ke field, `role="alert"`, `tabindex="-1"`, menerima fokus. Klik tautan memfokuskan field dengan offset header.
8. Tanpa JavaScript: karena `novalidate`, form tetap terkirim dan server menampilkan ringkasan + error per field yang sama.
9. Cegah submit ganda: setelah lolos validasi klien, tombol dinonaktifkan, spinner 16 px menggantikan ikon, label "Mengirim…", lebar tidak berubah. Pulihkan saat `pageshow` (bfcache) dan saat Turnstile gagal.
10. Penghitung karakter pesan: "0 / 10.000" (format angka mengikuti `document.documentElement.lang` lewat `Intl.NumberFormat`), berwarna peringatan pada ≥ 90%, dan diumumkan `aria-live="polite"` hanya mulai 90%.
11. Turnstile (bila aktif): widget rata kiri selebar form, teks status 13 px `--text-muted`, tombol coba lagi = tombol sekunder standar, error token memakai gaya error yang sama.
12. Label selalu terlihat; placeholder bukan pengganti label. Hint 13 px `--text-muted` di bawah label bila ada. Karena semua field kontak wajib, cukup catatan `site.required_fields` di atas form; field opsional (bila kelak ada) diberi "(opsional)".
13. Pengguna tidak boleh melihat bubble/tooltip validasi browser di bahasa mana pun, termasuk saat menekan Enter di field pencarian.
14. Honeypot (`website`) dan `form_token` tidak divalidasi di klien, tetap tersembunyi, dan perilakunya di server tidak berubah.

## 10. Tahap 5 — Popup media gambar dan video

### 10.1 Arsitektur dan pemicu

- Ganti `website/lightbox.blade.php` dan blok galeri di `app.js` dengan `website/media-viewer.blade.php` + `resources/js/public/media-viewer.js`.
- Pemicu (`x-site.media-trigger`) berupa tautan `<a href="{berkas asli atau URL video}">` yang dicegat JavaScript (progressive enhancement, `aria-haspopup="dialog"`), dengan atribut data: `data-media-type="image|video"`, `data-media-src`, `data-media-poster`, `data-media-provider="youtube|vimeo|file"`, `data-media-title`, dan `data-media-group`. URL embed dibangun server dari penyedia + ID tervalidasi; jangan pernah memasukkan URL mentah pengguna ke `src` iframe.
- Satu urutan per halaman konten: cover → video proyek (K1) → galeri → gambar di dalam prose (gambar prose dibungkus tombol pemicu lewat JavaScript sebagai progressive enhancement).
- Judul = alt/keterangan item; penghitung = posisi di urutan. Perbaiki fallback alt galeri di `show.blade.php` agar tidak bernomor berbeda dari penghitung (F4).

### 10.2 Tata letak desktop

- Layar penuh: `<dialog>` modal selebar `100vw` dan setinggi `100dvh` tanpa margin/padding/kartu; `::backdrop` `rgb(9 14 30 / .92)` + `backdrop-filter: blur(12px)`.
- Bar atas 64 px: kiri penghitung "2 / 4" (13/600 tabular, putih 80%) + judul (15/600 putih, satu baris dengan elipsis); kanan tombol ikon zoom (gambar), buka asli di tab baru (gambar), dan tutup. Tombol ikon bulat setinggi kontrol: latar putih 8%, garis putih 16%; hover 16% / 32%; fokus cincin putih.
- Stage di tengah, lebar `min(100vw - 176px, 1600px)`; tinggi = sisa viewport setelah bar atas dan area bawah (grid `auto 1fr auto`). Media **tidak pernah terpotong**: `max-width: 100%; max-height: 100%; width: auto; height: auto; object-fit: contain` di dalam wadah flex yang ukurannya pasti.
- Prev/next: tombol ikon bulat setinggi kontrol di tengah vertikal, 24 px dari tepi layar; disembunyikan bila hanya 1 item.
- Area bawah: keterangan (13 px putih 72%), petunjuk (12 px putih 56%; "← → untuk berpindah · Esc untuk menutup" hanya pada `(hover: hover) and (pointer: fine)`, "Geser untuk berpindah" pada pointer coarse), dan strip thumbnail (tombol 64×40, 70×44 di layar sentuh; gambar rasio 16:10, radius 6, jarak 8; aktif bercincin putih 2 px dan opacity 1, lainnya .55; scroll-snap; thumbnail aktif selalu terlihat). Strip disembunyikan bila hanya 1 item.
- Animasi buka: backdrop fade 200 ms + media skala .98 → 1; tutup kebalikannya; tanpa animasi bila reduced motion.

### 10.3 Tata letak mobile (≤ 700 px) dan landscape

- Bar atas 56 px (penghitung + tutup); stage selebar layar (`100vw`), media mengisi lebar; area bawah berisi tombol prev/next 44 + keterangan. Thumbnail disembunyikan.
- Geser kiri/kanan untuk berpindah; geser ke bawah > 80 px untuk menutup (media mengikuti jari dan opacity backdrop menurun).
- Landscape (tinggi ≤ 500 px): sembunyikan keterangan dan petunjuk agar media maksimal.
- Hormati `env(safe-area-inset-*)`.

### 10.4 Aksen transparan pada sisa ruang (wajib)

Ketika rasio media tidak sama dengan stage (letterbox/pillarbox), sisa ruang diisi versi kabur dan transparan dari media itu sendiri — tidak boleh blok hitam polos:

```css
.media-stage { position: relative; isolation: isolate; overflow: hidden; border-radius: 12px; }
.media-stage::before { /* lapisan ambient */
  content: ""; position: absolute; inset: -10%; z-index: -2;
  background: var(--media-ambient) center / cover no-repeat;
  filter: blur(48px) saturate(1.2) brightness(.7); opacity: .55; transform: scale(1.1);
}
.media-stage::after { /* kaca navy transparan */
  content: ""; position: absolute; inset: 0; z-index: -1;
  background: linear-gradient(180deg, rgb(13 18 36 / .35), rgb(13 18 36 / .6));
  box-shadow: inset 0 0 0 1px rgb(255 255 255 / .08);
}
.media-stage img, .media-stage video, .media-stage iframe {
  border-radius: 8px; box-shadow: 0 24px 64px -16px rgb(0 0 0 / .55);
}
```

`--media-ambient` diisi JavaScript per item (`url("…")` dari gambar atau poster; untuk embed tanpa poster pakai gradasi radial navy). Lapisan ambient berganti dengan crossfade 200 ms saat berpindah item.

### 10.5 Gambar transparan (PNG/WebP beralfa)

Setelah gambar dimuat, cek kanal alfa lewat canvas 32×32 (gambar same-origin). Bila ada piksel transparan, beri kelas `is-transparent`: matikan ambient dan tampilkan latar terang di belakang gambar (papan catur halus `#FFFFFF`/`#EEF2F8` 16 px dengan padding 24 px) agar logo/ikon gelap tetap terlihat.

### 10.6 Interaksi

- Keyboard: ← → berpindah, Home/End ke item pertama/terakhir, Esc menutup (Esc pertama mengembalikan zoom bila sedang diperbesar), Tab berputar di dalam dialog, Z untuk zoom.
- Mouse: klik backdrop di luar media menutup; klik ganda atau tombol zoom mengubah "pas layar" ↔ 2× (dibatasi ukuran asli); saat diperbesar gambar dapat digeser (pointer events, kursor grab) dan navigasi antaritem dinonaktifkan.
- Sentuh: geser, ketuk ganda untuk zoom, geser ke bawah untuk menutup.
- Muat item bersebelahan (prev/next) di latar belakang agar perpindahan instan.
- Scroll halaman terkunci selama viewer terbuka tanpa pergeseran layout; fokus kembali ke pemicu saat ditutup.

### 10.7 Video (sesuai K1)

- Kartu video di halaman (`x-site.video-card`): poster (cover proyek atau art merek — **tanpa** thumbnail dari server YouTube/Vimeo), gradasi gelap di bawah, label penyedia 12 px, judul, dan tombol pil "Putar video" setinggi kontrol dengan ikon play (seluruh poster juga dapat diklik).
- Di viewer: bingkai 16:9 (maks 1280 px) dengan ambient dari poster. Iframe dibuat hanya ketika item aktif: YouTube `https://www.youtube-nocookie.com/embed/{id}?autoplay=1&rel=0&modestbranding=1&playsinline=1`, Vimeo `https://player.vimeo.com/video/{id}?autoplay=1&dnt=1`; atribut `title`, `allow="autoplay; fullscreen; picture-in-picture; encrypted-media"`, `allowfullscreen`, `referrerpolicy="strict-origin-when-cross-origin"`. Saat berpindah item atau menutup, iframe dihapus (audio berhenti). Untuk berkas (K1 = B/C): `<video controls playsinline preload="metadata" poster>`, dijeda saat berpindah/menutup.
- Privasi: tidak ada request ke domain YouTube/Vimeo sebelum pengunjung menekan Putar (buktikan lewat log jaringan). Halaman privasi menambahkan paragraf ID/EN tentang penyedia video tersemat ketika fitur video aktif.
- Field admin (K1 = A): `video_url` opsional pada form proyek di `ResourceFields`, mengikuti `docs/ADMIN-UI-STANDARD.md`, dengan label dan hint ID/EN di `lang/{id,en}/fields.php`; perubahan tercatat audit lewat observer yang ada.
- Validasi URL (K1 = A), di form **dan** event `saving` model: host hanya `youtube.com`, `www.youtube.com`, `m.youtube.com`, `youtu.be`, `vimeo.com`, `www.vimeo.com`, `player.vimeo.com`; format `watch?v=`, `youtu.be/{id}`, `/shorts/{id}`, `/embed/{id}`, `vimeo.com/{id}`; ID YouTube `^[A-Za-z0-9_-]{11}$`, ID Vimeo `^\d{6,12}$`. Selain itu ditolak dengan pesan ID/EN. Baris Markdown dirender menjadi kartu video hanya bila lolos aturan yang sama; tautan lain tetap tautan biasa.

### 10.8 State

Memuat: skeleton berkilau halus (statis bila reduced motion) + teks `site.image_loading`. Gagal: ikon, pesan `site.image_error`, dan tombol "Coba lagi" standar. Penghitung dan judul selalu sinkron dengan item aktif.

### 10.9 Aksesibilitas viewer

Dialog berlabel judul item; live region mengumumkan "Gambar 2 dari 4" (`site.media_counter`); semua tombol berlabel; kontras kontrol di latar gelap ≥ 3:1; thumbnail berupa tombol dengan `aria-current`; tanpa JavaScript, pemicu tetap menaut ke berkas gambar asli.

### 10.10 Bingkai media di halaman

Cover detail dan media hero memakai `x-site.media-frame` (rasio 16:10, radius 16) dengan resep ambient yang sama versi terang (ambient opacity .45 di atas `--surface-muted`, tanpa gelap), sehingga gambar dengan rasio lain tidak terpotong dan tidak meninggalkan ruang kosong polos. Ikon "Perbesar" bergaya tombol ikon bulat setinggi kontrol (latar putih 92%, `--shadow-sm`) di kanan bawah — bagian dari tautan pemicu, bukan tombol terpisah — muncul saat hover/fokus dan selalu terlihat di perangkat sentuh. Thumbnail galeri di halaman: rasio 16:10, radius 12, kolom 4 / 3 / 2 (desktop/tablet/mobile); tile terakhir yang terlihat memberi overlay "+N" (`--navy-900` 60%, putih 18/600) bila item lebih dari 8.

## 11. Tahap 6 — Spesifikasi setiap menu dan halaman

### 11.1 Beranda (`/id`, `/en`)

1. **Hero:** latar gradasi `--navy-900` → `--navy-800` (135°) dengan pola grid halus (garis putih 4% setiap 48 px, memudar ke kanan bawah) dan cahaya radial `--navy-600` 30% di kanan atas. Tidak ada foto di belakang teks. Grid 12: teks 6 kolom + media 6 kolom (≥ 1025 px); tablet/mobile: teks lalu media.
   - Teks: eyebrow (`site.hero_label`) dengan garis 24 px, H1 dari `hero_title_{locale}`, lead dari `hero_desc_{locale}` (maks 560 px, putih 85%), tombol inverse "Jelajahi karya" + inverse-outline "Mari berdiskusi" (keduanya setinggi kontrol form — 40 px dengan mouse, 44 px di layar sentuh; mobile selebar penuh dan bertumpuk), catatan tagline 13 px.
   - Media: kartu "Sorotan proyek" (`site.work_spotlight`) berupa `media-frame` 16:10 radius 16, garis putih 12%, `--shadow-lg`, berisi cover proyek unggulan pertama; di bawahnya bar keterangan (kategori + judul + panah) yang menaut ke detail. Fallback tanpa cover: art merek (mark putih di gradasi navy).
   - Tinggi minimal `100svh - header` pada layar ≥ 1025 × 700 px; selain itu tinggi alami dengan padding 96 / 72 / 56 px. Konten di tengah vertikal; teks tidak pernah tumpang tindih dengan media.
2. **Pita jelajah** (Proyek, Artikel, Tentang): tiga tile 8.4, satu kolom di mobile.
3. **Proyek** (latar `--surface-subtle`): section heading + grid sesuai jumlah (8.6) + "Semua proyek". Isi sesuai K2.
4. **Artikel:** tampil hanya bila ada artikel terbit di locale; bila tidak ada, bagian disembunyikan seluruhnya (tanpa state kosong di beranda).
5. **Band CTA** (8.16).

### 11.2 Tentang (`/about`)

Pita judul (breadcrumb, eyebrow "{nama situs} / Tentang", H1, lead tagline). Dua kolom 8/4: prose CMS + kartu identitas (gradasi navy, mark putih 112 px, nama situs, tagline) yang sticky di desktop. Tile "Jelajahi" Proyek dan Artikel (8.4). Daftar isi bila ≥ 3 H2.

### 11.3 Proyek — daftar (`/projects`)

- Pita judul: breadcrumb, eyebrow, H1 "Proyek", deskripsi `site.projects_intro`.
- Toolbar (kartu putih, border, radius 12, padding 16, `--shadow-xs`): field cari (ikon kiri, tombol hapus saat terisi), select kategori, tombol primer "Cari" — satu baris sejajar pada ≥ 900 px; di ≤ 700 px field cari selebar penuh lalu select + tombol.
- Bar hasil: "6 proyek" (`trans_choice`), chip filter aktif (kata kunci, kategori, tag) dengan tombol hapus per chip, dan tautan "Atur ulang".
- Grid kartu + pagination.
- Koleksi sama sekali kosong (tanpa filter): sembunyikan toolbar dan bar hasil, tampilkan empty state "koleksi kosong" dengan tautan ke koleksi lain. Filter tanpa hasil: toolbar tetap, empty state "tanpa hasil" dengan tombol "Atur ulang".

### 11.4 Detail proyek (`/projects/{slug}`)

- Header: breadcrumb (Beranda / Proyek / Judul), eyebrow kategori, H1, lead (ringkasan), baris meta (badge status berwarna master, tanggal terbit, tumpukan avatar tim), aksi "Lihat proyek" (primer, bila `demo_url`) dan "Repository" (sekunder, bila ada) — keduanya ukuran tombol standar, ikon eksternal, `rel="noopener noreferrer"`.
- Media: cover dalam `media-frame` (klik → viewer) dengan ikon "Perbesar"; di bawahnya strip galeri (10.10). Video proyek (K1) menjadi media pertama dengan badge play.
- Isi: prose (8.12), daftar isi bila ≥ 3 H2, chip tag, tombol bagikan.
- Sidebar 4 kolom (sticky di bawah header bila tingginya muat viewport): kartu "Detail proyek" (status, kategori, tanggal, chip teknologi, tim dengan avatar dan tautan profil bila tersedia), lalu "Proyek lainnya" (3 item: thumbnail 72×45 rasio 16:10, kategori, judul) dan "Semua proyek". Di ≤ 900 px sidebar turun setelah isi.
- Tanpa cover/galeri/teknologi/tim: elemen terkait tidak dirender dan tata letak tetap seimbang.

### 11.5 Artikel — daftar (`/blog`)

Sama dengan 11.3 dengan kata benda "artikel" dan ikon buku.

### 11.6 Detail artikel (`/blog/{slug}`)

- Kolom baca 760 px di tengah. Header: breadcrumb, eyebrow kategori, H1, lead, baris penulis (avatar 40, nama → profil bila tersedia, tanggal, waktu baca `site.reading_time` dari jumlah kata ÷ 200, dihitung server), tombol bagikan.
- Cover 16:10 dalam `media-frame` (klik → viewer).
- Daftar isi (8.13): rail sticky di kanan kolom baca pada ≥ 1200 px; `<details>` sebelum isi pada layar lebih kecil.
- Setelah isi: chip tag, bagikan, kartu penulis (avatar, nama, cuplikan bio, tautan profil bila tersedia), dan "Artikel terkait" (maks 3: kategori sama lebih dulu, lalu terbaru; terbit, locale sama, bukan dirinya, parent aktif) — query baru di `SiteController::show` dengan test tidak bocor.

### 11.7 Layanan dan halaman kustom (`/{slug}`, contoh `/id/layanan`, `/en/services`)

`page.blade.php` untuk semua halaman kustom: pita judul (breadcrumb Beranda / Judul, eyebrow nama situs, H1), lalu 8/4: prose + aside sticky ("Jelajahi": Tentang, Proyek, Artikel, Kontak dengan ikon; kartu ajakan `--navy-50` berisi `site.contact_desc` dan tombol "Mari berdiskusi"). Isi pendek tetap seimbang berkat sticky footer dan aside. Isi kosong: empty state `site.page_empty` + tautan beranda. Daftar isi bila ≥ 3 H2.

### 11.8 Privasi (`/privacy`)

Template 11.7 + daftar isi. Paragraf tambahan analytics, Turnstile, dan video (K1) memakai gaya prose yang sama.

### 11.9 Kontak (`/contact`)

- ≥ 900 px: 5/12 info + 7/12 kartu form; mobile bertumpuk (info lalu form).
- Info: eyebrow, H1 (`site.contact_heading`), deskripsi, daftar metode kontak: email (kotak ikon 40 px `--navy-50`, label, `mailto:`, tombol ikon salin + toast) dan akun sosial yang terisi (ikon + nama). Tanpa janji waktu respons atau alamat fiktif.
- Kartu form (putih, border, radius 16, padding 32 / 24, `--shadow-sm`): judul `site.contact_form_title`, deskripsi, catatan wajib, ringkasan error, field (nama/email dua kolom pada ≥ 700 px; subjek; pesan + penghitung), Turnstile, tombol kirim (primer; selebar penuh di mobile), catatan privasi + tautan.
- Sukses (`session('success')`): isi kartu diganti panel sukses (ikon cek dalam lingkaran `--success-bg` 48 px, judul `site.sent_title`, teks `site.sent`, tombol sekunder "Kirim pesan lain" ke `/contact`).
- Error tingkat form (`form`, `form_token`, `website`, throttle): alert error di atas kartu, `role="alert"`.

### 11.10 Pencarian (`/search`)

- Pita judul + field cari setinggi kontrol (ikon, tombol hapus, tombol "Cari") + filter jenis segmented (K3).
- Ringkasan: "5 hasil untuk “pos”" + jumlah per jenis.
- Kartu hasil dengan badge jenis (Artikel/Proyek). Kata kunci disorot `<mark>` (`--navy-100`) di judul dan ringkasan: escape dulu, tidak peka huruf besar/kecil, aman XSS.
- State: awal tanpa kata kunci (tile Proyek/Artikel), terlalu pendek (error field kustom, tanpa bubble), tanpa hasil (empty state + saran), dan berhasil (grid + pagination).

### 11.11 Topik (`/tags/{slug}`)

Pita judul (eyebrow "Topik", H1 "#Label", ringkasan "3 proyek · 0 artikel"). Bagian hanya tampil bila berisi: "Proyek (3)" lalu "Artikel (n)", masing-masing dengan pagination sendiri (`projects_page`/`posts_page` tetap). Bila keduanya kosong: satu empty state.

### 11.12 Kontributor (`/authors/{id}`)

Kartu profil: avatar 96 (foto atau inisial), nama (H1), bio bila ada, tautan website/GitHub/LinkedIn sebagai tombol ikon berlabel, ringkasan jumlah. Bagian Proyek/Artikel hanya tampil bila berisi, dengan pagination terpisah. Aturan profil publik (`PublicProfiles`) tidak berubah.

### 11.13 Pratinjau editor (`/{locale}/preview/{kind}/{translation}`)

Template sama dengan halaman publik + banner pratinjau (8.15). Header `noindex`/private tetap.

### 11.14 Halaman error dan pemeliharaan (403, 404, 419, 429, 500, 503)

- Tetap bebas database: tanpa pengaturan, navigasi terkelola, atau query. Tautan statis berbasis locale: Beranda, Proyek, Kontak.
- Tata letak: header minimal (logo + "Kembali ke beranda"), isi dua kolom (art kode status dengan garis navy halus; eyebrow, H1, deskripsi, aksi primer "Kembali ke beranda" + aksi sekunder sesuai kode), footer kecil. Kontrol 40 px (44 px di layar sentuh lewat media query yang sama), warna token (literal di `styles.blade.php`).
- 503 tetap menampilkan pesan pemeliharaan dari pengaturan. Lengkapi string ID/EN yang belum ada untuk setiap kode.

### 11.15 Tautan RSS dan feed

Tautan RSS di footer memakai ikon RSS dan `type="application/rss+xml"`. Jangan menambah XSLT (dukungan browser sedang dihentikan). Jangan mengubah data navigasi; bila RSS di footer dirasa membingungkan pengunjung, catat saran di laporan agar pemilik memutuskan lewat menu Navigasi admin.

## 12. Responsif

- Breakpoint: ≤ 700 (mobile), 701–1024 (tablet, header ringkas), 1025–1279 (desktop kecil), ≥ 1280 (desktop), ≥ 1920 (lebar: container tetap 1280, band latar selebar layar). Tipografi, gutter, dan padding section berganti di 700 dan 1024; tata letak komponen boleh memakai 900 dan 1200 seperti disebut di bagian terkait.
- Ukuran uji: 360×740, 390×844, 768×1024, 1024×768, 1280×800, 1440×900, 1920×1080, dan landscape 844×390 (menu dan viewer).
- Tanpa scroll horizontal; tanpa teks terpotong kecuali clamp yang disengaja; tabel dan blok kode bergulir di dalam kotaknya; URL panjang dibungkus.
- Di layar sentuh target ≥ 44 px dengan jarak antartarget ≥ 8 px; dengan mouse kontrol 40 px (WCAG 2.2 AA mensyaratkan minimal 24 px). Safe area iOS dihormati untuk header sticky, viewer, dan tombol kembali ke atas.

## 13. Aksesibilitas (WCAG 2.2 AA)

- Kontras mengikuti tabel 6.2; komponen UI ≥ 3:1.
- Landmark `header`, `nav` berlabel, `main`, `aside`, `footer`; satu H1; urutan heading tanpa loncatan.
- Skip link; urutan Tab logis; perangkap fokus hanya pada dialog/menu yang memang modal.
- `aria-current` (navigasi, pagination, bahasa, daftar isi), `aria-expanded`/`aria-controls` (menu, daftar isi), live region (penghitung karakter, toast, viewer).
- Reflow 320 px dan zoom 200% tanpa kehilangan isi; text spacing tidak memotong teks.
- Informasi tidak hanya lewat warna atau tooltip. `lang` benar pada `<html>` dan pada tautan bahasa.

## 14. Performa

- Tanpa library baru. Anggaran: JS publik ≤ 15 KB gzip (di luar Turnstile), CSS publik ≤ 30 KB gzip; laporkan angka aktual dari build.
- LCP: media hero/cover memakai `fetchpriority="high"` dan tidak lazy. CLS < 0,1. Tidak ada pergeseran layout saat header berubah status, menu dibuka, viewer dibuka, atau font dimuat.
- Pakai IntersectionObserver/ResizeObserver, bukan listener scroll; listener yang tersisa `passive`. Viewer hanya memuat item bersebelahan.

## 15. Bahasa dan string

Tambahkan kunci di `lang/id/site.php` dan `lang/en/site.php` (nama boleh disesuaikan, isi wajib ada di kedua bahasa). Pakai `trans_choice` untuk jumlah (EN tunggal/jamak).

| Kunci | ID | EN |
|---|---|---|
| `breadcrumb` | Jejak navigasi | Breadcrumb |
| `search_open` | Buka pencarian | Open search |
| `menu_close` | Tutup | Close |
| `back_to_top` | Kembali ke atas | Back to top |
| `reading_time` | :minutes menit baca | :minutes min read |
| `share` / `copy_link` / `link_copied` | Bagikan / Salin tautan / Tautan disalin | Share / Copy link / Link copied |
| `copy_email` / `email_copied` | Salin email / Email disalin | Copy email / Email copied |
| `toc` | Daftar isi | On this page |
| `related_articles` | Artikel terkait | Related articles |
| `type_filter` / `type_all` | Jenis konten / Semua | Content type / All |
| `results_for` | :count hasil untuk “:term” | :count results for “:term” |
| `count_projects` / `count_posts` | :count proyek / :count artikel | 1 project\|:count projects / 1 article\|:count articles |
| `active_filters` / `remove_filter` | Filter aktif / Hapus filter :label | Active filters / Remove filter :label |
| `clear_search` | Hapus kata kunci | Clear search |
| `error_summary` | Periksa kembali isian berikut | Please check the following |
| `sending` | Mengirim… | Sending… |
| `sent_title` / `send_another` | Pesan terkirim / Kirim pesan lain | Message sent / Send another message |
| `characters` | :count / :max karakter | :count / :max characters |
| `page_of` | Halaman :current dari :last | Page :current of :last |
| `media_counter` | :current dari :total | :current of :total |
| `media_hint_keyboard` / `media_hint_touch` | ← → untuk berpindah · Esc untuk menutup / Geser untuk berpindah | ← → to navigate · Esc to close / Swipe to navigate |
| `zoom_in` / `zoom_out` / `open_original` / `retry` | Perbesar / Perkecil / Buka gambar asli / Coba lagi | Zoom in / Zoom out / Open original image / Try again |
| `play_video` / `video` | Putar video / Video | Play video / Video |
| `video_privacy_title` / `video_privacy` | (paragraf privasi video tersemat) | (embedded video privacy paragraph) |

Pakai ulang kunci yang sudah ada namun belum terpakai bila cocok: `work_spotlight`, `ideas_to_work`, `discover_heading`, `discover_desc`. Kunci yang tidak lagi dipakai boleh dihapus dari kedua bahasa sekaligus.

## 16. Test yang wajib ditambah atau diperbarui

Feature (SQLite `:memory:`):

1. Form publik (kontak, pencarian, filter daftar) memiliki `novalidate`, tidak memiliki `required`/`minlength`/`pattern`, dan memakai `aria-required`.
2. Error server kontak: ringkasan error dengan tautan ke field, `aria-invalid`, `aria-describedby`; panel sukses setelah kirim; teks ID dan EN.
3. Pencarian: filter `type` (K3) tervalidasi (nilai lain ditolak atau diabaikan dengan aman), jumlah per jenis benar, sorotan aman XSS (kata kunci `<script>` ter-escape), konten draft/terjadwal/bahasa lain/parent di Sampah tidak muncul.
4. Beranda: pengisian slot K2 tanpa duplikat dan tanpa bocor; bagian Artikel tersembunyi bila kosong.
5. Artikel terkait: hanya terbit, locale sama, bukan dirinya, parent aktif.
6. Video (K1 = A): whitelist host/format, penolakan URL lain di form dan model, kartu video dirender dengan URL embed buatan server, iframe mentah di Markdown tetap dibuang, paragraf privasi muncul saat fitur aktif.
7. Renderer: id heading stabil, unik, aman; daftar isi hanya muncul bila ≥ 3 H2.
8. Breadcrumb terlihat sama dengan JSON-LD; satu H1 per halaman pada semua jenis halaman.
9. Validasi kontras `public_primary_color` di `SiteSettings`.
10. Test lama tetap lulus. Perbarui test yang memeriksa markup lama hanya bila perilakunya memang berubah, dengan alasan di pesan commit. Jangan melemahkan test SEO, tidak bocor, keamanan, atau paritas bahasa.

JavaScript (`node --test`, tanpa library DOM baru): aturan validasi form, parser URL video, perhitungan indeks viewer (wrap, Home/End), dan format penghitung karakter per locale.

## 17. Verifikasi dan bukti

Perintah wajib (catat hasil sebelum dan sesudah):

```bash
composer validate --strict
vendor/bin/pint --test
test ! -f bootstrap/cache/config.php && php artisan test
npm run test:ui
npm run build
git diff --check
```

Jalankan `vendor/bin/pint` sebelum `--test` bila perlu. Build memakai Node ≥ 22.12.

Matriks QA browser (server QA, ID **dan** EN, semua ukuran di bagian 12):

| Halaman | Variasi wajib |
|---|---|
| Beranda | 0/1/2/3 unggulan, tanpa artikel, dengan artikel |
| Tentang, Privasi, Layanan/Services, halaman kustom pendek | isi panjang (daftar isi), isi pendek, isi kosong |
| Proyek & Artikel (daftar) | bawaan, kata kunci, kategori, tag, tanpa hasil, koleksi kosong, halaman 2 |
| Detail proyek (semua 6 + fixture) | lengkap, tanpa cover/galeri/teknologi/tim, judul dan teknologi panjang, galeri campuran rasio + PNG transparan, video |
| Detail artikel (fixture) | panjang (H2/H3, kode, tabel, gambar, video), tanpa cover |
| Pencarian | awal, terlalu pendek, hasil, tanpa hasil, filter jenis, kata kunci `<script>` |
| Topik, Kontributor | berisi keduanya, hanya proyek, dengan/tanpa avatar dan bio |
| Kontak | awal, error klien, error server (JavaScript dimatikan), error tingkat form, sukses, Turnstile dengan kunci uji Cloudflare (QA saja) |
| Error | 404, 419, 429, 500, 503 (pemeliharaan diaktifkan di QA saja) |
| Pratinjau | artikel/proyek/halaman draft (akun QA) |

Pemeriksaan otomatis per kombinasi URL × ukuran (skrip JavaScript di browser, simpan hasil JSON):

- `document.documentElement.scrollWidth <= innerWidth` (tanpa overflow horizontal).
- Tepi kiri dan kanan container header, konten, dan footer identik (± 1 px).
- Dengan mouse, semua tombol (termasuk thumbnail viewer dan tombol hapus kata kunci), input, select, item pagination, toggle, dan tombol ikon memiliki tinggi computed 40 px, segmen dalam 32 px, chip 28 px. Pada ≤ 700 px atau emulasi sentuh nilainya 44 / 36 / 32 px. Badge 24 px, textarea ≥ 112 px, widget Turnstile mengikuti ukuran Cloudflare. Tidak ada pengecualian lain. Uji juga lebar tablet (768 dan 1024 px) dengan emulasi sentuh.
- Tidak ada teks di bawah 12 px; tepat satu H1; tidak ada error konsol; semua `<img>` memiliki atribut `alt`.

Interaksi yang wajib dibuktikan:

- Menu: buka, tutup, Escape, klik di luar, klik tautan, resize, Tab tidak masuk menu tertutup, tanpa kedipan saat memuat (screenshot tepat setelah navigasi di 375 px).
- Header sticky dan bayangan saat digulir; mode ringkas otomatis dengan 8 item navigasi.
- Bahasa: berpindah ke terjemahan yang benar; bahasa tanpa terjemahan nonaktif dan berpenjelasan.
- Pencarian, filter, chip hapus filter, dan pagination mempertahankan query.
- Viewer: buka via klik dan Enter; panah, Home/End; geser dan geser-ke-bawah (emulasi sentuh); zoom dan geser saat zoom; thumbnail; gambar gagal; PNG transparan; ambient pada gambar portrait, landscape, dan persegi; penghitung = judul; fokus kembali ke pemicu.
- Video: log jaringan membuktikan **tidak ada** request ke YouTube/Vimeo sebelum Putar; iframe dibuat setelah Putar; audio berhenti saat berpindah/menutup.
- Form kontak: submit kosong → ringkasan error + fokus, error saat blur, error hilang saat diperbaiki, tidak ada submit ganda, **tidak ada bubble browser** di Chrome, Safari/WebKit, dan Firefox bila tersedia.
- Salin tautan/email + toast, tombol kembali ke atas, daftar isi menggulir dengan offset header.

Bukti:

- Screenshot **sesudah** untuk set yang sama dengan "sebelum" ke `storage/app/private/public-ui-qa/after/`, ditinjau berdampingan.
- Lighthouse mobile (bila tersedia di browser) untuk beranda, detail proyek, detail artikel, dan kontak: target Accessibility 100, Best Practices ≥ 95, SEO 100, Performance ≥ 90 pada build lokal. Bila Lighthouse tidak tersedia, tulis apa adanya.
- Catat secara jujur apa yang tidak dapat diverifikasi (perangkat fisik iOS/Android, gestur nyata, pemutaran video tanpa internet, SMTP).

## 18. Dokumentasi

- Tulis ulang `docs/standards/ui/public-design-tokens.md`: token warna/tipografi/ruang, tabel kontrol 40 / 44 px beserta pengecualian, breakpoint, aturan komponen, dan daftar keputusan lama yang diganti.
- Tambahkan bagian "Redesign enterprise navy — {tanggal}" di `docs/FRONTEND-REDESIGN.md`: keputusan, pengukuran, matriks QA, bukti, dan batas.
- Perbarui `docs/PROGRESS.md` (ringkasan + angka verifikasi), `docs/SPEC.md` (keputusan K1–K4 dan dampaknya), `docs/BRAND.md` (skala navy), dan `docs/architecture/README.md` (modul JS publik, komponen Blade, renderer, video).

## 19. Commit

Conventional Commits terpisah per tahap, tanpa push. Contoh urutan:

1. `fix(site): rename layout container to avoid Tailwind utility collision`
2. `feat(site): navy design tokens and base styles`
3. `feat(site): uniform control height (40px pointer, 44px touch) and shared Blade components`
4. `feat(site): sticky header, mobile menu without load flash, and footer`
5. `feat(site): cards, list pages, empty states, and pagination`
6. `feat(site): detail pages, prose, breadcrumbs, and table of contents`
7. `feat(site): custom form validation without native browser bubbles`
8. `feat(site): full-screen media viewer with ambient backdrop`
9. `feat(site): project video embeds with privacy facade` (sesuai K1)
10. `feat(site): search type filter, related articles, and home slots` (sesuai K2/K3)
11. `style(errors): align public error pages with navy tokens`
12. `docs: public UI enterprise standard and verification`

Setiap pesan commit diakhiri baris atribusi yang diminta sesi. Jangan commit berkas QA, screenshot, atau berkas tak terlacak milik pemilik.

## 20. Larangan desain

- Tidak ada carousel otomatis, parallax, animasi berulang, atau efek yang mengganggu baca.
- Tidak ada teks di atas foto ramai tanpa lapisan kontras; tidak ada teks bergradasi; glassmorphism hanya untuk header sticky dan viewer.
- Tidak ada bayangan tebal, border ganda, atau panel bertumpuk.
- Tidak ada lebih dari dua keluarga font, teks panjang berhuruf kapital, paragraf panjang rata tengah, atau teks di bawah 12 px.
- Tidak ada emoji sebagai ikon, placeholder sebagai label, tombol submit yang dinonaktifkan sebelum pengguna berinteraksi, atau informasi penting hanya di tooltip.
- Tidak ada tinggi tetap yang memotong teks, dan tidak ada clamp judul lebih dari 2 baris.
- Tidak ada warna di luar token, ukuran kontrol di luar token `--control-h` (kecuali chip/badge), atau gaya kontrol yang ditulis ulang di view.

## 21. Definition of Done

- [ ] F1–F16 tuntas dengan bukti.
- [ ] Keputusan K1–K4 tercatat dan diterapkan.
- [ ] Semua tombol dan kontrol form setinggi `--control-h` (40 px dengan mouse, 44 px di layar sentuh) di semua halaman, bahasa, dan ukuran; pengecualian hanya chip dan badge.
- [ ] Tidak ada bubble/validasi bawaan browser; validasi klien dan server tampil identik dalam bahasa halaman.
- [ ] Viewer gambar/video layar penuh, media tidak terpotong, aksen transparan pada sisa ruang, PNG transparan terlihat, video tanpa request pihak ketiga sebelum Putar.
- [ ] Header sticky tanpa kedipan menu; footer selalu di dasar; tepi container identik di semua lebar.
- [ ] Semua halaman di bagian 11 rapi pada ID/EN dan semua ukuran uji, tanpa overflow horizontal.
- [ ] Tidak ada konten draft/terjadwal/bahasa lain yang bocor; SEO tetap utuh.
- [ ] Composer strict, Pint, test aplikasi (jumlah ≥ baseline + test baru), test JS, build, dan `git diff --check` lulus.
- [ ] Dokumentasi diperbarui; commit terpisah per tahap; tidak ada push.

## 22. Format laporan akhir

1. Ringkasan perubahan per halaman/menu (bagian 11), dalam bahasa yang mudah dipahami pemilik.
2. Tabel F1–F16: status dan bukti (angka terukur, path screenshot).
3. Keputusan K1–K4 yang dipakai.
4. Tabel pengukuran: tinggi kontrol, tepi container per lebar, kontras token, ukuran bundle JS/CSS (gzip), dan hasil Lighthouse bila ada.
5. Angka verifikasi sebelum → sesudah (test, assertion, test JS, build).
6. Daftar commit.
7. Yang belum diverifikasi dan alasannya, serta saran tindak lanjut untuk pemilik (misalnya tautan RSS di footer).
