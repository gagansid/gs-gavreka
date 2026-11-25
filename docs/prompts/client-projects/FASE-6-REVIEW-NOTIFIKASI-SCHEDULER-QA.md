# Prompt Fase 6 — Review Buyer, 18 Event Notifikasi, Scheduler, Widget Beranda, QA Akhir & Dokumentasi

> Salin seluruh isi di bawah garis ini ke agen coding yang bekerja di repository `gs-gavreka`.  
> **Urutan:** Fase **6 dari 6 (Final)** · **Prasyarat:** Fase 1–5 lulus & ter-commit · **Spesifikasi:** `docs/CLIENT-PROJECTS.md` (`K1`–`K15` terkunci).

---

## 1. Peran & Tujuan Fase 6

Kamu adalah **Principal Engineer Laravel 12 + Filament 5** di repository `gs-gavreka`.

Tujuan **Fase 6 (Penutup)** adalah melengkapi seluruh siklus hidup proyek klien, menyambungkan seluruh 18 event notifikasi multikanal, menjalankan otomatisasi scheduler tanpa daemon baru, memperbarui Beranda Admin, dan menuntaskan QA multi-peran serta dokumentasi resmi:
1. **Review & Penilaian Buyer (`client_project_reviews`):** rating 1–5 keseluruhan + 4 sub-kriteria, ulasan publik + masukan privat internal, persetujuan publikasi eksplisit (*consent*), penguncian setelah disetujui (`K11`), balasan resmi Gavreka, dan halaman moderasi di `/admin`.
2. **Sistem Notifikasi Multikanal Lengkap (18 Event):** Database Notifications (tampil di lonceng `/admin` & `/client`) + Email bilingual memakai **`resources/views/mail/layout.blade.php`** + padanan plain-text (`*-text.blade.php`), dengan **routing anti-spam multi-PIC** (notifikasi finansial tidak ke Developer, CC sinkron ke Lead PIC saat Admin berkolaborasi aktif, anti-self-notify) dan pola kejujuran SMTP (`client_notification_logs`).
3. **Scheduler Otomatis (`gavreka:client-project-tick`):** Didaftarkan di `routes/console.php` untuk expiry undangan, expiry transaksi gateway, penandaan `overdue`, dan pengingat jatuh tempo H-3/H-0/H+1/H+7 secara idempoten (`dedupe_key`).
4. **Widget Beranda `/admin` (`DashboardMetrics` & `HomeDashboard`):** Menampilkan metrik nyata Proyek Klien sesuai permission & kepemilikan (memisahkan omzet **Production** dari transaksi **Sandbox**!).
5. **Audit Akhir, Integritas Sistem, QA Browser Multi-Peran & Pembaruan Dokumentasi (`SPEC.md`, `architecture/README.md`, `PROGRESS.md`, `ADMIN-UI-STANDARD.md`).**

---

## 2. Wajib Dibaca Sebelum Mengubah Apa Pun

1. `AGENTS.md` (terutama no. 5, 6, 7, 9, 11, 12, 13).
2. `docs/CLIENT-PROJECTS.md` (Bagian 6, 7, 8), `docs/SPEC.md`, `docs/architecture/README.md`, `docs/PROGRESS.md`.
3. Kode Fase 1–5 dan acuan eksisting:
   - `resources/views/mail/layout.blade.php` & `resources/views/mail/contact-reply-html.blade.php`
   - `app/Services/{ContactReplies,DashboardMetrics,UserReferences,Retention,OperationalHealth,LocalBackup}.php`
   - `app/Filament/Widgets/HomeDashboard.php`
   - `routes/console.php`

---

## 3. Batasan Keras

- Bekerja di branch kerja lanjutan dari Fase 5, **jangan push**.
- Test hanya SQLite `:memory:` (hapus `bootstrap/cache/config.php` sebelum `php artisan test`).
- **Jangan** menjalankan migrasi pada `database/database.sqlite` sebelum mendapat persetujuan eksplisit pemilik (dan selalu dahului `php artisan gavreka:backup`).
- Jangan mencatat alamat email, token, atau kredensial SMTP pada `client_notification_logs` maupun log operasional.
- Jangan menampilkan review buyer sebagai testimoni publik jika `allow_public_display === false` atau belum dimoderasi `is_approved_for_public === true`.
- Tidak menambah data/klaim/angka fiktif pada Widget Beranda; seluruh metrik query nyata melalui resource/policy scope.
- Bilingual penuh ID/EN (`LanguageParityTest` lulus).

---

## 4. Pekerjaan Detail Fase 6

### 4.1 Review & Penilaian Buyer (`client_project_reviews`)
1. **Migrasi aditif** (`2026_11_25_600001_create_client_reviews_and_notification_logs.php`):
   - `client_project_reviews` (`BusinessModel`): `id` UUID, `client_project_id` FK, `user_id` FK → `users.id`, `overall_rating` unsignedTinyInteger (1–5), `quality_rating` nullable (1–5), `communication_rating` nullable (1–5), `timeliness_rating` nullable (1–5), `transparency_rating` nullable (1–5), `public_comment` text nullable, `private_feedback` text nullable *(tidak pernah tampil publik)*, `allow_public_display` boolean default `false`, `display_name` string nullable, `display_role` string nullable, `is_approved_for_public` boolean default `false`, `approved_by` nullable FK, `approved_at` timestamp nullable, `admin_reply` text nullable, `admin_replied_by` nullable FK, `admin_replied_at` timestamp nullable, `locked_at` timestamp nullable, audit + soft delete, unique `(client_project_id, user_id)`.
   - `client_notification_logs` (tabel **Teknis Append-Only**, tanpa soft delete): `id` UUID, `event` string(64) indexed, `channel` string(20) (`email`/`database`), `notifiable_id` UUID indexed, `client_project_id` UUID nullable indexed, `dedupe_key` string(120) nullable unique, `status` string(20) (`sent`/`failed`/`unavailable`), `error_class` string(120) nullable, `sent_at` timestamp nullable, `created_at` timestamp UTC.
2. **Service & Guard Persistence (`ClientReviewService`):**
   - `submitByBuyer(ClientProject $project, User $buyer, array $data)`:
     - Validasi `accessAsBuyer()` dan status proyek **wajib `completed`**.
     - Jika review sudah ada & `locked_at !== null` → tolak update oleh buyer (`K11`).
     - Paksa `is_approved_for_public = false` bila buyer mengubah `allow_public_display` menjadi `false`.
   - `moderate(ClientProjectReview $review, User $actor, bool $approveForPublic)`:
     - Wajib `client_reviews.moderate`.
     - **Tolak keras** (`ValidationException`) jika `$approveForPublic === true` tetapi `$review->allow_public_display === false`!
     - Saat disetujui, isi `approved_by`, `approved_at`, dan `locked_at = now('UTC')`. Sediakan aksi **Buka Kunci** berizin `client_reviews.moderate` bila perlu.
   - `reply(ClientProjectReview $review, User $actor, string $reply)`: wajib `client_reviews.reply` + akses proyek.
3. **UI Portal Buyer & Admin:**
   - **Portal Buyer Tab *Review & Penilaian* pada `ViewClientProject`:** otomatis aktif saat proyek `completed` (+ muncul di Widget *"Perlu Tindakan Anda"* bila belum diisi). Komponen bintang 1–5 aksesibel keyboard + 4 sub-kriteria + textarea ulasan + textarea masukan privat + checkbox eksplisit *"Izinkan Gavreka menampilkan ulasan & nama/perusahaan saya sebagai testimoni publik"*. Menampilkan balasan resmi Gavreka bila sudah dibalas.
   - **Panel Admin `ClientProjectReviewResource` (Grup `Proyek Klien`) & Tab *Review & Penilaian* pada `ClientProjectResource`:** daftar rating lintas proyek (scope kepemilikan vs `view_all`), statistik rata-rata rating keseluruhan & per dimensi, tombol **Balas**, tombol **Setujui / Tarik Publikasi** (nonaktif bila buyer tidak memberi consent), dan tampilan jelas *Masukan Privat*.

### 4.2 Sistem Notifikasi Multikanal (`App\Services\ClientNotifier`) — 18 Event Lengkap
1. Buat Mailable bilingual terstandar memakai **`resources/views/mail/layout.blade.php`** + padanan plain-text (`resources/views/mail/client-event-html.blade.php` & `client-event-text.blade.php`), dengan warna, logo, footer, dan bahasa mengikuti locale masing-masing penerima (`$recipient->locale ?? Locales::default()`).
2. Implementasikan dan sambungkan **seluruh 18 event** dari `docs/CLIENT-PROJECTS.md` §6 ke service Fase 2–6:
   - `buyer.invited`, `buyer.invitation_accepted`, `team.assigned`, `team.reassigned`,
   - `estimation.sent`, `estimation.approved`, `estimation.adjustment_requested`, `addendum.proposed` / `addendum.decided`,
   - `progress.posted`, `checklist.buyer_checked`, `comment.from_buyer`, `comment.from_team`, `project.status_changed`,
   - `payment.invoice_issued`, `payment.due_reminder`, `payment.proof_submitted`, `payment.verified_or_rejected` *(mencakup pelunasan otomatis via webhook Payment Gateway maupun verifikasi manual)*,
   - `review.requested` (saat proyek `completed`), `review.submitted`.
3. **Aturan Routing & Anti-Spam Wajib:**
   - **Anti-Self-Notify:** Pelaku aksi dikecualikan dari daftar penerima.
   - **Isolasi Finansial:** Event pembayaran (`payment.*`) hanya dikirim ke Buyer + user internal yang punya `client_payments.view` / `client_payments.verify` pada proyek tersebut (**bukan** Developer teknis).
   - **Routing Progres/Komentar Multi-PIC:** Komentar buyer dikirim ke Lead PIC + assignee milestone/progres terkait + kolaborator internal yang terlibat di thread tersebut (atau Admin pembuat bila proyek solo).
   - **CC Sinkron Kolaborasi Admin:** Bila Admin (yang bukan Lead PIC) memposting progres, mengubah status, membalas komentar buyer, atau memverifikasi pembayaran di proyek milik tim PIC → **Lead PIC proyek otomatis menerima notifikasi in-app (+ email bila aktif)**.
   - **Kejujuran SMTP & Pengaturan:** Hormati sakelar `client_notify_email_*` di `SiteSettings`. Bila `smtp_host` kosong → catat `unavailable` di `client_notification_logs`, tetap kirim notifikasi database In-App.
   - **Tautan Host Benar (`K14`):** URL CTA di email/notifikasi buyer memakai route Panel `client` (`client.gavreka.id` atau `/client`), sedangkan URL untuk tim internal memakai route Panel `admin` (`admin.gavreka.id` atau `/admin`).

### 4.3 Scheduler Otomatis (`gavreka:client-project-tick`)
Buat Artisan Command `App\Console\Commands\ClientProjectTickCommand` (`gavreka:client-project-tick`) dan daftarkan di `routes/console.php` dengan `->everyFiveMinutes()->withoutOverlapping(10)`:
1. Tandai `client_invitations` berstatus `pending` dengan `expires_at < now('UTC')` menjadi status master `expired`.
2. Tandai `client_payment_transactions` berstatus `pending` dengan `expires_at < now('UTC')` menjadi `expired`.
3. Tandai `client_payment_terms` berstatus `unpaid` dengan `due_date < today(site_timezone)` pada proyek aktif (`!= cancelled/draft`) menjadi status master `overdue`.
4. Bila `client_payment_reminder_enabled = true`: kirim `payment.due_reminder` untuk H-`client_payment_reminder_days_before` (default H-3), H-0, H+1 (overdue), dan H+7 (overdue) menggunakan `dedupe_key` unik (`payment_due:{stage}:{term_id}`) sehingga **100% idempoten** jika dijalankan berkali-kali.
5. Simpan heartbeat timestamp kecil (atau catat ke `OperationalHealth`) untuk verifikasi kesehatan scheduler proyek klien.

### 4.4 Widget Beranda Admin, `UserReferences` & `Retention` Final
1. Perluas `DashboardMetrics` & `HomeDashboard` (tampil hanya bila user memiliki `client_projects.view` / `client_payments.view` / `client_reviews.view`):
   - Jumlah Proyek Klien Aktif, Menunggu Review/Approval Buyer, Revisi Aktif, Termin Menunggu Verifikasi & Jatuh Tempo, Total Omzet Terbayar (**hanya `paid_mode IN ('production', 'manual')` — kecualikan `sandbox`!**), dan Rata-Rata Rating Buyer.
   - Semua query memakai scope resource/policy (Orang A hanya melihat metrik proyek miliknya; Admin melihat keseluruhan).
2. Finalisasi `UserReferences` & `Retention::TRASH_MODELS` untuk mencakup seluruh tabel bisnis Fase 1–6 (dengan proteksi permanen pada termin `paid`, gateway terpakai, dan akun yang masih direferensikan).

---

## 5. Pengujian Wajib Fase 6 & E2E (PHPUnit SQLite `:memory:`)

Buat `tests/Feature/ClientReviewsNotificationsAndSchedulerTest.php`:
1. **Review & Consent:** Review ditolak sebelum `completed`; 1 review/buyer/proyek (duplikat ditolak/update); moderasi publik ditolak jika `allow_public_display = false`; setelah disetujui review terkunci dari edit buyer (`K11`); balasan Admin/Lead PIC tersimpan & tampil.
2. **18 Event Notifikasi & Anti-Spam (`Mail::fake()` + `Notification::fake()`):**
   - Verifikasi email & database notification terpicu dengan locale penerima yang benar dan URL CTA mengarah ke domain/panel yang sesuai (`client` vs `admin`).
   - Verifikasi **anti-self-notify**.
   - Verifikasi **notifikasi pembayaran TIDAK dikirim ke Project Developer**.
   - Verifikasi **CC sinkron ke Lead PIC** saat Admin berkolaborasi membalas komentar / update progres di proyek Orang A.
   - Verifikasi saat SMTP off (`smtp_host` kosong) → `client_notification_logs` mencatat `unavailable` dan in-app notification tetap masuk.
3. **Scheduler Idempoten:** Menjalankan `php artisan gavreka:client-project-tick` 2 kali berturut-turut menandai undangan `expired`, transaksi `expired`, termin `overdue`, dan mengirim reminder **tepat 1 kali** per `dedupe_key`.
4. **Widget Beranda:** Transaksi mode `sandbox` tidak masuk ke total omzet Production; angka mengikuti scope Orang A vs Admin.
5. **Non-Leak & Integritas Penuh:** Tidak ada data klien/buyer/review privat di `/sitemap.xml`, `/{locale}/feed.xml`, `/{locale}/search`, atau halaman publik; `UserReferences`, `Retention`, `LocalBackup` (termasuk `client_private` & dekripsi `payment_gateways`), `OperationalHealth`, dan `LanguageParityTest` seluruhnya lulus.

---

## 6. Verifikasi Akhir, Browser QA Multi-Peran & Pembaruan Dokumentasi

### 6.1 Suite Otomatis (`AGENTS.md` No. 13)
```bash
rm -f bootstrap/cache/config.php
composer validate --strict
vendor/bin/pint --test
php artisan test
npm run test:ui
npm run build
git diff --check
```

### 6.2 Pemeriksaan Browser Multi-Peran (Database QA Sementara — Bukan `database/database.sqlite`)
Siapkan database QA terisolasi + fixture lengkap (Owner, Admin, Lead PIC Orang A, PIC Orang B, Project Developer, Buyer 1 dengan 2 proyek, Buyer 2, 2 Payment Gateway aktif Sandbox & Manual) dan verifikasi pada **4 lebar (`390px`, `768px`, `1280px`, `1440px`)**, **ID & EN**, **Light & Dark mode**, tanpa overflow horizontal dan tanpa error konsol:
1. **Portal Buyer (`/client`):** Aktivasi undangan → Login → Beranda (*Action Needed* + 2 proyek) → Ruang Kerja Proyek (Stepper Fase, Kartu *Tim Proyek Anda*, Setujui Estimasi, Check Progres & Sign-off, Timeline + Komentar Inline + Lampiran, Bayar Sekarang pilih multi-gateway, Cetak Invoice & Kwitansi, Isi Review & Bintang, Lonceng Notifikasi, Profil).
2. **Panel Admin (`/admin`):**
   - **Admin:** Beranda (Widget Proyek Klien), Pengaturan Payment Gateway (Select > 1 provider, Tab Sandbox vs Production, Panduan Cara Setting dinamis, Salin Webhook URL), Workspace Proyek milik Orang A (mode kolaborasi aktif + box Catatan Internal), Antrean Pembayaran & Modal Verifikasi Bukti Bayar, Moderasi Review, Matriks Permission.
   - **Lead PIC (Orang A):** Hanya melihat proyek miliknya, tidak melihat proyek Orang B, tombol Tambah Proyek tersembunyi sebelum diaktifkan di Role.
   - **Project Developer:** Hanya melihat proyek tempat ia ditugaskan, tab Estimasi/Nilai & Pembayaran tersembunyi (`K4`).

### 6.3 Pembaruan Dokumentasi Wajib
Perbarui secara ringkas dan jujur:
- `docs/SPEC.md` — tambahkan bagian Manajemen Proyek Klien, Portal Buyer (`ClientPanelProvider`), Multiple Payment Gateway, & Dual-Routing Subdomain (merujuk `docs/CLIENT-PROJECTS.md`).
- `docs/architecture/README.md` — tabel, panel `client`, disk `client_private`, `PaymentGatewayDriver`, scheduler `gavreka:client-project-tick`, dan permission baru.
- `docs/ADMIN-UI-STANDARD.md` — catat pola UI baru (Portal Buyer memakai standar bersama, box catatan internal, tab kredensial Sandbox/Production + panduan dinamis).
- `docs/PROGRESS.md` — entri bertanggal dengan hasil aktual seluruh verifikasi, jumlah test/assertion sebelum vs sesudah, status migrasi instalasi (menunggu persetujuan pemilik + backup), dan keterbatasan terbuka (mis. transaksi nyata Production & inbox SMTP nyata menunggu kredensial live).

### 6.4 Format Laporan Akhir
Sajikan tabel ringkasan **Fase 1–6** (kolom: *Fase*, *Status*, *Migrasi Aditif*, *File Utama*, *Permission & Role*, *Test Ditambahkan*, *Commit*), hasil output aktual seluruh perintah verifikasi, bukti pemeriksaan browser multi-peran, serta daftar hal yang masih menunggu persetujuan/kredensial pemilik (migrasi instalasi, key live payment gateway, SMTP live, DNS subdomain).
