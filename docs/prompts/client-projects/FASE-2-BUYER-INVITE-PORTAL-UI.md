# Prompt Fase 2 — Direktori Buyer, Multi-PIC, Alur Invite-Only & Portal Buyer (UI Admin `gs.POS`)

> Salin seluruh isi di bawah garis ini ke agen coding yang bekerja di repository `gs-gavreka`.  
> **Urutan:** Fase **2 dari 6** · **Prasyarat:** Fase 1 lulus & ter-commit · **Spesifikasi:** `docs/CLIENT-PROJECTS.md` (`K1`–`K15` terkunci).

---

## 1. Peran & Tujuan Fase 2

Kamu adalah **Senior Engineer Laravel 12 + Filament 5** di repository `gs-gavreka`.

Tujuan **Fase 2** adalah membangun seluruh **lapisan Buyer, penugasan Multi-PIC, alur undangan aman (invite-only), dan Portal Buyer (`ClientPanelProvider`) yang UI-nya 100% disamakan dengan UI Admin Gavreka (`gs.POS` / `ADMIN-UI-STANDARD.md`)**:
1. Direktori Buyer (`buyer_profiles`) & penugasan Multi-PIC (`buyer_handlers`) yang mendukung **Admin pegang sendiri (solo)**, **1 PIC eksklusif (Orang A)**, maupun **multi-PIC/Developer**.
2. Alur **Invite Buyer** dengan token SHA-256 single-use, masa berlaku, kirim ulang (*resend*), cabut (*revoke*), penanganan buyer baru vs buyer existing (*1 buyer banyak proyek*), email bilingual memakai `resources/views/mail/layout.blade.php`, serta fallback jujur *"Salin Tautan Undangan Aman"* saat SMTP belum aktif.
3. **Portal Buyer berbasis Filament 5 (`ClientPanelProvider`, ID `client`)** dengan tema CSS admin Gavreka yang sama (`resources/css/filament/admin/theme.css`, Light/Dark mode, notifikasi database, SPA, font `Plus Jakarta Sans`, token warna `SiteSettings`), navigasi ringkas khusus Buyer, halaman Login (Turnstile + rate limit), Reset Password, Aktivasi Undangan, Beranda awal, dan Profil & Keamanan Buyer (2FA opsional sesuai `K13`).
4. Isolasi mutlak antar-panel (`/admin` vs `/client` atau `admin.gavreka.id` vs `client.gavreka.id`) dan proteksi akun staf vs akun buyer.

---

## 2. Wajib Dibaca Sebelum Mengubah Apa Pun

1. `AGENTS.md`, `docs/CLIENT-PROJECTS.md`, `docs/ADMIN-UI-STANDARD.md`, `docs/TURNSTILE.md`.
2. Hasil commit Fase 1 (`config/gavreka.php`, master status `client_invitation_statuses`, permission baru).
3. Berkas acuan:
   - `app/Providers/Filament/AdminPanelProvider.php` & `bootstrap/providers.php`
   - `app/Filament/Pages/Auth/{Login,AccountSecurity}.php` (pola login Turnstile & keamanan akun)
   - `app/Filament/Resources/UserResource.php`, `app/Filament/Shared/{RecordResource,ResourceFields,ResourceTable,RoleAssignments,Theme}.php`
   - `app/Services/{ContactReplies,RelationAudit,UserReferences,Turnstile}.php`
   - `resources/views/mail/layout.blade.php` & `app/Mail/ContactReplyMail.php`

---

## 3. Batasan Keras

- Bekerja di branch kerja lanjutan dari Fase 1, **jangan push**.
- Test hanya SQLite `:memory:` (hapus `bootstrap/cache/config.php` sebelum `php artisan test`). Jangan sentuh `database/database.sqlite` tanpa persetujuan pemilik.
- **Tidak ada pendaftaran publik buyer** dan **tidak ada default password**.
- Token undangan mentah **tidak pernah** disimpan di database atau dicatat di audit/log; hanya `hash('sha256', $plainToken)`.
- Akun Buyer dilarang masuk `/admin`, dan akun internal staf tidak boleh di-hijack menjadi akun buyer lewat form undangan.
- Semua string baru bilingual `lang/id` dan `lang/en` (`LanguageParityTest` lulus).

---

## 4. Pekerjaan Detail Fase 2

### 4.1 Migrasi & Model Bisnis Buyer & Undangan
Buat migrasi aditif (mis. `2026_11_25_200001_create_buyers_and_invitations_tables.php`) dengan `down()` bersih:
1. `buyer_profiles` (`BusinessModel`):
   - `id` UUID, `user_id` unique FK → `users.id`, `company_name` nullable, `job_title` nullable *(opsional)*, `phone` nullable, `billing_address` text nullable, `tax_id` nullable, `internal_notes` text nullable *(tidak pernah tampil ke buyer)*, audit + soft delete.
2. `buyer_handlers` (pivot):
   - `buyer_profile_id` FK, `user_id` FK, `is_primary` boolean default `false`, `timestamps()`, unique `(buyer_profile_id, user_id)`.
3. `client_invitations` (`BusinessModel`):
   - `id` UUID, `email` indexed, `buyer_name`, `company_name` nullable, `job_title` nullable, `token_hash` unique string(64), `client_project_id` UUID nullable *(FK ditambahkan di Fase 3 atau nullable UUID index dulu)*, `buyer_profile_id` nullable FK, `invited_by` FK → `users.id`, `invitation_status_id` FK → `client_invitation_statuses.id`, `locale` string(5) default `'id'`, `is_existing_buyer` boolean default `false`, `delivery_status` string(24) default `'pending'` (`sent`/`failed`/`unavailable`), `expires_at` timestamp UTC, `accepted_at` timestamp nullable, `revoked_at` timestamp nullable, `revoked_by` nullable FK, `assigned_handler_ids` JSON nullable *(daftar PIC awal yang dipilih saat mengundang, otomatis diisi pengundang/Admin solo jika kosong)*, audit + soft delete.
4. `client_project_buyers` (pivot bisnis / model `BusinessModel` agar teraudit & soft delete aman):
   - `id` UUID, `client_project_id` UUID indexed *(siap dihubungkan ke `client_projects` di Fase 3)*, `user_id` FK → `users.id`, `invitation_id` nullable FK → `client_invitations.id`, `invited_by` FK → `users.id`, `is_primary_buyer` boolean default `true`, `accepted_at` timestamp nullable, `revoked_at` timestamp nullable, `revoked_by` nullable FK, audit + soft delete, unique `(client_project_id, user_id)`.

- Perbarui `UserReferences` (tambahkan `buyer_profiles`, `buyer_handlers`, `client_invitations`, `client_project_buyers` sehingga user/buyer/PIC terkait tidak bisa `forceDelete`).
- Perbarui `Retention::TRASH_MODELS` dengan urutan child-before-parent untuk model baru.

### 4.2 Service Undangan (`App\Services\ClientInvitationService`) & Email Bilingual
1. **`createInvitation(User $actor, array $data): array` (`['invitation' => ..., 'plain_url' => ...]`):**
   - Validasi izin `client_invitations.create`.
   - Normalisasi email (`mb_strtolower(trim($email))`).
   - Cek apakah email sudah terdaftar di `users`:
     - Jika user tersebut memiliki `dashboard.access` (staf internal) → **tolak** dengan pesan validasi bilingual (`client.invite_internal_user_forbidden`).
     - Jika user tersebut sudah memiliki role `Buyer` aktif → tandai `is_existing_buyer = true` (tidak membuat akun duplikat saat diterima).
   - Generate token acak `Str::random(64)`, simpan `token_hash = hash('sha256', $plain)`, set `expires_at = now('UTC')->addDays(ttl_days)` dari `SiteSettings`, status master `pending`.
   - Bila `assigned_handler_ids` kosong → otomatis isi `[$actor->id]` (**mode Admin solo tanpa wajib pilih PIC lain**).
   - Kirim `ClientInvitationMail` memakai `resources/views/mail/layout.blade.php` + `resources/views/mail/client-invitation-text.blade.php` (bilingual mengikuti `$invitation->locale`).
   - Pola kejujuran SMTP (`ContactReplies::available()`):
     - Bila SMTP belum terkonfigurasi → set `delivery_status = 'unavailable'`, **jangan berpura-pura terkirim**, kembalikan `plain_url` sekali tampil agar admin bisa klik **Salin Tautan Undangan Aman**.
     - Bila kirim gagal → tangkap exception, set `delivery_status = 'failed'`, catat log operasi hanya `invitation_id` & `class_basename($e)`.
2. **`resend(User $actor, ClientInvitation $invitation): array`:**
   - Cek izin `client_invitations.resend`, hanya untuk status `pending` / `expired` (bukan `accepted` atau `revoked`).
   - Rotasi `token_hash` baru (token lama otomatis hangus), perpanjang `expires_at`, reset status ke `pending`, kirim ulang email.
3. **`revoke(User $actor, ClientInvitation $invitation): void`:**
   - Cek izin `client_invitations.revoke`, set status ke `revoked`, isi `revoked_at` & `revoked_by`.
4. **`acceptNewBuyer(string $plainToken, array $input): User` & `acceptExistingBuyer(string $plainToken, User $buyer): void`:**
   - Dijalankan dalam DB transaction dengan `lockForUpdate()`:
     - Cari by `token_hash`, validasi status `pending`, belum `revoked_at`, belum `accepted_at`, dan `expires_at->isFuture()`.
     - Untuk **Buyer Baru**: buat `User` (`is_active = true`, `locale`, password yang dipilih buyer sendiri — validasi kuat, `email_verified_at = now()`), assign role `Buyer`, buat `BuyerProfile`, sinkronkan `buyer_handlers` (catat `RelationAudit`), tandai undangan `accepted`.
     - Untuk **Buyer Existing**: pastikan `$buyer->email === $invitation->email` dan memiliki role `Buyer`; tambahkan handler baru bila belum ada (tanpa menghapus handler eksisting), tandai undangan `accepted` (siap langsung menautkan `client_project_buyers` bila `client_project_id` terisi).
     - Kirim notifikasi database ke `invited_by` bahwa buyer telah menerima undangan.

### 4.3 Resource Admin (`/admin`) — Grup `Proyek Klien`
Mengikuti penuh `ADMIN-UI-STANDARD.md`:
1. **`BuyerProfileResource`** (grup `Proyek Klien`, prefix `buyers`):
   - `BuyerProfilePolicy`:
     - Non-`buyers.view_all`: hanya melihat `BuyerProfile` di mana `handlers()->whereKey($user->id)->exists()`.
     - Dengan `buyers.view_all`: melihat seluruh buyer; update/kelola lintas buyer memerlukan `buyers.update` + (`buyers.view_all` & `client_projects.collaborate_all` atau termasuk handler).
     - Mengubah `handlers` memerlukan `buyers.assign_team` + dicatat eksplisit via `RelationAudit`.
   - Form 1 card sesuai standar: Info Buyer (Nama, Email, Perusahaan opsional, Jabatan opsional, Telepon, Alamat Tagihan, Status Aktif), Section Tim PIC Pemegang Buyer (multi-select staf internal + penanda *Lead PIC* opsional; default pengisi sendiri bila solo), dan Catatan Internal.
   - Tabel: Nama Buyer, Perusahaan, Email, PIC Pemegang (badge), Jumlah Proyek, Status Aktif, Dibuat. Filter: PIC Pemegang (khusus `buyers.view_all`), Status Aktif, Tanggal, Sampah.
2. **`ClientInvitationResource`** (grup `Proyek Klien`, prefix `client_invitations`):
   - Policy scope mengikuti `view_all` vs `invited_by === $user->id` (atau proyek yang dipegang).
   - Tabel: Email, Nama Buyer, Jenis (*Buyer Baru* / *Buyer Existing*), Status Undangan (badge master), Status Pengiriman Email (`Terkirim` / `SMTP Belum Aktif` / `Gagal`), Kedaluwarsa (zona waktu situs), Diundang Oleh.
   - Aksi: **Undang Buyer** (modal/create form; menampilkan notifikasi berisi tombol **Salin Tautan Undangan Aman** sekali pakai bila SMTP belum aktif), **Kirim Ulang**, **Cabut**.
3. **Penyempurnaan `UserResource`:**
   - Tambahkan filter jenis akun (*Internal Tim* vs *Buyer*) dan pastikan role `Buyer` tidak bisa dinaikkan ke role admin/internal tanpa izin `access.*` (tetap dijaga `RoleAssignments` & `PermissionGrants`).

### 4.4 Portal Buyer (`ClientPanelProvider` — UI Disamakan dengan Admin `gs.POS`, `K1`)
1. Buat `app/Providers/Filament/ClientPanelProvider.php` dan daftarkan di `bootstrap/providers.php`:
   - `->id('client')`
   - `->domain(config('gavreka.domains.client'))`
   - `->path(filled(config('gavreka.domains.client')) ? '' : 'client')`
   - **UI Identik dengan Admin Gavreka:** `->brandName('Gavreka')`, `->brandLogo(fn () => view('filament.brand-logo'))`, `->favicon(fn () => Favicon::url())`, `->font('Plus Jakarta Sans')`, `->colors(fn () => Theme::colors())`, `->darkMode()`, `->spa()`, `->viteTheme('resources/css/filament/admin/theme.css')`, `->databaseTransactions()`, `->databaseNotifications()->databaseNotificationsPolling('60s')`, render hooks tema yang sama (`filament.theme-variables`, `filament.admin-assets`, `filament.topbar-tools`, `filament.footer`), tetapi **hanya** me-discover `app/Filament/Client/Resources`, `app/Filament/Client/Pages`, `app/Filament/Client/Widgets`!
   - Login khusus `App\Filament\Client\Pages\Auth\ClientLogin` (memakai validasi Turnstile bila sakelar login aktif sesuai `K13` + rate limiter `client-login`), `->passwordReset()`, halaman Profil Buyer `App\Filament\Client\Pages\ClientProfile` (nama, perusahaan/jabatan opsional, bahasa ID/EN, ubah password, 2FA **opsional** — **tidak** memakai `RequireConfiguredMfa` admin sesuai `K13`!).
   - Terapkan middleware `X-Robots-Tag: noindex, nofollow`.
2. **Halaman Aktivasi Undangan Buyer (`ClientInvitationController`):**
   - Rute `GET/POST /invite/{token}` pada host `client.gavreka.id` (atau `/client/invite/{token}` pada path mode), dibatasi `throttle:client-invite`.
   - Tampilan memakai layout kartu auth bergaya identik login `gs.POS` (`resources/css/filament/shared/auth.css`), bilingual ID/EN:
     - Token tidak valid/kedaluwarsa/dicabut → halaman pesan ramah dengan instruksi menghubungi tim Gavreka.
     - Buyer baru → form set nama, bahasa, & password (tanpa validasi bawaan browser, validasi server penuh) → otomatis login ke Panel `client`!
     - Buyer existing → bila belum login arahkan login lalu kembali ke konfirmasi terima undangan; bila sudah login langsung tombol *"Terima Undangan & Buka Portal"*.
3. **Beranda Awal Portal Buyer (`App\Filament\Client\Pages\ClientDashboard`):**
   - Sapaan personal buyer (nama + perusahaan opsional), kartu ringkasan status siap diisi proyek di Fase 3, dan empty state ramah bila belum ada proyek aktif.

---

## 5. Pengujian Wajib Fase 2 (PHPUnit SQLite `:memory:`)

Buat `tests/Feature/ClientBuyerAndInviteTest.php`:
1. Admin mengundang buyer baru (`Mail::fake()`): token tersimpan sebagai SHA-256 hash (bukan plaintext), audit menyamarkan `token_hash`, email terkirim sesuai locale dengan layout Gavreka.
2. Saat SMTP off (`smtp_host` kosong): undangan tetap terbuat dengan `delivery_status = 'unavailable'` dan tautan aman tersedia (tidak berpura-pura terkirim).
3. Buyer baru mengaktifkan akun via link undangan → akun mendapat role `Buyer` (`client_portal.access`), berhasil login ke Portal Buyer (`/client`), dan **ditolak 403** saat mengakses `/admin`.
4. Token yang sudah dipakai, expired, atau di-revoke ditolak; aksi `resend` menghanguskan token lama dan mengaktifkan token baru.
5. Undangan ke email buyer existing tidak menduplikasi user; undangan ke email staf internal ditolak.
6. Isolasi `BuyerProfile`: Admin solo bisa memegang buyer sendiri tanpa pilih PIC lain; Orang A hanya melihat buyer yang dipegangnya; Orang B terblokir (403/kosong); Admin dengan `buyers.view_all` melihat semua & dapat menambah/mengubah multi-PIC dengan audit `RelationAudit`.
7. Login Portal Buyer menghormati rate limit & Cloudflare Turnstile (saat aktif); 2FA admin (`require_2fa = true`) tidak memblokir login buyer (`K13`).
8. `UserReferences` memblokir `forceDelete` user buyer/PIC yang tertaut.
9. `LanguageParityTest` lulus 100%.

---

## 6. Verifikasi & Laporan Akhir Fase 2

```bash
rm -f bootstrap/cache/config.php
composer validate --strict
vendor/bin/pint --test
php artisan test
npm run test:ui
npm run build
git diff --check
```
Lakukan pemeriksaan browser QA sementara (390/768/1280/1440 px, ID/EN) untuk: halaman aktivasi undangan, login Portal Buyer, Beranda & Profil Portal Buyer (Light & Dark mode), serta halaman Buyer & Undangan di `/admin`. Commit Conventional Commits, **jangan push**, dan laporkan hasil lengkap.
