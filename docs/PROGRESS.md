# Status Implementasi

## Sudah dibuat

- Laravel 12 / Filament 5 dengan dependency lock.
- Schema, model, seed master, UUID v7 dan audit/soft delete.
- Bilingual, website publik, CRUD dashboard, role/permission dan ownership.
- Workflow review/revisi, publication per bahasa, cron publish.
- Tema runtime, pengaturan, media/galeri, profil, MFA, notifikasi database.
- Audit snapshot before/after dan relasi, sorotan per baris, penyamaran rahasia.
- Identitas SVG dan panduan menjalankan/deploy.

## Verifikasi

Hasil final disimpan di `docs/VERIFICATION.md` setelah pemeriksaan selesai.

## Menunggu lingkungan/pemilik

- Akses browser lokal ditolak oleh gerbang izin browser; belum ada verifikasi visual langsung desktop/mobile.
- Belum ada akses cPanel/SSH Rumahweb untuk deploy, cron, SMTP nyata, serta backup.
- Pemilik perlu meninjau draft privasi dan melengkapi konten/proyek asli, memilih/menghubungkan domain, serta menentukan kebutuhan pengajuan PT/merek.
- Upgrade Laravel 13 direncanakan setelah versi PHP hosting dipastikan.

## Pembaruan admin 31 Oktober 2026

Tema gs.POS diterapkan pada login, sidebar, header, form, tabel, modal dan footer. Sidebar dapat di-resize hingga 25% layar desktop. Library badge dan ikon bersama tersedia. Detail dan verifikasi: `docs/ADMIN-DESIGN.md`.

## Standarisasi UI admin — 1 November 2026

Komponen bersama (card, field/fokus, tombol, select/tanggal, upload, tabel, pencarian, panel filter, pagination, modal, audit, permission) dikonsolidasikan dan diterapkan ke semua modul. Beranda dibangun ulang dengan metrik nyata dan pembanding periode. Standar: `docs/ADMIN-UI-STANDARD.md`; catatan dan matriks verifikasi: `docs/ADMIN-STANDARDIZATION.md`.

## Redesign frontend — 1 November 2026

Beranda bilingual, navigasi, footer, kartu, pencarian, kontak, dan gaya halaman publik diselaraskan dengan palet admin dan ikon outline tipis. Rincian serta batas verifikasi: `docs/FRONTEND-REDESIGN.md`.

**Insiden belum selesai:** test awal membaca cache konfigurasi lokal dan mengosongkan database instalasi. Pengguna sudah diberi tahu; cadangan asli belum ditemukan. Pengaman test in-memory telah ditambahkan dan 53 test / 385 assertion lulus setelah isolasi diperbaiki. Data lokal belum dipulihkan.

## Revisi frontend berdasarkan ulasan pemilik

Header/footer, skala tipografi, ukuran kontrol, kontak, About, dan kartu proyek dirapikan; galeri detail menggunakan modal dengan navigasi keyboard dan dukungan swipe. Browser desktop/mobile dan 53 test in-memory lulus; rincian di `FRONTEND-REDESIGN.md`. Pemulihan database dari insiden sebelumnya tidak dilanjutkan sesuai arahan pemilik.

### Standarisasi kontrol frontend dan admin — 1 November 2026

- Token bersama `resources/css/shared/controls.css`: tinggi luar 40px, 44px pada layar <=700px/perangkat sentuh; radius 6px, ikon tombol 18px. Tombol kecil, auth, input, select native/custom, tanggal, pagination dan action mengikuti token.
- Border wrapper Filament inset agar tidak menambah tinggi visual; textarea/editor/multiselect tetap dapat bertambah tinggi. Standar dicatat di `docs/standards/ui/design-tokens.md`.
- Browser: toolbar proyek EN input/select/button masing-masing 40px pada desktop, sejajar pada koordinat Y yang sama; 44px pada viewport 390px, tanpa overflow horizontal. Wrapper email/password dan tombol login admin masing-masing 40px desktop dan 44px mobile, radius 6px. Halaman admin terautentikasi belum diverifikasi secara visual karena sesi login tidak tersedia.
- Validasi: Composer strict, Pint, PHPUnit 53 test/385 assertion, test UI JavaScript, dan Vite build Node 22 lulus. Preflight memastikan testing/sqlite/:memory:/URL kosong sebelum PHPUnit. Tidak melakukan migrasi atau mutasi database lokal.

### Perbaikan autofill login — 1 November 2026

- Warna autofill mengikuti permukaan wrapper input saat normal/fokus pada mode terang dan gelap; teks tetap berkontras. Input diberi ruang 1px secara vertikal agar tidak menutup border wrapper, tanpa mengubah tinggi kontrol luar.
- Browser memverifikasi field email terisi, perpindahan fokus ke password, dan tinggi luar 40px. Autofill kredensial tersimpan belum tersedia untuk pemeriksaan visual langsung.
- Composer strict, Pint, build aset, dan PHPUnit 53 test/385 assertion lulus; preflight memastikan sqlite in-memory sebelum test.

### Footer tabel small dan hover action — 1 November 2026

- Footer pagination admin memberi override token lokal 32px sehingga select jumlah baris, wrapper, dan tombol pagination mengikuti ukuran small tanpa mengubah form lain.
- Action ResourceTable memakai warna semantik: lihat info, edit primary, hapus danger, pulihkan success. Hover/fokus memberi latar warna 12%, mendukung dark mode dan mengecualikan disabled.
- Composer strict, Pint dan build aset lulus. Pemeriksaan visual tabel terautentikasi belum tersedia karena sesi admin tidak tersedia. PHPUnit dijalankan setelah preflight sqlite in-memory.

### Adaptasi BromoBali — 3 November 2026

Website publik diperbarui dengan hero lebar, Montserrat/Inter, spacing dan kartu sesuai arah referensi, mempertahankan palet serta pengaturan warna Gavreka. Tema admin tidak diubah oleh revisi ini. Detail validasi dan keterbatasan visual ada di `docs/FRONTEND-REDESIGN.md`.

### Verifikasi akhir adaptasi BromoBali — 3 November 2026

Aset localhost diperbaiki dengan menonaktifkan penanda Vite usang. Kontras deskripsi kontak dan ukuran heading mobile diperbaiki. Browser memeriksa 72 kombinasi URL/viewport tanpa overflow; menu, galeri, dan pencarian kosong berhasil. Composer/Pint/build, 3 test JS, serta 53 test aplikasi/385 assertion lulus. Batas pemeriksaan detail artikel dan pagination dicatat pada `docs/FRONTEND-REDESIGN.md`.

### Revisi logo, hero, About, footer dan detail proyek — 3 November 2026

Logo diperbesar, pilihan bahasa dipadatkan, hero mengikuti tinggi layar pertama. About/footer ditata ulang. Detail proyek memakai lebar daftar dengan sidebar informasi dan proyek terbit lainnya. Pemeriksaan browser 24 kombinasi ID/EN dan empat viewport tanpa overflow; Composer/Pint/build serta 54 test/387 assertion lulus. Rincian pada `docs/FRONTEND-REDESIGN.md`.

### Konsolidasi desain editorial publik — 4 November 2026

Sistem ukuran publik dipisahkan dari admin: kontrol 44px, CTA hero 48px, H1 halaman 36/30px, section 28/24px, sidebar 18px, body 16px. CSS lama yang saling menimpa dikonsolidasikan. Kartu, About, sidebar, dan footer disederhanakan; tombol bahasa terbukti identik lewat computed styles. Menu mobile memakai dropdown animasi 200ms tanpa pergeseran layout, dengan inert/ARIA, Escape, fokus keyboard, serta reduced motion.

Browser: 64 URL ID/EN × empat viewport = 256 pemeriksaan, ditambah 48 pemeriksaan fixture in-memory untuk artikel panjang, pagination, empty state, dan error form; semuanya tanpa overflow/teks terpotong. Screenshot desktop/mobile disimpan lokal. Composer strict, Pint, 55 test/401 assertion, 3 test JS, dan Vite build lulus setelah preflight SQLite :memory: dengan cache testing terpisah. Hash admin tetap sama. Standar dan batas verifikasi ada di `docs/standards/ui/public-design-tokens.md` dan `docs/FRONTEND-REDESIGN.md`.

### Histori kunjungan dan penyempurnaan publik — 5 November 2026

Histori teknis dengan IP terenkripsi dan GeoIP lokal opsional, permission analytics.view, statistik admin per artikel/proyek, filter dan retensi manual 90 hari selesai. Label Artikel, alignment ikon discovery, galeri beranimasi/thumbnail, antispam kontak dan error page bilingual diterapkan. Dua migrasi aditif sudah dijalankan lokal setelah backup; jumlah record bisnis tetap. Composer/Pint, 67 test/585 assertion in-memory, 3 test JS dan build lulus. Browser memeriksa empat lebar; sesi admin hanya tersedia sebagai fixture visual dan test Livewire. GeoIP City belum dipasang. Rincian, definisi hitungan dan batas: [VISITOR-ANALYTICS.md](VISITOR-ANALYTICS.md).

### Baseline operasional lokal — 5 November 2026

Sesuai pilihan pemilik, uji dibatasi lokal. Empat proses dengan SQLite in-memory menjalankan 480 request HTTP kernel, seluruhnya status 200, p95 50,38 ms; analytics mencatat 480 histori sementara. Hasil bukan kapasitas HTTP produksi dan belum mengukur kontensi database bersama. SMTP efektif masih log tanpa host/kredensial; penerima telah ditentukan, pengiriman nyata menunggu konfigurasi melalui admin. Detail: [OPERATIONAL-VERIFICATION.md](OPERATIONAL-VERIFICATION.md).

### Cloudflare Turnstile login dan kontak — 5 November 2026

Selesai: dua sakelar terpisah pada Pengaturan → Keamanan, Site Key/Secret Key bersama, allowed hostnames, secret terenkripsi/tidak terhidrasi/cache/audit, validasi server fail-closed, widget responsif bilingual dengan reset/error/retry, kompatibilitas throttle dan MFA. Komponen admin mengikuti standar yang ada. Default media_types di mount diperbaiki agar instalasi tanpa nilai tersimpan dapat menyimpan pengaturan. Tidak ada migrasi baru atau aktivasi key pada instalasi.

Preflight SQLite :memory: dan cache testing terpisah lulus. Composer strict/Pint/build, 76 test aplikasi/698 assertion, 3 test JS lulus. Browser 24 kombinasi halaman/bahasa/viewport tanpa overflow, kontrol kontak 44px; widget dummy dan reset setelah error login terverifikasi. Key produksi belum tersedia; SMTP efektif masih log tanpa host/kredensial, belum mengirim email. Detail/screenshot/batas: [TURNSTILE.md](TURNSTILE.md).

### Perlindungan editor tahap awal — 7 November 2026

Permintaan poin 7–11 **belum selesai**. Tahap yang terimplementasi: peringatan perubahan belum disimpan pada halaman create/edit Filament; fingerprint terkunci pada editor artikel/proyek, pemeriksaan sebelum relationship repeater menulis, dan row lock dalam transaksi untuk menolak penyimpanan dari halaman lama. Fingerprint mencakup atribut konten, terjemahan, tag dan anggota proyek; counter kunjungan dikecualikan. Pesan konflik tersedia ID/EN.

Validasi: preflight SQLite :memory: dengan config cache testing terpisah lulus; 76 test lama/698 assertion lulus dan 1 test konflik editor/4 assertion lulus; composer strict, Pint, build lulus. Pemeriksaan browser untuk perubahan ini belum dilakukan. Belum terimplementasi: pemulihan draft, preview draft berizin, histori/pengalihan slug, tindak lanjut kontak, serta riwayat/pemulihan versi konten. Tidak ada migrasi atau mutasi database instalasi pada tahap ini.

### Poin 7–11 selesai lokal — 8 November 2026

Melanjutkan tahap awal: salinan teks privat terenkripsi dengan autosave/pemulihan dan konflik editor; preview tersimpan berizin dengan desain publik; alias slug per bahasa ke konten terbit; tindak lanjut kontak (status, penanggung jawab, catatan internal, filter, notifikasi database setelah commit tanpa worker tambahan); riwayat snapshot teks dan restore sebagai Draft dengan audit. Komponen admin memakai Filament yang sudah ada. Dropdown versi diperbaiki setelah pengujian browser menemukan pilihan tidak bertahan.

Migrasi aditif telah diterapkan lokal setelah backup SQLite privat; jumlah seluruh record bisnis diperiksa terhadap backup dan tetap. Browser memverifikasi alur salinan/pemulihan versi, penyimpanan serta filter kontak, ID/EN, preview artikel/proyek dalam 16 kombinasi empat viewport (390/768/1280/1440), form kontak dan modal versi empat viewport tanpa overflow horizontal. Bukti screenshot desktop/mobile tersimpan privat.

Hasil akhir: Composer strict, Pint, git diff --check, 90 test aplikasi/808 assertion (SQLite :memory: dengan preflight dan cache testing terpisah), 3 test JavaScript, serta build Vite lulus. Tidak ada push/deploy atau perubahan APP_KEY. Rincian penggunaan, screenshot dan batas (snapshot hanya teks, histori mulai aktivasi, belum uji kontensi database produksi) ada di [EDITORIAL-TOOLS.md](EDITORIAL-TOOLS.md).

### Backup, audit akun, monitoring lokal — 8 November 2026

Selesai: perintah backup SQLite/media/config/key privat, manifest checksum, restore drill SQLite :memory: dengan integrity/foreign-key check dan dekripsi data; audit akun dan guard enforcement MFA; health check JSON/strict/report privat, log operations berotasi, heartbeat serta jadwal Laravel backup/health. Backup instalasi nyata terverifikasi: 29 file dan 155 nilai terenkripsi; data aktif tidak ditimpa. Verifikasi gagal membatalkan penanda backup sehat.

Composer strict/Pint/build, 94 test aplikasi/831 assertion dan 3 test JS lulus; setelah penambahan pembatalan penanda verifikasi, 4 test operasional diuji ulang. Semua test database memakai :memory: setelah preflight aman. Tidak ada perubahan UI sehingga tidak ada pemeriksaan browser baru pada tahap CLI ini. Panduan penggunaan/insiden: LOCAL-OPERATIONS.md.

Pemilik secara eksplisit menunda aktivasi MFA; akun dan kebijakan tidak diubah. Jadwal terdaftar tetapi tidak memasang proses scheduler persisten/cron OS. Monitoring otomatis dan backup harian hanya berjalan saat scheduler Laravel aktif. Salinan luar perangkat, alert eksternal, SMTP dan hosting tetap pekerjaan operasional berikutnya, bukan diklaim sudah aktif.

### Otomatisasi lokal macOS — 8 November 2026

LaunchAgent per pengguna id.gavreka.local-operations dipasang, RunAtLoad dan interval 60 detik. Dua eksekusi launchd diamati, exit 0; putaran otomatis membuat backup baru 20261108-061420-6bqskzz9 beserta verification.json, health report dan heartbeat. Tidak menjalankan publish-scheduled. Backup pertama lalu setiap umur 24 jam, retry kegagalan paling cepat satu jam, file lock mencegah overlap. Tidak mengubah sakelar MFA (aktivasi ditunda), hosting atau DNS.

Composer strict/Pint/build/diff-check lulus; 95 test aplikasi/836 assertion serta 3 test JS lulus. Test memastikan tick membuat backup terverifikasi dan tidak membuat ulang pada putaran langsung berikutnya. Batas: agent aktif selama pengguna login/mesin terjaga, bukan monitoring eksternal 24/7. Installer dan cara berhenti tersedia di LOCAL-OPERATIONS.md.

### Pemeriksaan kesiapan lanjutan — 8 November 2026

Aplikasi backup berhasil dibuka pada salinan lokal terisolasi dengan media/key backup dan DB :memory:. Audit dependensi menemukan lima paket Symfony terdampak; diperbarui ke 7.4.23, audit Composer/npm ulang bersih. Simulasi operasi menemukan status gagal backup hilang selama backoff; diperbaiki dan diberi test retry/overlap. Crawler salinan: 64 URL 200 dengan description, 27 gambar tanpa broken image. Workflow lengkap Creator/Editor artikel/proyek diuji integration; browser membuktikan review/jadwal/validasi/publisher fixture. Batas browser E2E dan persetujuan konten dijelaskan jujur di LOCAL-READINESS.md. MFA/hosting/data asli tidak diubah oleh skenario QA.

### Browser multi-peran tuntas — 8 November 2026

Fixture 8018 dengan Creator, Creator kedua, Editor, Admin dan Guest menyelesaikan browser UI create artikel/proyek → review/revisi → jadwal → publikasi publisher fixture → slug/redirect → restore Draft. Guest memastikan konten tersembunyi sebelum terbit dan sesudah restore. Creator kedua tidak dapat membuka edit milik akun lain; upaya publikasi Creator tidak tersimpan. Kontak publik terkirim, lalu ditugaskan/diproses/diselesaikan Admin. Rincian batas harness (identitas fixture dan waktu) serta bukti ada di BROWSER-MULTIROLE.md. Server QA dihentikan setelah pemeriksaan.

Perbandingan seluruh isi tabel users, posts, post_translations, projects, project_translations, contact_messages dan settings terhadap backup lokal: identik. MFA/hosting tidak diubah.

Verifikasi akhir tahap browser: Composer strict/Pint/build/diff-check lulus, 99 test aplikasi/866 assertion dan 3 test JS lulus setelah preflight database in-memory.

### Paket persetujuan konten dan tautan eksternal — 8 November 2026

Inventaris read-only dari backup: 6 proyek ID/EN, 4 versi halaman, setting publik dan tautan profil. Paket isi dan keputusan pemilik ada di CONTENT-APPROVAL.md; persetujuan belum diberikan. Dua URL repository unik dapat dibuka publik tetapi hanya berisi README saat diperiksa; hasil di EXTERNAL-LINKS.md. Email kontak belum diverifikasi. Tidak mengubah CMS/data asli.

Pemilik memilih disk D untuk backup terpisah. Pemeriksaan /Volumes dan diskutil tidak menemukan disk eksternal (hanya Macintosh HD). Path/perangkat tujuan masih diminta; belum menyalin backup dan tidak mengklaim backup luar perangkat selesai. MFA dan hosting tetap ditunda. Perubahan tahap ini hanya dokumentasi/inventaris privat; git diff --check lulus, tidak ada perubahan kode aplikasi yang memerlukan test ulang.

### Persetujuan pemilik dan salinan dev — 8 November 2026

Pemilik menyetujui paket konten dengan catatan email/repository yang sudah dijelaskan; status CONTENT-APPROVAL.md diperbarui tanpa mengubah CMS. Arahan “disk aja dev” ditafsirkan sebagai /Users/gagans/dev: backup disalin ke gavreka-backups dengan izin privat, 29 checksum cocok, pemulihan database salinan ke :memory: serta integrity/foreign-key check lulus. Pemeriksaan device ID membuktikan lokasi sama perangkat; tidak diklaim sebagai off-device. MFA/hosting/data asli tidak diubah. Tahap ini hanya dokumentasi dan copy/verify; git diff --check lulus.

### Salinan dev otomatis terverifikasi — 8 November 2026

BackupReplica terhubung ke tick LaunchAgent yang sudah aktif. Tujuan privat /Users/gagans/dev/gavreka-backups; staging, checksum, dekripsi dan restore :memory: sebelum finalisasi; kegagalan dicatat replica_exit/log, tidak menghapus salinan lama. Agent diamati otomatis menyalin backup baru 20261108-135320-2rihvewd: 29 file terverifikasi, seluruh exit 0. Putaran berikutnya berhasil dan report/salinan tetap satu (tidak diduplikasi). Salinan sama diperiksa ulang per jam. Config privat lokal di replica-destination.json.

Composer strict/Pint/diff-check/build lulus; 100 test aplikasi/871 assertion dan 3 test JS lulus, termasuk salinan otomatis, idempotensi dan pelaporan tujuan tidak tersedia. Tujuan masih satu perangkat. MFA dan hosting tidak diubah.

### Alignment tautan reset dan pemeriksaan akun operasional — 8 November 2026

Tautan Lupa kata sandi dirapikan melalui CSS auth terlokalisasi: login-options align center, password-help flex-end. Browser 390/768/1280/1440 membuktikan right tautan=right container, tanpa overflow. Screenshot privat login-qa/password-help-desktop.png dan password-help-mobile.png. Composer/Pint/build/diff-check dan 100 test/871 assertion lulus.

Login asli belum dapat ditandai terverifikasi: pemilik melaporkan sudah masuk, tetapi satu-satunya tab IAB port 8019 yang teramati tetap /admin/login, dan akses /admin kembali ke login. Tidak membaca/mengganti password, membuat bypass atau mengubah MFA. Instalasi check lulus; konfigurasi SMTP host/username/password/sender belum diisi, transport log, sehingga email/reset inbox nyata belum dapat diuji. Port 8000 milik aplikasi lain; server Gavreka tersedia di 8019.

### Login akun operasional terverifikasi — 8 November 2026

Pemeriksaan awal: sesi cookie/database stabil, token CSRF sama antar-request, endpoint Livewire/login same-origin port 8019. Tidak ditemukan kerusakan sesi/redirect. Setelah pemilik memasukkan kredensial sendiri dan mengklik Masuk, browser memperlihatkan dashboard akun operasional di /admin. Reload tetap /admin; mengunjungi /admin/login saat authenticated otomatis kembali /admin. Screenshot privat login-qa/operational-login-verified.png. Tidak membaca/mengganti password, tidak mengubah data bisnis atau kebijakan MFA/hosting; login hanya menghasilkan state sesi autentikasi normal. Tidak ada perubahan kode sehingga tidak diperlukan pengulangan suite untuk pemeriksaan read-only ini.

### Penutupan kesiapan lokal — 8 November 2026

Check instalasi lulus seluruhnya; health menunjukkan database/migrasi/Owner/storage/disk/aset/link/key/heartbeat/backup OK. LaunchAgent 404 putaran, last exit 0; backup/health/replica exit 0. Audit Composer/npm penutup bersih. Pekerjaan terbuka dikonsolidasikan di READINESS-STATUS.md: SMTP/inbox serta kepemilikan email memerlukan layanan email, backup luar perangkat memerlukan tujuan beda perangkat; MFA/hosting ditunda. Tidak mengubah kode, password, pengaturan atau data bisnis pada tahap ini. git diff --check lulus.

### Reset password lokal terisolasi — 8 November 2026

Sambil menunggu konfigurasi SMTP, alur reset Filament diuji integration dengan Notification fake dan SQLite :memory:. Request menghasilkan notifikasi dan URL reset, halaman terbuka, form mengganti password akun fixture, login dengan password baru berhasil, token bekas/expired/salah tidak dapat mengganti password. Hash akun fixture lain tetap. Tidak mengirim email atau menyentuh password akun instalasi. SMTP sampai inbox tetap belum terverifikasi.

Composer strict/Pint/build/diff-check, 102 test aplikasi/895 assertion dan 3 test JS lulus. Tidak ada perubahan MFA/hosting. Penerima email nyata yang disetujui tetap gaganbaonkk@gmail.com; host/port/skema/username/pengirim dan secret SMTP belum tersedia.

### Pagination admin tiga nomor — 8 November 2026

Pagination tabel admin kini memakai jendela maksimal tiga nomor, tanpa nomor jauh/ellipsis. Halaman 4 menampilkan 3 [4] 5; batas awal 1 2 3, batas akhir n-2 n-1 n. Tombol awal/sebelumnya/berikutnya/akhir tetap sesuai perilaku existing dan state tetap Livewire. Berlaku pada Histori Kunjungan serta seluruh tabel admin yang memakai komponen bersama; pagination website publik tidak diubah.

Browser fixture in-memory 100 record membuktikan navigasi 1→3→4, nomor 3/4/5 dan aria-current page pada 4. Test awal/tengah/akhir lulus; keseluruhan 103 test/898 assertion, Composer strict/Pint/build/diff-check lulus. Bukti pagination-qa/page-four.png. Tidak menambah record ke instalasi asli.

### Tindak lanjut audit — 22 November 2026

Pekerjaan yang belum di-commit diamankan dalam delapan commit logis (tanpa push). Semua 18 poin audit ditangani dengan test, satu commit per poin/kelompok:

- **Akses:** transisi ke Published/Scheduled wajib `publication.publish` (persistence + form + model transisi); penugasan role Owner hanya oleh Owner, role lain hanya bila pemberi memiliki seluruh permission-nya, Owner aktif terakhir terlindungi; hapus permanen pengguna diblokir oleh keanggotaan proyek, penanggung jawab pesan, riwayat versi, dan kolom audit (keputusan: blokir, bukan set null; `editor_drafts` ikut dihapus). Tombol hapus permanen menampilkan alasan penolakan.
- **Konten:** `first_published_at` bertahan saat arsip/terbit ulang, cron memakai `scheduled_at` (toleransi 60 menit); slug di Sampah tidak memblokir slug baru (kolom `trashed_key`, restore memberi akhiran + audit); master terpakai dan status kontak inti terlindungi.
- **Publik:** profil kontributor hanya untuk akun aktif berkonten terbit pada bahasa itu, nama tanpa tautan bila tidak tersedia; pagination halaman penulis/tag; eager load + test jumlah query; LIKE dengan `ESCAPE` eksplisit; favicon dengan MIME sesuai file (website dan panel); locale dari konfigurasi; label honeypot bilingual.
- **Fitur baru:** Open Graph/Twitter/JSON-LD, hreflang `x-default`, sitemap dengan lastmod/alternatif/tag/penulis; RSS `/{locale}/feed.xml`; pencarian `/{locale}/search` (noindex, throttle); `gavreka:prune-trash` dan `gavreka:prune-audit` manual dengan pratinjau bawaan.
- **Operasional:** lock scheduler 5/5/10/120 menit, health `scheduled_publishing` (WARN bila jadwal lewat > 10 menit) dan informasi `retention`; pesan pemeliharaan dari pengaturan tampil di halaman 503.
- **i18n:** `lang/id/validation.php` lengkap; test paritas kunci id/en untuk semua file bahasa.

Poin 13 (CSS tema admin 760 KB / 82 KB gzip): analisis menunjukkan `@source` hanya menyumbang ±2 KB dan duplikasi ±5 KB; sisanya CSS inti Filament (stok `app.css` Filament 689 KB). Tidak ada pengurangan aman tanpa mengubah tampilan, sehingga tidak diubah.

Verifikasi: Composer strict, Pint, `git diff --check`, 142 test aplikasi / 1353 assertion (sebelumnya 103/898), 3 test JS, dan build Vite lulus. Browser pada database QA sementara di scratchpad (bukan instalasi): pencarian ID/EN, hasil kosong, input terlalu pendek, detail proyek ID/EN, profil penulis ID/EN, beranda, dan kontak pada 390/768/1280/1440 px — 40 kombinasi tanpa overflow horizontal; screenshot pencarian desktop dan mobile diperiksa. Panel admin tidak diperiksa visual.

Migrasi aditif `2026_11_22_000001`–`000003` **belum** dijalankan pada database instalasi; menunggu persetujuan pemilik untuk backup → migrasi → perbandingan jumlah record. Tidak ada migrate:fresh, db:wipe, penggantian APP_KEY, push, atau deploy.

Pembaruan (22 November 2026, setelah persetujuan pemilik): backup `20261122-072645-5wffa7oh` dibuat dan restore :memory: terverifikasi, lalu tiga migrasi 2026_11_22 dijalankan pada database instalasi. Jumlah record semua tabel identik sebelum/sesudah (kecuali tabel `migrations` 14 → 17); 12/12 terjemahan proyek mendapat `first_published_at` = `published_at` dan `trashed_key` kosong; integrity_check dan foreign_key_check bersih. Health: database/migrasi/Owner/storage/aset/backup/heartbeat OK; WARN MFA dan debug sesuai keputusan sebelumnya. Query publik instalasi: 6 proyek ID dan 6 EN. Server lokal 8019 sedang tidak berjalan sehingga halaman belum dibuka di browser.

### Backlog admin 1–12 — 23 November 2026

Branch `codex/admin-backlog` (tanpa push), keputusan K1–K6 mengikuti rekomendasi. Halaman kustom per slug dengan workflow publikasi, preview privat dan SEO per halaman; lepas alias slug dari editor; menu Status Pesan; halaman baca saja Operasional, Matriks Permission dan Terjadwal; navigasi header/footer terkelola (backfill identik dengan template lama); konten unggulan beranda; teks alternatif cover/galeri per bahasa; pemilihan cover/galeri dari pustaka media dengan perlindungan media terpakai; balas pesan kontak melalui SMTP dengan riwayat. Permission baru `operations.view` dan `messages.reply` untuk Owner/Admin.

Verifikasi: Composer strict, Pint, `git diff --check`, 163 test aplikasi / 1522 assertion (sebelumnya 142/1353), 3 test JS, build Vite lulus. Browser pada database QA sementara (bukan instalasi): 9 halaman publik × 4 lebar dan 8 halaman admin baru × 4 lebar tanpa overflow horizontal setelah perbaikan `gv-table-scroll` (span sr-only di tabel matriks sempat membuat overflow 390 px). Screenshot Operasional, Matriks, dan beranda dengan tautan halaman kustom diperiksa. Kirim balasan sampai inbox nyata belum diuji (SMTP belum tersedia).

Migrasi `2026_11_23_000001`–`000006` belum dijalankan pada database instalasi; menunggu persetujuan pemilik (backup → migrasi → perbandingan record).

Pembaruan (persetujuan pemilik): backup `20261122-080814-kyk7xfyi` terverifikasi (restore :memory:), lalu enam migrasi 2026_11_23 dijalankan pada database instalasi. Data bisnis tidak berubah jumlahnya. Perubahan yang diharapkan: tabel baru `navigation_items` (9 tautan, identik dengan menu lama) dan `contact_replies` (0); `permissions` 73 → 75 dan `role_has_permissions` 192 → 196 (`operations.view` dan `messages.reply` untuk Owner/Admin); `activity_log` +6 (audit pembuatan dan pemberian permission); `migrations` 17 → 23; `cache` berkurang 1 (cache permission di-reset). Halaman Tentang/Privasi ID/EN menjadi Published dengan slug = kode. integrity_check dan foreign_key_check bersih; health OK kecuali WARN MFA/debug yang sudah diketahui.

### Redesign website publik enterprise navy — 22 November 2026

Branch `codex/public-ui-enterprise` (dari `codex/admin-backlog`, tanpa push), mengikuti [brief](prompts/PUBLIC-UI-ENTERPRISE-2026-11-22.md); keputusan K1–K4 mengikuti rekomendasi. Seluruh website publik didesain ulang: skala navy diturunkan dari warna tema publik, satu tinggi kontrol (40 px mouse / 44 px sentuh), header sticky tanpa kedipan menu, footer selalu di dasar, kartu dan grid baru, breadcrumb, daftar isi, form tanpa validasi bawaan browser, viewer media layar penuh dengan aksen transparan, video YouTube/Vimeo dengan facade privasi, beranda melengkapi slot unggulan, filter jenis pencarian, artikel terkait, halaman error navy, dan pengaman kontras warna di Pengaturan. Bentrok `.container` dengan utilitas Tailwind diperbaiki (bundle publik kini hanya preflight). Rincian, temuan F1–F16, dan batas: [FRONTEND-REDESIGN.md](FRONTEND-REDESIGN.md); standar: [public-design-tokens.md](standards/ui/public-design-tokens.md).

Verifikasi: Composer strict, Pint, `git diff --check`, 180 test / 1674 assertion (sebelumnya 164/1529), 12 test JS (sebelumnya 5), build Vite lulus. Harness Chrome headless pada database QA: 351 kombinasi URL × ukuran layar lulus (kontrol tepat 40/44 px, tanpa overflow atau elemen keluar layar, tepi container identik, tanpa teks < 12 px, satu H1, tanpa error konsol). Interaksi menu, viewer, video, form, dan cetak diverifikasi di browser. Lighthouse dan perangkat fisik belum diuji.

Pembaruan (persetujuan pemilik, 23 November 2026): backup `20261123-121609-2fquqmk0` dibuat dan pemulihan in-memory terverifikasi, lalu migrasi `2026_11_24_000001_add_video_url_to_projects` dijalankan pada database instalasi. Dari 39 tabel, hanya `migrations` berubah (23 → 24); jumlah record 38 tabel lain identik. Kolom `projects.video_url` tersedia, `integrity_check` ok, `foreign_key_check` bersih. Health OK kecuali WARN MFA dan debug yang sudah diketahui (WARN batas unggah hanya muncul di CLI tanpa `scripts/php` dan hilang dengan pengaturan PHP server lokal).

### Manajemen Proyek Klien & Portal Buyer — Fase 1–6 selesai lokal (26 November 2026)

Seluruh 6 fase modul Proyek Klien tuntas secara lokal pada branch kerja `feat/client-projects-phase-1` sampai `feat/client-projects-phase-6` (tanpa push, tanpa mutasi `database/database.sqlite`):

- **Fase 1 (`ced66e6`):** Pondasi master status proyek/undangan/pembayaran/transaksi (`2026_11_25_100001`), 43 permission di `PermissionCatalog` & 4 role preset (`Account / Lead PIC`, `Project Developer`, `Finance / Billing`, `Buyer`) (`2026_11_25_100002`), dual-routing subdomain opsional (`admin.gavreka.id` / `client.gavreka.id` dengan fallback path lokal), dan 9 test (`ClientProjectFoundationTest`).
- **Fase 2 (`93cbf03`):** Profil buyer, tim multi-PIC, undangan buyer aman sekali pakai bertoken hash SHA-256 (`2026_11_25_200001`), Portal Buyer (`ClientPanelProvider` di `/client`), dan 10 test (`ClientBuyerAndInviteTest`).
- **Fase 3 (`d51a671`):** Proyek Klien, workflow status, estimasi per item, addendum dengan persetujuan buyer (`2026_11_25_300001`), isolasi 3-arah (Buyer / PIC & Developer / Admin kolaborasi aktif), dan 8 test (`ClientProjectWorkflowAndIsolationTest`).
- **Fase 4 (`6b56b78`):** Milestone, update progres, checklist interaktif, komentar buyer terpisah dari catatan internal tim, alur revisi, dan lampiran privat disk `client_private` (`2026_11_25_400001`), serta 10 test (`ClientProgressAndCommentsTest`).
- **Fase 5 (`196f4e9`):** Multiple Payment Gateway (Midtrans, Xendit, Duitku, TriPay, Manual Transfer) dengan kredensial Sandbox/Production terpisah terenkripsi, panduan setup interaktif + salin URL webhook, termin cicilan, bukti transfer manual, webhook terverifikasi & idempoten, invoice/kwitansi cetak HTML (`2026_11_25_500001`), dan 8 test (`ClientPaymentAndGatewaysTest`).
- **Fase 6 (`feat/client-projects-phase-6`):** Review & penilaian buyer (`client_project_reviews`: rating 1–5 + 4 sub-kriteria, masukan privat internal, persetujuan publikasi eksplisit, kunci otomatis `K11` + buka kunci berizin, balasan Gavreka, `ClientProjectReviewResource`), tabel append-only `client_notification_logs` tanpa PII/rahasia (`2026_11_25_600001`), sistem notifikasi multikanal 18 event (`ClientNotifier` + `ClientEventMail` bilingual memakai `mail/layout.blade.php` + plain-text dengan anti-self-notify, isolasi finansial Developer, CC kolaborasi Admin → Lead PIC, URL host benar `K14`, kejujuran SMTP), scheduler otomatis `gavreka:client-project-tick` (tiap 5 menit di `routes/console.php`, idempoten lewat `dedupe_key` + heartbeat `OperationalHealth`), metrik Proyek Klien di Beranda `/admin` memisahkan omzet Production/Manual dari Sandbox, integritas `UserReferences` / `Retention` / `LocalBackup` (`client_private` + dekripsi `payment_gateways`), serta 6 test baru (`ClientReviewsNotificationsAndSchedulerTest`) + perluasan `OperationsTest`.

Verifikasi penutup: `composer validate --strict`, `vendor/bin/pint --test`, `git diff --check`, **242 test aplikasi / 3.653 assertion** (SQLite `:memory:`, naik dari baseline pra-proyek-klien 180 test / 1.674 assertion; total +51 test proyek klien), **13 test UI JS** (0 gagal), dan build Vite (`npm run build`, 17 modul) seluruhnya lulus. QA browser multi-peran pada database QA terisolasi via harness Chrome headless CDP (karena Chrome desktop dengan DevTools remote debugging belum aktif) memeriksa 5 peran (Buyer, Admin, Owner, Lead PIC, Project Developer), Light/Dark mode, ID/EN, 4 ukuran layar (390/768/1280/1440 px): **30/30 pemeriksaan fungsional lulus**, **84/84 pemeriksaan viewport tanpa overflow horizontal**, **0 error konsol/halaman/jaringan**; server dan berkas QA dibersihkan setelah selesai.

Status database instalasi & keterbatasan jujur:
- Empat migrasi aditif Fase 3–6 (`2026_11_25_300001`–`600001`) **telah dijalankan** pada `database/database.sqlite` atas persetujuan pemilik (26 November 2026) setelah backup terverifikasi `20261126-130650-hgmqof9l` (restore `:memory:` lulus). Tabel bertambah 49 → 66 (+17 tabel Proyek Klien Fase 3–6), `migrations` 28 → 32, seluruh 48 tabel eksisting identik jumlah record-nya, `integrity_check` ok, `foreign_key_check` bersih, dan `gavreka:health` OK kecuali WARN yang sudah diketahui (MFA, debug, batas unggah CLI, dan heartbeat awal scheduler proyek klien).
- Transaksi live Production Payment Gateway (Midtrans/Xendit/Duitku/TriPay), pengiriman email SMTP sampai inbox nyata, serta konfigurasi DNS/SSL subdomain (`admin.gavreka.id` & `client.gavreka.id`) belum dapat diverifikasi karena kredensial Production, SMTP, dan akses DNS hosting belum tersedia.

### Sistem Pencatatan & Pelacakan Log Error (`System Error Tracker`) — 27 November 2026

Implementasi tuntas secara lokal pada branch kerja `feat/system-error-logs` (tanpa push, tanpa mutasi `database/database.sqlite`), mengikuti keputusan `K1`–`K6` ([ERROR-TRACKING.md](ERROR-TRACKING.md)):

- **Skema & Master Non-ENUM (`2026_11_27_100001`, `ErrorLogMastersSeeder`):** Master `error_severities` (5 kode inti terkunci: `emergency`, `critical`, `error`, `warning`, `notice` dengan bobot & warna/ikon badge) dan `error_statuses` (4 kode inti terkunci: `open`, `investigating`, `resolved`, `ignored`), tabel rekap ter-deduplikasi `system_error_logs` (`BusinessModel` — UUID v7, soft delete, kode referensi `ERR-YYYYMMDD-XXXXXX`, IP terenkripsi + `ip_hash`), serta tabel riwayat append-only `system_error_occurrences` (UUID v7, burst-protected maks 10/menit & 100 tersimpan/issue).
- **Mesin Penangkap, Redaksi, & Rekomendasi (`Services/ErrorTracking/*`):** `ErrorSanitizer` (redaksi rahasia/token/cookie/DSN/argumen trace & normalisasi path relatif), `ErrorFingerprint` (deduplikasi cerdas), `ErrorClassifier` (sumber/kategori/severity otomatis + filter noise `ValidationException`/`AuthenticationException`/404 default), `ErrorRecorder` (anti-recursion guard, anti-duplikasi `WeakMap` antara `reportable()` di `bootstrap/app.php` dan `MessageLogged` di `AppServiceProvider`, fail-safe penuh tanpa memecah `PublicError`, auto-reopen regresi `resolved` → `open` dengan audit `error_reopened_on_recurrence`), `ErrorAdvisor` (18 aturan solusi perbaikan lokal deterministik bilingual ID/EN), `ErrorAlertNotifier` + `SystemErrorAlertMail` (lonceng In-App ber-cooldown 15 menit + alert email opsional tanpa stack trace), serta `ErrorWorkflowService` transaksional berotorisasi server.
- **Admin Filament & RBAC (`2026_11_27_100002`):** Enam permission `error_logs.{view,update,resolve,delete,restore,force_delete}` pada `PermissionCatalog` & `AccessSeeder` (`Owner` semua, `Admin` tanpa `force_delete`) dengan `SystemErrorLogPolicy`. Menu baru **Log Error** (`/admin/error-logs`, grup `Sistem`) menampilkan navigation badge dinamis (`danger`/`warning`), 4 KPI ringkasan, 7 tab cepat, filter lengkap, bulk action berizin, serta halaman detail responsif dengan kartu Solusi Perbaikan, stack trace berpenanda `APP`, konteks tersanitasi, catatan resolusi, dan riwayat kemunculan.
- **Integrasi Ekosistem:** `DashboardMetrics::errorLogs()` & kartu Beranda, check `error_logs` & retensi di `OperationalHealth` + halaman `Operations`, pengaturan retensi/404/email alert di `SiteSettings`, perintah CLI retensi manual `gavreka:prune-error-logs` (dry-run bawaan, tidak dijadwalkan), `UserReferences`, `AuditPresentation`, verifikasi dekripsi `LocalBackup`, dan paritas penuh `lang/{id,en}`.

Verifikasi: `composer validate --strict`, `vendor/bin/pint --test`, `git diff --check`, **260 test aplikasi / 4.116 assertion** (SQLite `:memory:`, naik dari baseline 247 test / 3.781 assertion; +13 test / +335 assertion baru di `SystemErrorLogTest` + `LanguageParityTest` lulus), **13 test UI JS** (0 gagal), dan build Vite (`npm run build`, 17 modul) seluruhnya lulus.

Status database instalasi & keterbatasan jujur:
- Dua migrasi aditif (`2026_11_27_100001_create_system_error_logs_tables`, `2026_11_27_100002_add_error_log_permissions`) **telah dijalankan** pada `database/database.sqlite` atas persetujuan pemilik (27 November 2026, tanpa backup tambahan sesuai arahan). Tabel bertambah `67 → 71` (+4 tabel error log: `error_severities` 5, `error_statuses` 4, `system_error_logs` 0, `system_error_occurrences` 0), `permissions` `118 → 124` (+6), `role_has_permissions` `323 → 334` (+11: 6 Owner, 5 Admin), `migrations` `33 → 35`, data lama utuh, `PRAGMA integrity_check` ok, `PRAGMA foreign_key_check` bersih, dan `gavreka:health` OK (`error_logs` OK, `pending: 0`) kecuali WARN yang sudah diketahui (MFA, debug, batas unggah CLI).
- Pemeriksaan visual langsung di browser (4 viewport, Light/Dark mode) serta pengiriman alert email SMTP sampai inbox nyata belum dijalankan pada sesi ini.

### Penyempurnaan SMTP, UI/UX Portal Buyer & Admin, Riwayat Penyesuaian Estimasi, dan Notifikasi Lonceng — 27 November 2026

Penyempurnaan lanjutan pada branch kerja `feat/client-projects-phase-6` berdasarkan uji pakai langsung pemilik (tanpa push/deploy):

- **SMTP Runtime & Diagnostik Aman:** Konsolidasi konfigurasi mailer runtime lewat `App\Services\MailRuntimeConfig` (dipakai bersama oleh middleware, `SiteSettings`, `ContactReplies`, `AccountVerificationService`, `ClientInvitationService`, dan `ClientNotifier`) disertai diagnostik kegagalan uji kirim email yang aman tanpa mengekspos rahasia SMTP; koneksi `smtp.gmail.com:587` (App Password) terverifikasi `AUTH_OK` pada server lokal.
- **Polish UI/UX Admin & Portal Buyer:**
  - Halaman aktivasi undangan buyer (`/client/invite/{token}`) diselaraskan dengan gaya form auth admin, ikon mata password dirapikan, dan dropdown bahasa yang duplikat dengan switcher `ID | EN` dihapus (disinkronkan otomatis lewat hidden input).
  - Topbar Portal Buyer (`/client`) meratakan ikon notifikasi, toggle tema, dan profil pengguna ke pojok kanan; menu duplikat `Profil & Keamanan` di sidebar dihapus (cukup via menu profil pojok kanan atas).
  - Repeater `PIC Team` dan `Estimation / BOQ Line Items` memakai format tabel ringkas gaya `gs.POS` (`compact()->table()`) dengan pesan bantuan terbingkai rapi (`inline-hint`).
  - Seluruh input nominal uang memakai helper `ResourceFields::money()` (`Money::parseInput`/`formatInput`, pemisah ribuan + dukungan minus untuk addendum) dan seluruh kolom/input nominal uang rata kanan (`tabular-nums`).
  - Tombol aksi baris pada workspace proyek klien (pembayaran/termin, addendum, milestone, checklist, progress update, revisi, dan akses buyer) diseragamkan menjadi tombol icon-only dengan tooltip dan warna hover semantik (`x-ui.row-action`).
- **Riwayat Penyesuaian Estimasi, Balasan Admin & Notifikasi Lonceng Sinkron:**
  - Migrasi aditif `2026_11_27_000001_create_client_project_estimation_notes_table` + model `ClientProjectEstimationNote` (UUID v7, audit, soft delete, terdaftar di `ClientProject`, `Retention`, dan `UserReferences`) mencatat kronologi permintaan penyesuaian buyer, balasan admin/Lead PIC (`replyEstimationAdjustment`), dan snapshot nominal estimasi, tampil di Admin (terisolasi izin `viewFinancials`) maupun Portal Buyer.
  - Perbaikan akar masalah notifikasi lonceng yang tertahan di tabel `jobs` saat `QUEUE_CONNECTION=database`: `ClientNotifier` dan `PublishingObserver` kini memakai `notifyNow($notification->toDatabase())` sehingga notifikasi in-app langsung masuk ke tabel `notifications` tanpa memerlukan daemon queue worker.
- **Guard Undangan Duplikat Proyek:** `ClientInvitationService` menolak pengiriman undangan baru (dan resend) untuk email buyer yang sudah memiliki akses aktif atau undangan pending aktif pada proyek yang sama; modal `Undang Buyer ke Proyek` tidak lagi otomatis mengisi ulang email buyer utama yang sudah bergabung/diundang.
- **Durasi Ingat Saya (Remember Me) Terkonfigurasi di Admin:** Menambahkan `App\Services\AuthSessionConfig` dan pengaturan `remember_me_days` (1–365 hari, bawaan 30 hari) pada **Pengaturan → Keamanan**, diterapkan otomatis pada guard login Admin (`/admin/login`) dan Portal Buyer (`/client/login`).

Verifikasi: migrasi aditif `2026_11_27_000001` diterapkan pada `database/database.sqlite` tanpa menghapus data; `composer validate --strict`, `vendor/bin/pint --test --dirty`, `git diff --check`, build Vite (`npm run build`), dan **247 test aplikasi / 3.781 assertion** (SQLite `:memory:`) lulus seluruhnya. Pemeriksaan screenshot browser otomatis belum dilakukan di sandbox; verifikasi visual dilakukan langsung oleh pemilik di server lokal (`http://127.0.0.1:8026`). Deploy, push, MFA, kredensial Production gateway, dan DNS/SSL ditunda sesuai arahan pemilik.

### Penataan grup dan urutan menu admin — 27 November 2026

Branch kerja `feat/system-error-logs` (tanpa push/deploy):

- Grup dan urutan sidebar admin dipusatkan di `App\Filament\Shared\AdminNavigation` (sebelumnya tersebar di `RecordResource` dan tiap page/resource dengan angka sort campur aduk, mis. Log Aktivitas `-1` dan Matriks Permission terselip sebelum Pesan Masuk).
- Struktur baru: **Konten** (Artikel, Proyek, Halaman, Terjadwal, Media, Menu Navigasi) → **Taksonomi** (Kategori, Tag) → **Proyek Klien** (Proyek Klien, Buyer / Klien, Undangan Buyer, Pembayaran & Tagihan, Review & Penilaian) → **Pesan & Pengunjung** (Pesan Masuk, Histori Kunjungan) → **Pengguna & Akses** (Pengguna, Role & Permission, Matriks Permission) → **Master Data** (seluruh status & transisi per domain; sebelumnya bernama "Penerbitan" walau berisi status klien/pembayaran) → **Sistem** (Pengaturan, Payment Gateway, Operasional, Log Error, Log Aktivitas).
- Label "Transisi Status" menjadi "Transisi Penerbitan" / "Publication Transitions" agar tidak rancu dengan "Transisi Proyek Klien". Kunci terjemahan baru `admin.nav_engagement` dan `admin.nav_access` (ID/EN).
- Urutan modul picker/matriks permission (`PermissionCatalog::MODULES`) diselaraskan dengan urutan menu. Tidak ada perubahan permission, route, atau data.
- Test baru `tests/Feature/AdminNavigationTest` memeriksa struktur menu Owner (ID), label grup EN, pemetaan wajib setiap menu, dan grup tersembunyi bila tidak ada item berizin.

Verifikasi: `composer validate --strict`, `vendor/bin/pint --test`, `git diff --check`, build Vite (`npm run build`), dan **268 test aplikasi / 4.182 assertion** (SQLite `:memory:`) lulus. Pemeriksaan visual sidebar di browser belum dilakukan pada sesi ini.

### Perapihan detail Log Error, dropdown modal/tabel, dan tampilan sidebar — 27 November 2026

Branch kerja `feat/system-error-logs` (tanpa push/deploy):

- **Header kartu rata kanan (`.gv-card-header`):** Aturan `.gv-card-header > div { flex: 1 }` dipersempit ke `> div:first-of-type`, sementara blok trailing (`> div:not(:first-of-type)`, termasuk badge *Solusi Perbaikan yang Disarankan*, tombol *Salin Stack Trace* pada `error-log-detail.blade.php`, dan grup aksi kartu lain) kini `flex: none; margin-inline-start: auto` sehingga menempel rapi di pojok kanan kartu.
- **Toolbar aksi detail Log Error & warna tombol modal (`SystemErrorLogHandlers/ViewRecord`, `SystemErrorLogResource`, `AdminDefaults`):** Deretan 6 tombol berwarna-warni diringkas menjadi hierarki tenang 3 kontrol: aksi utama `primary` (`Tandai Selesai` / `Buka Kembali` / `Pulihkan`), aksi sekunder netral (`Tugaskan PIC`), dan menu dropdown `Lainnya` (`ActionGroup` berisi `Selidiki`, `Abaikan`, serta `Hapus` di bawah pemisah). Tombol `Kembali ke Daftar` yang duplikat dengan breadcrumb dihapus; label `error_logs.actions.more` disiapkan bilingual (ID/EN). Tombol submit modal non-destruktif (termasuk *Tandai Selesai* dari tabel maupun massal) diseragamkan memakai `primary` navy lewat `AdminDefaults`, bukan warna hijau/kuning mencolok (aksi destruktif tetap `danger`).
- **Anti-clipping dropdown global (`resources/js/dropdown-escape.js` + `gavreka.css`):** Select di dalam modal, filter tabel, dan table repeater kini otomatis memakai `fi-fixed-positioning-context` bawaan Filament (menghapus `fi-absolute-positioning-context` pada modal) sehingga panel tetap bebas dari potongan `overflow` sambil menjaga focus trap (`x-trap`); panel `DateTimePicker` dalam wadah scroll diposisikan fixed dengan flip otomatis; `.fi-ta-ctn` dibuka ke `overflow: visible` agar dropdown header tabel tidak terpotong.
- **Sidebar (`components.css`):** Ditambahkan jarak bawah `padding-bottom: 32px` (`24px` saat ciut) agar menu terbawah tidak menempel tepi layar, dan scrollbar vertikal putih bawaan disembunyikan (`scrollbar-gutter: auto`, `scrollbar-width: none`, `::-webkit-scrollbar { display: none }`) tanpa mematikan scroll.
- **Verifikasi:** Ditambahkan 3 unit test JS (`tests/Js/dropdown-escape.test.mjs`) dan perluasan test aksi detail & warna tombol modal pada `tests/Feature/SystemErrorLogTest.php`; `composer validate --strict`, `vendor/bin/pint --test`, `npm run test:ui` (16/16), `npm run build`, dan **268 test aplikasi / 4.198 assertion** (SQLite `:memory:`) lulus. Pemeriksaan visual langsung di browser setelah perubahan tombol modal belum dilakukan oleh agen.

### Sistem Manajemen & Pemantauan Antrean (`Queue & Jobs Monitor`) — 27 November 2026

Implementasi tuntas secara lokal pada branch kerja `feat/queue-management` (tanpa push, tanpa mutasi `database/database.sqlite`), mengikuti keputusan desain `K1`–`K6` ([QUEUE-MANAGEMENT.md](QUEUE-MANAGEMENT.md)):

- **Skema & Master Non-ENUM (`2026_11_27_200001`, `QueueMastersSeeder`):** Master `queue_channels` (5 channel inti terkunci: `payment`, `email`, `whatsapp`, `backup`, `system` lengkap dengan prioritas, ikon, warna, `default_max_tries`, timeout, & backoff — extensible untuk channel baru tanpa ubah skema/menu) dan `queue_statuses` (6 status inti terkunci: `queued`, `processing`, `retrying`, `completed`, `failed`, `cancelled`), tabel eksekusi `queue_job_runs` (`BusinessModel` — UUID v7, soft delete, kode referensi `JOB-YYYYMMDD-XXXXXX`, progres `0–100%`, `processed_items/total_items`, `current_step`, `retry_spec` terenkripsi, relasi `batch_id`, `parent_run_id`, & `system_error_log_id`), serta tabel kronologi append-only `queue_job_events` (UUID v7, burst-protected maks 100/run).
- **Engine Job, Pelacakan Progres, & Multi-Channel (`Jobs/*`, `Services/Queue/*`):** Base `ManagedJob` + trait `TracksQueueProgress` (`reportProgress`, `advanceProgress`, `recordStep`, `setResultSummary`, `checkCancellation`), `QueueTracker` (listener event queue Laravel yang fail-safe & anti-rekursi, melacak baik `ManagedJob` maupun job Laravel standar dengan `saveQuietly()` agar tidak membanjiri `activity_log`), `QueuePayloadSanitizer` (redaksi rahasia + masking email/HP), `QueueAlertNotifier` (lonceng In-App ber-cooldown 15 menit saat gagal permanen), `QueueWorkflowService` (retry, cancel atomik/kooperatif, dispatch backup, worker tick berbatas memori + heartbeat), serta command `gavreka:queue-tick` tiap menit di `routes/console.php` (ramah shared hosting tanpa daemon wajib dan kompatibel `queue:work`). Implementasi Job nyata tersedia untuk 5 channel: `SendQueuedMailJob` (`email`, sakelar opsional `queue_async_mail`, lonceng In-App tetap sinkron `notifyNow()`), `SendWhatsAppMessageJob` (`whatsapp` via `WhatsAppChannel`), `RunLocalBackupJob` (`backup` dengan 5 checkpoint progres `LocalBackup`), `ProcessPaymentFollowUpJob` (`payment`), serta `RunOperationalHealthJob` & `ProcessBatchItemJob` (`system` & dukungan `Bus::batch`).
- **Admin Filament & RBAC (`2026_11_27_200002`):** Delapan permission `queues.{view,retry,cancel,dispatch,manage,delete,restore,force_delete}` pada `PermissionCatalog` & `AccessSeeder` (`Owner` semua, `Admin` tanpa `manage` & `force_delete`) dengan `QueueJobRunPolicy` & `QueueChannelPolicy`. Menu **Antrean** (`/admin/queues`, grup `Sistem`, urutan `35`) menampilkan navigation badge dinamis (`danger`/`info`), 4 KPI ringkasan + status heartbeat worker, strip filter interaktif per channel, 7 tab status persisten (`PersistsActiveTab`), komponen progress bar bersama (`x-ui.progress-bar`), polling kondisional 5 detik saat aktif, aksi retry/cancel/bulk berizin, serta halaman detail 2 kolom responsif (progress bar live `wire:poll.4s`, ringkasan batch, error & stack trace tersanitasi + tautan ke Log Error, payload/hasil, metadata, dan kronologi langkah). Master **Channel Antrean** (`/admin/queue-channels`) terdaftar di grup `Master Data`.
- **Integrasi Ekosistem:** `DashboardMetrics::queues()` + kartu Beranda & pintasan, check `queue_worker` & kandidat retensi di `OperationalHealth` + `Operations`, pengaturan `queue_retention_days` & `queue_async_mail` di `SiteSettings`, perintah CLI retensi manual `gavreka:prune-queues` (dry-run bawaan, melindungi antrean aktif), `UserReferences`, `AuditPresentation`, verifikasi dekripsi `queue_job_runs.retry_spec` di `LocalBackup`, integrasi dua arah `SystemErrorLog` (`source = 'queue'`), serta paritas penuh `lang/{id,en}`.

Verifikasi: `composer validate --strict`, `vendor/bin/pint --test`, `git diff --check`, **278 test aplikasi / 4.369 assertion** (SQLite `:memory:`, +10 test / +171 assertion baru di `QueueManagementTest` serta pembaruan `AdminNavigationTest` & `LanguageParityTest`), **16 test UI JS** (0 gagal), dan build Vite (`npm run build`, 18 modul) seluruhnya lulus.

Status database instalasi & keterbatasan jujur:
- Dua migrasi aditif (`2026_11_27_200001_create_queue_management_tables`, `2026_11_27_200002_add_queue_permissions`) **telah dijalankan** pada `database/database.sqlite` atas persetujuan pemilik (27 November 2026) setelah backup terverifikasi `20261127-154506-lip62hrm` (restore `:memory:` lulus). Tabel bertambah `71 → 75` (+4 tabel antrean: `queue_channels` 5, `queue_statuses` 6, `queue_job_runs` 0, `queue_job_events` 0), `permissions` `124 → 132` (+8), `role_has_permissions` `334 → 348` (+14: 8 Owner, 6 Admin), `migrations` `35 → 37`, `PRAGMA integrity_check` ok, `PRAGMA foreign_key_check` bersih, cache permission dibersihkan, dan `gavreka:health` OK (`queue_worker` OK, `migrations` OK, `backup` OK) kecuali WARN yang sudah diketahui.
- Pemeriksaan visual langsung di browser (4 viewport, Light/Dark mode) serta pengiriman SMTP/WhatsApp produksi nyata belum dijalankan pada sesi ini.

### Pengiriman Keluar Berbasis Antrean (Queue-First), Multi-User Pengirim Email, & Pemetaan per Jenis Email — 28 November 2026

Penyempurnaan lanjutan pada branch kerja `feat/queue-management` (tanpa push/deploy):

- **Queue-First Outbound Delivery (Email & WhatsApp):** Seluruh proses pengiriman Email (`SiteSettings` email uji, `ContactReplies`, `ClientInvitationService`, `ClientNotifier`, `AccountVerificationService`, `ErrorAlertNotifier`) dan WhatsApp (`SiteSettings` WA uji, `AccountVerificationService`) kini secara bawaan masuk ke Antrean terlebih dahulu (`SendQueuedMailJob` / `SendWhatsAppMessageJob`, `queue_async_mail` bawaan `true`), lalu diproses worker (`gavreka:queue-tick` / `queue:work` / tombol *Proses Antrean* di `/admin/queues`). Notifikasi lonceng In-App (`notifyNow`) tetap instan. Job yang membawa OTP verifikasi atau tautan aktivasi sekali pakai tidak menyimpan `retry_spec` maupun menyalin rahasia ke `payload_summary`.
- **Menu Pengirim Email (`/admin/mail-senders`) & Pemilihan User Pengirim (`2026_11_28_000001_create_mail_sender_accounts_table`):** Model bisnis `MailSenderAccount` (UUID v7, audit, soft delete, `smtp_password` terenkripsi & otomatis disamarkan `[REDACTED]` di audit, eksklusivitas `is_default`, tautan opsional ke `User`, pemetaan `purposes`) bersama `MailSenderResolver` memungkinkan pengiriman memakai SMTP global atau SMTP khusus per profil maupun memilih langsung `User` internal di modal pengiriman (Email Uji, Balas Pesan Kontak, Undangan/Kirim Ulang Buyer, dan menu *Antrekan Tugas* di `/admin/queues`). Terintegrasi dengan `AdminNavigation` (grup `Sistem`, urutan `15`), `MailSenderAccountPolicy`, `LocalBackup::verify()`, `Retention::TRASH_MODELS`, `UserReferences`, dan paritas penuh `lang/{id,en}`.
- **Pemetaan Pengirim per Jenis Email & Tata Letak 2 Kolom di Pengaturan (`SiteSettings`):** Tab **Email & Notifikasi** kini memakai layout 2 kolom responsif (kiri: *Pengirim* + *Server SMTP*; kanan: *Pemetaan Pengirim per Jenis Email* dengan pintasan *Kelola Pengirim* untuk ke-7 jenis email `general`, `contact_reply`, `client_project`, `billing`, `invitation`, `verification`, `error_alert`, serta sakelar `mail_sender_strict` untuk mengunci pilihan pengirim di server dan modal pengiriman; bagian bawah full-width: *WhatsApp OTP* dan *Notifikasi*).
- **Verifikasi:** `composer validate --strict`, `vendor/bin/pint --test`, `git diff --check`, **283 test aplikasi / 4.517 assertion** (SQLite `:memory:`, termasuk 5 test baru pada `QueueOutboundAndMailSendersTest`), **16 test UI JS**, dan build Vite (`npm run build`) lulus seluruhnya.
- **Status database instalasi & keterbatasan jujur:** Migrasi aditif `2026_11_28_000001_create_mail_sender_accounts_table` **telah dijalankan** pada `database/database.sqlite` (28 November 2026) setelah backup terverifikasi `20261128-021243-by3byzoc` (restore `:memory:` lulus); tabel bertambah `75 → 76`, `PRAGMA integrity_check` ok, `PRAGMA foreign_key_check` bersih. Penambahan tombol *Tambah Pengirim* langsung di Pengaturan, perapihan header section (`fi-section-header-content`), nilai bawaan `'default'` pada dropdown pemetaan, serta pengaman `Schema::hasTable()` pada `AuditPresentation::lookups()` turut diterapkan. Pemeriksaan visual langsung di browser setelah perapihan CSS dilakukan oleh pemilik di server lokal (`http://127.0.0.1:8026`).

### Audit menyeluruh lintas panel (Admin, Portal Buyer, Publik, & Frontend) — 28 November 2026

Audit menyeluruh terhadap seluruh menu Admin, Portal Buyer (`/client`), rute publik, layanan backend, serta JS/CSS pada branch kerja `feat/queue-management` (tanpa migrasi baru, tanpa mutasi `database/database.sqlite`, tanpa push/deploy):

- **Keamanan, RBAC, & Redaksi Rahasia:**
  - `RecordPolicy` memblokir non-Owner mengubah/menghapus/memulihkan/menghapus permanen pengguna ber-role `Owner` serta menghapus role `Owner`; `PermissionGrants::sync()` menjaga permission role `Owner` tetap immutable di server.
  - `ClientProjectHandlers/ViewRecord` menambahkan `visible()`/`authorize()` & guard aksi pada seluruh modal finansial, pembayaran, addendum, milestone, checklist, progres, komentar, catatan internal, dan review; `ClientProjectResource` + `CreateRecord`/`EditRecord` membatasi dan membersihkan `internal_notes` bila aktor tidak memiliki `client_progress.internal_note`; `ClientProjectPolicy` menyelaraskan otorisasi review dengan `ClientProjectReviewPolicy`.
  - `ClientAttachment::forceDeleted()` menunda penghapusan berkas fisik ke `DB::afterCommit()` agar dry-run `Retention::pruneTrash(false)` tidak menghapus berkas fisik privat di disk.
  - `WebsiteContext` mengecualikan endpoint Livewire 4 ber-hash (`/livewire-*/`) dan webhook pembayaran (`/webhooks/payments/*`) dari mode pemeliharaan `503` serta menambahkan header `X-Frame-Options: SAMEORIGIN`; `bootstrap/app.php` menambahkan `smtp_password` & `data.smtp_password` ke `dontFlash`; `AuditObserver` menyamarkan `retry_spec`/`ip_address`; `ErrorSanitizer::sanitizeUrl()` menyamarkan segmen token pada URL undangan, verifikasi email, dan reset password; `QueueJobRun::canBeRetried()` memblokir pengulangan job pembawa rahasia sekali pakai (OTP/undangan).
- **Email, Antrean, Log Error, Audit, & Integritas Konten:**
  - `MailRuntimeConfig`, `MailSenderResolver`, dan `SendQueuedMailJob` memulihkan konfigurasi SMTP global di blok `finally` (`restoreGlobal()`) agar kredensial SMTP kustom tidak bocor antar job worker; `MailSenderAccountResource` menguji akun spesifik tanpa dibajak aturan `mail_sender_strict`; `SiteSettings` memeriksa host SMTP yang dikirim saat validasi `require_email_verification`; `ClientNotifier` dan `ErrorAlertNotifier` menggunakan `MailSenderResolver` lengkap pada mode sinkron serta menghilangkan double-escaping pada subjek/pesan notifikasi.
  - `QueueTracker` mencocokkan `laravel_job_uuid` sebelum `run_uuid` saat `queue:retry`; `QueueChannel` menambahkan validasi ikon Heroicon dan fallback aman (`resolveSafeIcon`) agar tidak menyebabkan `SvgNotFound` 500; perbaikan duplikasi kolom `code` di `QueueChannelResource`, perbaikan filter `stale_only`, penangkapan error sinkron di aksi `Antrekan Tugas`, pemakaian `$this->getRecord()` di view detail Antrean & Log Error, serta validasi `dashboard.access` pada penugasan PIC `ErrorWorkflowService`.
  - `AuditPresentation::lookups()` meresolusi label referensi baik pada snapshot *Sebelum* maupun *Sesudah* (termasuk `contact_status_id`, `approved_by`, `admin_replied_by`); `ActivityResource` melengkapi daftar event & terjemahan ID/EN; `PageTranslation` diikutsertakan pada `gavreka:publish-scheduled`, `PublishingObserver`, `ScheduledContent`, `OperationalHealth`, dan guard hapus `PublicationStatus`; `ContactMessage` membersihkan balasan pada `forceDelete()` dan mencegah assignee nonaktif memblokir `markRead`; `Post`/`Project` membersihkan draft, alias slug, dan revisi saat `forceDelete()`; `Category` menjaga perubahan tipe saat masih dipakai; `AccountRecoveryCodes` mencari email case-insensitive.
- **Proyek Klien, Pembayaran, Webhook, & Portal Buyer:**
  - `ClientNotifier` menekan notifikasi invoice/pengingat/hasil pembayaran ke buyer selama proyek masih berstatus tidak terlihat buyer (`draft`); `ClientProjectItem` mereset subtotal ke `0` saat item RAB terakhir dihapus; `ClientProjectWorkflow` menambahkan `updateAddendum()` serta validasi delta non-nol dan batas durasi; `ClientAttachmentService` mengizinkan peran Finance (`client_payments.view`) mengakses bukti bayar.
  - `ClientPaymentService` menangani termin terhapus lembut pada webhook secara rapi (`422` + log, tanpa 500), menutup otomatis bukti transfer manual tertunda saat gateway melunasi termin, memvalidasi tanggal transfer terhadap zona waktu tampilan (`Asia/Jakarta`), dan menolak review bukti pada termin batal/refund; `ClientProject::paymentSummary()` dan tab pembayaran Portal Buyer menyelaraskan `production_paid_total` & `remaining_total` agar pelunasan Sandbox tidak mengaburkan sisa tagihan nyata; `DashboardMetrics` memformat total sandbox per mata uang.
  - Perbaikan URL lintas host/subdomain (`route('site.home')` di workspace switcher dan `route('payments.return')` di `PaymentGatewayResource`), pemulihan empty state pada `ListRecords`, penghapusan duplikasi judul di `ViewClientProject`, penambahan tombol aksi addendum di banner *Perlu Tindakan*, penghitungan tagihan belum lunas di badge *Perlu Tindakan* Beranda Buyer, validasi `expires_at` pada tautan *Lanjutkan Checkout*, serta perbaikan cetak kwitansi/invoice.
- **Frontend JS, CSS, & Build:**
  - `unsaved-changes-modal.js` memulihkan URL address bar saat membatalkan `popstate` (Browser Back), mengecualikan tautan `mailto:`/`tel:`/unduhan berkas dan seluruh varian `wire:navigate*`, serta memberi timeout pemulihan otomatis pada `bypassBeforeUnload`; `EditRecord`/`CreateRecord::getCancelFormAction()` memakai tautan SPA agar tombol *Batal* selalu memicu modal konfirmasi terkunci secara konsisten.
  - `datepicker.js` tidak membuka ulang panel tanggal yang sudah terbuka dan mengabaikan klik pada tombol/tautan di dalam suffix; `components.css` menghapus aturan `width: 112px !important` yang merusak proporsi kolom repeater tabel di layar sempit; `theme-variables.blade.php` menambahkan atribut `nonce` opsional pada `<style>`; `package.json` membersihkan cache `.vite` dan `public/hot` otomatis pada `npm run build`.
- **Verifikasi:** Crawler in-memory 176 rute (71 Admin × ID/EN, 7 Buyer × ID/EN, 20 Publik: 0 HTTP 500, 0 kunci terjemahan bocor), `composer validate --strict`, `vendor/bin/pint --test`, `git diff --check`, build Vite (`npm run build`, 19 modul), **24 test UI JS** (0 gagal), dan **296 test aplikasi / 4.626 assertion** (SQLite `:memory:`, termasuk 12 test regresi baru di `FullPlatformAuditFixesTest` dan pembaruan `AccessHardeningTest`) lulus seluruhnya. Pemeriksaan visual langsung di browser belum dilakukan oleh agen pada sesi ini.

### Gelombang 1 — Hardening Keamanan & Perbaikan Bug Kritis Pra-Deploy — 5 Desember 2026

Perbaikan pada branch kerja `fix/security-wave-1` (tanpa migrasi baru, tanpa mutasi `database/database.sqlite`, tanpa push/deploy):

- **Transport, Proxy, & Sesi (`H1`, `H3`):** Menambahkan konfigurasi `TRUSTED_PROXIES` (`config/gavreka.php`, `TrustProxies::at()` di `AppServiceProvider`), default `SESSION_SECURE_COOKIE=true` saat produksi (`config/session.php`), serta `URL::forceScheme('https')` saat produksi/HTTPS. Memasang `AuthenticateSession` pada seluruh rute terautentikasi kustom di `routes/web.php` serta `RequireConfiguredMfa` + `RequireVerifiedChannels` pada rute admin kustom (dengan tetap menjaga 404 anti-IDOR bagi guest). `AccountRecoveryCodes::recoverPassword()` kini menghapus seluruh sesi database aktif user pasca-recovery dan menambah throttle per-email.
- **Anti-SSRF, Kebocoran Unggahan, & Header Keamanan (`H2`, `H4`, `H5`):** `WhatsAppChannel` memblokir endpoint IP privat/loopback/metadata/kredensial URL, menambah allowlist opsional `WHATSAPP_ALLOWED_HOSTS`, menonaktifkan redirect HTTP (`withoutRedirecting()`), dan mengetatkan versi Graph API ke `/^v\d+\.\d+$/` (dipakai konsisten di `SiteSettings`). Kedua `MarkdownEditor` proyek klien (`ClientProjectResource::scope_markdown`, `ViewRecord::body_markdown`) menonaktifkan upload drag/paste ke disk publik via `->fileAttachments(false)`. `WebsiteContext` dan `PublicError` menambahkan `Permissions-Policy`, baseline `Content-Security-Policy` (`frame-ancestors 'self'; object-src 'none'; base-uri 'self'`), serta `Strict-Transport-Security` di produksi HTTPS. `ClientAttachmentController` memaksa `Content-Disposition: attachment` untuk PDF unggahan dan menambahkan `Content-Security-Policy: default-src 'none'; sandbox`.
- **Payment Webhooks, Password Reset, Enkripsi Job, & Hardening Menengah (`M1`–`M7`, `L1`–`L3`):** `ClientPaymentService` mengunci termin + memakai ulang transaksi pending aktif pada `initiateGatewayCheckout()`, memvalidasi `checkout_url` terhadap daftar host HTTPS resmi per driver, menangani webhook `STATUS_REFUNDED` (dengan `allowProtectedMutation` + notifikasi finance/buyer), serta mencatat peringatan eksplisit bila transaksi kedua melunasi termin yang sudah lunas; `AbstractPaymentDriver::sanitizePayload()` membatasi kedalaman (5) dan jumlah key (100). `AppServiceProvider` menetapkan `Password::defaults()` minimal 12 karakter (huruf + angka); `RequestPasswordReset` (Admin & Buyer) serta `RecoverAccount` menerapkan Turnstile & respons generik anti-enumerasi email. `SendQueuedMailJob` dan `SendWhatsAppMessageJob` menerapkan `ShouldBeEncrypted` (didukung dekripsi transien metadata di `QueueTracker`). `ErrorSanitizer::sanitizeUrl()` ikut menyamarkan token mode subdomain (`/invite/`, `/verify-email/`). `ContentRenderer` membatasi `max_nesting_level` (25) & `max_delimiters_per_line` (50); validasi `url:http,https` diterapkan pada tautan sosial/profil; `PaymentDocumentController` memakai `Theme::hex()`; `MailSenderAccount` menyembunyikan `smtp_password`; batas 8 lampiran diterapkan di `ClientProgressService::postComment()`; `config/livewire.php` menghapus `svg` dari `preview_mimes`; `config/filesystems.php` menonaktifkan `local.serve`; `public/.htaccess` dan `storage/app/public/.htaccess` diperketat; `OperationalHealth` menandai `APP_DEBUG=true` di produksi sebagai `fail`; `RequireVerifiedChannels` memakai regex anchored untuk path Livewire.
- **Bug Kritis Operasional & SEO:** Memperbaiki bug pengelompokan `orWhere` pada `SystemErrorLogResource::assigneeOptions()` yang sebelumnya membocorkan admin soft-deleted; menaikkan `queue.connections.{database,redis}.retry_after` ke `660` detik (> timeout backup `600s`) dan mengaktifkan `after_commit => true` (dengan override `DB_QUEUE_AFTER_COMMIT=false` khusus `phpunit.xml`); mengaktifkan SQLite `WAL` + `busy_timeout=5000` + `synchronous=NORMAL` di `config/database.php`; serta menambahkan `Disallow: /client` pada `robots.txt` mode path (`DiscoveryController`).
- **Verifikasi:** `composer validate --strict`, `vendor/bin/pint --test`, `git diff --check`, build Vite (`npm run build`, 19 modul), **24 test UI JS** (0 gagal), dan **306 test aplikasi / 4.705 assertion** (SQLite `:memory:`, termasuk 10 test regresi baru di `SecurityWave1HardeningTest`) lulus seluruhnya. Pemeriksaan visual langsung di browser belum dijalankan oleh agen pada sesi ini.

### Gelombang 2 — Performa & Kesiapan Produksi MySQL — 5 Desember 2026

Perbaikan performa, eliminasi query N+1, indeks jalur panas MySQL/SQLite, serta kesiapan backup & retensi produksi pada branch kerja `perf/production-wave-2` (berbasis `fix/security-wave-1`, tanpa mutasi `database/database.sqlite`, tanpa push/deploy):

- **Memoisasi Pengaturan & Konfigurasi SMTP Lazy:**
  - `SiteSettings` menambahkan memo in-memory per-request (`$memo`, `$secretMemo`, `flushMemo()`) dengan invalidasi otomatis dari `SiteSettings::put()` serta hook model `Setting` (`saved`/`deleted`).
  - `WebsiteContext` menghapus pemanggilan eager `MailRuntimeConfig::apply()` pada setiap request publik; `AppServiceProvider` memindahkannya ke hook lazy `beforeResolving('mail.manager')` lengkap dengan penjaga override SMTP kustom (`MailRuntimeConfig::setCustomOverride()` / `MailSenderResolver::apply()` & `restoreGlobal()`) dan penerapan eksplisit di `RequestPasswordReset` sehingga halaman publik tidak lagi meng-query/mendekripsi `smtp_password`.
- **Eliminasi N+1, Optimasi Scheduler, & Perbaikan Agregasi:**
  - `ClientProjectPolicy::isAssignee()` memanfaatkan relasi `assignees` yang sudah dimuat (0 query pivot tambahan pada daftar proyek), sementara `accessAsBuyer()` sengaja tetap memeriksa DB secara langsung agar pencabutan akses buyer langsung berlaku.
  - `QueueJobRunResource` menggabungkan seluruh agregasi `channelSummaries()` dari ~21 query menjadi 1 query `GROUP BY`, meringkas `summaryStats()` dan `getNavigationBadge()`, serta meng-cache pengecekan `Schema::hasTable()` (juga diterapkan di `SystemErrorLogResource`).
  - `ViewClientProject` (Portal Buyer) menerapkan lazy loading per tab aktif (`overview`, `progress`, `payments`, `files`, `reviews`), menghapus query `checklistItems` duplikat, dan eager-load `author.roles.permissions` tanpa mengorbankan akurasi badge banner/sidebar.
  - `RecordWebsiteVisit` memindahkan pencatatan kunjungan ke `terminate()` pasca-respons + cache pengecekan tabel; `DashboardMetrics` memperbaiki pencampuran mata uang pada `sandbox_paid_total` (`sandbox_by_currency`); `ClientProjectTickCommand` dan `ProcessPaymentFollowUpJob` mengganti `whereDate()` non-sargable dengan filter tanggal sargable portabel SQLite/MySQL.
- **Migrasi Indeks Jalur Panas (Aditif):**
  - Menambahkan migrasi `database/migrations/2026_12_05_000001_add_hot_path_performance_indexes.php` (17 indeks pada 14 tabel: `activity_log`, `client_project_buyers`, `client_payment_transactions`, `client_payment_terms`, `queue_job_runs`, `website_visits`, `page_translations`, `contact_messages`, `content_slug_aliases`, `client_project_revisions`, `client_checklist_items`, `jobs`, `client_notification_logs`, `client_payment_webhook_logs`) lengkap dengan `down()` rollback dan guard `Schema::hasTable()`. **Catatan:** migrasi ini baru diuji di SQLite `:memory:` dan belum dijalankan pada `database/database.sqlite` lokal.
- **Dukungan `mysqldump`, Rotasi Backup, & Retensi Log Teknis Manual:**
  - `LocalBackup` mendukung driver `mysql`/`mariadb` lewat `mysqldump` dengan file kredensial sementara `0600` (`--defaults-extra-file`, tanpa password di argumen CLI), kompresi `database.sql.gz`, verifikasi stream gzip + footer dump, rotasi backup otomatis (`GAVREKA_BACKUP_KEEP_COUNT=14`, opsi `--keep=` di `LocalBackupCommand`), serta sampling verifikasi (`verify_sample_limit=500`) pada tabel log bervolume tinggi (`website_visits`, `system_error_occurrences`) untuk mencegah OOM. `routes/console.php` menambahkan `->runInBackground()` pada empat task scheduler utama.
  - `Retention` + perintah manual baru `gavreka:prune-technical-logs` (`PruneTechnicalLogs`, dry-run default, `--force`, `--days=`, tidak dijadwalkan otomatis, diaudit sebagai `technical_logs_pruned`, tercakup di `OperationalHealth` dan terjemahan ID/EN) membersihkan `client_notification_logs`, `client_payment_webhook_logs`, `account_verifications`, `failed_jobs`, serta `notifications` yang sudah dibaca (`read_at IS NOT NULL`) sambil mempertahankan notifikasi belum dibaca.
- **Verifikasi:** `composer validate --strict`, `vendor/bin/pint --test`, `git diff --check`, build Vite (`npm run build`, 19 modul), **24 test UI JS** (0 gagal), dan **314 test aplikasi / 4.800 assertion** (SQLite `:memory:`, termasuk 8 test regresi baru di `ProductionPerformanceWave2Test`) lulus seluruhnya. Pemeriksaan terhadap server MySQL/MariaDB nyata (`mysqldump` langsung) serta pemeriksaan visual browser belum dijalankan pada sesi ini.

### Gelombang 3 — Fitur Bisnis, Kesiapan KYC Gateway, & Refactor Modular — 5 Desember 2026

Penerapan migrasi indeks Gelombang 2 pada SQLite lokal (`2026_12_05_000001_add_hot_path_performance_indexes` DONE) serta pengembangan fitur bisnis & refactor kelas besar pada branch `feat/business-refactor-wave-3`:

- **Halaman Legal ToS & Refund untuk KYC Payment Gateway:**
  - `Page::SYSTEM_CODES` diperluas menjadi `['about', 'privacy', 'terms', 'refund']` dengan `Page::LEGAL_CODES = ['privacy', 'terms', 'refund']` (terlindungi dari penghapusan dan perubahan kode sistem).
  - `ContentDefaults` & `SiteSeeder` menyediakan isi bilingual default (`id`/`en`) untuk **Syarat & Ketentuan (`terms`)** dan **Kebijakan Pengembalian Dana & Pembatalan (`refund`)** secara idempoten.
  - Helper `Support/LegalPages` (memo per-request via 1 query `JOIN`, tanpa kebocoran draft, di-flush otomatis saat `PageTranslation` diubah) menautkan seluruh dokumen legal terbit di footer publik (`website/layout.blade.php`), sidebar navigasi dokumen legal (`website/page.blade.php`), dan kaki dokumen Invoice/Kwitansi.
- **Upgrade Invoice/Kwitansi, Tombol Pengingat Manual, & Ekspor Finance CSV Aman:**
  - `SiteSettings` menambahkan bagian *Identitas Penagihan & Invoice* (`client_billing_company_name`, `client_billing_address`, `client_billing_phone`, `client_billing_tax_id`, `client_billing_footer_note_{id,en}`).
  - `PaymentDocumentController` & `resources/views/payments/document.blade.php` ditingkatkan dengan logo merek, kop legal badan usaha & NPWP, `@page` print A4, rincian DPP/Pajak (`Include`/`Exclude`), ringkasan kontrak proyek (nilai aktif, sudah dibayar, sisa), referensi transaksi gateway (`order_id`, `provider_reference`, `payment_channel`) maupun bukti transfer manual terverifikasi, catatan kaki bilingual, dan tautan ToS/Refund.
  - `ClientPaymentTermPolicy::remind()`, `ClientPaymentService::sendManualReminder()`, `ClientPaymentTermResource` (`sendReminder`), dan tab Pembayaran `ViewRecord` (`sendPaymentReminder`) menyediakan tombol pengingat pembayaran manual dengan cooldown anti-spam server-side **60 menit per invoice**, pemilih pengirim `MailSenderResolver` (`purpose = 'billing'`, menghormati `mail_sender_strict`), antrean email + notifikasi In-App, serta audit eksplisit `payment_reminder_sent`.
  - `Services/ClientFinanceExporter` & tombol header *Ekspor CSV* pada `ClientPaymentTermHandlers/ListRecords` mengalirkan CSV UTF-8 (BOM + `chunk(200)`) sesuai cakupan kepemilikan/permission (`forInternalUser`), default mengecualikan `[SANDBOX]`, menetralkan OWASP CSV formula injection (`=`, `+`, `-`, `@`, `\t`, `\r`), serta mencatat audit `finance_report_exported`.
- **Testimoni Publik Berizin Buyer:**
  - `Services/PublicTestimonials` hanya mengambil `ClientProjectReview` dengan persetujuan eksplisit buyer (`allow_public_display = true`), moderasi admin (`is_approved_for_public = true`), dan proyek `completed` aktif — dengan DTO whitelist ketat sehingga `private_feedback`, email/ID buyer, kode/judul internal proyek klien, dan finansial tidak pernah bocor ke publik.
  - Komponen `components/site/testimonial-card.blade.php` + CSS publik `resources/css/public/cards.css` menampilkan testimoni secara kondisional di Beranda (`website/home.blade.php`) dan halaman detail proyek portofolio terbit terkait (`website/partials/project.blade.php`).
- **Pemecahan Kelas Besar (`ViewRecord` & `ClientNotifier`):**
  - `ClientProjectHandlers/ViewRecord` (2.116 → 447 baris) dipecah ke 5 trait domain di `app/Filament/Resources/ClientProjectHandlers/Concerns/` (`HandlesWorkflowAndTeamActions`, `HandlesProgressActions`, `HandlesDiscussionActions`, `HandlesPaymentActions`, `HandlesReviewActions`).
  - `Services/ClientNotifier` (1.859 → 244 baris facade) dipecah ke 4 layanan domain di `app/Services/ClientNotifications/` (`ClientNotificationDispatcher`, `ProjectLifecycleNotifications`, `ProgressAndReviewNotifications`, `PaymentNotifications`).
- **Verifikasi:** `composer validate --strict`, `vendor/bin/pint --test`, `git diff --check`, build Vite (`npm run build`, 19 modul, `609ms`), **24 test UI JS** (0 gagal), dan **320 test aplikasi / 4.950 assertion** (SQLite `:memory:`, termasuk 6 test regresi baru di `BusinessRefactorWave3Test`) lulus seluruhnya. Pemeriksaan visual langsung di browser belum dijalankan pada sesi ini.

### Security Wave 2 — Isolasi Lintas-Modul, Anti-Eskalasi User, Livewire Persistent Guard, & Sanitasi EXIF — 10 Desember 2026

Hardening keamanan lanjutan hasil audit menyeluruh pada branch kerja `fix/security-wave-2` (tanpa migrasi baru, tanpa mutasi `database/database.sqlite`, tanpa push/deploy):

- **Isolasi Ketat Akun `Buyer` dari Modul CMS & Profil Publik (`SEC-01`):**
  - `User::scopeNotBuyer()`, `User::scopeInternalStaff()`, dan `User::isBuyerAccount()` menyaring seluruh akun portal klien (`Buyer` / `client_portal.access` / `buyerProfile`) dari dropdown serta relasi `author_id` dan `members` di `ResourceFields`, filter `author_id`/`members`/`author`/`owner_id` di `ResourceTable`, persistence layer `Post::saving()` & `Project::saving()`, serta `PublicProfiles::scope()`. Akun `Buyer` tidak lagi bocor ke peran kontributor/editor tanpa izin `buyers.view` dan tidak pernah dapat muncul di halaman profil publik maupun sitemap.
- **Pencegahan Eskalasi Hak Akses Akun `User` & Pencabutan Sesi Aktif (`SEC-02`):**
  - `RoleAssignments::canManageUser()` mencegah pengguna berizin `users.*` menghapus, memulihkan, menghapus permanen, atau mengubah kredensial (`password`, `email`, `phone`, `is_active`) milik akun lain yang memegang permission melebihi hak akses aktor (ditegakkan di `RecordPolicy`, `ResourceFields`, dan persistence layer `User::updating()`, sambil tetap mengizinkan `Access Manager` mengelola role dalam cakupan izinnya).
  - Perubahan `password`, `email`, penonaktifan `is_active = false`, atau soft-delete pada model `User` otomatis merotasi `remember_token` dan mencabut sesi database aktif milik akun target (`User::evictDatabaseSessions()`).
- **Persistent Middleware Livewire pada `RequireVerifiedChannels` & Blokir Global Search (`SEC-03`):**
  - `AdminPanelProvider` dan `ClientPanelProvider` mengaktifkan persistent Livewire middleware untuk `Authenticate`, `AuthenticateSession`, `RequireConfiguredMfa`, dan `RequireVerifiedChannels`.
  - `RequireVerifiedChannels` menghapus bypass global `livewire/*`, menolak mutasi Livewire lintas-halaman bagi akun yang belum menyelesaikan verifikasi email/WhatsApp wajib, serta menutup akses Global Search (`RecordResource::canGloballySearch()` & HTTP `403` pada komponen `filament.livewire.global-search`).
- **Anti-SSRF Host/Port Custom SMTP & Pinning DNS `WhatsAppChannel` (`SEC-04`):**
  - `MailRuntimeConfig::isValidSmtpEndpoint()` menolak host loopback/private/link-local/metadata dan membatasi port ke standar SMTP (`25, 465, 587, 2525`) kecuali host didaftarkan eksplisit pada `MAIL_ALLOWED_HOSTS` (`config/gavreka.php`), ditegakkan di `MailSenderAccount`, `MailSenderResolver`, dan `SiteSettings`.
  - `WhatsAppChannel::resolveValidatedEndpoint()` menyematkan IP publik hasil resolusi DNS ke `CURLOPT_RESOLVE` untuk menutup celah DNS rebinding (TOCTOU).
- **Hardening Edge-Case Webhook Payment Gateway (`SEC-05`):**
  - `TripayDriver` menghitung nominal pokok (`total_amount - fee_customer` / `amount_received + fee_merchant`) agar transaksi sah dengan biaya admin ditanggung pembeli tidak ditolak `422` sekaligus tetap menolak underpayment.
  - `MidtransDriver` & `ClientPaymentService` memisahkan pencatatan `partial_refund` dari refund penuh agar pengembalian dana parsial tidak membatalkan status lunas seluruh termin secara keliru.
  - `DuitkuDriver` menambahkan verifikasi aktif server-to-server ke endpoint `transactionStatus` Duitku pada mode `production` sebelum melunasi termin berbasis callback MD5.
- **Penyeragaman `Password::default()`, Enkripsi Sesi, & Sanitasi Gambar Publik (`SEC-06`, `SEC-07`, `SEC-08`):**
  - `RecoverAccount`, `ResourceFields` (`User`), dan CLI `gavreka:create-owner` kini seluruhnya menegakkan `Password::default()` (minimal 12 karakter kombinasi huruf dan angka).
  - `config/session.php` & `.env.example` mengaktifkan default `SESSION_ENCRYPT=true`, dan `OperationalHealth` menambahkan pemeriksaan `session_security` (termasuk deteksi pembagian cookie `SESSION_DOMAIN` lintas subdomain `admin.*` dan `client.*`).
  - `App\Support\PublicImageSanitizer` memvalidasi MIME + signature gambar di server, melakukan rotasi orientasi, downscale proporsional, dan re-encode bitmap via GD pada `ResourceFields::image()` serta lampiran gambar `MarkdownEditor` untuk membuang metadata EXIF GPS dan payload polyglot, dilengkapi panduan hardening `/storage` Nginx di `docs/deployment/rumahweb.md`.
- **Verifikasi:** `composer validate --strict`, `vendor/bin/pint --test`, `git diff --check`, build Vite (`npm run build`), **24 test UI JS**, dan **327 test aplikasi / 5.036 assertion** (SQLite `:memory:`, termasuk 7 test regresi komprehensif baru di `SecurityWave2HardeningTest`) lulus seluruhnya. Pemeriksaan visual langsung di browser belum dijalankan pada sesi ini.

### Core System Foundation — Perbaikan Operasional, White-Label, Feature Flags, `ModelRegistry`, & Generator Modul — 10 Desember 2026

Transformasi repositori menjadi **Core System (Starter Kit)** siap kloning pada branch kerja `feat/core-system-foundation` (berbasis `fix/security-wave-2`, tanpa migrasi baru, tanpa mutasi `database/database.sqlite` atau `.env` lokal, tanpa push/deploy):

- **Perbaikan Operasional, Retensi, & CI/CD (Tahap 1):**
  - `LocalBackup::buildMysqlDumpArguments()` menambahkan `--no-tablespaces` secara bawaan (`GAVREKA_BACKUP_MYSQL_NO_TABLESPACES=true`) agar backup MySQL tidak gagal `Access denied; you need the PROCESS privilege` di shared hosting, serta menyiapkan `encryptedColumnsMap()` untuk verifikasi dekripsi kolom terenkripsi pada MySQL/MariaDB.
  - `PublicError` mempertahankan respons `JsonResponse` dan seluruh path `webhooks/*` agar callback payment gateway tanpa header `Accept: application/json` tidak tertimpa halaman HTML publik.
  - `WebsiteContext` mengecualikan `payments.return` dari mode pemeliharaan `503` dan memisahkan sakelar `client_portal_maintenance` dari `maintenance` website publik (`SiteSettings` & `lang/{id,en}/fields.php`).
  - `SiteSettings`, `OperationalHealth`, dan halaman `/admin/operations` kini mengekspos `technical_log_retention_days` beserta kandidat retensi `technical_log_candidates` dan `visit_candidates`; `PruneWebsiteVisits` mendukung `--force` (selaras dengan seluruh perintah `prune-*` lain) dengan tetap menjaga alias `--execute`.
  - `DashboardMetrics::queue()` menyertakan `PageTranslationResource` sehingga halaman kustom berstatus `in_review` dan `scheduled` ikut muncul di kartu antrean Beranda `/admin` tanpa mengubah metrik total editorial artikel/portofolio.
  - `LegalPages::systemUrl('about', $locale)` meresolusi slug halaman sistem `about` secara dinamis di Beranda & sidebar dokumen legal; `mail/layout.blade.php` menggunakan warna merek dinamis `Brand::primaryColor()`; `composer.json` menghapus duplikasi `@php artisan filament:upgrade`; folder kosong `app/Actions/*` dibersihkan; dan `.github/workflows/check.yml` diperbaiki dengan urutan build Node sebelum PHPUnit, ekstensi `gd/exif/fileinfo/sqlite3`, `composer audit`, serta job `mysql-schema` pada MySQL 8.0.
- **White-Labeling, Feature Flags Modular, Auto-Discovery `ModelRegistry`, & CLI `core:*` (Tahap 2):**
  - `config/platform.php`, `App\Support\Brand`, dan `App\Support\PlatformFeatures` memusatkan identitas merek, versi aplikasi, prefiks kode dokumen, fallback logo dinamis (panel Admin & Buyer, layar auth/undangan, preview tema, error publik, SEO, dan email), serta 4 feature flag runtime (`FEATURE_CMS_WEBSITE`, `FEATURE_ANALYTICS`, `FEATURE_PAYMENTS`, `FEATURE_CLIENT_PROJECTS`) yang mematikan/menyalakan rute, middleware, akses panel, menu sidebar Filament, grup `PermissionCatalog`, dan task scheduler tanpa menghapus kode.
  - `App\Support\ModelRegistry` + kontrak `BusinessModel::{permissionPrefix,participatesInTrashRetention,trashRetentionPriority}()` mengeliminasi pengeditan manual ke 9 file inti saat menambah modul bisnis baru: `UserReferences`, `Retention`, `LocalBackup`, `RecordPolicy` (termasuk dukungan `Gate` standar untuk ability `create` tanpa bypass global `Owner`), `AppServiceProvider` (`Gate::policy(BusinessModel::class, RecordPolicy::class)`), `AccessSeeder` (auto-seeding 7 permission CRUD untuk prefix baru + grant otomatis ke `Owner`), dan `AdminNavigation` (`HasAdminNavigation::adminNavigationGroupKey()`).
  - Menambahkan alias generik `core:*` pada seluruh 16 perintah operasional `gavreka:*`, wizard inisialisasi proyek kloning baru `php artisan core:init` (memperbarui `.env` & `SiteSettings` tanpa menimpa `APP_KEY` yang sudah ada), generator modul lengkap satu perintah `php artisan core:make-module` (menghasilkan `BusinessModel` UUID v7, migrasi aditif berkolom audit + soft delete, Factory, `RecordResource` + 3 handler CRUD, serta Feature Test), dan panduan lengkap di [CORE-STARTER-KIT.md](CORE-STARTER-KIT.md).
- **Verifikasi:** `composer validate --strict`, `vendor/bin/pint --test`, `git diff --check`, build Vite (`npm run build`, 19 modul), **24 test UI JS** (0 gagal), dan **335 test aplikasi / 5.124 assertion** (SQLite `:memory:`, termasuk 8 test integrasi komprehensif baru di `CoreSystemFoundationTest`) lulus seluruhnya. Pemeriksaan visual langsung di browser belum dijalankan pada sesi ini.

### Core Engines Wave 4 (Paket B) — Penomoran Dokumen, Kontrak `Payable`, Sesi Aktif, Workflow *Maker-Checker*, CSV Antrean, & Self-Hosted Webfonts — 11 Desember 2026

Pengayaan *reusable Core Engines* lintas-industri pada branch kerja `feat/core-engines-wave-4` (berbasis `feat/gavreka-platform` `bed8f40`, tanpa mutasi `database/database.sqlite` atau `.env` lokal, tanpa push/deploy):

- **Universal Document Numbering (`SequenceGenerator` + `DocumentSequence`):**
  - Migrasi aditif `database/migrations/2026_12_11_000001_create_document_sequences_table.php` (UUID v7, `unique(scope_key, period_key)`) dan `App\Services\SequenceGenerator` menyediakan penomoran dokumen atomik ber-`lockForUpdate()` (beserta pemulihan race insert perdana, sinkronisasi `minFloor`, pratinjau baca-saja `peek()`, dan evaluasi periode mengikuti zona waktu `SiteSettings`).
  - Mendukung placeholder `{PREFIX}` (`Brand::codePrefix()`), `{YYYY}`, `{YY}`, `{MM}`, `{DD}`, `{ROMAN_MM}` (`I`–`XII`), `{SEQ}` / `{SEQ:N}`, serta reset `yearly`, `monthly`, `daily`, dan `never`. Terintegrasi ke `ClientPaymentService::nextSequenceNumber()` dengan fallback aman bila migrasi belum dijalankan pada database lokal.
- **Decoupling Payment Engine via Kontrak `Payable` (`App\Contracts\Payable` + `PayableCheckoutService`):**
  - `PaymentGatewayDriver::createCheckout()` dan kelima driver (`MidtransDriver`, `XenditDriver`, `DuitkuDriver`, `TripayDriver`, `ManualTransferDriver`) kini menerima `App\Contracts\Payable` (diimplementasikan oleh `ClientPaymentTerm`).
  - `App\Services\Payments\PayableCheckoutService` menyediakan inisiasi checkout lintas domain (bahkan saat `FEATURE_CLIENT_PROJECTS=false`), memusatkan validasi allowlist domain HTTPS `isTrustedCheckoutUrl()`, pembangkitan `order_id` berbasis `Brand::codePrefix()`, serta verifikasi webhook anti-spoofing (`verifyWebhookForExpectedOrder()`).
- **Manajemen Sesi/Perangkat Aktif & Audit Keamanan Login (`ActiveSessionManager` + `AuthSecuritySubscriber`):**
  - `App\Services\ActiveSessionManager` dan trait bersama `ManagesActiveSessions` menampilkan daftar browser/perangkat aktif beserta riwayat keamanan akun pada halaman `Profil & Keamanan` di **kedua panel** (`/admin/profile` via `AccountSecurity` dan `/client/profile` via `ClientProfile`), lengkap dengan penyamaran IP (`203.0.113.*`) dan token HMAC sehingga ID cookie sesi mentah (`sessions.id`) tidak pernah diekspos ke HTML atau state Livewire.
  - Menyediakan aksi *Putuskan* per perangkat, *Keluar dari Perangkat Lain* (bervalidasi password aktif + rotasi `remember_token`), serta aksi admin *Cabut Semua Sesi* pada daftar `Pengguna` (`ResourceTable`) yang dijaga `RoleAssignments::canManageUser()`.
  - `App\Listeners\AuthSecuritySubscriber` mencatat `auth_login`, `auth_logout`, `auth_failed`, dan `auth_lockout` tanpa rahasia dengan pembatasan anti-flooding berbasis cache (tidak menulis baris ke `activity_log` untuk email fiktif dan membatasi kegagalan berulang maks. 1 entri/60 detik per user+IP).
- **Generic Status Workflow & *Maker-Checker* (`HasStatusWorkflow` + `WorkflowTransitionAction`):**
  - Trait `App\Models\Concerns\HasStatusWorkflow` menegakkan state-machine status master DB (mendukung tabel transisi DB maupun peta kode transisi), pemeriksaan permission server-side tanpa bypass `Owner`, larangan *self-approval* (*Maker-Checker*), kewajiban catatan penolakan/revisi, penguncian baris transaksi, dan audit `workflow_transitioned` hingga ke event Eloquent `saving`, didampingi komponen modal Filament `App\Filament\Shared\Actions\WorkflowTransitionAction`.
- **Universal Queued CSV Import & Streaming Export (`TabularCsv` + `ProcessCsvImportJob`):**
  - `App\Support\TabularCsv` memusatkan sanitasi OWASP CSV Formula Injection (dipakai bersama `ClientFinanceExporter`), streaming unduhan UTF-8 BOM ber-header `nosniff`, deteksi otomatis pemisah `,` vs `;` (format Excel Indonesia), penolakan berkas biner/polyglot, dan isolasi berkas unggahan di `storage/app/private/imports` (`0700`/`0600`) berbasis UUID anti-path-traversal.
  - `App\Contracts\CsvImportHandler`, `App\Jobs\System\ProcessCsvImportJob` (terintegrasi progress bar `0–100%` di `/admin/queues`, ringkasan error per baris, audit `csv_import_completed`, notifikasi lonceng In-App, serta penghapusan berkas di blok `finally` + pembersihan cadangan > 24 jam di `Retention::pruneTechnicalLogs()`), serta komponen `CsvExportAction` dan `QueuedCsvImportAction` siap dipasang di modul mana pun.
- **Self-Hosted Webfonts Bebas CDN (`public/fonts/local-fonts.css` + `NonBlockingFontProvider`):**
  - Seluruh permukaan aplikasi (`/admin`, `/client`, aktivasi undangan, website publik, dan `PublicError`) kini memuat WOFF2 variabel lokal tanpa satu pun request eksternal ke `fonts.googleapis.com`, `fonts.gstatic.com`, atau `fonts.bunny.net`.
- **Verifikasi & Catatan Migrasi:** `composer validate --strict`, `vendor/bin/pint --test`, `git diff --check`, build Vite (`npm run build`, 19 modul), **24 test UI JS** (0 gagal), dan **342 test aplikasi / 5.228 assertion** (SQLite `:memory:`, termasuk 7 test integrasi & keamanan baru di `CoreEnginesWave4Test` serta paritas penuh `lang/{id,en}`) lulus seluruhnya.

### Core Secondary Features Wave 5 & Finalisasi Core System v1 — Cetak Dokumen A4 + QR, Announcement Banner, & S3/R2 Backup Sync — 11 Desember 2026

Penyelesaian 3 fitur pendukung sekunder Core System serta finalisasi instalasi lokal pada branch `feat/core-engines-wave-4` yang digabungkan ke `feat/gavreka-platform` (tanpa push/deploy):

- **Engine Cetak Dokumen Korporat A4 & Verifikasi QR Kriptografis (`PrintableDocument` + `DocumentVerificationController`):**
  - `App\Support\PrintableDocument` dan template `resources/views/documents/printable.blade.php` menyediakan builder dokumen cetak A4 serbaguna (*Purchase Order, Surat Jalan, Quotation, SPK, BAST, Kwitansi*) dengan kop badan usaha otomatis dari `SiteSettings`/`Brand`, stempel status, grid penerima & metadata, tabel rincian + total, kolom tanda tangan, serta kode QR SVG lokal (`chillerlan/php-qrcode`, bebas jaringan eksternal).
  - Endpoint `/verify/document` (`DocumentVerificationController`, `resources/views/documents/verify.blade.php`) memverifikasi tanda tangan HMAC-SHA256 `APP_KEY` atas nomor, jenis, penerbit, dan tanggal terbit dokumen (tetap valid saat mengganti bahasa `?lang=id|en`, mengembalikan HTTP `403` bila parameter dimodifikasi, dan tetap dapat diakses saat `FEATURE_CMS_WEBSITE=false` maupun mode pemeliharaan publik aktif). Lencana QR verifikasi ini juga otomatis terpasang pada cetak Invoice & Kwitansi di `PaymentDocumentController` / `payments/document.blade.php`.
- **In-App System Announcement Banner Terjadwal (`SystemAnnouncement`):**
  - `App\Services\SystemAnnouncement`, pengaturan pada `SiteSettings` (seksi *Pengumuman sistem terjadwal*, izin `settings.general.update`), dan view `resources/views/filament/announcement-banner.blade.php` menayangkan banner pemberitahuan internal bilingual pada `PanelsRenderHook::CONTENT_START` dengan isolasi ketat panel `/admin` vs `/client`, jendela jadwal mulai/berakhir UTC otomatis, sanitasi URL anti-XSS (`http`/`https` atau path relatif aman), serta penutupan per versi pesan di `localStorage` tanpa tabel database tambahan.
- **Off-Site Cloud Backup Sync Terenkripsi (`OffsiteBackupReplicator` — S3 / Cloudflare R2):**
  - `App\Services\Backup\OffsiteBackupReplicator` mengemas direktori backup lokal yang telah lolos `verification.json` (mengecualikan `recovery.json` dan `.env` secara bawaan agar kunci dekripsi tidak pernah disimpan di bucket cloud), mengenkripsinya di sisi server menggunakan streaming chunked **`AES-256-GCM`** + HKDF-SHA256 ber-AAD anti-pemotongan (`GVRBK1`), lalu mengunggah dan merotasi arsip `.zip.enc` ke storage kompatibel S3/Cloudflare R2 menggunakan tanda tangan AWS Signature V4 (`PUT`, `GET ?list-type=2`, `DELETE`) tanpa paket Composer tambahan.
  - Terintegrasi ke `LocalBackupCommand` (`core:backup --offsite` / `GAVREKA_OFFSITE_BACKUP_ENABLED=true`), `RunLocalBackupJob`, serta pemeriksaan `offsite_backup` di `OperationalHealth`.
- **Finalisasi Database Lokal & Verifikasi Akhir:**
  - Backup lokal terverifikasi dibuat pada `storage/backups/20261211-122643-uydhsqky` (uji pemulihan `:memory:` lulus), dilanjutkan penerapan migrasi aditif `2026_12_11_000001_create_document_sequences_table` (`DONE`, tanpa mengubah data pengguna). `php artisan core:check` (`7/7 [OK]`) dan `php artisan core:health` (`migrations: ok, pending: 0`, `backup: ok`) lulus bersih.
  - `composer validate --strict`, `vendor/bin/pint --test`, `git diff --check`, build Vite (`npm run build`, 19 modul), **24 test UI JS** (0 gagal), dan **345 test aplikasi / 5.287 assertion** (SQLite `:memory:`, termasuk 3 test integrasi & kriptografi komprehensif baru di `CoreSecondaryFeaturesWave5Test` serta paritas penuh `lang/{id,en}`) lulus seluruhnya. Pemeriksaan visual interaktif langsung di browser belum dijalankan oleh agen pada sesi ini.

### Perbaikan Penghalang Deploy — 28 Desember 2026

- **Migrasi MySQL:** dua index unik transisi status dan satu foreign key log webhook pembayaran diberi nama eksplisit karena nama otomatisnya melebihi batas 64 karakter MySQL. Instalasi SQLite yang sudah ada tidak perlu migrasi ulang.
- **Audit login ganda:** auto-discovery event dimatikan di `bootstrap/app.php`; listener tetap didaftarkan eksplisit di `AppServiceProvider`. Listener baru wajib didaftarkan di sana.
- **`/storage`:** `storage/app/public/.htaccess` kini ikut Git.
- **Backup:** `mysqldump` memakai socket atau host, tidak keduanya; pesan gagal tidak lagi tertutup peringatan klien. Perintah baru `gavreka:offsite-restore` mendekripsi dan memverifikasi arsip off-site ke folder privat.
- **Dependensi:** Composer dan npm diperbarui dalam batas versi yang ada; `composer audit` dan `npm audit` bersih. PHP minimum naik dari 8.2 ke 8.3 karena versi `openspout` yang sudah ditambal mensyaratkannya.
- **Penyesuaian Filament 5.12:** izin lihat proyek di portal klien dipindah dari `canView()` ke `getViewAuthorizationResponse()` dengan aturan `accessAsBuyer` yang sama. `runWorkerTick()` mengembalikan scope request setelah worker selesai agar tombol "Proses antrean" tidak berakhir 404. Nama berkas Inter di `local-fonts.css` disesuaikan dengan rilis Filament yang terpasang.
- **Verifikasi:** `composer validate --strict`, Pint, build Vite, 24 test UI JS, dan 352 test aplikasi (SQLite `:memory:`, empat salinan terisolasi) lolos. Pada MySQL 9.5 sementara: migrasi + seeder, satu baris `auth_login` per login, backup lewat socket, dan pemulihan arsip off-site ke database kosong berhasil. Pemeriksaan visual setelah pembaruan dependensi hanya mencakup beranda serta halaman login admin dan klien (desktop). Belum diuji: halaman dalam panel secara visual, bucket S3/R2 nyata, MySQL/MariaDB Rumahweb, dan CI.

### Workflow Deploy `[DEPLOY]` — 28 Desember 2026

- **`deploy.yml`:** PR berjudul `[DEPLOY] ...` yang di-merge ke `master` menjalankan pemeriksaan, build, lalu kirim ke VPS. Nonaktif sampai variable `DEPLOY_ENABLED` bernilai `true`.
- **Skrip server (`scripts/deploy`):** rilis atomik, backup sebelum migrasi, cek kesehatan, dan rollback otomatis. Kunci CI hanya dapat mengirim rilis.
- **Belum dilakukan:** pemasangan di VPS, pengisian secret GitHub, dan deploy sungguhan lewat workflow. Skrip server baru diuji dengan perintah tiruan. Panduan: `docs/deployment/vps.md`.
