# Paket persetujuan konten Gavreka

Status: disetujui pemilik pada 8 November 2026 dengan catatan email kontak belum terverifikasi dan dua repository publik baru memuat README. Persetujuan ini tidak mengubah CMS.

## Identitas dan kontak

- Nama: Gavreka.
- Tagline ID: Gagasan dirangkai. Karya diwujudkan.
- Tagline EN: Ideas connected. Work brought to life.
- Email kontak: info@gavreka.co.id — kepemilikan dan penerimaan email belum dibuktikan.
- Hero dan deskripsi SEO global memakai fallback terjemahan karena setting khusus kosong.
- Tautan sosial khusus kosong; tidak menambahkan akun rekaan.

## Konten proyek

Enam proyek memiliki versi Indonesia/Inggris serta judul/deskripsi SEO. Artikel belum tersedia pada snapshot. Kebenaran klaim fitur/status pengembangan perlu keputusan pemilik.

### gs.POS Platform — ID

Backend POS multi-tenant untuk kafe dan UMKM: REST API untuk aplikasi kasir, dashboard owner, dan panel super admin.

## Ringkasan

gs.POS Platform adalah inti sistem kasir gs.POS. Satu instalasi melayani banyak usaha (tenant) dengan data yang terisolasi, menyediakan REST API v1 untuk aplikasi kasir Flutter, dashboard owner di `/dashboard`, dan panel maintenance super admin di `/admin`.

## Fitur utama

- Kasir web dengan total, diskon member, pajak, dan pembulatan yang dihitung di server
- Shift kasir, void, stok, nomor order, dan member
- Laporan penjualan, nilai persediaan per tanggal, dan laba rugi sederhana dengan biaya operasional
- Panel super admin untuk tenant, paket, backup, dan log aktivitas
- Respons API terstandar dengan daftar kode error resmi dan idempotency key

## Keamanan & kualitas

Panel admin mewajibkan 2FA, rahasia dienkripsi dan dapat dirotasi lewat `pos:rotate-key`, serta setiap perubahan tercatat. Kualitas dijaga dengan Pest, Pint, dan Larastan level 6 yang wajib hijau sebelum commit.

## Status

Dalam pengembangan aktif dan disiapkan untuk deploy di hosting cPanel.

**Judul SEO:** gs.POS Platform

**Deskripsi SEO:** Backend POS multi-tenant untuk kafe dan UMKM: REST API untuk aplikasi kasir, dashboard owner, dan panel super admin.

**Repository:** Tidak diisi

**Demo:** Tidak diisi

### gs.POS Platform — EN

A multi-tenant POS backend for cafés and small businesses: a REST API for the cashier app, an owner dashboard, and a super-admin panel.

## Overview

gs.POS Platform is the core of the gs.POS point-of-sale system. One installation serves many businesses (tenants) with isolated data, exposing a REST API v1 for the Flutter cashier app, an owner dashboard at `/dashboard`, and a super-admin maintenance panel at `/admin`.

## Key features

- Web cashier with totals, member discounts, tax, and rounding calculated on the server
- Cashier shifts, voids, stock, order numbering, and members
- Sales reports, inventory value by date, and a simple profit and loss statement with operating costs
- Super-admin panel for tenants, plans, backups, and activity logs
- Standardised API responses with an official error-code list and idempotency keys

## Security & quality

The admin panel requires 2FA, secrets are encrypted and can be rotated with `pos:rotate-key`, and every change is logged. Quality is enforced with Pest, Pint, and Larastan level 6, all required to pass before each commit.

## Status

In active development and prepared for deployment on cPanel hosting.

**Judul SEO:** gs.POS Platform

**Deskripsi SEO:** A multi-tenant POS backend for cafés and small businesses: a REST API for the cashier app, an owner dashboard, and a super-admin panel.

**Repository:** Tidak diisi

**Demo:** Tidak diisi

### gs.POS Kasir — ID

Aplikasi kasir Android dan iOS untuk gs.POS: shift, transaksi, QRIS, member, struk, meja, dan antrean, dengan mode darurat offline.

## Ringkasan

gs.POS Kasir adalah aplikasi Flutter yang meniru kasir web gs.POS Platform dan terhubung ke API `/v1`. Alurnya dimulai dari perangkat terdaftar, login kasir dengan PIN, lalu buka shift sebelum bertransaksi.

## Fitur utama

- Transaksi dengan total dari endpoint quote server agar nominal selalu konsisten
- Pembayaran tunai dan QRIS, member, struk, riwayat, retur, dan kasbon
- Pesanan meja, open bill dengan nomor revisi, jumlah tamu, serta nomor antrean
- Izin tombol mengikuti permission dari server

## Offline darurat

Katalog di-cache di SQLite dengan ETag. Transaksi tunai dan open bill dapat dicatat lokal saat koneksi putus, lalu dikirim ulang otomatis dengan ID UUID v7 yang sama sehingga server tidak membuat order ganda.

## Status

Dalam pengembangan; layar S1–S20 dan perubahan platform F1–F13 sudah diterapkan.

**Judul SEO:** gs.POS Kasir

**Deskripsi SEO:** Aplikasi kasir Android dan iOS untuk gs.POS: shift, transaksi, QRIS, member, struk, meja, dan antrean, dengan mode darurat offline.

**Repository:** Tidak diisi

**Demo:** Tidak diisi

### gs.POS Cashier — EN

The gs.POS cashier app for Android and iOS: shifts, sales, QRIS, members, receipts, tables, and queues, with an emergency offline mode.

## Overview

gs.POS Cashier is a Flutter app that mirrors the gs.POS Platform web cashier and talks to the `/v1` API. The flow starts with a registered device, a cashier PIN login, and an open shift before any sale.

## Key features

- Sales totals come from the server quote endpoint so amounts always match
- Cash and QRIS payments, members, receipts, history, returns, and tabs
- Table orders, open bills with revision numbers, guest counts, and queue numbers
- Button permissions follow the permissions returned by the server

## Emergency offline mode

The catalogue is cached in SQLite with ETags. Cash sales and open bills can be recorded locally when the connection drops, then resent automatically with the same UUID v7 IDs so the server never creates duplicate orders.

## Status

In development; screens S1–S20 and platform changes F1–F13 are implemented.

**Judul SEO:** gs.POS Cashier

**Deskripsi SEO:** The gs.POS cashier app for Android and iOS: shifts, sales, QRIS, members, receipts, tables, and queues, with an emergency offline mode.

**Repository:** Tidak diisi

**Demo:** Tidak diisi

### GS Task Tracker — ID

Aplikasi kerja tim untuk task, kalender, order, routine, dan follow-up buyer, dengan role tetap dan permission yang dapat diatur.

## Ringkasan

GS Task Tracker membantu tim mengelola pekerjaan harian dan hubungan dengan buyer dalam satu tempat. Task dari order, routine, dan follow-up muncul di My Tasks, Calendar, dan Dashboard sesuai kepemilikan masing-masing.

## Fitur utama

- Calendar dengan hari libur nasional dan perusahaan, serta langganan iCal
- Buyer follow-up berulang: setiap jadwal aktif selalu punya satu task terbuka, dan mencatat kontak menjadwalkan task berikutnya
- Komentar, balasan, dan mention @username dengan notifikasi
- Pencarian global dan email notifikasi lewat klien SMTP bawaan

## Keamanan

Role Admin, Manager, Staff, dan Viewer dengan matriks permission, aturan kepemilikan, verifikasi bot (proof-of-work bawaan atau Cloudflare Turnstile), rate limit per IP, dan password SMTP yang disimpan terenkripsi AES-256-GCM.

## Deploy

Dirancang untuk shared hosting cPanel: migrasi aman dijalankan berulang dan paket deploy dibuat tanpa rahasia atau berkas lokal.

**Judul SEO:** GS Task Tracker

**Deskripsi SEO:** Aplikasi kerja tim untuk task, kalender, order, routine, dan follow-up buyer, dengan role tetap dan permission yang dapat diatur.

**Repository:** Tidak diisi

**Demo:** Tidak diisi

### GS Task Tracker — EN

A team workspace for tasks, calendar, orders, routines, and buyer follow-ups, with fixed roles and configurable permissions.

## Overview

GS Task Tracker helps teams manage daily work and buyer relationships in one place. Tasks from orders, routines, and follow-ups appear in My Tasks, the Calendar, and the Dashboard according to ownership.

## Key features

- Calendar with national and company holidays plus iCal subscriptions
- Recurring buyer follow-ups: every active schedule keeps one open task, and logging a contact schedules the next one
- Comments, replies, and @username mentions with notifications
- Global search and notification emails through a built-in SMTP client

## Security

Admin, Manager, Staff, and Viewer roles with a permission matrix, ownership rules, bot verification (built-in proof-of-work or Cloudflare Turnstile), per-IP rate limits, and SMTP passwords stored with AES-256-GCM encryption.

## Deployment

Built for cPanel shared hosting: migrations are safe to run repeatedly, and the deploy package excludes secrets and local files.

**Judul SEO:** GS Task Tracker

**Deskripsi SEO:** A team workspace for tasks, calendar, orders, routines, and buyer follow-ups, with fixed roles and configurable permissions.

**Repository:** Tidak diisi

**Demo:** Tidak diisi

### Gavreka — ID

Platform publikasi bilingual untuk tulisan dan karya, dengan workflow review, jadwal terbit, audit before/after, dan hak akses berbasis permission.

## Ringkasan

Gavreka adalah ruang gagasan dan karya: website publik dwibahasa (`/id` dan `/en`) dengan panel pengelola Filament. Setiap versi bahasa memiliki status, jadwal, dan waktu terbitnya sendiri, dan draft tidak pernah bocor ke halaman publik, sitemap, maupun pencarian.

## Fitur utama

- Workflow Draft → Review → Revisi/Terjadwal/Terbit dengan transisi yang diatur di master data
- Jadwal terbit diproses cron per menit; tampilan memakai zona waktu situs dan penyimpanan memakai UTC
- Audit before/after per field termasuk relasi, dengan rahasia yang selalu disamarkan
- Beranda admin dengan metrik nyata dan pembanding periode
- Tema runtime, mode terang/gelap, dan autentikasi dua faktor

## Teknologi

Monolit Laravel 12 + Filament 5 + Livewire 4 dengan UUID v7, soft delete, dan status berbasis tabel master (tanpa ENUM).

## Status

Dalam pengembangan dan berjalan di lingkungan lokal.

**Judul SEO:** Gavreka

**Deskripsi SEO:** Platform publikasi bilingual untuk tulisan dan karya, dengan workflow review, jadwal terbit, audit before/after, dan hak akses berbasis permission.

**Repository:** https://github.com/gagansid/gs-gavreka

**Demo:** Tidak diisi

### Gavreka — EN

A bilingual publishing platform for writing and work, with review workflow, scheduled publishing, before/after audit, and permission-based access.

## Overview

Gavreka is a home for ideas and work: a bilingual public site (`/id` and `/en`) with a Filament management panel. Each language version has its own status, schedule, and publish time, and drafts never leak to public pages, the sitemap, or search.

## Key features

- Draft → Review → Revision/Scheduled/Published workflow with transitions managed as master data
- Scheduled publishing runs every minute; times are shown in the site timezone and stored in UTC
- Per-field before/after audit including relations, with secrets always redacted
- Admin home with real metrics and period comparison
- Runtime theming, light/dark mode, and two-factor authentication

## Technology

A Laravel 12 + Filament 5 + Livewire 4 monolith with UUID v7, soft deletes, and master-table statuses (no database ENUMs).

## Status

In development and running locally.

**Judul SEO:** Gavreka

**Deskripsi SEO:** A bilingual publishing platform for writing and work, with review workflow, scheduled publishing, before/after audit, and permission-based access.

**Repository:** https://github.com/gagansid/gs-gavreka

**Demo:** Tidak diisi

### Gagans Platform — ID

Fondasi monorepo CMS personal brand: web dan admin Next.js, API Go + Gin, schema MySQL berbasis UUID, dan alur kerja agent yang tergerbang.

## Ringkasan

Gagans Platform menyiapkan fondasi CMS personal brand dalam satu monorepo: `apps/web` (Next.js), `apps/admin` (Next.js dengan starter kit Materialize, MUI, dan Tailwind), serta `apps/api` (Go + Gin). Package bersama dipisah untuk UI, tipe, dan konfigurasi.

## Yang sudah ada

- Schema inti 20 tabel dengan UUID BINARY(16) dan tabel history, migration version 1
- Endpoint health API untuk liveness
- Smoke test E2E dengan Playwright dan pemeriksaan struktur
- Dokumentasi scope, alur, arsitektur, keputusan, dan kualitas

## Cara kerja

Setiap task melewati agent Planner, Implementer, dan Reviewer dengan gerbang persetujuan (PLAN APPROVED dan UI FREEZE) sebelum dikerjakan.

## Status

Tahap fondasi untuk pengembangan lokal; autentikasi, fitur CMS, audit dependency, dan deployment masih menjadi release gate.

**Judul SEO:** Gagans Platform

**Deskripsi SEO:** Fondasi monorepo CMS personal brand: web dan admin Next.js, API Go + Gin, schema MySQL berbasis UUID, dan alur kerja agent yang tergerbang.

**Repository:** Tidak diisi

**Demo:** Tidak diisi

### Gagans Platform — EN

A personal-brand CMS monorepo foundation: Next.js web and admin, a Go + Gin API, a UUID-based MySQL schema, and a gated agent workflow.

## Overview

Gagans Platform sets up the foundation of a personal-brand CMS in a single monorepo: `apps/web` (Next.js), `apps/admin` (Next.js on the Materialize starter kit with MUI and Tailwind), and `apps/api` (Go + Gin). Shared packages are split into UI, types, and config.

## What exists today

- Core schema of 20 tables with UUID BINARY(16) and history tables, at migration version 1
- An API health endpoint for liveness
- Playwright E2E smoke tests and structure checks
- Documentation for scope, flows, architecture, decisions, and quality

## Way of working

Every task goes through Planner, Implementer, and Reviewer agents with approval gates (PLAN APPROVED and UI FREEZE) before work starts.

## Status

Foundation stage for local development; authentication, CMS features, dependency audit, and deployment remain release gates.

**Judul SEO:** Gagans Platform

**Deskripsi SEO:** A personal-brand CMS monorepo foundation: Next.js web and admin, a Go + Gin API, a UUID-based MySQL schema, and a gated agent workflow.

**Repository:** Tidak diisi

**Demo:** Tidak diisi

### Portofolio Gagan Suganda — ID

Situs portofolio pribadi dengan profil, pengalaman, keahlian, dan karya, dikelola lewat panel admin PHP native dan API berautentikasi JWT.

## Ringkasan

Portofolio satu halaman yang responsif untuk menampilkan profil, pengalaman kerja, pendidikan, keahlian, dan proyek. Kontennya dikelola sendiri lewat panel admin tanpa framework.

## Fitur utama

- Panel admin untuk profil, project, blog, kategori, dan tag
- API admin dengan autentikasi token JWT
- Unggahan gambar, slug, dan ID UUID di sisi server
- Animasi gulir ringan dan ikon Remix Icon

## Deploy

Disiapkan untuk shared hosting cPanel dengan MySQL; skema awal diimpor dari `sql/schema.sql`.

## Rencana

Statistik pengunjung server-side (page view dan pengunjung unik harian) masih dalam tahap perencanaan.

**Judul SEO:** Portofolio Gagan Suganda

**Deskripsi SEO:** Situs portofolio pribadi dengan profil, pengalaman, keahlian, dan karya, dikelola lewat panel admin PHP native dan API berautentikasi JWT.

**Repository:** https://github.com/gagansuganda/my-profile-new

**Demo:** Tidak diisi

### Gagan Suganda Portfolio — EN

A personal portfolio site with profile, experience, skills, and work, managed through a native PHP admin panel and a JWT-authenticated API.

## Overview

A responsive one-page portfolio presenting profile, work experience, education, skills, and projects. Content is self-managed through a framework-free admin panel.

## Key features

- Admin panel for profile, projects, blog posts, categories, and tags
- Admin API with JWT token authentication
- Server-side image uploads, slugs, and UUID IDs
- Light scroll animations and Remix Icon icons

## Deployment

Prepared for cPanel shared hosting with MySQL; the initial schema is imported from `sql/schema.sql`.

## Roadmap

Server-side visitor statistics (daily page views and unique visitors) are still being planned.

**Judul SEO:** Gagan Suganda Portfolio

**Deskripsi SEO:** A personal portfolio site with profile, experience, skills, and work, managed through a native PHP admin panel and a JWT-authenticated API.

**Repository:** https://github.com/gagansuganda/my-profile-new

**Demo:** Tidak diisi

## Halaman statis

### Tentang Gavreka — ID

Gavreka adalah ruang untuk berbagi gagasan dan menampilkan karya.

Kami mendokumentasikan pemikiran, proses belajar, dan proyek yang dibuat sendiri maupun bersama kontributor.

## Gagasan dan karya

Jelajahi tulisan untuk melihat perspektif dan prosesnya. Temukan proyek untuk mengenal apa yang sedang dibangun.

Punya ide untuk berkolaborasi? Hubungi kami melalui halaman Kontak.

### About Gavreka — EN

Gavreka is a space for sharing ideas and showcasing work.

We document perspectives, learning, and projects built independently and with contributors.

## Ideas and work

Explore our insights for the thinking behind the process, and our projects to see what is taking shape.

Have an idea for a collaboration? Get in touch through our Contact page.

### Kebijakan Privasi — ID

Halaman ini menjelaskan data yang dikelola oleh website Gavreka saat ini.

## Informasi yang kamu berikan

Formulir kontak menyimpan nama, alamat email, subjek, dan pesan agar pengelola dapat membaca serta menanggapi pertanyaanmu. Hindari menyertakan password, informasi keuangan, atau informasi rahasia lainnya dalam pesan.

Akun kontributor menyimpan informasi profil, pengaturan akses akun, dan konten yang dikirimkan. Informasi profil publik serta karya yang sudah diterbitkan dapat dilihat pengunjung website.

## Cookie dan keamanan

Website menggunakan cookie sesi untuk autentikasi, keamanan formulir, dan pesan sementara. Password akun disimpan dalam bentuk hash. Perubahan administratif dicatat dalam log aktivitas; nilai password, token, dan rahasia autentikasi disamarkan dalam log tersebut.

## Hosting dan email

Website berjalan pada layanan hosting dan dapat menggunakan penyedia email untuk pemberitahuan akun serta reset password ketika pengiriman email dikonfigurasi. Layanan tersebut digunakan untuk menjalankan website.

## Penyimpanan dan pertanyaan

Pesan, akun, dan catatan operasional disimpan sampai pengelola menghapusnya sesuai kebutuhan operasional situs. Sebagian data yang dihapus dapat tetap berada di area pemulihan atau backup sampai salinan tersebut dihapus.

Untuk pertanyaan mengenai informasi yang pernah kamu kirim, hubungi pengelola melalui halaman Kontak. Halaman ini dapat diperbarui ketika fitur atau praktik operasional website berubah.

### Privacy Policy — EN

This page describes the data handled by the current Gavreka website.

## Information you provide

The contact form records your name, email address, subject, and message so the site administrator can read and respond to your enquiry. Please avoid including passwords, financial details, or other confidential information in your message.

Contributor accounts store profile information, account access settings, and the content submitted by the contributor. Public profile fields and published work can be viewed by website visitors.

## Cookies and security

The website uses session cookies for authentication, form security, and temporary messages. Account passwords are stored as hashes. Administrative changes are recorded in an activity log; password, token, and authentication-secret values are redacted from that log.

## Hosting and email

The website runs on a hosting service and may use an email provider for account notifications and password resets when email delivery is configured. Those services are part of operating the website.

## Storage and questions

Messages, accounts, and operational records are retained until the administrator removes them according to the site's operating needs. Some deleted records may remain in the recovery area or backups until those copies are removed.

For questions about information you have submitted, contact the administrator through the Contact page. This page may be updated when the website's features or operating practices change.

## Temuan editorial dan keputusan yang diperlukan

- About Indonesia masih memakai kata “tulisan”; usulan konsistensi: “artikel”. Versi Inggris memakai “insights”; usulan: “articles”. Belum diubah di CMS.
- Detail proyek menjelaskan kondisi pengembangan pada saat konten dibuat. Pastikan belum kedaluwarsa dan fitur yang diklaim memang ada.
- Repository Gavreka dan portofolio dapat dibuka publik, tetapi halaman yang diperiksa hanya memuat README. Tautan valid tidak membuktikan source fitur sudah dipublikasikan.
- Email info@gavreka.co.id belum diverifikasi operasional.
- Persetujuan privasi berarti pengelola menilai kesesuaian isi dengan proses aktual; pemeriksaan ini bukan persetujuan hukum.

## Pilihan persetujuan

1. Setujui identitas dan konten dengan catatan email/repository di atas.
2. Setujui dengan perubahan spesifik per judul/bahasa.
3. Tunda persetujuan.

Pemilik telah memilih “Setujui konten dengan catatan tersebut”. Catatan operasional email dan kelengkapan repository tetap terbuka. Usulan penyelarasan istilah About tidak diterapkan tanpa instruksi perubahan isi.