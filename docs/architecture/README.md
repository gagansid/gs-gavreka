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

## Manajemen Proyek Klien & Portal Buyer (Fase 1–6 — 25–26 November 2026)

Seluruh arsitektur rinci dan keputusan desain terdokumentasi di [CLIENT-PROJECTS.md](../CLIENT-PROJECTS.md).

- **Panel & Routing:** Panel Filament kedua `client` (`app/Providers/Filament/ClientPanelProvider.php`) menampung Portal Buyer di `app/Filament/Client/{Pages,Resources}` (`ClientDashboard`, `ClientProjectResource` dengan slug `projects`, `MyProfile`). Subdomain opsional (`admin.gavreka.id` / `client.gavreka.id`) ditangani oleh `Support/ClientSurfaceUrl` dan `routes/web.php` tanpa memutus fallback path `/admin` & `/client`. Controller HTTP khusus berada di `app/Http/Controllers/Client/` (`ClientInvitationController`, `ClientAttachmentController`, `PaymentWebhookController`, `PaymentReturnController`, `PaymentDocumentController`).
- **Struktur Tabel:**
  - *Master status (bisnis, kode inti terkunci):* `client_project_statuses`, `client_invitation_statuses`, `client_payment_statuses`, `payment_transaction_statuses`.
  - *Tabel bisnis (`BusinessModel` — UUID v7, audit, soft delete):* `buyer_profiles`, `client_invitations`, `client_projects`, `client_project_estimations`, `client_project_estimation_items`, `client_project_addendums`, `client_project_milestones`, `client_project_updates`, `client_project_checklists`, `client_project_comments`, `client_project_attachments`, `payment_gateways`, `client_payment_terms`, `client_payment_transactions`, `client_payment_submissions`, `client_project_reviews`.
  - *Pivot:* `buyer_user`, `client_project_user`.
  - *Teknis append-only (UUID, tanpa soft delete, tanpa PII/rahasia):* `payment_webhook_logs`, `client_notification_logs` (dengan indeks unik `dedupe_key`).
- **Lapisan Domain & Gateway:** `Services/ClientInvitationService`, `Services/ClientProjectWorkflow`, `Services/ClientProgressService`, `Services/ClientAttachmentService`, `Services/ClientPaymentService`, `Services/ClientReviewService`, serta `Services/PaymentGateways/{PaymentGatewayDriver,PaymentGatewayRegistry,Drivers/{Midtrans,Xendit,Duitku,Tripay,ManualTransfer}Driver}`. Kredensial Sandbox & Production disimpan terenkripsi terpisah pada `payment_gateways` dan disamarkan dari audit.
- **Penyimpanan Privat & Backup:** Disk `client_private` (`storage/app/private/client-projects`) menyimpan lampiran proyek dan bukti transfer manual secara terisolasi dari `public/storage`, disajikan melalui `ClientAttachmentController` dengan verifikasi policy. `LocalBackup` mem-backup direktori `client_private` bersama media dan memverifikasi dekripsi tabel `payment_gateways` pada restore drill `:memory:`.
- **Notifikasi Multikanal & Scheduler:** `Services/ClientNotifier` bersama `Mail/ClientEventMail` (`resources/views/mail/client-event-{html,text}.blade.php` mewarisi `mail/layout.blade.php`) menangani seluruh 18 event siklus proyek dengan locale per penerima, anti-self-notify, isolasi finansial terhadap Developer, CC kolaborasi Admin → Lead PIC, serta pencatatan jujur pada `client_notification_logs`. Command `Console/Commands/ClientProjectTickCommand` (`gavreka:client-project-tick`) dijadwalkan di `routes/console.php` (`everyFiveMinutes()->withoutOverlapping(10)`) dan dipantau melalui pemeriksaan `client_project_scheduler` di `Services/OperationalHealth`.
- **Integritas & Beranda:** `DashboardMetrics` + `HomeDashboard` menampilkan metrik Proyek Klien ber-scope dengan pemisahan ketat omzet Production/Manual vs Sandbox. `UserReferences` dan `Retention::TRASH_MODELS` mencakup seluruh tabel proyek klien (sambil melindungi catatan transaksi/pembayaran lunas dari pembersihan).
- **RBAC:** 43 permission baru terdaftar terpusat di `Filament/Shared/PermissionCatalog` beserta 4 role preset (`Account / Lead PIC`, `Project Developer`, `Finance / Billing`, `Buyer`).
- **Migrasi Aditif (7 berkas):** `2026_11_25_100001_create_client_project_status_masters`, `100002_add_client_project_permissions_and_roles`, `200001_create_buyers_and_invitations_tables`, `300001_create_client_projects_and_estimation_tables`, `400001_create_client_progress_and_attachments_tables`, `500001_create_payment_gateways_and_billing_tables`, `600001_create_client_reviews_and_notification_logs`.

## Pelacakan Log Error Sistem (27 November 2026)

Detail lengkap tercantum pada [ERROR-TRACKING.md](../ERROR-TRACKING.md).

- **Struktur Tabel:** Master non-ENUM `error_severities` & `error_statuses` (`BusinessModel`, kode inti terkunci), rekap ter-deduplikasi `system_error_logs` (`BusinessModel`, IP terenkripsi + `ip_hash`), serta tabel teknis append-only `system_error_occurrences` (UUID v7, tanpa soft delete).
- **Lapisan Domain:** `Services/ErrorTracking/{ErrorSanitizer,ErrorFingerprint,ErrorClassifier,ErrorAdvisor,ErrorSuggestion,ErrorAlertNotifier,ErrorRecorder,ErrorWorkflowService}` + `Mail/SystemErrorAlertMail`. Hook penangkapan terdaftar pada `bootstrap/app.php` (`reportable`) dan `AppServiceProvider` (`MessageLogged`), plus capture eksplisit pada kegagalan SMTP `ContactReplies` dan `LocalBackupCommand`.
- **Admin Filament & RBAC:** `SystemErrorLogResource` (`SystemErrorLogHandlers/{ListRecords,ViewRecord}`, `/admin/error-logs`, grup `Sistem`) dengan navigation badge dinamis, KPI, tab cepat, aksi workflow berizin (`SystemErrorLogPolicy`), dan tampilan detail responsif (`resources/views/filament/admin/{error-logs-stats,error-log-detail}.blade.php`). Enam permission `error_logs.*` terdaftar di `PermissionCatalog` & `AccessSeeder`.
- **Integrasi Operasional & Retensi:** `DashboardMetrics::errorLogs()`, `OperationalHealth` (check `error_logs` + kandidat retensi), `Retention::pruneErrorLogs()` + CLI manual `gavreka:prune-error-logs`, `UserReferences`, `AuditPresentation`, dan verifikasi dekripsi di `LocalBackup`.
- **Migrasi Aditif (2 berkas):** `2026_11_27_100001_create_system_error_logs_tables`, `2026_11_27_100002_add_error_log_permissions`.

## Navigasi admin terpusat (27 November 2026)

- `Filament/Shared/AdminNavigation` menyimpan urutan grup sidebar (`GROUPS`, dipakai `AdminPanelProvider::navigationGroups`) serta grup + urutan setiap resource/page. Trait `Filament/Shared/Concerns/HasAdminNavigation` dipakai `RecordResource` dan resource/page non-`RecordResource`; menu baru wajib didaftarkan di peta ini (dijaga `tests/Feature/AdminNavigationTest`).
- Urutan modul `PermissionCatalog::MODULES` mengikuti urutan grup sidebar.

## Manajemen & Pemantauan Antrean (27 November 2026)

Detail lengkap tercantum pada [QUEUE-MANAGEMENT.md](../QUEUE-MANAGEMENT.md).

- **Struktur Tabel:** Master non-ENUM `queue_channels` & `queue_statuses` (`BusinessModel`, kode inti terkunci), eksekusi terpantau `queue_job_runs` (`BusinessModel`, `retry_spec` terenkripsi, tautan opsional `system_error_log_id` & `batch_id`), serta tabel teknis append-only `queue_job_events` (UUID v7, tanpa soft delete).
- **Lapisan Domain & Jobs:** `Jobs/{ManagedJob,Concerns/TracksQueueProgress}` + job nyata lintas channel (`Email/SendQueuedMailJob`, `WhatsApp/SendWhatsAppMessageJob`, `Backup/RunLocalBackupJob`, `Payment/ProcessPaymentFollowUpJob`, `System/{RunOperationalHealthJob,ProcessBatchItemJob}`), serta `Services/Queue/{QueueTracker,QueuePayloadSanitizer,QueueAlertNotifier,QueueWorkflowService,JobCancelledException}`. Listener event queue Laravel (`JobQueued`/`JobProcessing`/`JobProcessed`/`JobExceptionOccurred`/`JobFailed`) terdaftar di `AppServiceProvider`; tick ramah shared hosting `gavreka:queue-tick` terdaftar tiap menit di `routes/console.php`.
- **Admin Filament & RBAC:** `QueueJobRunResource` (`QueueJobRunHandlers/{ListRecords,ViewRecord}`, `/admin/queues`, grup `Sistem`) dengan navigation badge dinamis, 4 kartu KPI, strip filter per channel, tab status persisten, komponen progres bersama `resources/views/components/ui/progress-bar.blade.php`, polling aktif kondisional, dan halaman detail 2 kolom + batch + kronologi langkah; serta `QueueChannelResource` (`/admin/queue-channels`, grup `Master Data`). Delapan permission `queues.*` terdaftar di `PermissionCatalog` & `AccessSeeder` (`QueueJobRunPolicy`, `QueueChannelPolicy`).
- **Integrasi Ekosistem & Retensi:** `DashboardMetrics::queues()`, `OperationalHealth` (check `queue_worker` + kandidat retensi), `SiteSettings` (`queue_retention_days`, `queue_async_mail`), `Retention::pruneQueues()` + CLI manual `gavreka:prune-queues`, `UserReferences`, `AuditPresentation`, verifikasi dekripsi `retry_spec` di `LocalBackup`, dan integrasi dua arah dengan `SystemErrorLog` (`source = 'queue'`).
- **Migrasi Aditif (3 berkas):** `2026_11_27_200001_create_queue_management_tables`, `2026_11_27_200002_add_queue_permissions`, `2026_11_28_000001_create_mail_sender_accounts_table`.
- **Queue-First Outbound, Multi-User Mail Sender, & Pemetaan per Jenis Email (28 November 2026):** Model bisnis `MailSenderAccount` (`mail_sender_accounts`, `smtp_password` terenkripsi, `MailSenderAccountPolicy` berizin `settings.email.update`, `MailSenderAccountResource` di `/admin/mail-senders` grup `Sistem` urutan `15`) dan `Services/MailSenderResolver` memungkinkan pemilihan profil pengirim atau `User` internal tertentu (`account:<uuid>` / `user:<uuid>`), pemetaan per jenis email di `SiteSettings` (`mail_sender_{general,contact_reply,client_project,billing,invitation,verification,error_alert}`) beserta mode penguncian server-side `mail_sender_strict`, serta fallback otomatis ke `MailSenderAccount.purposes`/`is_default`/SMTP global. Seluruh alur pengiriman email (`SiteSettings`, `ContactReplies`, `ClientInvitationService`, `ClientNotifier`, `AccountVerificationService`, `ErrorAlertNotifier`) dan WhatsApp (`SiteSettings`, `AccountVerificationService`) masuk ke antrean (`SendQueuedMailJob` / `SendWhatsAppMessageJob`) secara bawaan, ditambah menu **Antrekan Tugas** di `/admin/queues` (`QueueWorkflowService::dispatch{Email,WhatsApp,Backup,PaymentReconcile}`). `LocalBackup::verify()`, `Retention::TRASH_MODELS`, dan `UserReferences` telah mencakup `mail_sender_accounts`.

## Hardening Keamanan Gelombang 2 & Fondasi Core System (10 Desember 2026)

Detail pemakaian repositori sebagai starter kit untuk sistem baru tercantum pada [CORE-STARTER-KIT.md](../CORE-STARTER-KIT.md).

- **Keamanan Lintas-Modul & Unggahan (`Security Wave 2`):**
  - Isolasi akun `Buyer` dari modul CMS & profil publik (`User::scopeNotBuyer()`, `scopeInternalStaff()`, `isBuyerAccount()`); pencegahan eskalasi akun lintas tingkat permission (`RoleAssignments::canManageUser()` di `RecordPolicy`, `ResourceFields`, dan `User::updating()`) disertai pencabutan sesi database aktif saat kredensial/status akun berubah (`User::evictDatabaseSessions()`).
  - Persistent Livewire middleware pada `AdminPanelProvider` dan `ClientPanelProvider` untuk `Authenticate`, `AuthenticateSession`, `RequireConfiguredMfa`, dan `RequireVerifiedChannels` (tanpa bypass global `livewire/*` dan memblokir Global Search sebelum verifikasi kanal selesai).
  - Validasi anti-SSRF host/port custom SMTP (`MailRuntimeConfig::isValidSmtpEndpoint()`, `MAIL_ALLOWED_HOSTS`), DNS IP pinning `CURLOPT_RESOLVE` pada `WhatsAppChannel`, penguatan edge-case webhook pembayaran (`TripayDriver` principal fee, `MidtransDriver` partial refund, `DuitkuDriver` active status check di produksi), default `SESSION_ENCRYPT=true` + check `session_security` di `OperationalHealth`, serta re-encode bitmap & pembersihan EXIF GPS/polyglot server-side via `Support/PublicImageSanitizer`.
- **White-Label, Feature Flags, & Auto-Discovery (`Core System Foundation`):**
  - `config/platform.php`, `Support/Brand`, dan `Support/PlatformFeatures` memusatkan nama/versi/warna/logo/prefiks aplikasi serta sakelar modular runtime (`cms_website`, `visitor_analytics`, `payment_engine`, `client_projects`) lintas route, middleware, panel Filament, `PermissionCatalog`, dan scheduler.
  - `Support/ModelRegistry` mengeliminasi pengeditan banyak file inti ketika menambah `BusinessModel` baru: tabel audit (`UserReferences`), urutan retensi Sampah (`Retention`), kolom terenkripsi (`LocalBackup`), prefix kebijakan + dukungan `Gate` `create` (`RecordPolicy` & `Gate::policy(BusinessModel::class, RecordPolicy::class)`), auto-seeding permission CRUD (`AccessSeeder`), serta penempatan navigasi mandiri (`HasAdminNavigation::adminNavigationGroupKey()`) terdaftar otomatis.
  - Perbaikan operasional lintas lingkungan: `mysqldump --no-tablespaces` bawaan untuk shared hosting, perlindungan respons JSON pada `/webhooks/*` di `PublicError`, sakelar `client_portal_maintenance` terpisah + pengecualian `payments.return` di `WebsiteContext`, eksposur `technical_log_retention_days` & kandidat kunjungan di `SiteSettings`/`OperationalHealth`/`Operations`, penyertaan `PageTranslationResource` di antrean Beranda `DashboardMetrics::queue()`, resolusi slug dinamis `LegalPages::systemUrl('about')`, serta pipeline CI `.github/workflows/check.yml` dengan build Vite, `composer audit`, dan job verifikasi skema MySQL 8.0.
  - Alias CLI `core:*` pada 16 command operasional ditambah `Console/Commands/CoreInitCommand` (`core:init`) dan generator modul `Console/Commands/CoreMakeModuleCommand` (`core:make-module`).
- **Core Engines Lintas-Sistem — Paket B (11 Desember 2026):**
  - **Document Numbering (`SequenceGenerator` + `DocumentSequence`):** Migrasi aditif `2026_12_11_000001_create_document_sequences_table` (`unique(scope_key, period_key)`) dan `Services/SequenceGenerator` dengan `lockForUpdate()`, placeholder `{PREFIX}`, `{YYYY}`, `{YY}`, `{MM}`, `{DD}`, `{ROMAN_MM}`, `{SEQ:N}`, reset tahunan/bulanan/harian/global mengikuti zona waktu `SiteSettings`, serta integrasi ke `ClientPaymentService`.
  - **Decoupled Payment Engine (`Contracts/Payable` + `Services/Payments/PayableCheckoutService`):** Kelima driver gateway (`Midtrans`, `Xendit`, `Duitku`, `TriPay`, `ManualTransfer`) dilepas dari ketergantungan langsung `ClientPaymentTerm` ke kontrak `Payable`, didukung koordinator `PayableCheckoutService` dengan validasi allowlist HTTPS `checkout_url` dan anti-spoofing nominal/mata uang/mode webhook.
  - **Active Sessions & Auth Audit (`Services/ActiveSessionManager`, `Listeners/AuthSecuritySubscriber`, `ManagesActiveSessions`):** Daftar sesi aktif berbasis token HMAC (tanpa pernah membocorkan `sessions.id` ke Livewire/HTML), pencabutan sesi tunggal maupun seluruh sesi perangkat lain (disertai rotasi `remember_token`) di `AccountSecurity` (`/admin`) dan `ClientProfile` (`/client`), aksi admin `revokeUserSessions` di `ResourceTable` (`User`) berpagar `RoleAssignments::canManageUser()`, serta pencatatan `auth_login`/`auth_logout`/`auth_failed`/`auth_lockout` ber-throttle anti-flooding.
  - **Generic Workflow & Maker-Checker (`Models/Concerns/HasStatusWorkflow` + `WorkflowTransitionAction`):** State-machine berbasis master status database yang menegakkan aturan transisi, permission server-side tanpa bypass `Owner`, larangan *self-approval* (*Maker-Checker*), dan kewajiban catatan penolakan pada event Eloquent `saving` sekaligus menyediakan aksi modal Filament siap pakai.
  - **Universal Queued CSV Import/Export (`Support/TabularCsv`, `Contracts/CsvImportHandler`, `Jobs/System/ProcessCsvImportJob`, `CsvExportAction`, `QueuedCsvImportAction`):** Streaming CSV UTF-8 BOM tersanitasi dari formula injection (dipakai bersama `ClientFinanceExporter`), deteksi otomatis pemisah `,` dan `;`, staging berkas privat `0600` bebas path-traversal di `storage/app/private/imports` (dibersihkan otomatis di `finally` + fallback `Retention::pruneTechnicalLogs()`), progres real-time `QueueJobRun`, serta notifikasi In-App saat selesai.
  - **Self-Hosted Webfonts (`public/fonts/local-fonts.css` + `NonBlockingFontProvider`):** Menghapus seluruh pemanggilan CDN font pihak ketiga (`fonts.googleapis.com`, `fonts.gstatic.com`, `fonts.bunny.net`) di panel `/admin`, `/client`, halaman undangan, website publik, dan `PublicError`.
- **Fitur Pendukung Core Wave 5 — Cetak Dokumen A4 + QR, Announcement Banner, & S3/R2 Backup Sync (11 Desember 2026):**
  - **Corporate A4 Print & QR Verification (`Support/PrintableDocument` + `Http/Controllers/DocumentVerificationController`):** Builder dokumen cetak A4 serbaguna (`resources/views/documents/printable.blade.php`) ber-kop `SiteSettings`/`Brand`, kolom tanda tangan, kode QR SVG lokal (`chillerlan/php-qrcode`), serta endpoint verifikasi tanda tangan HMAC `/verify/document` (`resources/views/documents/verify.blade.php`, juga terpasang pada cetak Invoice & Kwitansi `payments/document.blade.php`).
  - **Scheduled In-App System Announcement (`Services/SystemAnnouncement` + `resources/views/filament/announcement-banner.blade.php`):** Banner pengumuman internal terjadwal UTC dengan isolasi permukaan `/admin` vs `/client`, sanitasi URL anti-XSS, penutupan per versi pesan di `localStorage`, dan konfigurasi pada `SiteSettings` tanpa tabel tambahan.
  - **Encrypted Off-Site Cloud Backup Sync (`Services/Backup/OffsiteBackupReplicator`):** Pengemasan bundel backup terverifikasi (mengecualikan `recovery.json` & `.env`), enkripsi streaming chunked `AES-256-GCM` + HKDF anti-pemotongan, pengunggahan & rotasi objek via AWS Signature V4 (`PUT`/`GET ?list-type=2`/`DELETE`) tanpa dependency baru ke S3/Cloudflare R2, terintegrasi dengan `LocalBackupCommand`, `RunLocalBackupJob`, dan `OperationalHealth` (`offsite_backup`).
