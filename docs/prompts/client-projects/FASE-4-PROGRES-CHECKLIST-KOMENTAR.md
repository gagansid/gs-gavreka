# Prompt Fase 4 — Progres Transparan 3-Lapis, Check Progres, Revisi, Komentar Langsung & Berkas Privat

> Salin seluruh isi di bawah garis ini ke agen coding yang bekerja di repository `gs-gavreka`.  
> **Urutan:** Fase **4 dari 6** · **Prasyarat:** Fase 1–3 lulus & ter-commit · **Spesifikasi:** `docs/CLIENT-PROJECTS.md` (`K1`–`K15` terkunci).

---

## 1. Peran & Tujuan Fase 4

Kamu adalah **Senior Engineer Laravel 12 + Filament 5** di repository `gs-gavreka`.

Tujuan **Fase 4** adalah membangun **pengalaman inti transparansi proyek** di Panel Admin (`/admin`) maupun Portal Buyer (`ClientPanelProvider` — UI seragam Admin `gs.POS`):
1. **Struktur Progres 3-Lapis:** Tahapan/Milestone (assignee & bobot opsional) → Check Progres/Checklist (dicentang tim + diverifikasi/sign-off oleh Buyer) → Timeline Update Progres (deskripsi, link staging aman, lampiran privat).
2. **Persentase Progres Otomatis (`K10`):** Dihitung objektif dari rasio checklist selesai (atau bobot milestone bila total bobot = 100%) disertai tampilan konkret *x dari y item selesai · z diverifikasi Buyer*.
3. **Komentar Langsung Buyer pada Setiap Progres & Pemisahan Mutlak Catatan Internal Tim:** Buyer, Lead PIC, Developer, dan Admin Kolaborator Aktif berdiskusi langsung di bawah tiap item progres (dengan jendela edit 15 menit sesuai `K11` dan badge peran pengirim yang jelas), sementara **Catatan Internal Tim (`is_internal = true`)** terpisah total dan 100% tidak pernah bocor ke Buyer.
4. **Pelacakan Putaran Revisi:** Permintaan revisi dari tombol checklist/komentar mencatat putaran revisi (`round_number`) terhadap kuota revisi proyek.
5. **Berkas Privat Berotorisasi (`ClientAttachmentController`):** Seluruh lampiran disimpan pada disk `client_private` (`'serve' => false`), menolak SVG/MIME berbahaya, dan dialirkan dengan Policy check langsung (pencabutan akses berlaku seketika).

---

## 2. Wajib Dibaca Sebelum Mengubah Apa Pun

1. `AGENTS.md`, `docs/CLIENT-PROJECTS.md`, `docs/ADMIN-UI-STANDARD.md`.
2. Hasil commit Fase 1–3 (`ClientProject`, `ClientProjectPolicy`, `ClientProjectWorkflow`, disk `client_private`, `ClientPanelProvider`).
3. Acuan sanitasi & upload: `app/Services/ContentRenderer.php`, `app/Support/UploadLimits.php`, `app/Filament/Shared/ResourceFields.php`.

---

## 3. Batasan Keras

- Bekerja di branch kerja lanjutan dari Fase 3, **jangan push**.
- Test hanya SQLite `:memory:` (hapus `bootstrap/cache/config.php` sebelum `php artisan test`).
- **Anti-Bocor Catatan & Lampiran Internal:** Semua query Portal Buyer wajib memakai scope `visibleToBuyer()` (`where('is_internal', false)`), input `is_internal` dari request buyer selalu diabaikan/ditolak di server.
- **Anti-SVG & Anti-Path Traversal:** Hanya izinkan JPEG, PNG, WebP, PDF (dan opsional ZIP dari sisi internal); simpan nama file sebagai UUID acak di `client_private`.
- Komentar buyer/tim tidak pernah dirender sebagai raw HTML (`{{ }}` / sanitasi Markdown ketat tanpa script); `preview_url` hanya menerima `http/https`.
- Bilingual ID/EN penuh (`LanguageParityTest` lulus).

---

## 4. Pekerjaan Detail Fase 4

### 4.1 Migrasi & Model Progres, Komentar, Revisi & Berkas Privat
Buat migrasi aditif (mis. `2026_11_25_400001_create_client_progress_and_attachments_tables.php`):
1. `client_milestones` (`BusinessModel`):
   - `id` UUID, `client_project_id` FK, `title`, `description` text nullable, `sort_order` integer default `0`, `weight_percent` unsignedTinyInteger nullable (0–100), `due_date` date nullable, `assignee_id` nullable FK → `users.id` *(opsional, dipilih dari PIC proyek)*, `milestone_status_id` FK → `client_milestone_statuses.id`, audit + soft delete. Indeks `(client_project_id, sort_order)`.
2. `client_checklist_items` (`BusinessModel`):
   - `id` UUID, `client_project_id` FK, `client_milestone_id` nullable FK → `client_milestones.id`, `title`, `description` text nullable, `sort_order` integer default `0`, `assignee_id` nullable FK → `users.id`, `is_completed` boolean default `false`, `completed_at` timestamp nullable, `completed_by` nullable FK → `users.id`, `buyer_check_status` string(20) default `'pending'` (`pending`/`verified`/`needs_revision`), `buyer_checked_at` timestamp nullable, `buyer_checked_by` nullable FK → `users.id`, `buyer_check_note` text nullable, audit + soft delete.
3. `client_progress_updates` (`BusinessModel`):
   - `id` UUID, `client_project_id` FK, `client_milestone_id` nullable FK, `author_id` FK → `users.id`, `title`, `body_markdown` longText, `preview_url` string(500) nullable, `requires_buyer_check` boolean default `false`, `published_at` timestamp UTC, audit + soft delete. Indeks `(client_project_id, created_at)`.
4. `client_progress_comments` (`BusinessModel`):
   - `id` UUID, `client_project_id` FK, `commentable_type` string(80), `commentable_id` UUID, `author_id` FK → `users.id`, `body` text, `is_internal` boolean default `false`, `is_revision_request` boolean default `false`, `resolved_at` timestamp nullable, `resolved_by` nullable FK → `users.id`, `edited_at` timestamp nullable, audit + soft delete. Indeks `(commentable_type, commentable_id, is_internal, created_at)`.
   - Sediakan local scope wajib `scopeVisibleToBuyer($query)` → `$query->where('is_internal', false)`.
5. `client_project_revisions` (`BusinessModel`):
   - `id` UUID, `client_project_id` FK, `client_milestone_id` nullable FK, `source_comment_id` nullable FK → `client_progress_comments.id`, `round_number` unsignedSmallInteger, `summary` text, `requested_by` FK → `users.id`, `resolved_at` timestamp nullable, `resolved_by` nullable FK → `users.id`, `resolution_note` text nullable, audit + soft delete.
6. `client_attachments` (`BusinessModel`):
   - `id` UUID, `client_project_id` FK, `attachable_type` string(80), `attachable_id` UUID, `disk` string(32) default `'client_private'`, `path` string(255), `original_name` string(255), `mime_type` string(120), `size_bytes` unsignedBigInteger, `sha256` string(64), `is_internal` boolean default `false`, `uploaded_by` FK → `users.id`, audit + soft delete.

- Perbarui `UserReferences` & `Retention::TRASH_MODELS` untuk seluruh model Fase 4.

### 4.2 Service Progres, Komentar, Revisi & Lampiran Privat
1. **`App\Services\ClientProgressCalculator` (`K10`):**
   - `summary(ClientProject $project): array` mengembalikan `percent` (0–100), `total_items`, `completed_items`, `buyer_verified_items`, `needs_revision_items`, serta breakdown per milestone.
   - Rumus: bila proyek memiliki milestone dengan total `weight_percent === 100`, hitung jumlah berbobot `(weight * rasio_checklist_selesai_milestone)` (atau `100%` bila milestone `approved` tanpa sub-item); selain itu hitung `round((completed_items / total_items) * 100)`.
2. **`App\Services\ClientProgressService`:**
   - `toggleChecklistCompletion(ClientChecklistItem $item, User $actor, bool $completed)`: cek `client_progress.update` + akses proyek.
   - `buyerCheckItem(ClientChecklistItem $item, User $buyer, string $status, ?string $note)`: validasi `accessAsBuyer()` dan `$item->is_completed === true`; bila `$status === 'needs_revision'` buat catatan revisi bila diminta/tercatat.
   - `postComment(Model $target, User $actor, string $body, bool $isInternal = false, bool $isRevisionRequest = false, array $files = [])`:
     - Bila `$actor` adalah Buyer → paksa `$isInternal = false` (tolak keras jika mencoba menyisipkan internal), validasi `accessAsBuyer()`.
     - Bila `$actor` internal → cek `client_progress.comment` (atau `client_progress.internal_note` jika `$isInternal = true`) + akses proyek (PIC atau Admin `collaborate_all`).
     - Bila `$isRevisionRequest = true` (oleh Buyer) → otomatis buat baris `ClientProjectRevision` (naikkan `revision_count` dalam lock transaksi) dan tawarkan/ubah status proyek bila sesuai aturan.
   - `editComment(ClientProgressComment $comment, User $actor, string $newBody)` (`K11`): hanya pemilik komentar dalam **15 menit** sejak `created_at` dan belum `resolved_at`; set `edited_at = now('UTC')` dan catat audit.
   - `resolveComment(ClientProgressComment $comment, User $actor)` & `resolveRevision(ClientProjectRevision $revision, User $actor, ?string $note)`.
   - Helper label peran pengirim komentar/update: kembalikan label bersih untuk UI (*Buyer*, *Lead PIC*, *`project_role_label` atau Developer*, *Admin Gavreka* bila kolaborator lintas PIC).
3. **`App\Services\ClientAttachmentService` & `App\Http\Controllers\ClientAttachmentController`:**
   - `store(UploadedFile $file, ClientProject $project, Model $attachable, User $uploader, bool $isInternal = false)`: validasi ekstensi & finfo MIME ketat (`image/jpeg`, `image/png`, `image/webp`, `application/pdf`, plus `application/zip` khusus internal — **tolak `image/svg+xml` & semua executable**), validasi ukuran ≤ `UploadLimits::effectiveKb()`, simpan di disk `client_private` dengan path `{project_id}/{uuid}.{ext}`, hitung `sha256`.
   - `ClientAttachmentController::show(Request $request, ClientAttachment $attachment)` (rute download/preview terpisah untuk panel admin & portal buyer):
     - Cek autentikasi + Policy live (`accessAsBuyer` dan `! $attachment->is_internal` untuk buyer; `ClientProjectPolicy::view` untuk tim internal).
     - Kembalikan `404` bila tidak berhak atau file hilang.
     - Header wajib: `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`, `Content-Disposition: inline` (hanya untuk JPEG/PNG/WebP/PDF) atau `attachment` (ZIP).

### 4.3 UI Panel Admin (`/admin`) & Portal Buyer (`ClientPanelProvider`)
Mengikuti penuh `ADMIN-UI-STANDARD.md`:
1. **Panel Admin — Tab *Tahapan & Check Progres* pada `ClientProjectResource`:**
   - Progress bar real-time (*75% · 6/8 selesai · 5 diverifikasi Buyer*).
   - Manajemen Milestone (urut, bobot opsional, assignee PIC opsional, status master) & Check Progres (tambah cepat item checklist, centang selesai, lihat status verifikasi Buyer).
   - Form & Timeline **Update Progres** (judul, Markdown aman, link preview/staging, toggle *"Minta pengecekan Buyer"*, multi-upload lampiran privat).
2. **Panel Admin — Tab *Diskusi & Revisi* pada `ClientProjectResource`:**
   - Dua area terpisah tegas secara visual:
     - **Diskusi Proyek (Terlihat Buyer):** utas komentar per update progres/milestone dengan badge peran pengirim, preview/unduh lampiran aman, tombol **Balas**, dan tombol **Tandai Selesai (*Resolved*)**.
     - **Catatan Internal Tim (Privat Gavreka):** latar kontras lembut dengan ikon gembok & label tegas *"Privat Internal — Tidak terlihat oleh Buyer"*, hanya terlihat bagi user dengan `client_progress.internal_note`.
   - Panel **Riwayat Putaran Revisi** (menampilkan `revision_count` / `revision_limit`, daftar revisi aktif, tombol **Tandai Revisi Selesai**).
3. **Portal Buyer (`ClientPanelProvider` — UI Seragam Admin `gs.POS`):**
   - **Perbarui Widget *"Perlu Tindakan Anda"* di `ClientDashboard`:** tambahkan item progres yang `requires_buyer_check = true` atau checklist selesai yang belum diverifikasi buyer.
   - **Tab *Progres & Check Progres* pada `ViewClientProject`:**
     - Progress bar transparan + ringkasan angka konkret.
     - Daftar Milestone & Check Progres dengan tombol ramah **Tandai Sesuai** dan **Minta Revisi** (modal catatan wajib) pada item yang sudah selesai dikerjakan tim.
     - **Timeline Update Progres:** kartu rapi dengan badge peran pengirim (*Lead PIC*, *Frontend*, *Admin Gavreka*), tautan staging, preview gambar aman (modal viewer), dan **form komentar inline langsung di bawah setiap item progres** (teks, lampiran aman, checkbox *"Tandai sebagai Permintaan Revisi"*, tombol edit selama 15 menit).
   - **Tab *Berkas & Deliverable*:** daftar terkelompok semua lampiran non-internal proyek dengan ukuran, tanggal, pengunggah, dan tombol **Lihat / Unduh Aman**.

---

## 5. Pengujian Wajib Fase 4 (PHPUnit SQLite `:memory:`)

Buat `tests/Feature/ClientProgressAndCommentsTest.php`:
1. Kalkulasi persentase progres otomatis (tanpa bobot vs dengan bobot milestone total 100%) dan pembaruan angka saat checklist dicentang.
2. Buyer memverifikasi checklist (*Sesuai* vs *Perlu Revisi*) — ditolak pada checklist yang belum selesai dikerjakan tim.
3. Komentar langsung buyer pada item progres + balasan dari Lead PIC, Developer, dan Admin Kolaborator Aktif (identitas pelaku asli tercatat di Audit Log).
4. **Anti-Bocor Catatan & Lampiran Internal:** Catatan internal & lampiran internal buatan tim tidak pernah muncul di Portal Buyer; payload buyer yang mencoba mengirim `is_internal=1` tetap tersimpan `false`/ditolak; unduhan langsung URL lampiran internal oleh buyer mengembalikan 404.
5. **Keamanan Lampiran Privat:** Upload SVG/ekstensi berbahaya ditolak; buyer lain & PIC lain di luar proyek ditolak (404); pencabutan akses buyer (`revoked_at`) langsung membuat URL lampiran yang sebelumnya bisa dibuka menjadi 404 seketika!
6. Jendela edit komentar 15 menit (`K11`): sukses di menit ke-5 (set `edited_at`), ditolak di menit ke-16 atau setelah komentar `resolved`.
7. Pengajuan revisi dari komentar/checklist menaikkan `revision_count` dan dapat diselesaikan tim.
8. Sanitasi XSS pada komentar, Markdown update progres, dan validasi `javascript:` ditolak pada `preview_url`.
9. `LanguageParityTest` lulus 100%.

---

## 6. Verifikasi & Laporan Akhir Fase 4

```bash
rm -f bootstrap/cache/config.php
composer validate --strict
vendor/bin/pint --test
php artisan test
npm run test:ui
npm run build
git diff --check
```
Lakukan pemeriksaan browser QA sementara (390/768/1280/1440 px, ID/EN, Light & Dark mode) untuk: Tab Progres/Checklist & Diskusi/Catatan Internal di `/admin`, serta Tab Progres + Komentar Inline + Berkas di Portal Buyer `/client`. Commit Conventional Commits, **jangan push**, dan laporkan hasil lengkap.
