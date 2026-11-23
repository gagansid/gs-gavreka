# Redesign website publik — 1 November 2026

Catatan di bawah menyimpan riwayat iterasi. Standar yang berlaku sekarang adalah [sistem ukuran publik](standards/ui/public-design-tokens.md) dan revisi 4 November 2026 di akhir dokumen.

## Cakupan

Beranda `/id` dan `/en`, header/footer bersama, kartu proyek/tulisan, daftar dan pencarian, kontak, serta gaya halaman artikel/proyek, profil, dan halaman informasi. Laravel + Blade + Filament dipertahankan. Tidak ada dependency frontend baru atau deploy.

## Desain

- Palet admin: primary `#2d4282`, navy `#1b2a55`, body `#f5f7fb`, teks `#1e2633`, border `#e6e7eb`. Pengaturan `public_primary_color` tetap independen dari tema admin.
- Border 1px, radius kontrol 6px/kartu 8px, bayangan ringan. Font sistem dengan keluarga sans-serif; tidak menambahkan unduhan font eksternal.
- Kontrol publik berukuran lebih lapang daripada kontrol admin, layout berjarak, lebar maksimal 1200px, artikel maksimal 820px.
- Hero menampilkan proyek pertama dari koleksi terbit yang sudah disediakan controller; fallback identitas jika koleksi kosong. Tidak menambahkan klaim bisnis, statistik, klien, atau testimoni fiktif.
- Komponen `x-site.icon` memakai SVG stroke 1.5, tanpa fill, dekoratif untuk pembaca layar. Logo asli tetap dipertahankan.
- Menu mobile memakai `aria-expanded`, Escape mengembalikan fokus, dan navigasi tetap terbuka jika JavaScript tidak tersedia. CSS mematuhi prefers-reduced-motion.
- Seluruh label baru Indonesia/Inggris. Form kontak mempertahankan validasi server, CSRF, honeypot, throttling; label error terhubung ke field. Pencarian memiliki reset dan pesan hasil kosong.

## Verifikasi

- `composer validate --strict`: lulus.
- `vendor/bin/pint --test`: lulus.
- `vendor/bin/phpunit`: 53 test / 385 assertion lulus setelah isolasi konfigurasi diperbaiki.
- `npm run test:ui`: 3 test sidebar admin lulus (bukan pengujian menu publik).
- Vite build lulus dengan Node 22 melalui `npx --yes --package=node@22 -- node node_modules/vite/bin/vite.js build`. Node bawaan shell adalah 20.18, di bawah persyaratan proyek.
- Browser nyata: beranda desktop 1440×1000; mobile ID/EN 390×844; menu buka/tutup dan Escape; pergantian bahasa; pencarian tanpa hasil dan reset; kontak pada 320×812 tanpa overflow horizontal.
- Pemeriksaan visual setelah insiden hanya memverifikasi tampilan tanpa konten. Tampilan sorotan/kartu dengan data terbit belum diverifikasi ulang secara visual. Alur publik dengan data fixture tetap tercakup test aplikasi.

## Insiden database lokal — belum dipulihkan

Pada pemeriksaan awal, perintah `DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= APP_ENV=testing php artisan test` tetap memuat `bootstrap/cache/config.php`. Cache tersebut menetapkan environment lokal dan database SQLite instalasi, sehingga RefreshDatabase mengosongkan database lokal. Insiden ini terjadi saat pengerjaan redesign; perubahan UI sendiri tidak melakukan mutasi database.

Pemeriksaan read-only sesudahnya menemukan tabel users, projects, project_translations, posts, settings, activity_log, dan contact_messages kosong. Salinan kondisi sesudah insiden disimpan secara lokal di `storage/app/private/frontend-incident/database-after-test.sqlite` (diabaikan Git). Berkas `storage/qa/qa.sqlite` berisi data QA dan tidak dipakai sebagai pengganti data asli. Cadangan asli belum ditemukan; pengguna sudah diberi tahu dan ditanya lokasi cadangan. Tidak ada pembuatan ulang akun, penggantian APP_KEY, atau reseed database lokal.

Pengaman yang ditambahkan:

1. PHPUnit memaksa environment testing, SQLite `:memory:`, DB_URL kosong, dan path cache konfigurasi testing terpisah.
2. TestCase memeriksa konfigurasi efektif dan melempar exception sebelum RefreshDatabase jika environment/koneksi tidak sesuai.
3. Skrip Composer test tidak lagi menghapus cache konfigurasi instalasi lokal.
4. Preflight mengonfirmasi koneksi in-memory sebelum pengujian ulang. SHA-256 database lokal sebelum dan sesudah pengujian ulang sama.

Pemulihan data lokal masih memerlukan cadangan asli. Jangan menganggap test yang lulus berarti insiden telah terselesaikan.

## Revisi proporsi dan galeri — 1 November 2026

- Header desktop 68px/mobile 64px; pilihan bahasa memakai bendera Indonesia/UK dengan latar aktif halus, tanpa checkbox. Semantik tetap tautan navigasi.
- Kontrol input/select/button memakai tinggi 40px desktop, 44px mobile, radius token 6px. Textarea tetap multiline (112px) dengan radius sama.
- Form kontak lebih ringkas; nama/email sejajar di desktop dan bertumpuk pada mobile. Heading, toolbar pencarian, kartu proyek, dan jarak antarbagian dipadatkan. Footer memakai teks 13–16px.
- Halaman informasi memakai heading terpisah, kolom baca, dan navigasi lanjutan. Isi CMS tetap dipertahankan.
- Cover dan galeri detail membuka native dialog, mendukung sebelumnya/berikutnya, tombol panah, Escape, fokus kembali ke pemicu, error gambar, dan geser sentuh.
- Verifikasi browser 1280px dan 390px: form ID/EN, About dengan konten nyata, daftar proyek, serta modal berisi empat gambar. Tinggi input/select/button diukur sama-sama 40px di desktop dan input/button 44px di mobile, radius 6px; tidak ada overflow horizontal pada kontak mobile. Navigasi gambar, Escape, dan pengembalian fokus terverifikasi. Gesture sentuh pada perangkat fisik belum diuji.
- Composer strict, Pint, 53 test/385 assertion SQLite in-memory, 3 test JS admin, dan build Node 22 lulus. Preflight koneksi in-memory dilakukan sebelum test.
- Sesuai arahan pengguna, upaya pemulihan database dari insiden sebelumnya dihentikan; tidak ada pemulihan/reseed pada revisi UI ini.

Revisi lanjutan: menu desktop aktif memakai garis bawah tipis; panah select diposisikan 12px dari kanan. Detail proyek memakai header status, baris teknologi berupa chip, tautan opsional, dan anggota tim. Tag dibuat lebih ringkas. Browser memverifikasi tampilan akhir header dan detail proyek dengan data yang tersedia.

## Adaptasi referensi BromoBali — 3 November 2026

- Website publik menggunakan Montserrat (heading) dan Inter (body), dimuat melalui Google Fonts dengan display=swap dan fallback sans-serif. Pemuatan font memerlukan jaringan ke Google Fonts.
- Hero menjadi visual lebar dengan overlay navy, cover proyek pertama yang sudah terbit, atau fallback mark Gavreka. Data hero bilingual dan CTA lama dipertahankan.
- Heading desktop 48/30/20px, deskripsi hero 18/28px, section 80–96px, kartu lebih lapang, language switch pill, CTA dan footer diperbarui melalui selector `.public-site`.
- Kontrol publik 48px, CTA hero minimal 58px; token shared/admin tidak diubah. Tema admin hasil build tetap memiliki hash yang sama.
- Composer strict, Pint, tiga test JS dan Vite build Node 22 lulus. Preflight testing/sqlite/:memory:/URL kosong lulus; TestCase juga memeriksa konfigurasi efektif sebelum RefreshDatabase.
- Pemeriksaan referensi desktop 1280px dilakukan lewat browser pada percakapan ini. Pemeriksaan referensi mobile, screenshot hasil implementasi pada 390/768/1280/1440px, pemuatan font aktual, serta pemeriksaan visual seluruh halaman ID/EN belum dilakukan. Jangan menganggap kesesuaian visual sudah tervalidasi.
- Tidak melakukan migrasi, seed, perubahan pengaturan database, push, atau deploy. Perubahan pengguna sebelumnya dipertahankan pada branch codex/public-frontend-redesign.

### Verifikasi browser dan penyempurnaan — 3 November 2026

- Ditemukan `public/hot` usang menunjuk Vite IPv6 port 5173 tanpa proses aktif. Penanda dipindahkan ke `/tmp/gavreka-stale-vite-hot-20261103`; localhost kini menggunakan manifest build, tanpa mengubah konfigurasi atau database instalasi.
- Referensi mobile diperiksa pada 390px: H1 30px/37.5px dan H2 24px/32px. Ukuran publik disesuaikan; overlay hero diperkuat agar gambar proyek tidak mengganggu teks.
- Memperbaiki selector deskripsi hero yang sebelumnya membuat deskripsi kontak putih. Selector warna putih kini hanya berlaku di dalam `.hero`; warna kontak terukur rgb(98,109,125).
- Browser: 18 URL ID/EN × 4 lebar (390, 768, 1280, 1440), total 72 pemeriksaan heading dan lebar dokumen tanpa overflow horizontal. Meliputi beranda, About, daftar proyek/blog, kontak, privasi, detail Gagans Platform, tag Next.js, dan profil kontributor yang tersedia.
- Screenshot ditinjau untuk beranda desktop/mobile, daftar proyek desktop, kontak/detail proyek mobile, serta About tablet. Montserrat dan Inter terlihat pada tampilan dan computed font-family sesuai. Ketergantungan jaringan Google Fonts masih berlaku.
- Interaksi browser: menu buka/tutup dengan Escape, galeri 1/4 → 2/4 dan Escape, serta pencarian kosong sukses. Form kontak tidak dikirim agar tidak membuat data uji pada instalasi.
- Detail artikel belum diperiksa secara visual karena tidak ada artikel terbit. Pagination multihalaman dan gesture pada perangkat fisik belum diuji ulang. Tidak menambahkan data demo.
- Composer strict, Pint, build Vite Node 22 dan 3 test JavaScript lulus. PHPUnit: 53 test/385 assertion lulus setelah preflight memakai path cache yang sama dengan phpunit.xml; SQLite in-memory dan URL database kosong dikonfirmasi.

### Revisi berdasarkan screenshot pemilik — 3 November 2026

- Logo header 200×48px desktop/176×43px mobile. Switch bahasa dipadatkan menjadi 28px desktop/36px mobile dengan area klik tambahan melalui pseudo-element.
- Hero memakai minimum tinggi `100svh` dikurangi header (81px desktop/73px mobile), dengan konten tetap dapat tumbuh pada layar pendek. Browser mengukur batas bawah hero tepat di 900px pada viewport setinggi 900px untuk ID/EN dan keempat lebar uji.
- About: pembuka dua kolom dengan mark Gavreka, tagline, isi CMS tetap utuh, dan kartu akses proyek/tulisan. Footer navy dengan ajakan kontak, identitas dan navigasi berkolom.
- Detail proyek: container sama dengan daftar (maksimum 1280px), konten utama + sidebar informasi, teknologi, anggota, tiga proyek terbit lain, serta CTA. Sidebar turun di tablet/mobile. Detail blog tetap memakai lebar baca sebelumnya.
- Rekomendasi memakai scope published dan locale, mengecualikan item aktif. Test baru memastikan draft, scheduled, parent terhapus, dan bahasa lain tidak muncul.
- Browser: 24 kombinasi halaman beranda/About/detail proyek ID/EN × lebar 390/768/1280/1440 tanpa overflow. Screenshot detail desktop, About desktop/mobile dan footer mobile ditinjau. Tidak mengirim form kontak atau membuat data demo.
- Composer strict, Pint, Vite build Node 22, dan 54 test/387 assertion lulus. Preflight mengonfirmasi testing/sqlite/:memory:/URL kosong sebelum PHPUnit. Admin build hash tetap sama. Tidak menjalankan migrasi, push atau deploy.

## Konsolidasi desain editorial — 4 November 2026

### Audit sebelum implementasi

AGENTS, SPEC, arsitektur, PROGRESS, BRAND, dan dokumentasi frontend dibaca. Audit browser dilakukan pada seluruh jenis halaman publik ID/EN sebelum perubahan, termasuk About, privasi, kontak, daftar proyek/tulisan, detail proyek, tag, dan kontributor. Referensi karakter visual ditinjau di [BromoBali](https://bromobali.com/), dengan ukuran kontrol mengikuti brief Gavreka.

Temuan awal: beberapa lapisan CSS memiliki aturan kontrol 40/44/48px; CTA hero 58px; judul About terukur 57.6px pada 1440px; H1 daftar 44px dan detail proyek 48px. Aturan H2 global membuat sidebar privasi 30px. Padding kartu 16/24px, radius 8/16/20px, serta section 44/72/96px saling ditimpa. Hero dan footer mengulang ajakan kontak; sidebar berlapis panel dan About mengulang kartu “Mengenal Gavreka”.

### Implementasi

- Menulis ulang stylesheet publik menjadi token `--public-*`, kelompok komponen, dan media query yang terkonsolidasi. Aturan desain lama yang saling bertentangan serta selector komponen yang sudah tidak dipakai dihapus. Skala kontrol admin tidak diimpor lagi oleh publik.
- Montserrat/Inter, warna dinamis, logo 200×48px/176×43px, hero layar pertama, dan struktur detail proyek dengan sidebar dipertahankan. Hero memakai minimum tinggi layar dikurangi header dan dapat tumbuh pada layar pendek.
- H1 hero 48/32px; halaman 36/30px; section 28/24px; kartu 20/18px; sidebar 18px; body 16px. Kontrol 44px, CTA hero 48px, ikon 18px, gap 8px, radius kontrol 8px/kartu 12px. Rincian lengkap ada di [public-design-tokens.md](standards/ui/public-design-tokens.md).
- Kartu proyek/artikel memakai rasio 16:9, padding konsisten, metadata teratur, dan action ikon 44px. Border/shadow panel serta line-clamp CSS dihilangkan. Toolbar memakai alignment bawah dan kontrol setinggi sama.
- Detail proyek memakai grid 2:1 dalam container daftar, prose maksimum 68ch, sidebar terbuka tanpa panel bertumpuk, teknologi berupa chip kecil, satu badge status, dan daftar rekomendasi yang lebih tenang. CTA kontak sidebar dihapus. Query rekomendasi published/locale dan test perlindungan draft yang sudah ada dipertahankan.
- About menampilkan judul/tagline, isi CMS, dan ilustrasi identitas dalam komposisi editorial. Kartu “Mengenal Gavreka” yang berulang dihapus. Footer tiga kolom lebih ringkas memakai aset logo putih yang sudah tersedia; footer invitation besar dihapus. Tidak menambahkan klaim/statistik/konten CMS.
- Pagination publik memakai Blade sendiri agar tinggi, state aktif/disabled, serta label aksesibilitas konsisten. Label baru disediakan dalam ID/EN; filter tetap terbawa pada tautan halaman berikut/sebelumnya.
- Menu mobile menjadi dropdown absolut di bawah header: fade dan translate 8px selama 200ms, tanpa menggeser logo/tombol/konten. Menu tertutup inert/aria-hidden, Escape mengembalikan fokus, klik di luar menutup menu, dan breakpoint desktop mengembalikan akses navigasi. Tanpa JS, tautan tetap terlihat. Reduced motion memakai prioritas eksplisit untuk mengalahkan specificity komponen.

### Bukti browser akhir

64 URL publik yang ditemukan melalui tautan situs × empat viewport (390/768/1280/1440, tinggi 900): **256 pemeriksaan**, tanpa overflow horizontal atau teks yang terpotong oleh overflow CSS. Mencakup dua bahasa, enam proyek beserta terjemahannya, semua tag yang tertaut, profil kontributor, halaman statis, kontak, serta daftar. Screenshot visual representatif ditinjau untuk desktop, tablet, mobile, About, sidebar, footer, dan hero.

| Pemeriksaan | Hasil terukur |
|---|---|
| Input/select/tombol standar | 44px pada keempat lebar |
| Toolbar desktop/tablet | Ketiga kontrol memiliki koordinat Y sama; contoh 1440px: Y=344px |
| Toolbar mobile | Pencarian satu baris, kategori/tombol sejajar Y=411px, semua 44px |
| Input mobile / tombol | 16px / 14px |
| CTA hero | 48px |
| H2 sidebar / section | 18px / 28px desktop; 18px / 24px mobile |
| Hero pada layar 900px | Batas bawah tepat 900px pada ID/EN dan empat lebar |
| Hero pada layar 390×400 | Hero tumbuh menjadi sekitar 560px, isi sekitar 464px; tidak terpotong |
| Bahasa desktop/mobile | Snapshot computed styles identik sebelum/sesudah: dimensi, padding, font, border, radius, gap, warna, shadow, bendera |
| Menu mobile tertutup/terbuka | Header tetap 73px, logo Y=14.5px, tombol Y=14px, main Y=73px; seluruh bounding rect sama |
| Font | Montserrat dan Inter terkonfirmasi dimuat melalui `document.fonts.check` |

Interaksi yang diuji: pencarian “Gavreka”, filter kategori Aplikasi Mobile, reset dan hasil kosong, pergantian bahasa, menu mobile dan tautan navigasi, Escape, Tab melewati menu tertutup/masuk menu terbuka, klik di luar menu, resize ke desktop, serta galeri 1/4 → 2/4 → 1/4 dan pengembalian fokus 2px setelah Escape. Validasi native form kosong mengarahkan fokus ke field pertama; tidak mengirim pesan kontak valid.

Instalasi tidak memiliki artikel terbit maupun pagination multihalaman. Untuk menutup celah itu, 12 fixture HTML dihasilkan dari aplikasi dengan SQLite **`:memory:`** setelah guard environment/koneksi/cache, lalu ditampilkan hanya melalui server QA loopback. Fixture meliputi artikel panjang, kartu panjang, pagination halaman 1/2 dengan filter, proyek tanpa cover/rekomendasi dan teknologi panjang, empty state, serta empat error field ID/EN. **48 kombinasi fixture/viewport** lulus tanpa overflow/teks terpotong; JavaScript aktif pada pemeriksaan akhir. Pagination maju/kembali melalui browser mempertahankan q/category dan state halaman. Fixture tidak disalin ke database instalasi.

Bukti lokal yang diabaikan Git ada pada `storage/app/private/public-design-qa/`: `final-matrix.json`, `fixture-final-matrix.json`, `baseline-locale.json`, `final-evidence.json`, `menu-evidence.json`, `final-interaction-proof.json`, serta screenshot `home-desktop.jpg`, `project-desktop.jpg`, `projects-desktop.jpg`, `about-desktop.jpg`, `home-mobile.jpg`, `project-mobile.jpg`, `contact-mobile.jpg`, `about-tablet.jpg`, `menu-mobile-open.jpg`, dan `errors-mobile.jpg`.

### Pemeriksaan aplikasi

- Preflight efektif sebelum PHPUnit: testing, sqlite, `:memory:`, DB_URL kosong, cache `bootstrap/cache/testing-config.php`, konfigurasi tidak tercache. Pengaman `Tests/TestCase.php` tetap aktif.
- `composer validate --strict`: lulus.
- `vendor/bin/pint --test`: lulus.
- `vendor/bin/phpunit`: **55 test / 401 assertion lulus**. Test baru memeriksa pagination bilingual, query filter, halaman aktif, serta previous/next. Test rekomendasi published/locale tetap lulus.
- `npm run test:ui`: 3 test JS admin lulus; interaksi menu publik diverifikasi melalui browser seperti di atas.
- Vite build dengan Node 22: lulus. Hash CSS admin tetap `theme-DMT4Ltxg.css` dan SHA-256 tetap `8a5242d8b0f1699ded1e1e75e4d91c23b1ccd4260a68bcee7c08ca8a67652fba`.
- Tidak melakukan migrasi/seed pada database instalasi, mengganti APP_KEY, push, atau deploy. Perubahan pengguna yang sudah ada dipertahankan di branch kerja.

### Batas pemeriksaan

Pengujian responsive memakai viewport browser desktop, bukan perangkat fisik/iOS; gesture swipe fisik belum diuji. Preferensi reduced motion tidak diubah pada OS; aturan compiled CSS dengan prioritas `!important` diperiksa. Artikel, error server, dan pagination visual memakai fixture karena kondisi tersebut tidak tersedia lengkap dalam data publik; persistence/validasi server dicakup test in-memory. Font tetap memerlukan akses Google Fonts. SMTP/email nyata tidak diuji.

## Redesign enterprise navy — 22 November 2026

Brief: [`docs/prompts/PUBLIC-UI-ENTERPRISE-2026-11-22.md`](prompts/PUBLIC-UI-ENTERPRISE-2026-11-22.md). Standar baru: [`standards/ui/public-design-tokens.md`](standards/ui/public-design-tokens.md). Branch `codex/public-ui-enterprise` (dari `codex/admin-backlog`, tanpa push). Keputusan pemilik K1–K4: video lewat URL YouTube/Vimeo, beranda dilengkapi sampai 3 kartu, filter jenis di pencarian, mode gelap ditunda.

### Temuan audit dan penyelesaian

| # | Temuan | Penyelesaian |
|---|---|---|
| F1 | `.container` bentrok dengan utilitas Tailwind v4 (lebar header/footer 768 px di viewport ±1000 px, kontak bergeser 91 px) | Kelas `.site-container`; bundle publik hanya memuat Tailwind theme + preflight. CSS publik 46 → 35 KB sebelum redesign. |
| F2 | Tinggi kontrol 28/34/44/48 px | Satu token `--control-h`: 40 px mouse, 44 px sentuh/≤ 700 px (sama dengan admin). |
| F3 | Menu mobile berkedip saat dimuat | Mode ringkas diputuskan skrip inline sebelum paint; transisi aktif setelah inisialisasi. |
| F4 | Popup memotong gambar, blok hitam, judul ≠ penghitung | Viewer layar penuh baru: media utuh (flex), aksen transparan, penghitung = judul, zoom/geser/sapu, PNG transparan, video. |
| F5 | Bubble validasi browser (bahasa Inggris) | `novalidate` + `aria-required`, validasi klien dengan pesan server, ringkasan error. |
| F6 | Beranda timpang, bagian Artikel kosong, foto ramai di belakang hero | Hero split dengan sorotan proyek, slot diisi sampai 3 (K2), bagian Artikel hanya bila ada isi. |
| F7 | Kartu tanpa batas, tinggi tidak seragam, rasio 16:9 memotong cover | Kartu bergaris, 16:10, clamp 2/3 baris, satu tautan per kartu, grid menyesuaikan jumlah. |
| F8–F9 | Toolbar pada koleksi kosong, bagian kosong di Topik/Kontributor | Empty state koleksi vs tanpa hasil; bagian kosong disembunyikan; avatar inisial. |
| F10 | Halaman pendek kosong, footer melayang | Body flex (footer selalu di dasar), template halaman dengan aside Jelajahi + ajakan. |
| F11 | Footer tipis, RSS mentah | Footer 3 kolom (email/sosial bila diisi, ikon RSS), tombol kembali ke atas. Data navigasi tidak diubah. |
| F12 | Hasil pencarian tanpa jenis | Badge jenis + filter Semua/Artikel/Proyek dengan jumlah (K3), sorotan `<mark>` aman. |
| F13 | Header tidak sticky, tanpa akses cari, berisiko dua baris | Header sticky 80/72 px, tombol cari, mode ringkas otomatis bila tautan tidak muat. |
| F14 | Prose kurang rapi | Kode inline berlatar, daftar isi (≥ 3 H2), tabel bergulir, figure berketerangan, gambar dapat diperbesar. |
| F15 | Halaman error bergaya terpisah | Halaman error navy, tetap tanpa database/manifest. |
| F16 | Breadcrumb hanya JSON-LD | Breadcrumb terlihat di semua halaman dalam, label sama dengan JSON-LD. |

### Verifikasi

- Baseline sebelum pekerjaan: 164 test / 1529 assertion, 5 test JS, Composer strict, Pint, build lulus.
- Sesudah: **180 test / 1674 assertion**, **12 test JS**, Composer strict, Pint, `git diff --check`, dan build Vite lulus. Test baru di `tests/Feature/PublicUiTest.php` (form tanpa validasi browser, pesan error lokal, ringkasan error, panel sukses, pratinjau editor, whitelist video di model/form/renderer, urutan pemicu media, slot beranda, filter dan sorotan pencarian, artikel terkait tanpa bocor, satu H1 + breadcrumb, pengaman warna, halaman error) serta `tests/Js/public-{forms,viewer}.test.mjs`. Tiga test lama disesuaikan karena perilaku memang berubah: nomor alt galeri ikut penghitung viewer, form kontak diganti panel sukses sekali setelah terkirim, dan beranda melengkapi slot unggulan (K2).
- Bundle publik: CSS 70,4 KB (14,2 KB gzip), JS 15,1 KB (5,4 KB gzip; sebelumnya 62,9 KB / 23,5 KB karena axios).
- Browser QA memakai database QA di scratchpad (migrate + seed + Owner QA + ShowcaseSeeder + fixture: 12 artikel, 10 proyek, galeri rasio campuran dan PNG transparan, video, dua kontributor, halaman Layanan), server `php artisan serve` port 8031. Database instalasi tidak disentuh selama QA; migrasi `video_url` kemudian dijalankan di instalasi setelah persetujuan pemilik (backup `20261123-121609-2fquqmk0`, jumlah record identik, lihat PROGRESS).
- Harness Chrome headless (CDP, tanpa dependency) memeriksa 39 URL ID/EN × 9 ukuran (360×740, 390×844, 768×1024 sentuh, 1024×768 mouse dan sentuh, 1280×800, 1440×900, 1920×1080, 844×390 landscape) = 351 kombinasi: overflow horizontal, elemen keluar layar, tepi container header/konten/footer, tinggi tombol/kolom/segmented, teks < 12 px, jumlah H1, alt gambar, gambar rusak, form tanpa `novalidate`, error konsol. Screenshot sebelum/sesudah di `storage/app/private/public-ui-qa/{before,after,final}/` (diabaikan Git).
- Interaksi di browser: menu mobile (tanpa kedipan pada paint pertama, panel inert/scroll lock, fokus masuk dan kembali, Escape), header ringkas otomatis dengan 8 tautan pada 1280 px, header 375 px tanpa overflow, validasi klien kontak (ringkasan + fokus, pesan ID sama dengan server, error hilang saat diperbaiki, penghitung "6 / 10.000"), viewer (7 media: persegi, lanskap, potret, PNG transparan dengan papan catur, ultrawide; semuanya utuh di dalam bingkai; penghitung = judul; zoom dibatasi ukuran asli; Esc pertama mengembalikan zoom, kedua menutup; fokus kembali ke pemicu), video (0 request ke YouTube/Vimeo sebelum Putar; iframe `youtube-nocookie` dibuat saat aktif dan dihapus saat pindah), salin tautan + toast, daftar isi aktif, kembali ke atas, tautan bahasa ke slug terjemahan, cincin fokus keyboard, footer di dasar halaman pendek, mode cetak (navigasi tersembunyi, URL tautan dicetak).

### Batas pemeriksaan

Lighthouse tidak tersedia di lingkungan ini (tidak ada paket lighthouse dan tidak menambah dependency), sehingga skor tidak dilaporkan; kontras token dihitung manual (tabel di standar). Perangkat fisik iOS/Android dan gestur sentuh nyata belum diuji; sapuan dites lewat fungsi murni dan emulasi. Safari/WebKit dan Firefox belum dibuka; validasi bawaan dimatikan dengan `novalidate` yang berlaku di semua browser. Pemutaran video tidak diuji sampai selesai (hanya pembuatan iframe). Turnstile tidak aktif di QA. Font tetap bergantung pada Google Fonts. Data navigasi, pengaturan, dan konten instalasi tidak diubah; tautan RSS di footer dipertahankan (bisa dihapus pemilik lewat menu Navigasi bila dirasa membingungkan).
