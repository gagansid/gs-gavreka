# Arsitektur

```text
app/
├── Console/Commands/        # create-owner, publish-scheduled, check
├── Filament/
│   ├── Pages/               # Dashboard, SiteSettings, MyProfile
│   ├── Resources/           # Resource + halaman CRUD per modul
│   ├── Shared/              # AdminDefaults, ResourceTable/Fields, permission scope, tema
│   └── Widgets/             # HomeDashboard (Beranda) sesuai permission
├── Http/
│   ├── Controllers/Website/ # Website publik dan discovery
│   └── Middleware/          # Bahasa, setting situs, keamanan akun/header
├── Models/
│   └── Concerns/            # Audit hook; BusinessModel untuk domain
├── Observers/               # Snapshot audit dan notifikasi workflow
├── Policies/                # Permission + ownership
├── Providers/Filament/      # Panel /admin
└── Services/                # Publishing, settings, renderer, diff, audit, metrik Beranda
config/                      # Laravel, Gavreka, permission, activitylog
lang/{id,en}/                # Tampilan bilingual
resources/
├── css/                     # Website dan tema admin
├── js/                      # Navigasi responsif dan bootstrap JS
└── views/{website,filament}/
database/
├── migrations/              # UUID, master status, domain, notifikasi
├── factories/
└── seeders/                 # Role awal, master, situs; tanpa akun default
routes/                      # Website + scheduler
public/brand/                # Identitas vector
storage/app/public/          # Unggahan (tidak masuk Git)
tests/Feature/               # Integrasi SQLite in-memory
```

## Relasi inti

- `users` memiliki tulisan, proyek, serta media. Anggota proyek melalui `project_user`.
- `posts` → `post_translations`; `projects` → `project_translations`.
- `pages` → `page_translations`.
- `categories.type` membedakan `post`/`project`; `tags` dipakai bersama melalui `taggables`.
- Label kategori/tag/status menggunakan JSON `{id,en}`. Konten panjang menggunakan tabel terjemahan.
- `publication_statuses` → `publication_status_transitions` → terjemahan konten.
- `project_statuses` menjelaskan pengerjaan proyek, bukan visibilitas publik.
- `roles`, `permissions`, dan pivot Spatie memakai UUID yang kompatibel dengan pengguna.
- `settings.value` terenkripsi. Rahasia SMTP/Turnstile tidak disimpan dalam cache pengaturan atau audit.
- `activity_log` bersifat append-only di aplikasi; hanya memiliki UUID dan timestamp teknis, bukan soft delete.

## Batas tanggung jawab

Controller publik melakukan validasi input dan query terbit. Filament menyediakan antarmuka, transaksi, dan gate tindakan. Policy mengatur akses record. `Publishing` memvalidasi alur dan waktu penerbitan pada event saving model sehingga perubahan dari form tetap tunduk pada aturan yang sama. Scheduler memakai lock transaksi dan memeriksa ulang status sebelum menerbitkan.

Data bisnis mengikuti kolom `created_at/by`, `updated_at/by`, `deleted_at/by`. Actor bisa null untuk proses sistem. Tabel session/cache/jobs/password reset/notifikasi dan pivot sederhana memakai bentuk teknis yang diperlukan package; bukan tabel bisnis.

## Keputusan ID

UUID v7 dipakai untuk mengikuti pola project referensi POS dan dukungan `HasUuids` Laravel. ID tidak menggantikan otorisasi. URL artikel/proyek memakai slug yang unik per bahasa dan per jenis konten.

## Deploy

Monolit ini dapat dijalankan oleh PHP + database. Build Node dilakukan lokal/CI, bukan proses Node yang berjalan terus di hosting. Scheduler membutuhkan cron per menit; notifikasi inti ditulis langsung ke database.

## Histori pengunjung (November 2026)

`RecordWebsiteVisit` mencatat request publik sukses melalui `Services/Analytics`; `website_visits` adalah tabel teknis append-only dengan IP terenkripsi. Counter konten diperbarui atomik tanpa menyentuh timestamp editorial. Resource histori dibatasi `WebsiteVisitPolicy`; statistik tidak ditampilkan publik. `ContactRequest`/`ContactProtection` menangani validasi dan antispam. `PublicError` merender error HTML tanpa database. Detail definisi dan operasi: [VISITOR-ANALYTICS.md](../VISITOR-ANALYTICS.md).

## Verifikasi bot opsional

`Services/Turnstile` menangani Siteverify dan pengecekan hostname/action. `ContactRequest::passedValidation` serta hook kredensial login Filament memanggilnya sebelum mutasi/autentikasi. Setting terenkripsi memakai permission keamanan yang sudah ada. Komponen Blade dan modul JS bersama merender widget fleksibel, status/error dan reset Livewire; tidak ada library/daemon baru. Detail: [TURNSTILE.md](../TURNSTILE.md).

## Perangkat editorial

`HasWorkingCopy` mengelola salinan teks per akun/record; `EditRecord` memeriksa fingerprint sebelum penyimpanan repeater dalam transaksi. `ContentHistory` menangani validasi alias, snapshot terenkripsi, dan restore berizin melalui workflow publikasi. `PreviewController` menggunakan view publik dengan otorisasi serta header privat/noindex. Resolver detail publik mengikuti alias hanya ke terjemahan terbit. `ContactMessageObserver` membuat notifikasi database secara langsung setelah commit, tanpa daemon baru. Tabel teknis: editor_drafts, content_revisions, content_slug_aliases; master bisnis: contact_statuses. Lihat [perangkat editorial](../EDITORIAL-TOOLS.md).

## Operasional lokal

`LocalBackup` membuat snapshot SQLite + media + key recovery di storage/backups (0700/0600), memverifikasi hash dan restore ke :memory: termasuk dekripsi data. `OperationalHealth` menyediakan check agregat tanpa secret; `gavreka:health --store` menyimpan report privat dan log operations harian. Scheduler mempunyai heartbeat/health/backup; tidak menambah daemon wajib selain scheduler Laravel yang sudah dipakai. `gavreka:secure-accounts --enforce` mengaktifkan required MFA hanya jika semua admin aktif sudah enrolled dan Owner pemulihan ada. Lihat [LOCAL-OPERATIONS.md](../LOCAL-OPERATIONS.md).

## Tindak lanjut audit (22 November 2026)

- `Support/Locales` membaca `config('gavreka.locales')` untuk route, switcher, hreflang, dan error publik. `Support/Favicon` menentukan URL/MIME favicon (website dan panel). `Support/Seo` menyusun meta, alternates, dan JSON-LD.
- `Services/PublicProfiles` menentukan profil kontributor yang boleh tampil. `Services/TrashedSlugs` mengelola kolom `trashed_key` (indeks unik `locale, slug, trashed_key`). `Services/UserReferences` memeriksa referensi sebelum hapus permanen pengguna. `Filament/Shared/RoleAssignments` menjaga penugasan role/Owner.
- `Services/Retention` + perintah `gavreka:prune-trash`/`gavreka:prune-audit` (manual). `OperationalHealth` menambah check `scheduled_publishing` dan informasi `retention`.
- Migrasi aditif: `2026_11_22_000001_add_first_published_at_to_translations`, `2026_11_22_000002_scope_translation_slugs_to_active_records`, `2026_11_22_000003_add_public_query_indexes`.

## Backlog admin (23 November 2026)

- Halaman: `PageTranslation` memakai `Publishing` dan `TrashedSlugs`; route `site.page` didaftarkan terakhir di grup locale. `Support/Seo::page()` untuk meta halaman.
- `Services/NavigationMenu` (memo per request) + model bisnis `NavigationItem`; `Services/MediaLibrary`; `Services/ContactReplies` + `Mail/ContactReplyMail` + model bisnis `ContactReply`; trait `Models/Concerns/HasPresentation` (unggulan, alt).
- Halaman Filament baca saja: `Pages/Operations`, `Pages/PermissionMatrix`, `Pages/ScheduledContent`. `Filament/Shared/PermissionCatalog` menyatukan urutan modul/aksi untuk picker dan matriks. Resource baru: `ContactStatusResource`, `NavigationItemResource`.
- Permission baru: `operations.view`, `messages.reply` (migrasi + `AccessSeeder`).
- Migrasi aditif: `2026_11_23_000001_add_publishing_and_seo_to_pages`, `000002_add_management_fields_to_contact_statuses`, `000003_add_operations_permission`, `000004_create_navigation_items`, `000005_add_featured_and_alt_text_to_content`, `000006_create_contact_replies`.

## Website publik enterprise (22 November 2026)

- CSS publik: `resources/css/app.css` hanya mengimpor Tailwind theme + preflight (tanpa utilitas) dan partial `resources/css/public/{tokens,base,layout,header,footer,buttons,forms,cards,content,media,viewer,pages,print}.css`.
- Komponen Blade anonim `resources/views/components/site/*` (button, icon-button, field, search-field, card, card-grid, breadcrumbs, page-header, section-heading, tile, badge, chip, avatar, alert, empty-state, media-frame, media-trigger, toc, share, preview-banner); partial `website/partials/{article,project,locale-switch}`; viewer `website/media-viewer.blade.php`.
- JS publik `resources/js/public/{header,menu,forms,media-viewer,share,toast,back-to-top,toc,images,search}.js`, tanpa dependency (axios dikeluarkan dari bundle publik). Fungsi murni dites di `tests/Js/public-*.test.mjs`.
- `Support/VideoEmbed` (whitelist YouTube/Vimeo), `Support/Highlight` (sorotan pencarian aman), `Support/Color` (kontras warna publik). `ContentRenderer::document()` menambah id heading, daftar isi, tabel bergulir, figure berketerangan, kartu video, dan waktu baca.
- Migrasi aditif `2026_11_24_000001_add_video_url_to_projects`.
