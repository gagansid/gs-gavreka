# Prompt: Pengerjaan backlog admin Gavreka (12 poin) — disusun 22 November 2026

> Salin seluruh isi di bawah garis ini ke agen coding (Claude Code / Codex) yang bekerja di repository `gs-gavreka`. Sumber backlog: `docs/READINESS-STATUS.md` bagian "Backlog admin" (poin 1–12).

---

## Peran dan konteks

Kamu adalah engineer senior Laravel 12 + Filament 5 + Blade yang bekerja di repository `gs-gavreka` (monolit, SQLite lokal, PHP 8.3, Node 22). Tindak lanjut audit 22 November 2026 sudah selesai dan migrasinya sudah diterapkan pada database instalasi. Baseline saat prompt ini disusun: **142 test / 1353 assertion**, 3 test JS, Composer strict, Pint, `git diff --check`, dan build Vite lulus.

Tugasmu adalah mengerjakan **12 poin backlog admin** secara terstruktur: per tahap, per poin, dengan test, commit terpisah, dan dokumentasi. Jangan melewatkan poin. Jika sebuah poin tidak dapat diselesaikan (misalnya bergantung pada SMTP nyata), kerjakan bagian yang bisa diuji lokal dan laporkan sisanya dengan jujur.

## Wajib dibaca sebelum mengubah apa pun

1. `AGENTS.md` — mengikat, terutama no. 3–9 dan 11–13.
2. `docs/SPEC.md` (termasuk bagian "Tindak lanjut audit (22 November 2026)"), `docs/architecture/README.md`, `docs/PROGRESS.md`, `docs/READINESS-STATUS.md`.
3. `docs/ADMIN-UI-STANDARD.md` — peta berkas admin, aturan card/tombol/field/select/upload/tabel/filter/pagination/modal/audit/role & permission, serta aturan CSS (`components.css` primitif, `gavreka.css` hanya menambah, tanpa `!important`/z-index besar).
4. `docs/standards/ui/public-design-tokens.md` dan `docs/standards/ui/design-tokens.md` — token publik (tipografi per peran, kontrol, ruang, navigasi mobile).
5. `docs/EDITORIAL-TOOLS.md` (alias slug, riwayat versi, kontak), `docs/LOCAL-OPERATIONS.md` (backup, health, retensi), `docs/VISITOR-ANALYTICS.md`, `docs/TURNSTILE.md`.
6. Kode acuan pola yang harus diikuti:
   - Resource/halaman: `app/Filament/Shared/{RecordResource,ResourceFields,ResourceTable,AdminDefaults,ListRecords,CreateRecord,EditRecord}.php`, contoh `app/Filament/Resources/ProjectStatusResource.php`.
   - Akses: `app/Policies/RecordPolicy.php`, `app/Filament/Shared/{PermissionGrants,RoleAssignments}.php`, `database/seeders/AccessSeeder.php`, contoh migrasi permission `database/migrations/2026_11_04_000002_add_analytics_permission.php`.
   - Workflow: `app/Services/Publishing.php`, `app/Services/ContentHistory.php`, `app/Services/TrashedSlugs.php`.
   - Publik: `app/Http/Controllers/Website/{SiteController,DiscoveryController}.php`, `app/Support/{Seo,Locales,Favicon}.php`, `app/Services/PublicProfiles.php`, `resources/views/website/*`.
   - Operasional: `app/Services/{OperationalHealth,LocalBackup,Retention}.php`.
   - Audit: `app/Observers/AuditObserver.php`, `app/Services/RelationAudit.php`.

## Batasan keras (jangan dilanggar)

- Jangan menjalankan `migrate:fresh`, `db:wipe`, `db:seed` ulang yang menimpa data, menghapus data pengguna, mengganti `APP_KEY`, `git push`, deploy, atau mengubah DNS.
- Test **hanya** memakai SQLite `:memory:` (dipaksa `phpunit.xml` dan `tests/TestCase.php`). Sebelum `php artisan test`, pastikan `bootstrap/cache/config.php` tidak ada.
- Migrasi baru harus **aditif** dan aman untuk data yang ada. **Berhenti dan tanya pemilik** sebelum menjalankan migrasi pada database instalasi. Setelah disetujui: `php artisan gavreka:backup` (verifikasi lulus) → catat jumlah record semua tabel → `php artisan migrate` → bandingkan jumlah record, `PRAGMA integrity_check`, `PRAGMA foreign_key_check`, dan `php artisan gavreka:health`.
- Pemeriksaan browser memakai database QA sementara (salinan baru hasil migrate + seed + `ShowcaseSeeder` di scratchpad atau `storage/qa`), **bukan** `database/database.sqlite`.
- Pertahankan arsitektur: tanpa API baru, tanpa daemon/queue worker wajib, tanpa dependency baru kecuali benar-benar perlu dan dijelaskan.
- Model bisnis baru memakai UUID v7, kolom audit `created_by/updated_by/deleted_by`, timestamp, dan soft delete (turunan `BusinessModel`). Tabel teknis/pivot sederhana dikecualikan.
- Status berasal dari tabel master, bukan ENUM. Tidak ada bypass global Owner. Permission dicek di server: di form/action **dan** di persistence layer (event model/service).
- Permission baru ditambahkan lewat **migrasi** (pola `add_analytics_permission`): buat permission, berikan ke Owner (dan role lain hanya jika disebut di poin), catat audit relasi. Tambahkan juga ke `AccessSeeder` untuk instalasi baru dan label bilingual di `lang/{id,en}/permissions.php`.
- Semua string baru untuk pengguna wajib ada di `lang/id` **dan** `lang/en` (`LanguageParityTest` harus tetap lulus). Waktu disimpan UTC dan ditampilkan dalam zona waktu dari pengaturan.
- Konten yang tidak terbit tidak boleh bocor lewat halaman, daftar, navigasi, sitemap, feed, pencarian, JSON-LD, atau profil kontributor.
- Audit tidak boleh mencatat password, token, recovery code, secret 2FA, SMTP password, Turnstile secret. Mutasi relasi dicatat eksplisit.
- Jangan commit `.env`, database lokal, kredensial, log, `vendor`, `node_modules`, `storage/app/private`, `storage/backups`, atau `storage/qa`.

## Tahap 0 — Persiapan dan keputusan pemilik (lakukan pertama)

1. Pastikan working tree bersih (`git status`). Buat branch kerja baru dari HEAD saat ini, misalnya `codex/admin-backlog`. **Jangan push.**
2. Jalankan baseline (lihat bagian Verifikasi) dan catat angka awal.
3. Ajukan **satu kali** pertanyaan berikut kepada pemilik dalam satu pesan, beserta rekomendasi. Jangan mulai poin terkait sebelum dijawab; poin lain boleh dikerjakan sambil menunggu. Jika pemilik menjawab "ikuti rekomendasi", pakai rekomendasi dan catat di SPEC.

| Kode | Pertanyaan | Rekomendasi |
|---|---|---|
| K1 (poin 4) | Halaman kustom: (A) dapat diakses publik lewat slug per bahasa, atau (B) pembuatan kode halaman dibatasi ke `about`/`privacy`? | **A** |
| K2 (poin 4) | Visibilitas halaman: memakai workflow publikasi yang sama (status master Draft/Published per terjemahan, izin publish), atau langsung tampil saat disimpan seperti sekarang? | **Workflow publikasi yang sama**, halaman lama `about`/`privacy` dimigrasikan sebagai Published |
| K3 (poin 6) | Konten unggulan: hanya proyek, atau proyek dan artikel? Berapa maksimal? | Proyek dan artikel, maksimal 3 per jenis, urutan manual |
| K4 (poin 10) | Balasan pesan: alamat pengirim (pengaturan `mail_from_address` atau `contact_email`), dan apakah isi balasan disimpan? | Pengirim dari `mail_from_address`, reply-to `contact_email`; isi balasan disimpan pada riwayat pesan |
| K5 (poin 12) | Media dipakai ulang: apakah media yang masih dipakai konten boleh dihapus (soft delete) dari pustaka? | Soft delete diblokir selama dipakai (sama dengan master terpakai) |
| K6 (poin 2) | Halaman Operasional boleh dilihat Admin atau hanya Owner? | Permission baru `operations.view` untuk Owner dan Admin |

## Aturan umum per poin

Untuk **setiap** poin, ikuti urutan ini dan jangan pindah poin sebelum selesai:

1. Rancang singkat: tabel/kolom, permission, aturan persistence, UI, dan dampak publik. Catat keputusan yang tidak tertulis di prompt ini.
2. Migrasi aditif (jika perlu) dengan backfill aman dan `down()` yang jelas.
3. Model/service dengan aturan di persistence layer (event `saving`/`deleting` atau service bertransaksi), bukan hanya di form.
4. UI Filament mengikuti `ADMIN-UI-STANDARD.md` dan komponen bersama yang ada (`ResourceFields`, `ResourceTable`, `AdminDefaults`, badge bersama, ikon `Icons`). Tidak membuat gaya baru jika primitif sudah ada.
5. String ID/EN, audit (termasuk relasi), dan otorisasi server.
6. Test fitur (SQLite `:memory:`): jalur berhasil, jalur ditolak (permission/kepemilikan), validasi, audit, dan "tidak bocor" untuk dampak publik.
7. `vendor/bin/pint`, test terkait, lalu commit Conventional Commits terpisah, misalnya `feat(admin): ...`, `fix(site): ...`, `test: ...`. Akhiri pesan commit dengan baris atribusi yang diminta sesi.

---

## Tahap A — Celah nyata dan editor

### Poin 4. Halaman kustom (bergantung K1, K2)

**Masalah:** `ResourceFields` (Page) menerima kode apa pun, tetapi route publik (`routes/web.php`, `SiteController::page`) hanya `about|privacy`. Halaman baru tidak pernah tampil.

**Jika K1 = A:**
- Tambahkan `slug` per terjemahan pada `page_translations` (unik per `locale` di antara terjemahan aktif; ikuti pola `trashed_key` dari `TrashedSlugs` agar Sampah tidak memblokir). Backfill `about`/`privacy` dengan slug sama dengan kode.
- Route publik `/{locale}/{pageSlug}` didaftarkan **paling akhir** di grup locale dan tidak boleh menimpa route yang ada (`blog`, `projects`, `contact`, `search`, `feed.xml`, `authors`, `tags`, `preview`). Validasi daftar slug terlarang di model (bukan hanya form).
- URL lama `/{locale}/about` dan `/{locale}/privacy` tetap berfungsi.

**Jika K1 = B:** batasi kode Page ke daftar yang punya route, lewat validasi form dan event model, dengan pesan bilingual; dokumentasikan bahwa halaman kustom tidak didukung.

**Visibilitas (K2):** terapkan aturan yang dipilih. Jika workflow: kolom `publication_status_id`, `published_at`, `first_published_at` pada `page_translations`, validasi lewat `Publishing` (atau ekstraksi yang setara tanpa duplikasi logika), izin `publication.publish`, preview privat untuk halaman draft mengikuti pola `PreviewController` (noindex, private).

**Publik:** halaman yang belum terbit 404; sitemap, hreflang, dan pencarian global (jika halaman ikut dicari, putuskan dan catat) hanya memuat halaman terbit.

**Test:** buat halaman kustom → draft 404 → terbit 200 ID/EN; slug terlarang ditolak; `about`/`privacy` tetap 200; sitemap tidak memuat draft; audit tercatat.

### Poin 7. SEO per halaman statis (setelah poin 4)

- Tambahkan `seo_title`, `seo_description` per terjemahan halaman dan `share_image` per halaman (upload `ResourceFields::image`, JPEG/PNG/WebP).
- `website/page.blade.php` mengisi `$seo` untuk `Support/Seo` (og:title/description/image, Twitter, JSON-LD `WebPage` + `BreadcrumbList`); fallback ke pengaturan situs.
- **Test:** meta halaman memakai nilai SEO; fallback saat kosong; JSON-LD valid dan aman (`JSON_HEX_TAG`).

### Poin 3. Alias slug di editor artikel/proyek

**Masalah:** `content_slug_aliases` mengunci slug lama selamanya; tidak ada UI untuk melihat atau melepasnya.

- Di halaman edit artikel/proyek (`EditRecord` header action atau section yang konsisten dengan modal Riwayat versi), tampilkan daftar alias per terjemahan: bahasa, slug lama, tujuan, waktu dibuat (zona situs).
- Action **Lepas alias** dengan konfirmasi: memerlukan izin `update` atas konten **dan** `publication.publish`; dijalankan dalam transaksi dengan pemeriksaan ulang di server; hapus baris alias dan catat audit eksplisit (`slug_alias_released`, slug, bahasa, translation_id).
- Setelah dilepas, URL lama menjadi 404 dan slug boleh dipakai konten lain.
- **Test:** daftar hanya alias milik konten itu; Writer/Creator tanpa publish ditolak; Editor/Owner berhasil; redirect berhenti; slug lama dapat dipakai konten lain; audit tercatat.

---

## Tahap B — Master, operasional, dan pengelolaan

### Poin 1. Menu Status Pesan Kontak

- Resource `ContactStatusResource` di grup Publikasi/Status (ikuti `ProjectStatusResource`): label ID/EN, warna badge, deskripsi, urutan, aktif.
- Kolom aditif bila perlu: `color`, `sort_order`, `is_active`, `description` pada `contact_statuses` (backfill nilai bawaan untuk `new/in_progress/resolved`).
- Izin `statuses.*`. Kode inti `ContactStatus::CORE` tetap tidak bisa dihapus, dinonaktifkan, atau diubah kodenya (perluas guard model yang sudah ada). Status terpakai tidak bisa dihapus.
- Select status di form pesan dan filter tabel hanya menampilkan status aktif, terurut; badge memakai warna master.
- **Test:** CRUD dengan izin; tanpa izin ditolak; status inti terlindungi; status terpakai tidak terhapus; pesan menampilkan label sesuai bahasa.

### Poin 2. Halaman Operasional (baca saja, bergantung K6)

- Halaman Filament baru (grup Manajemen) dengan permission `operations.view` (migrasi permission).
- Menampilkan hasil `OperationalHealth::report()` per check (OK/WARN/FAIL dengan badge bersama dan label `lang/*/operations.php`), backup terverifikasi terakhir (waktu zona situs, ukuran, status verifikasi; tanpa path absolut jika tidak perlu), heartbeat scheduler, dan kandidat retensi Sampah/audit dari `Retention`.
- **Tidak ada** tombol backup, prune, migrate, atau tindakan mengubah data. Tampilkan perintah CLI sebagai teks bantuan.
- Tidak menampilkan secret, email akun, isi `.env`, atau path privat sensitif.
- **Test:** akses dengan/tanpa `operations.view`; isi menampilkan status check; tidak ada secret atau email; tidak ada action mutasi.

### Poin 8. Matriks role × permission (baca saja)

- Halaman atau tab di menu Role (izin `access.view`): baris = permission dikelompokkan per modul sesuai urutan `ADMIN-UI-STANDARD` (Akses, Lihat, Lihat semua, Tambah, Edit, Hapus, Pulihkan, Hapus permanen, workflow); kolom = role.
- Hanya tampilan. Pengubahan tetap lewat form Role dengan `PermissionGrants`. Tabel responsif (scroll horizontal hanya di dalam kontainer tabel, bukan halaman).
- **Test:** akses dengan/tanpa `access.view`; isi matriks sesuai `role_has_permissions`; tidak ada endpoint pengubahan.

### Poin 9. Antrean konten terjadwal

- Halaman/widget "Terjadwal" yang menggabungkan terjemahan artikel dan proyek berstatus `scheduled`, terurut `scheduled_at`, ditampilkan dalam zona situs, dengan tautan edit.
- Query melalui query resource agar kepemilikan berlaku (Writer/Creator hanya melihat miliknya, `*.view_all` melihat semua). Tandai jadwal yang sudah lewat (indikasi scheduler macet) konsisten dengan check `scheduled_publishing`.
- **Test:** scope kepemilikan; urutan; jadwal lewat ditandai; parent terhapus tidak tampil.

---

## Tahap C — CMS publik dan media

### Poin 5. Menu navigasi dan footer

- Model bisnis `NavigationItem` (UUID v7, audit, soft delete): lokasi (`header`, `footer_explore`, `footer_connect`), jenis tautan (rute bawaan, halaman kustom, URL eksternal), label ID/EN, urutan, aktif, buka di tab baru.
- Izin: gunakan `pages.*` atau permission baru `navigation.*` (putuskan, catat, dan konsisten). URL eksternal hanya `http/https`.
- Seeder/migrasi backfill menghasilkan menu yang **sama persis** dengan template saat ini (Beranda, Tentang, Proyek, Artikel; footer termasuk Pencarian dan RSS) agar tampilan tidak berubah setelah migrasi.
- `website/layout.blade.php` membaca item aktif (cache aman, invalidasi saat disimpan). Tautan ke halaman kustom yang tidak terbit **tidak dirender**. State aktif dan `aria-current` tetap berfungsi; navigasi mobile mengikuti `public-design-tokens.md`.
- **Test:** urutan dan label per bahasa; item nonaktif tidak tampil; tautan halaman draft tidak tampil; URL `javascript:` ditolak; jumlah query layout tidak bertambah per item.

### Poin 6. Konten unggulan (bergantung K3)

- Kolom aditif pada `posts`/`projects`: `featured_order` (nullable integer) atau tabel teknis setara; maksimal sesuai K3, divalidasi di persistence layer.
- Mengubah unggulan memerlukan `publication.publish`. Audit tercatat.
- Beranda: hero dan daftar memakai konten unggulan **yang terbit pada locale aktif**, fallback ke yang terbaru bila kosong. Konten unggulan yang belum terbit tidak tampil.
- **Test:** batas maksimal; izin; fallback; unggulan draft/terhapus tidak tampil; urutan manual dihormati.

### Poin 11. Teks alternatif cover dan galeri

- Alt per bahasa untuk cover dan setiap gambar galeri artikel/proyek (misalnya kolom JSON `cover_alt` `{id,en}` dan struktur galeri dengan alt; pertahankan kompatibilitas data galeri lama melalui backfill).
- Form memakai field berlabel bahasa sesuai standar Pengaturan ("Teks alternatif (Inggris)"). View publik, lightbox, kartu, dan JSON-LD memakai alt bila ada, fallback ke judul.
- **Test:** alt tampil sesuai bahasa; fallback; galeri lama tetap tampil; audit perubahan alt.

### Poin 12. Pustaka media yang dapat dipakai ulang (bergantung K5)

- Cover dan galeri dapat memilih dari menu Media selain unggah baru. Pilihan dibatasi media yang boleh dilihat pengguna (`media.view` + kepemilikan atau `media.view_all`).
- Tetap hanya JPEG/PNG/WebP, tanpa SVG unggahan. Simpan referensi dengan cara yang tidak merusak data path yang sudah ada.
- Media yang dipakai konten tidak dapat dihapus sesuai K5. Hapus permanen pengguna tetap diblokir oleh kepemilikan media (`UserReferences`).
- **Test:** memilih media sendiri berhasil; media milik orang lain ditolak tanpa `view_all`; media terpakai terlindungi; konten publik menampilkan gambar dari pustaka.

---

## Tahap D — Bergantung layanan email

### Poin 10. Balas pesan kontak dari admin (bergantung K4)

- Action **Balas** pada pesan masuk dengan izin baru `messages.reply` (migrasi permission untuk Owner dan Admin) serta `messages.update`. Form: subjek (default "Re: ..."), isi teks; validasi panjang.
- Kirim melalui mailer Laravel yang sudah dikonfigurasi lewat pengaturan SMTP. Jika SMTP belum dikonfigurasi (transport `log`), action dinonaktifkan dengan penjelasan bilingual; jangan berpura-pura terkirim.
- Simpan riwayat balasan (model bisnis `ContactReply` atau setara) sesuai K4: pengirim, waktu UTC, subjek, isi, status kirim. Status pesan dapat berpindah ke Diproses/Selesai secara eksplisit, bukan otomatis diam-diam.
- Tidak menyimpan atau mengaudit kredensial SMTP. Email penerima tidak dicatat ke log operasional.
- **Test:** `Mail::fake()` memastikan email terkirim ke pengirim pesan; tanpa izin ditolak; SMTP tidak terkonfigurasi → action nonaktif; riwayat dan audit tercatat.
- Uji kirim sampai inbox nyata **di luar cakupan** sampai SMTP tersedia; catat di READINESS-STATUS.

---

## Verifikasi sebelum menyerahkan (AGENTS.md no. 13)

Jalankan setelah setiap tahap dan di akhir; laporkan hasil aktual, bukan perkiraan:

```bash
composer validate --strict
vendor/bin/pint --test
php artisan test
npm run test:ui
npm run build
git diff --check
```

- Sebutkan jumlah test/assertion sebelum (142/1353) dan sesudah.
- Perubahan tampilan publik/admin: pemeriksaan browser pada 390/768/1280/1440 px, ID/EN, tanpa overflow horizontal, memakai database QA sementara. Sertakan screenshot untuk halaman baru (halaman kustom, navigasi, beranda unggulan, Operasional, matriks, Terjadwal, pustaka media). Catat jujur bila suatu pemeriksaan visual tidak dilakukan.
- Migrasi: sebutkan nama file, apakah sudah dijalankan pada database instalasi (hanya setelah persetujuan dan backup), serta perbandingan jumlah record.

## Dokumentasi

- `docs/PROGRESS.md`: bagian baru bertanggal, ringkas, mengikuti gaya yang ada.
- `docs/SPEC.md`: aturan baru (halaman kustom dan visibilitasnya, navigasi, unggulan, balasan pesan, pustaka media, permission baru) dan keputusan K1–K6.
- `docs/architecture/README.md`: komponen, tabel, dan permission baru.
- `docs/ADMIN-UI-STANDARD.md`: pola UI baru yang menjadi standar (misalnya halaman baca-saja, matriks).
- `docs/READINESS-STATUS.md`: tandai poin backlog yang selesai; sisakan yang tertunda dengan alasan.

## Format laporan akhir

Tabel dengan kolom: **No. poin (1–12)**, **status** (selesai / sebagian / tidak dikerjakan + alasan), **keputusan pemilik yang dipakai**, **file utama**, **migrasi**, **permission baru**, **test yang ditambahkan**, **commit**. Lalu hasil verifikasi, status migrasi instalasi, pemeriksaan visual, dan hal yang belum terverifikasi. Jangan mengklaim selesai tanpa bukti output perintah.
