# Prompt Fase 3 — Proyek Klien, Estimasi/RAB, Addendum, State Machine & Isolasi 3-Arah

> Salin seluruh isi di bawah garis ini ke agen coding yang bekerja di repository `gs-gavreka`.  
> **Urutan:** Fase **3 dari 6** · **Prasyarat:** Fase 1 & Fase 2 lulus & ter-commit · **Spesifikasi:** `docs/CLIENT-PROJECTS.md` (`K1`–`K15` terkunci).

---

## 1. Peran & Tujuan Fase 3

Kamu adalah **Senior Engineer Laravel 12 + Filament 5** di repository `gs-gavreka`.

Tujuan **Fase 3** adalah membangun **modul inti Proyek Klien** lengkap dengan rincian Estimasi/RAB, Addendum, State Machine Workflow di persistence layer, dan **isolasi akses 3-arah yang sangat ketat**:
1. Pembuatan proyek awalnya hanya **Admin & Owner** (`client_projects.create`, configurable via Role & Permission).
2. Penugasan PIC fleksibel: otomatis *pre-fill* dari `buyer_handlers` (`K3`), mendukung **Admin solo**, **1 PIC (Orang A)**, hingga **Multi-PIC / Multi-Developer** dengan `is_primary` & `project_role_label` opsional.
3. Pemisahan tegas izin finansial (`client_projects.view_financials`) sehingga `Project Developer` tidak melihat nominal/RAB secara bawaan (`K4`).
4. **Admin Kolaborator Aktif** (`client_projects.view_all` + `client_projects.collaborate_all`) dapat bekerja di proyek semua PIC, sementara **Supervisor Read-Only** (`view_all` saja) hanya membaca (`K6`).
5. **Buyer Anti-IDOR:** Buyer hanya dapat membuka proyek yang secara sah di-invite kepadanya (`client_project_buyers` aktif, bukan `draft`), mendukung **1 buyer banyak proyek**, menampilkan Stepper Fase, Kartu *"Tim Proyek Anda"* (`K7`), *Action Needed Banner*, dan persetujuan Estimasi & Addendum di Portal Buyer (`ClientPanelProvider`).

---

## 2. Wajib Dibaca Sebelum Mengubah Apa Pun

1. `AGENTS.md`, `docs/CLIENT-PROJECTS.md`, `docs/ADMIN-UI-STANDARD.md`.
2. Kode Fase 1 & Fase 2 (`ClientPanelProvider`, `BuyerProfile`, `ClientInvitationService`, master status `client_project_statuses`, `RelationAudit`).
3. Acuan workflow: `app/Services/Publishing.php` dan `app/Policies/RecordPolicy.php`.

---

## 3. Batasan Keras

- Bekerja di branch kerja lanjutan dari Fase 2, **jangan push**.
- Test hanya SQLite `:memory:` (hapus `bootstrap/cache/config.php` sebelum `php artisan test`).
- Nominal uang wajib disimpan sebagai **`BIGINT` satuan terkecil** (tanpa `FLOAT`/`DOUBLE`).
- Semua aturan transisi status, perhitungan total nilai, dan isolasi akses wajib ditegakkan di **Policy + Persistence Layer / Service transaksi** (bukan hanya menyembunyikan tombol UI).
- Tanpa Owner bypass global dan tanpa hardcode `hasRole('Admin')`.
- Data proyek klien tidak boleh bocor ke rute publik, sitemap, RSS, pencarian global, atau portofolio `projects`.
- Bilingual penuh ID/EN (`LanguageParityTest` lulus).

---

## 4. Pekerjaan Detail Fase 3

### 4.1 Migrasi & Model Proyek Klien, Estimasi & Addendum
Buat migrasi aditif (mis. `2026_11_25_300001_create_client_projects_and_estimation_tables.php`):
1. `client_projects` (`BusinessModel`):
   - `id` UUID, `code` unique string(32) *(otomatis: `{prefix}-{YYYY}-{0001}`)*, `buyer_profile_id` FK → `buyer_profiles.id`, `portfolio_project_id` nullable FK → `projects.id`, `title`, `summary` text nullable, `scope_markdown` longText nullable, `currency` string(3) default `'IDR'`, `initial_amount` BIGINT default `0`, `discount_amount` BIGINT default `0`, `tax_percent` decimal(5,2) default `0`, `active_total_amount` BIGINT default `0`, `client_project_status_id` FK → `client_project_statuses.id`, `estimated_start_date` date nullable, `estimated_end_date` date nullable, `revision_limit` unsignedSmallInteger nullable, `revision_count` unsignedSmallInteger default `0`, `estimation_sent_at` timestamp nullable, `estimation_approved_at` timestamp nullable, `estimation_approved_by` nullable FK → `users.id`, `estimation_adjustment_note` text nullable, `status_reason` text nullable *(wajib untuk `on_hold` / `cancelled`)*, `completed_at` timestamp nullable, `internal_notes` text nullable, audit + soft delete.
   - Indeks: `(client_project_status_id, deleted_at)`, `(buyer_profile_id, deleted_at)`.
2. `client_project_assignees` (pivot):
   - `client_project_id` FK, `user_id` FK, `is_primary` boolean default `false`, `project_role_label` string(60) nullable *(opsional, informatif)*, `timestamps()`, unique `(client_project_id, user_id)`.
3. `client_project_items` (`BusinessModel` — baris rincian estimasi/RAB):
   - `id` UUID, `client_project_id` FK, `title`, `description` text nullable, `quantity` decimal(10,2) default `1`, `unit` string(30) nullable, `unit_price` BIGINT default `0`, `subtotal` BIGINT default `0`, `sort_order` integer default `0`, audit + soft delete.
4. `client_project_addendums` (`BusinessModel`):
   - `id` UUID, `client_project_id` FK, `title`, `description` text, `amount_delta` BIGINT default `0`, `days_delta` integer default `0`, `status` string(20) default `'proposed'` (`proposed`/`approved`/`rejected`), `decided_by` nullable FK → `users.id`, `decided_at` timestamp nullable, `decision_note` text nullable, audit + soft delete.
5. Tambahkan FK `client_project_id` pada `client_invitations` dan `client_project_buyers` (atau migrasi indeks FK aman untuk SQLite).

- Perbarui `UserReferences` & `Retention::TRASH_MODELS` untuk seluruh model Fase 3.

### 4.2 Service Workflow & Perhitungan Nilai (`ClientProjectWorkflow`)
1. **Generasi Kode Proyek Aman:** Generate `{prefix}-{YEAR}-{SEQ}` secara unik dalam DB transaction.
2. **Recalculate Totals (`recalculateAmounts(ClientProject $project)`):**
   - `subtotal_items = SUM(client_project_items.subtotal)` (atau nilai manual bila belum ada baris item).
   - `after_discount = max(0, subtotal_items - discount_amount)`.
   - `tax = round(after_discount * tax_percent / 100)`.
   - `initial_amount = after_discount + tax`.
   - `approved_addendums = SUM(client_project_addendums.amount_delta WHERE status = 'approved')`.
   - `active_total_amount = max(0, initial_amount + approved_addendums)`.
3. **Validasi Transisi Status (`transition(ClientProject $project, string $targetCode, User $actor, ?string $reason = null, bool $confirmWithoutDp = false)`):**
   - Cek baris transisi pada `client_project_status_transitions` (`from_status_id` → `to_status_id`), `allowed_actor` (`internal`/`buyer`/`both`), dan permission actor.
   - Transisi ke `on_hold` atau `cancelled` **wajib** menyertakan `$reason`.
   - Transisi ke `in_progress`: periksa apakah estimasi sudah disetujui (atau actor berizin melakukan start dengan catatan); bila sudah ada termin DP belum lunas nanti (Fase 5) tampilkan *soft warning* (`K9`, catat alasan override di audit).
   - Transisi ke `cancelled` atau `softDelete` proyek → otomatis `revoke` semua `client_invitations` berstatus `pending` milik proyek tersebut.
   - Transisi ke `completed` → isi `completed_at = now('UTC')`.
   - Saat proyek dipulihkan dari Sampah (`restoring`) → kembalikan ke status `draft` agar tidak langsung muncul tiba-tiba ke buyer tanpa tinjauan ulang.
4. **Aksi Estimasi & Addendum Buyer:**
   - `approveEstimation(ClientProject $project, User $buyer)`: validasi buyer memiliki akses aktif & status `estimation`, set `estimation_approved_at/by`, transisikan ke `in_progress` (atau tetap mencatat approval sesuai aturan), audit tercatat.
   - `requestEstimationAdjustment(ClientProject $project, User $buyer, string $note)`: simpan catatan penyesuaian, tetap di `estimation`, kirim notifikasi ke Lead PIC & pembuat proyek.
   - `decideAddendum(ClientProjectAddendum $addendum, User $buyer, bool $approve, ?string $note)`: hanya untuk status `proposed`; bila disetujui hitung ulang `active_total_amount` & perpanjang `estimated_end_date` bila `days_delta != 0`; addendum `approved` terkunci dari edit/hapus!
5. **Integrasi Undangan Proyek (`ClientInvitationService`):**
   - Saat mengundang buyer ke proyek tertentu, validasi bahwa pengundang punya `client_invitations.create` dan berhak mengelola proyek itu; saat diterima, otomatis isi/aktifkan `client_project_buyers` (`invited_by`, `accepted_at`, `revoked_at = null`).

### 4.3 Policy 3-Arah (`ClientProjectPolicy`)
Implementasikan tegas di `app/Policies/ClientProjectPolicy.php`:
- `viewAny(User $u)`: `client_projects.view`.
- `view(User $u, ClientProject $p)`: `client_projects.view` AND (`client_projects.view_all` OR `$p->assignees()->whereKey($u->id)->exists()`).
- `create(User $u)`: `client_projects.create` *(default Admin/Owner, configurable di Role & Permission)*.
- `update(User $u, ClientProject $p)`: `client_projects.update` AND (`client_projects.collaborate_all` OR `$p->assignees()->whereKey($u->id)->exists()`). *(Perhatikan: user dengan `view_all` saja TANPA `collaborate_all` tidak bisa mengubah proyek orang lain!)*
- `assignTeam(User $u, ClientProject $p)`: `client_projects.assign_team` AND (`collaborate_all` OR assignee).
- `viewFinancials(User $u, ClientProject $p)`: `client_projects.view_financials` AND `view($u, $p)`.
- `accessAsBuyer(User $u, ClientProject $p)`: `$u->is_active && ! $u->trashed() && $u->can('client_portal.access') && ! $p->trashed() && (bool) $p->status?->is_visible_to_buyer && $p->buyerAccesses()->where('user_id', $u->id)->whereNotNull('accepted_at')->whereNull('revoked_at')->exists()`.

### 4.4 Panel Admin (`ClientProjectResource`) — Grup `Proyek Klien`
Mengikuti `ADMIN-UI-STANDARD.md`:
- **Daftar Tabel:** Kode, Judul Proyek, Buyer, Status (badge master), Nilai Proyek *(hanya tampil bila user punya `client_projects.view_financials`)*, Tim PIC (badge), Target Selesai, Dibuat.
- **Filter Deferred:** Status, Buyer, PIC/Developer *(khusus `client_projects.view_all`)*, Tanggal, Sampah.
- **Form Create/Edit:**
  - Memilih `buyer_profile_id` otomatis *pre-fill* daftar PIC dari `buyer_handlers` (`K3`), atau default diri sendiri bila Admin solo.
  - Repeater Rincian Estimasi/RAB (`client_project_items`) + diskon/pajak + kalkulasi total live (hanya tampil/editable bagi pemegang `view_financials`).
  - Ruang lingkup (Markdown editor aman) & Catatan Internal Tim (jelas bertanda internal).
- **Halaman Workspace Detail Proyek (`/admin/client-projects/{record}`):**
  - Header: kode, status badge, aksi **Ubah Status**, aksi **Undang Buyer ke Proyek** (izin `client_invitations.create`), dan indikator mode *Kolaborasi Aktif* bila Admin membuka proyek milik PIC lain.
  - Struktur Tab siap menampung Fase 4–6:
    1. *Ringkasan & Estimasi* (RAB, Addendum, status persetujuan buyer; tanpa nominal bagi Developer).
    2. *Tahapan & Check Progres* *(placeholder rapi untuk Fase 4)*.
    3. *Diskusi & Revisi* *(placeholder rapi untuk Fase 4)*.
    4. *Pembayaran & Termin* *(tersembunyi dari Developer, placeholder untuk Fase 5)*.
    5. *Tim PIC & Akses Buyer* (kelola `assignees` + `is_primary` + `project_role_label` opsional dengan `RelationAudit`, daftar `client_project_buyers` + tombol **Cabut Akses Buyer**).
    6. *Review & Penilaian* *(placeholder untuk Fase 6)*.

### 4.5 Portal Buyer (`ClientPanelProvider` — UI Admin `gs.POS` Ringkas)
1. **Perbarui `ClientDashboard`:**
   - Widget **"Perlu Tindakan Anda" (*Action Needed*):** otomatis mendeteksi proyek yang menunggu persetujuan estimasi atau persetujuan addendum buyer, lengkap dengan tombol CTA langsung.
   - Ringkasan kartu proyek aktif milik buyer (*1 buyer banyak proyek*).
2. **Buat `App\Filament\Client\Resources\ClientProjectResource` ("Proyek Saya"):**
   - Query ketat: hanya proyek yang lulus `accessAsBuyer()` (bukan `draft`, tidak `revoked_at`, tidak terhapus).
   - Tabel / Grid kartu rapi: Kode, Judul Proyek, Status (badge), Nilai Proyek, Target Selesai, Tim PIC.
   - Halaman Detail Proyek (`ViewClientProject`):
     - **Stepper Fase Visual** (*Estimasi → Pengerjaan → Review → Revisi → Selesai*).
     - **Sidebar / Kartu Ringkasan Proyek + Kartu "Tim Proyek Anda"** (`K7`: menampilkan Lead PIC & Developer dengan label peran opsional).
     - **Tab Ringkasan & Estimasi:** Ruang lingkup (rendered Markdown aman), tabel rincian biaya/RAB, daftar Addendum, dan tombol aksi **Setujui Estimasi** / **Minta Penyesuaian Estimasi** (modal catatan wajib) serta aksi **Setujui / Tolak Addendum**.
     - **Pastikan `internal_notes` tidak pernah muncul** di view atau payload Livewire Portal Buyer!

---

## 5. Pengujian Wajib Fase 3 (PHPUnit SQLite `:memory:`)

Buat `tests/Feature/ClientProjectWorkflowAndIsolationTest.php`:
1. **Admin Solo:** Admin membuat buyer & proyek tanpa menambah PIC lain, mengirim estimasi, mengubah status hingga selesai.
2. **Isolasi Horizontal PIC:** Orang A melihat & mengedit proyek miliknya; Orang B mendapat 403 & proyek tidak muncul di daftar/pencarian; Developer yang ditugaskan ke Proyek #2 milik Buyer X **tidak bisa** mengakses Proyek #1 milik Buyer X.
3. **Pemisahan Finansial Developer (`K4`):** Developer tidak melihat kolom/tab nilai proyek & RAB serta ditolak mengubah item biaya/addendum.
4. **Admin Kolaborator Aktif vs Supervisor Read-Only (`K6`):** Admin (`view_all` + `collaborate_all`) dapat mengupdate proyek Orang A; Supervisor (`view_all` saja) dapat melihat tetapi **ditolak 403** saat mencoba mengubah.
5. **Toggle Pembuatan Proyek via Role & Permission (`K5`):** `Account / Lead PIC` ditolak membuat proyek saat `client_projects.create` mati, lalu langsung berhasil setelah permission diberikan ke role-nya.
6. **Isolasi Ketat Buyer & Anti-IDOR:** Buyer A hanya melihat proyek yang di-invite kepadanya; proyek `draft`, proyek milik Buyer B, dan proyek yang aksesnya di-revoke (`revoked_at`) mengembalikan 404; `internal_notes` tidak pernah ada di respons Portal Buyer.
7. **Estimasi, Addendum & State Machine:** Transisi status ilegal ditolak; `on_hold`/`cancelled` tanpa alasan ditolak; Buyer menyetujui estimasi & addendum → `active_total_amount` & tanggal target terhitung tepat; addendum disetujui terkunci; pembatalan proyek otomatis mencabut undangan `pending`.
8. **Non-Leak Publik:** Proyek klien tidak muncul di `/sitemap.xml`, `/{locale}/feed.xml`, `/{locale}/search`, maupun `/{locale}/projects`.

---

## 6. Verifikasi & Laporan Akhir Fase 3

```bash
rm -f bootstrap/cache/config.php
composer validate --strict
vendor/bin/pint --test
php artisan test
npm run test:ui
npm run build
git diff --check
```
Lakukan pemeriksaan browser QA sementara (390/768/1280/1440 px, ID/EN) untuk: Workspace Proyek di `/admin` (login sebagai Admin, Lead PIC, dan Developer) serta Dashboard & Detail Proyek (Stepper, Tim Proyek, Estimasi) di Portal Buyer `/client`. Commit Conventional Commits, **jangan push**, dan laporkan hasil lengkap.
