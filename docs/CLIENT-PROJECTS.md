# Spesifikasi & Blueprint Arsitektur: Manajemen Proyek Klien & Portal Buyer — Gavreka

**Tanggal disusun:** 25 November 2026 *(revisi: UI Portal Buyer disamakan dengan UI Admin `gs.POS` via Filament `ClientPanelProvider`, dan penambahan Multiple Payment Gateway Sandbox/Production + Panduan Cara Setting)*.  
**Status:** Disetujui Pemilik (`K1`–`K15` terkunci) — siap dieksekusi bertahap per fase (**Fase 1 sampai Fase 6**).  
**Acuan terkait:** [AGENTS.md](../AGENTS.md), [SPEC.md](SPEC.md), [architecture/README.md](architecture/README.md), [ADMIN-UI-STANDARD.md](ADMIN-UI-STANDARD.md), [design-tokens.md](standards/ui/design-tokens.md).  
**Indeks Prompt Pengerjaan per Fase:** [CLIENT-PROJECTS-2026-11-25.md](prompts/CLIENT-PROJECTS-2026-11-25.md).

---

## 1. Ringkasan Eksekutif & Arsitektur Gambaran Besar

Modul **Manajemen Proyek Klien (*Client Project Management & Buyer Portal*)** memungkinkan tim Gavreka mengelola proyek pesanan buyer secara transparan dari awal hingga serah terima, pembayaran online/manual, dan penilaian — tetap di dalam **satu monolit Laravel 12 + Filament 5 + Blade** tanpa API eksternal terpisah dan tanpa daemon/queue worker wajib baru.

### 1.1 Pemisahan Tegas Domain Proyek
Modul `Project` (`projects`) yang sudah ada di grup **Konten** adalah **Proyek Portofolio / Showcase Publik** (SEO, bilingual `project_translations`, slug publik, galeri, sitemap). Modul baru ini dibangun sebagai domain terpisah (**Proyek Klien / `client_projects`**):

| Dimensi | Proyek Portofolio (`projects` — Eksisting) | Proyek Klien (`client_projects` — Baru) |
|---|---|---|
| **Tujuan** | Pameran karya Gavreka untuk pengunjung publik | Pengelolaan pesanan nyata buyer dari estimasi hingga serah terima & review |
| **Visibilitas** | Publik saat terjemahan `published` | **Privat total**; hanya buyer yang di-invite sah + tim internal berizin |
| **Bahasa Konten** | Terjemahan konten panjang per bahasa (`id`/`en`) | Konten kerja tunggal per proyek; seluruh **UI, status, invoice, panduan, & email bilingual ID/EN** |
| **Penyimpanan Berkas** | `storage/app/public` (cover/galeri publik) | **Disk privat khusus** (`client_private` → `storage/app/private/client-projects`) via controller berotorisasi |
| **Keterkaitan Opsional** | — | Opsional: tautan referensi `portfolio_project_id` atau promosi testimoni buyer yang memiliki **izin publikasi (*consent*)** + moderasi berizin |

### 1.2 Arsitektur Monolit, Pemetaan Subdomain & UI Portal Buyer (Disamakan dengan UI Admin)

```mermaid
flowchart LR
    subgraph PublicSide["gavreka.id (Website Publik — Blade Navy)"]
        Visitor["Pengunjung Publik\n(Artikel, Portofolio, Kontak)"]
    end

    subgraph AdminSide["admin.gavreka.id (Panel Internal — Filament 5 gs.POS)"]
        Owner["Owner / Admin\n(Buat Proyek, Solo/Kolaborasi,\nRBAC, Payment Gateways)"]
        LeadPIC["Lead PIC / Handler\n(Proyek & Buyer Dipegang)"]
        Dev["Developer / PIC Teknis\n(Progres, Checklist, Komentar)"]
    end

    subgraph Core["Satu Monolit Gavreka (Laravel 12 · DocumentRoot public/ Tunggal)"]
        Services["Services & Guards\n(ClientProjectWorkflow, PaymentService,\nGatewayDrivers, InvitationService, ClientNotifier)"]
        Policies["Policy & Scope 3-Arah\n(Anti-IDOR, Multi-PIC, Buyer Access)"]
        DB[("Database SQLite/SQL\nUUID v7 · BusinessModel\nMaster Status · Audit Log")]
        PrivDisk[("Private Storage\n(Bukti Bayar, Deliverable,\nLampiran Progres)")]
        Sched["Laravel Scheduler\n(Cron per 5 menit:\nOverdue, Expiry, Reminder)"]
        SMTP["Mailer SMTP\n(SiteSettings + Log Jujur)"]
        PG["Payment Gateways\n(Sandbox / Production:\nMidtrans, Xendit, Tripay,\nDuitku, Manual)"]
    end

    subgraph BuyerSide["client.gavreka.id (Portal Buyer — Filament 5 gs.POS Ringkas)"]
        Buyer["Buyer / Klien\n(Invite-Only, Multi-Proyek,\nUI Seragam Admin, Light/Dark)"]
    end

    Visitor --> Services
    Owner --> Services
    LeadPIC --> Services
    Dev --> Services
    Buyer --> Policies
    Policies --> Services
    Services --> DB
    Services --> PrivDisk
    Services --> SMTP
    Services <--> PG
    Sched --> Services
```

#### Mengapa Portal Buyer Disamakan dengan UI Admin (`ClientPanelProvider` — Filament 5 `gs.POS`)
1. **Konsistensi Visual & Pengalaman 100%:** Menggunakan tema CSS, token, card, tombol, badge, ikon Heroicons, font `Plus Jakarta Sans`, warna tema dinamis `SiteSettings`, pagination 3 nomor, SPA, notifikasi database real-time, serta mode **Light / Dark** yang identik dengan [ADMIN-UI-STANDARD.md](ADMIN-UI-STANDARD.md).
2. **Kecepatan & Kualitas Pengembangan:** Login, reset password, profil, 2FA opsional, tabel responsif, modal, dan form unggah langsung memakai fondasi standar Gavreka (`AdminDefaults`, `ResourceTable`, `ResourceFields`, `BadgeColumn`) tanpa menulis ulang komponen UI.
3. **Tetap Sederhana & Ramah Buyer Non-Teknis:** Meskipun memakai mesin & bahasa visual yang sama, `ClientPanelProvider` terpisah direktori (`app/Filament/Client/*`) dan hanya memuat **3–4 menu ringkas** (*Beranda*, *Proyek Saya*, *Tagihan & Pembayaran*, *Profil*), tanpa satu pun menu CMS/audit/pengaturan admin. Ruang kerja proyek menampilkan *Action Needed Banner*, Stepper Fase visual, Check Progres, Komentar Inline langsung di tempat, tombol Bayar Online (multi-gateway), dan Form Review.
4. **Isolasi Akses Panel Mutlak:** `User::canAccessPanel(Panel $panel)` memeriksa ID panel secara eksplisit:
   - `$panel->getId() === 'admin'` → wajib `dashboard.access` (Buyer ditolak 403).
   - `$panel->getId() === 'client'` → wajib `client_portal.access` (hanya Buyer aktif yang masuk).

#### Pemetaan Subdomain Resmi (3 Permukaan Aktif, Dual-Routing `.env`)
| Domain / Subdomain | Status | Fungsi & Cakupan | Fallback Lokal / Testing |
|---|---|---|---|
| **`gavreka.id`** | **Aktif (Sudah Ada)** | Website Publik: Beranda, Artikel, Portofolio, Tentang, Privasi, Kontak, Sitemap, RSS, Search | `http://127.0.0.1:8019/{locale}` |
| **`client.gavreka.id`** | **Aktif (Akan Di-develop)** | **Portal Buyer** (`ClientPanelProvider`, UI sama dengan Admin, `noindex/nofollow`, `robots.txt` Disallow) | `http://127.0.0.1:8019/client` |
| **`admin.gavreka.id`** | **Aktif (Sudah Ada — Dual-Routing)** | **Panel Internal** (`AdminPanelProvider`, `noindex/nofollow`, `robots.txt` Disallow) | `http://127.0.0.1:8019/admin` |
| `app.gavreka.id` | *Reserved* | Cadangan produk SaaS masa depan | — |
| `buyer.gavreka.id` / `my.gavreka.id` | *Tidak Perlu* | Redundan dengan `client.gavreka.id` (bila kelak dipakai, cukup 301 redirect) | — |

**Aturan Dual-Routing & Keamanan Subdomain:**
- Konfigurasi di `config/gavreka.php` dari `.env` (`GAVREKA_PUBLIC_DOMAIN`, `GAVREKA_ADMIN_DOMAIN`, `GAVREKA_CLIENT_DOMAIN`; default `null` untuk mode path lokal/testing).
- **Host-Only Cookie (`SESSION_DOMAIN=null`):** Sesi `admin.gavreka.id` dan `client.gavreka.id` terisolasi penuh di browser dan tidak terkirim ke halaman publik `gavreka.id`.
- **Rute Preview Draft (`editor.preview`):** Dipetakan ke `admin.gavreka.id` saat mode subdomain aktif agar tetap terautentikasi sesi admin.
- **Rute Webhook Payment Gateway:** `POST /webhooks/payments/{gateway}` pada host `client.gavreka.id` (atau host publik/aplikasi saat path mode), bebas CSRF tetapi **wajib verifikasi signature kriptografis server-to-server**.
- **Cloudflare Turnstile:** Daftarkan ketiga hostname (`gavreka.id`, `admin.gavreka.id`, `client.gavreka.id`) pada dashboard Turnstile & `turnstile_allowed_hostnames`.
- **Slug Terlarang:** Tambahkan `'client'` ke daftar slug terlarang pada `PageTranslation`.

---

## 2. Keputusan Pemilik Terkunci (`K1`–`K15`)

| Kode | Topik Keputusan | Keputusan Terkunci |
|---|---|---|
| **K1** | Arsitektur UI Portal Buyer | **UI Disamakan dengan UI Admin Gavreka (`gs.POS`)** menggunakan Filament 5 Panel kedua (`ClientPanelProvider`, direktori terpisah `app/Filament/Client/*`, tema admin bersama, navigasi ringkas 3–4 menu + ruang kerja ramah buyer). |
| **K2** | Model Akun Buyer | Tabel `users` + Role `Buyer` (`client_portal.access`, tanpa `dashboard.access`) + tabel bisnis `buyer_profiles`. |
| **K3** | Pewarisan Tim PIC Buyer → Proyek | PIC di `buyer_handlers` otomatis *pre-fill* saat buat proyek baru, lalu bebas ditambah/dikurangi per proyek di `client_project_assignees` (mendukung Admin solo, 1 PIC, maupun banyak Developer; kolom jabatan/peran proyek opsional). |
| **K4** | Akses Finansial untuk `Project Developer` | Nilai proyek, RAB, addendum, & pembayaran tersembunyi bawaan bagi `Project Developer` (dikontrol permission `client_projects.view_financials` & `client_payments.view`, dapat dibuka lewat Role & Permission). |
| **K5** | Izin Buat Proyek & Invite Buyer Awal | Preset awal `client_projects.create` & `client_invitations.create` hanya di **Admin & Owner**, 100% configurable lewat menu Role & Permission tanpa hardcode nama role. |
| **K6** | Pemisahan Pantau vs Kolaborasi Lintas PIC | Pisahkan `*.view_all` (pantau read-only) dan `client_projects.collaborate_all` (kolaborasi aktif penuh untuk Admin & Owner). |
| **K7** | Transparansi Tim di Portal Buyer | Tampilkan kartu *"Tim Proyek Anda"* (Lead PIC + Developer yang ditugaskan, dengan label peran opsional). |
| **K8** | Jumlah Buyer per 1 Proyek | Mendukung 1 atau lebih akun Buyer pada 1 proyek lewat pivot `client_project_buyers` (`is_primary_buyer`). |
| **K9** | Gerbang Estimasi & DP sebelum `in_progress` | *Soft warning*: proyek masuk `in_progress` setelah estimasi disetujui buyer, dengan peringatan bila DP belum lunas (bisa dilanjutkan berizin + catatan teraudit). |
| **K10** | Rumus Persentase Progres | Otomatis dari rasio checklist selesai (atau bobot milestone bila total bobot = 100%), disertai tampilan *x dari y item selesai*. |
| **K11** | Kebijakan Edit Komentar & Review | Komentar dapat diedit dalam 15 menit (ditandai *"diedit"*, histori di audit); Review terkunci setelah disetujui/dipublikasikan. |
| **K12** | Testimoni Publik & Format Invoice | Review + *consent* dikumpulkan sejak awal (publikasi ke website publik fase lanjutan); Invoice & Kwitansi memakai halaman HTML bilingual siap cetak (`@media print` → Save as PDF) tanpa dependency PDF baru. |
| **K13** | Keamanan Login Buyer (2FA & Turnstile) | Login buyer memakai rate limit ketat + mengikuti sakelar Cloudflare Turnstile bila aktif; 2FA opsional bagi buyer (tidak dipaksa oleh `require_2fa` admin). |
| **K14** | Pemetaan Domain & Subdomain | 3 domain aktif (`gavreka.id`, `client.gavreka.id`, `admin.gavreka.id`) dengan dual-routing `.env` + fallback path mode lokal/testing. |
| **K15** | Sistem Pembayaran Multiple Payment Gateway | **Multiple Payment Gateway terkelola di Admin** (`PaymentGatewayResource`, izin `settings.payment.update`): bisa menambah/mengaktifkan **> 1 gateway** lewat select provider (`midtrans`, `xendit`, `tripay`, `duitku`, `manual_transfer`), tiap gateway memiliki **Mode Sandbox** & **Mode Production** dengan **form kredensial terpisah** (Client Key, Server/Secret Key terenkripsi, Merchant ID, Webhook Secret), tombol **Uji Koneksi**, **Webhook URL siap salin**, dan **Panduan Cara Setting dinamis bilingual per provider** langsung di halaman Admin. |

---

## 3. Peta Menu & Information Architecture

### 3.1 Panel Internal (`admin.gavreka.id` / `/admin`)
Grup navigasi baru **`Proyek Klien`** ditambahkan tepat setelah **Konten** pada `AdminPanelProvider`:

1. **Beranda:** Widget metrik Proyek Klien (proyek aktif, menunggu review/approval buyer, revisi aktif, termin jatuh tempo/menunggu verifikasi, omzet **Production** terpisah dari transaksi **Sandbox**, rata-rata rating buyer).
2. **Proyek Klien *(Grup Baru)*:**
   - **Proyek Klien (`ClientProjectResource`)** — workspace 6 tab: *Ringkasan & Estimasi*, *Tahapan & Check Progres*, *Diskusi & Revisi*, *Pembayaran & Termin*, *Tim PIC & Akses Buyer*, *Review & Penilaian*.
   - **Buyer / Klien (`BuyerProfileResource`)** — direktori klien, daftar semua proyek milik buyer (*1 buyer banyak proyek*), penetapan multi-PIC (`buyer_handlers`).
   - **Undangan Buyer (`ClientInvitationResource`)** — antrean undangan, status, kirim ulang, salin tautan aman (saat SMTP off), cabut undangan.
   - **Pembayaran & Tagihan (`ClientPaymentTermResource`)** — tampilan lintas proyek: antrean verifikasi transfer manual, transaksi online payment gateway (dengan filter mode *Production* vs *Sandbox*), tagihan jatuh tempo, cetak invoice/kwitansi.
   - **Review & Penilaian (`ClientProjectReviewResource`)** — daftar rating & testimoni, moderasi *consent*, balasan Gavreka.
3. **Publikasi / Master Data:**
   - **Status Proyek Klien & Transisi** (`ClientProjectStatusResource`, `ClientProjectStatusTransitionResource`).
   - **Status Pembayaran** (`ClientPaymentStatusResource`) + master status pendukung (`ClientMilestoneStatus`, `ClientInvitationStatus`).
4. **Sistem:**
   - **Payment Gateway (`PaymentGatewayResource`)** *(izin `settings.payment.update`)* — kelola multiple payment gateway (tambah > 1 lewat select provider, aktif/nonaktif, urutan, default, form terpisah **Sandbox** vs **Production**, **Panduan Cara Setting** dinamis per provider, salin Webhook URL, Uji Koneksi, dan log webhook terbaru).
   - **Pengaturan (`SiteSettings`)** → Tab baru **Proyek Klien & Billing** (prefix kode proyek/invoice/kwitansi, mata uang bawaan, masa berlaku undangan, jadwal pengingat jatuh tempo, sakelar notifikasi email).

### 3.2 Portal Buyer (`client.gavreka.id` / `/client` — Filament 5 `gs.POS` Ringkas)
Sidebar/navigasi ultra-ringkas dengan gaya visual identik Admin Gavreka (termasuk switcher mode Light/Dark, Lonceng Notifikasi Database bawaan Filament, switcher bahasa ID/EN, dan Profil & Keamanan):
1. **Beranda (`ClientDashboard`)** — Widget *"Perlu Tindakan Anda"* (*Action Needed*) + ringkasan proyek & tagihan aktif.
2. **Proyek Saya (`ClientProjectResource` — Portal Buyer)** — daftar semua proyek yang di-invite kepadanya (*1 buyer → banyak proyek*) → halaman Ruang Kerja Proyek dengan Stepper Fase, Kartu *"Tim Proyek Anda"*, dan 5 tab:
   - *Ringkasan & Estimasi* (tombol Setujui / Minta Penyesuaian Estimasi & Addendum)
   - *Progres & Check Progres* (progress bar otomatis, checklist sign-off buyer, timeline update + **komentar langsung di setiap item progres**)
   - *Pembayaran & Invoice* (ringkasan nilai/terbayar/sisa, tombol **Bayar Sekarang** memilih salah satu Payment Gateway aktif atau Transfer Manual, cetak Invoice & Kwitansi)
   - *Berkas & Deliverable* (unduh aman via `ClientAttachmentController`)
   - *Review & Penilaian* (aktif otomatis saat `completed`)
3. **Tagihan & Pembayaran (`ClientPaymentResource` — Portal Buyer)** — rekap seluruh invoice & riwayat transaksi lintas semua proyek miliknya.
4. **Profil & Keamanan** — halaman profil standar Filament (nama, perusahaan/jabatan opsional, bahasa ID/EN, ubah password, 2FA opsional).

---

## 4. Arsitektur Multiple Payment Gateway (`K15`)

### 4.1 Model & Pengaturan Multiple Payment Gateway (`payment_gateways`)
Pengelola berizin `settings.payment.update` dapat menambahkan dan mengaktifkan **lebih dari 1 gateway secara bersamaan** melalui **Select Provider** di `PaymentGatewayResource`:

| Provider (`driver`) | Kredensial Mode **Sandbox** *(Form Terpisah)* | Kredensial Mode **Production** *(Form Terpisah)* | Mekanisme Checkout & Verifikasi |
|---|---|---|---|
| `midtrans` **(Midtrans)** | `sandbox_merchant_id`, `sandbox_client_key`, `sandbox_server_key` *(terenkripsi)* | `production_merchant_id`, `production_client_key`, `production_server_key` *(terenkripsi)* | Snap API (`app.sandbox.midtrans.com` vs `app.midtrans.com`); verifikasi webhook SHA-512 `order_id + status_code + gross_amount + server_key`. |
| `xendit` **(Xendit)** | `sandbox_client_key` (Public Key), `sandbox_server_key` (Secret API Key), `sandbox_webhook_secret` (Callback Token) | `production_client_key`, `production_server_key`, `production_webhook_secret` | Invoices API v2 (`api.xendit.co` dengan key sandbox/live); verifikasi header `x-callback-token` via `hash_equals`. |
| `tripay` **(Tripay)** | `sandbox_merchant_id` (Merchant Code), `sandbox_client_key` (API Key), `sandbox_server_key` (Private Key) | `production_merchant_id`, `production_client_key`, `production_server_key` | Closed Payment API (`tripay.co.id/api-sandbox` vs `/api`); verifikasi HMAC-SHA256 `X-Callback-Signature`. |
| `duitku` **(Duitku)** | `sandbox_merchant_id` (Merchant Code), `sandbox_client_key` (API Key / Public Ref), `sandbox_server_key` (API Secret Key) | `production_merchant_id`, `production_client_key`, `production_server_key` | Create Invoice API (`sandbox.duitku.com` vs `passport.duitku.com`); verifikasi signature MD5/SHA-256 sesuai spesifikasi Duitku. |
| `manual_transfer` **(Transfer Bank Manual)** | Instruksi rekening uji coba / opsional | Nama bank, nomor rekening, atas nama, instruksi bilingual ID/EN | Buyer unggah bukti transfer privat (`client_private`) → Admin/Finance verifikasi manual di modal. |

### 4.2 Form Terpisah Sandbox vs Production + Panduan Cara Setting Built-in
Pada form `PaymentGatewayResource` di `/admin`:
1. **Informasi Umum:** Select Provider (bisa buat > 1 record, mis. Midtrans + Xendit + Transfer BCA), Nama Tampilan ID/EN, Deskripsi singkat ID/EN, Mode Aktif (`sandbox` | `production`, default **`sandbox`**), Status Aktif, Urutan, dan opsi Default.
2. **Tab / Section "Mode Sandbox (Uji Coba)":** Field kredensial khusus Sandbox + URL API Sandbox (baca saja) + tombol **Uji Koneksi Sandbox**.
3. **Tab / Section "Mode Production (Live)":** Field kredensial khusus Production + peringatan tegas mode live + validasi server (menolak menyimpan `mode = production` & `is_active = true` jika kredensial Production belum lengkap) + tombol **Uji Koneksi Production**.
4. **Section "Webhook & Callback URL":** Menampilkan URL callback otomatis (`https://client.gavreka.id/webhooks/payments/{gateway_id}`) dengan tombol **Salin URL** + Return URL.
5. **Section / Drawer "Panduan Cara Setting [Provider]" (Dinamis & Bilingual ID/EN):**
   - Berubah otomatis mengikuti provider yang dipilih di Select!
   - Memuat panduan praktis langkah-demi-langkah: (1) Cara mendaftar & lokasi menu *Access Keys / API Keys* untuk Sandbox dan Production pada dashboard provider, (2) Pemetaan persis field dashboard provider → field form Gavreka (*Merchant ID, Client Key, Server/Secret Key, Callback Token*), (3) Di mana menempelkan *Webhook / Payment Notification URL*, (4) Cara melakukan simulasi bayar di mode Sandbox (mis. Midtrans Payment Simulator / Xendit Test Invoice), dan (5) Checklist sebelum pindah ke Production (HTTPS valid, tes webhook sukses, ganti mode ke Production).

### 4.3 Keamanan Kredensial & Webhook Payment Gateway
- Seluruh field rahasia (`sandbox_server_key`, `sandbox_webhook_secret`, `production_server_key`, `production_webhook_secret`) memakai **Laravel `encrypted` cast**, **tidak pernah dihidrasi mentah** ke form edit (*kosongkan bila tidak diubah*), otomatis disamarkan `[REDACTED]` oleh `AuditObserver`, dan ikut diverifikasi dekripsinya pada `LocalBackup::verify()`.
- **Anti-Spoofing Webhook:** Status termin hanya berubah ke `paid` melalui **webhook server-to-server ber-signature valid** (atau verifikasi API server-to-server terautentikasi) yang mencocokkan `order_id`, `amount`, `currency`, dan `mode` (`sandbox` tidak pernah bisa melunasi tagihan `production`!), dijalankan dalam transaksi DB ber-lock (idempoten).
- **Pemisahan Omzet Sandbox vs Production:** Kolom `mode` disimpan di setiap `client_payment_transactions`; transaksi `sandbox` ditandai badge **[SANDBOX]** dan dikecualikan dari laporan/widget omzet nyata di Beranda Admin.
- **Tanpa SDK Eksternal Wajib:** Semua driver memakai Laravel `Http` client bawaan (Guzzle yang sudah terpasang di Laravel 12), terisolasi melalui interface `App\Services\Payments\Contracts\PaymentGatewayDriver` sehingga mudah diuji dengan `Http::fake()`.

---

## 5. Alur Bisnis, Kepemilikan Fleksibel & RBAC (Ringkasan Aturan Terkunci)

- **Alur Undangan Buyer:** Invite-only (token 256-bit → simpan SHA-256 `token_hash`, TTL default 7 hari, single-use, resend, revoke). Buyer baru set password sendiri; buyer existing (*1 buyer banyak proyek*) login lalu konfirmasi akses proyek baru tanpa duplikasi akun. Bila SMTP belum aktif, catat status `unavailable` secara jujur + tombol *Salin Tautan Undangan Aman*.
- **Siklus Hidup Proyek (`client_project_statuses` — Master, Non-ENUM):** 8 kode inti terkunci (`draft` [tersembunyi dari buyer], `estimation`, `in_progress`, `in_review`, `revision`, `completed`, `on_hold`, `cancelled`) + tabel transisi `client_project_status_transitions`.
- **Siklus Hidup Pembayaran (`client_payment_statuses` — Master, Non-ENUM):** 7 kode inti terkunci (`unpaid`, `pending_verification`, `paid`, `rejected`, `overdue`, `cancelled`, `refunded`).
- **Model Kepemilikan 4-Skenario:**
  1. **Admin Solo:** Admin pegang buyer & proyek sendiri tanpa wajib menambah staf lain.
  2. **1 PIC Eksklusif (Orang A):** `buyer_handlers` & `client_project_assignees` berisi Orang A; Orang B terblokir total.
  3. **Proyek Besar Multi-PIC / Multi-Developer:** 1 Lead PIC (`is_primary = true`) + N Developer/QA (label peran `project_role_label` opsional); Developer Proyek #2 tidak melihat Proyek #1 buyer yang sama.
  4. **Admin Pengawas & Kolaborator Aktif:** Melalui permission `*.view_all` + `client_projects.collaborate_all` (tanpa hardcode role & tanpa Owner bypass global), Admin memantau dan ikut aktif mengupdate progres, checklist, dan membalas komentar buyer — tercatat pelaku asli di Audit Log + notifikasi CC sinkron ke Lead PIC.
- **Pembuatan Proyek Configurable:** Preset awal `client_projects.create` & `client_invitations.create` hanya dimiliki **Owner & Admin**; kapan pun bisa diberikan ke `Account / Lead PIC` melalui menu **Role & Permission**.
- **Isolasi Ketat Buyer (Anti-IDOR):** Buyer hanya dapat mengakses proyek yang memiliki record aktif di `client_project_buyers` (`accepted_at !== null`, `revoked_at === null`, `invited_by` sah, proyek aktif & bukan `draft`). Catatan internal (`is_internal = true`) dan berkas internal tak pernah lolos ke Portal Buyer (`visibleToBuyer()` scope + `ClientAttachmentController`).
- **Permission Baru (`PermissionCatalog`):** `client_portal.access`, `buyers.{view,view_all,create,update,delete,restore,force_delete,assign_team}`, `client_invitations.{view,view_all,create,resend,revoke}`, `client_projects.{view,view_all,create,update,delete,restore,force_delete,collaborate_all,assign_team,transition,view_financials}`, `client_progress.{view,create,update,delete,comment,internal_note}`, `client_payments.{view,view_all,create,update,delete,verify,refund}`, `client_reviews.{view,view_all,reply,moderate}`, dan **`settings.payment.update`**.

---

## 6. Sistem Notifikasi Multikanal (18 Event) & Scheduler

- **Email:** Menggunakan layout eksekutif Gavreka `resources/views/mail/layout.blade.php` + padanan plain-text (`*-text.blade.php`), bilingual sesuai locale penerima, dengan pola kejujuran SMTP `ContactReplies` (`sent`/`failed`/`unavailable` di `client_notification_logs`).
- **In-App:** Database notifications bawaan Laravel & Filament (lonceng di `/admin` dan lonceng di Portal Buyer `/client`).
- **Routing Anti-Spam Multi-PIC:** Anti-self-notify; event finansial/pembayaran **tidak** dikirim ke Developer; komentar/progres diarahkan ke Lead PIC + assignee item terkait + kolaborator thread; kolaborasi Admin mengirim **CC otomatis ke Lead PIC**.
- **Scheduler (`gavreka:client-project-tick`, tiap 5 menit, `withoutOverlapping(10)`):** Menandai undangan `expired`, transaksi gateway `expired`, termin `overdue`, dan mengirim pengingat jatuh tempo H-3 / H-0 / H+1 / H+7 secara idempoten (`dedupe_key`).
- **18 Event:** `buyer.invited`, `buyer.invitation_accepted`, `team.assigned`, `team.reassigned`, `estimation.sent`, `estimation.approved`, `estimation.adjustment_requested`, `addendum.proposed`/`decided`, `progress.posted`, `checklist.buyer_checked`, `comment.from_buyer`, `comment.from_team`, `project.status_changed`, `payment.invoice_issued`, `payment.due_reminder`, `payment.proof_submitted`, `payment.verified_or_rejected` *(mencakup pelunasan otomatis via Payment Gateway)*, `review.requested`/`submitted`.

---

## 7. ERD & Inventaris Tabel

```mermaid
erDiagram
    users ||--o| buyer_profiles : has_profile
    buyer_profiles ||--o{ buyer_handlers : managed_by
    users ||--o{ buyer_handlers : handles_buyer

    client_project_statuses ||--o{ client_projects : classifies
    client_project_statuses ||--o{ client_project_status_transitions : from_or_to

    buyer_profiles ||--o{ client_projects : owns_orders
    client_projects ||--o{ client_project_assignees : worked_by
    users ||--o{ client_project_assignees : assigned_pic
    client_projects ||--o{ client_project_buyers : accessible_by
    users ||--o{ client_project_buyers : invited_buyer
    client_invitations }o--o| client_projects : targets_project
    client_invitations }o--|| client_invitation_statuses : has_status

    client_projects ||--o{ client_project_items : estimation_lines
    client_projects ||--o{ client_project_addendums : scope_changes
    client_projects ||--o{ client_milestones : has_milestones
    client_milestone_statuses ||--o{ client_milestones : classifies
    client_milestones ||--o{ client_checklist_items : contains
    client_projects ||--o{ client_checklist_items : direct_checks
    client_projects ||--o{ client_progress_updates : timeline
    client_progress_updates ||--o{ client_progress_comments : discussions
    client_projects ||--o{ client_project_revisions : revision_rounds

    client_projects ||--o{ client_payment_terms : billing_terms
    client_payment_statuses ||--o{ client_payment_terms : classifies
    payment_gateways ||--o{ client_payment_transactions : processes
    client_payment_terms ||--o{ client_payment_transactions : gateway_attempts
    client_payment_terms ||--o{ client_payment_submissions : manual_proofs
    client_payment_transactions ||--o{ client_payment_webhook_logs : callbacks
    client_projects ||--o{ client_attachments : private_files
    client_projects ||--o{ client_project_reviews : buyer_reviews
```

### Klasifikasi Tabel
- **Tabel Bisnis (`BusinessModel` — UUID v7, audit actor/timestamp, soft delete):**
  `payment_gateways`, `buyer_profiles`, `client_invitation_statuses`, `client_invitations`, `client_project_statuses`, `client_project_status_transitions`, `client_projects`, `client_project_items`, `client_project_addendums`, `client_milestone_statuses`, `client_milestones`, `client_checklist_items`, `client_progress_updates`, `client_progress_comments`, `client_project_revisions`, `client_payment_statuses`, `client_payment_terms`, `client_payment_transactions`, `client_payment_submissions`, `client_attachments`, `client_project_reviews`.
- **Tabel Pivot (Diaudit via `RelationAudit`):** `buyer_handlers`, `client_project_assignees`, `client_project_buyers`.
- **Tabel Teknis (Append-Only, tanpa soft delete):** `client_notification_logs`, `client_payment_webhook_logs`.

---

## 8. Roadmap 6 Fase & Daftar Prompt Pengerjaan

Setiap fase memiliki **file prompt mandiri siap pakai** di direktori `docs/prompts/client-projects/` (dirangkum di [CLIENT-PROJECTS-2026-11-25.md](prompts/CLIENT-PROJECTS-2026-11-25.md)):

| Fase | Fokus Pengerjaan | Berkas Prompt |
|---|---|---|
| **Fase 1** | Fondasi, Dual-Routing Subdomain (`gavreka.id`/`admin`/`client`), Master Status, RBAC & Permission, Disk Privat `client_private` + `LocalBackup`, `AuditObserver`/`RelationAudit`, & Tab Pengaturan Billing | [FASE-1-FONDASI-RBAC-SUBDOMAIN.md](prompts/client-projects/FASE-1-FONDASI-RBAC-SUBDOMAIN.md) |
| **Fase 2** | Direktori Buyer, Multi-PIC (`buyer_handlers`), Alur Invite-Only (Token SHA-256 + SMTP Jujur), & **Portal Buyer `ClientPanelProvider` (UI Disamakan dengan Admin `gs.POS`)** | [FASE-2-BUYER-INVITE-PORTAL-UI.md](prompts/client-projects/FASE-2-BUYER-INVITE-PORTAL-UI.md) |
| **Fase 3** | Proyek Klien, Estimasi/RAB, Addendum, State Machine Workflow, Isolasi 3-Arah (Admin Solo / 1 PIC / Multi-PIC / Admin Kolaborator / Buyer Anti-IDOR), & Workspace Proyek Admin + Portal Buyer | [FASE-3-PROYEK-ESTIMASI-ISOLASI.md](prompts/client-projects/FASE-3-PROYEK-ESTIMASI-ISOLASI.md) |
| **Fase 4** | Progres Transparan 3-Lapis (Milestone, Check Progres + Sign-off Buyer, Timeline Update), Revisi, Komentar Langsung vs Box Catatan Internal Tim, & Unduhan Berkas Privat | [FASE-4-PROGRES-CHECKLIST-KOMENTAR.md](prompts/client-projects/FASE-4-PROGRES-CHECKLIST-KOMENTAR.md) |
| **Fase 5** | **Multiple Payment Gateway (Admin Select > 1, Form Terpisah Sandbox & Production, Panduan Cara Setting Dinamis per Provider, Webhook Signature)**, Pembayaran Bertahap (Termin), Bukti Transfer Manual, & Cetak Invoice/Kwitansi Bilingual | [FASE-5-PAYMENT-GATEWAY-MULTI-TERMIN.md](prompts/client-projects/FASE-5-PAYMENT-GATEWAY-MULTI-TERMIN.md) |
| **Fase 6** | Review & Penilaian Buyer (Consent & Moderasi), 18 Event Notifikasi (`mail/layout.blade.php` + In-App + Anti-Spam Multi-PIC), Scheduler `gavreka:client-project-tick`, Widget Beranda Admin, QA Browser Multi-Peran & Dokumentasi Penutup | [FASE-6-REVIEW-NOTIFIKASI-SCHEDULER-QA.md](prompts/client-projects/FASE-6-REVIEW-NOTIFIKASI-SCHEDULER-QA.md) |
