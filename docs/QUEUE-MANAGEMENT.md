# Sistem Manajemen & Pemantauan Antrean (Queue & Jobs Monitor) Gavreka

Dokumen ini menjelaskan arsitektur, keputusan desain (`K1`–`K6`), struktur tabel non-ENUM, kontrak **Laravel Jobs** dengan pelacakan progres (`ManagedJob` & `TracksQueueProgress`), mekanisme worker ramah shared hosting, keamanan sanitasi, dan prosedur operasional fitur **Antrean (`/admin/queues`)** di Gavreka.

## 1. Tujuan & Keputusan Desain (K1–K6)

1. **Menu terpadu & grup antrean extensible (K1):** Seluruh antrean dipantau dalam satu menu profesional **Antrean (`/admin/queues`)** di grup **`Sistem`** (`AdminNavigation`, urutan `35` di antara *Operasional* & *Log Error*), dilengkapi strip filter interaktif per channel (**Payment**, **Email**, **WhatsApp**, **Backup**, **Sistem**, dan channel kustom tambahan). Master **Channel Antrean (`/admin/queue-channels`)** ditempatkan di grup **`Master Data`** (urutan `80`).
2. **Mode eksekusi Hybrid Cron + Worker (K2):** Memakai driver `database` bawaan Laravel (`jobs`, `job_batches`, `failed_jobs`) tanpa ketergantungan Redis, Horizon, atau Supervisor wajib. Command `gavreka:queue-tick` terdaftar per menit di `routes/console.php` (`--stop-when-empty --max-time=45 --max-jobs=50`, tanpa daemon permanen) untuk shared hosting cPanel, sekaligus 100% kompatibel dengan dedicated worker `php artisan queue:work` di VPS, plus tombol trigger manual berizin `queues.dispatch` di `/admin/queues`.
3. **Queue-First Outbound, Pemilih Pengirim Email, & Pemetaan per Jenis Email (`K3`):** Seluruh pengiriman keluar **Email** (`SiteSettings` email uji, `ContactReplies`, `ClientInvitationService`, `ClientNotifier`, `AccountVerificationService`, `ErrorAlertNotifier`, serta tombol *Antrekan Email* di `/admin/queues`) dan **WhatsApp** (`SiteSettings` WA uji, `AccountVerificationService`, serta *Antrekan WhatsApp* di `/admin/queues`) kini **masuk ke Antrean terlebih dahulu secara bawaan** (`queue_async_mail` bawaan `true`), lalu diproses worker (`gavreka:queue-tick` / `queue:work` / tombol *Proses Antrean*). Notifikasi lonceng In-App (`notifyNow`) **tetap sinkron/instan** dan tidak pernah tertahan di antrean. Untuk Email, tersedia menu **Pengirim Email (`/admin/mail-senders`)** (`mail_sender_accounts` + `MailSenderResolver`) untuk mengelola banyak profil pengirim (SMTP global atau SMTP khusus terenkripsi) maupun **User internal**, serta bagian **Pemetaan Pengirim per Jenis Email** pada **Pengaturan → Email** (`mail_sender_{general,contact_reply,client_project,billing,invitation,verification,error_alert}` + sakelar pengunci `mail_sender_strict`) sehingga admin dapat menetapkan secara pasti akun/user mana yang wajib dipakai untuk setiap jenis email keluar. Job nyata lain mencakup **Backup** (`RunLocalBackupJob` membungkus `LocalBackup` dengan progres 5 tahap), **Payment** (`ProcessPaymentFollowUpJob`), serta **Sistem / Batch** (`RunOperationalHealthJob`, `ProcessBatchItemJob` dengan dukungan `Bus::batch`).
4. **RBAC granular tanpa bypass Owner (K4):** Delapan permission baru (`queues.{view,retry,cancel,dispatch,manage,delete,restore,force_delete}`) terdaftar di `PermissionCatalog`, migrasi `2026_11_27_200002_add_queue_permissions`, dan `AccessSeeder`. `Owner` memperoleh seluruh 8 permission; `Admin` memperoleh 6 permission operasional (tanpa `queues.manage` dan `queues.force_delete`); role lain tidak memiliki akses bawaan.
5. **Integrasi dua arah ke Log Error & Alerting (K5):** Kegagalan permanen pada Job otomatis dicatat ke `system_error_logs` lewat `ErrorRecorder` (`source = 'queue'`), ditautkan dua arah melalui `system_error_log_id`, dan mengirim notifikasi lonceng In-App (cooldown 15 menit per channel + class job) ke admin aktif berizin `queues.view`.
6. **Retensi manual tanpa auto-purge (K6):** Sesuai `docs/SPEC.md`, riwayat antrean tidak dihapus otomatis oleh cron. Tersedia pengaturan `queue_retention_days` (bawaan 30 hari) serta perintah CLI manual `gavreka:prune-queues` (pratinjau bawaan, `--force` untuk eksekusi, `--include-failed` opsional) yang tidak pernah menghapus antrean aktif (`queued`/`processing`/`retrying`).

## 2. Struktur Tabel

- **`queue_channels`** (*BusinessModel*, master non-ENUM, kode inti terkunci): `payment` (prioritas 100), `email` (80), `whatsapp` (80), `backup` (50, timeout 600s), `system` (30, queue `default`). Admin berizin `queues.manage` dapat menambah channel antrean baru (mis. `export`, `invoice_pdf`) tanpa mengubah kode menu/skema.
- **`queue_statuses`** (*BusinessModel*, master non-ENUM, kode inti terkunci): `queued`, `processing`, `retrying`, `completed`, `failed`, `cancelled`.
- **`queue_job_runs`** (*BusinessModel*): satu entri per eksekusi job dengan kode referensi unik (`JOB-YYYYMMDD-XXXXXX`), channel, status, identitas queue/batch Laravel, `progress_percent` (`0–100`), `processed_items`/`total_items`, `current_step`, `payload_summary` & `result_summary` tersanitasi, `retry_spec` terenkripsi (diverifikasi dekripsinya pada restore drill `LocalBackup::verify()`), `error_class`/`error_message`/`error_trace` tersanitasi, tautan `system_error_log_id`, `parent_run_id` (jejak retry), `duration_ms`, dan `last_heartbeat_at`. Mutasi otomatis worker memakai `saveQuietly()` agar tidak membanjiri `activity_log`; aksi manual admin (Retry, Batalkan, Dispatch, Hapus/Pulihkan, ubah Channel) diaudit penuh.
- **`queue_job_events`** (tabel teknis append-only, UUID v7, tanpa soft delete): kronologi progres dan transisi siklus hidup per eksekusi job (burst-protected: maks 100 event/run dengan throttling progres ≥5% atau ≥2 detik).
- **`mail_sender_accounts`** (*BusinessModel*, UUID v7, audit, soft delete): profil pengirim email keluar yang dapat ditautkan ke `users.id`, memakai SMTP global atau kredensial SMTP khusus (`smtp_password` terenkripsi, otomatis disamarkan `[REDACTED]` di audit, dan diverifikasi dekripsinya pada restore drill `LocalBackup::verify()`), `purposes` pemetaan otomatis, serta `is_default` eksklusif.

## 3. Cara Menambah Antrean / Job Baru

Turunkan Job dari `App\Jobs\ManagedJob` dan panggil `parent::__construct()` di akhir constructor:

```php
<?php

namespace App\Jobs\Export;

use App\Jobs\ManagedJob;
use App\Models\QueueChannel;

class ExportReportJob extends ManagedJob
{
    public function __construct(public string $reportId)
    {
        parent::__construct();
    }

    public function queueChannelCode(): string
    {
        return QueueChannel::CODE_SYSTEM; // atau kode channel kustom di queue_channels
    }

    public function displayTitle(): string
    {
        return 'Ekspor Laporan '.$this->reportId;
    }

    public function safePayloadSummary(): array
    {
        return ['report_id' => $this->reportId];
    }

    public function handle(): void
    {
        $items = ['header', 'rows', 'summary'];
        foreach ($items as $i => $part) {
            $this->checkCancellation(); // hormati tombol Batalkan dari admin
            $this->advanceProgress($i + 1, count($items), "Memproses {$part}…");
        }

        $this->setResultSummary(['exported_parts' => count($items)]);
    }
}
```

Job Laravel biasa (`ShouldQueue`) yang tidak menurunkan `ManagedJob` tetap dilacak otomatis oleh `QueueTracker` (status `queued → processing → completed/retrying/failed` dan durasi).

## 4. Keamanan, Sanitasi, & Fail-Safe

- **`QueuePayloadSanitizer`** memakai aturan redaksi `ErrorSanitizer`: menyamarkan password, SMTP password, token WhatsApp, server/client key Payment Gateway, bearer/cookie/CSRF token, OTP, recovery code, DSN berkredensial, path absolut server, dan argumen stack trace menjadi `[REDACTED]`, serta menyamarkan ringkasan email/nomor HP (`cl***@domain`, `+628****890`).
- **`QueueTracker`** dilengkapi anti-recursion guard (`$tracking`) dan `try/catch` total sehingga gangguan tabel pemantauan tidak pernah mematahkan eksekusi job utama.
- **Pembatalan kooperatif:** pembatalan pada job `queued`/`retrying` langsung menghapus baris di tabel `jobs`; pada job `processing`, sistem menyetel `is_cancellation_requested = true` sehingga `$this->checkCancellation()` menghentikan job secara bersih sebagai `cancelled` tanpa mencatat error palsu di Log Error.

## 5. Pengoperasian & Retensi Manual

```bash
# Jalankan 1 putaran worker prioritas (otomatis dipanggil tiap menit oleh scheduler)
php artisan gavreka:queue-tick

# Atau jalankan dedicated worker pada VPS / lokal dev
php artisan queue:work database --queue=payment,email,whatsapp,backup,default --tries=3

# Pratinjau kandidat retensi antrean (default: completed/cancelled lebih tua dari queue_retention_days)
php artisan gavreka:prune-queues

# Eksekusi pembersihan permanen (tidak pernah menghapus antrean aktif)
php artisan gavreka:prune-queues --force

# Sertakan riwayat antrean gagal yang melewati batas hari retensi
php artisan gavreka:prune-queues --force --include-failed
```

## 6. Batas Operasional

- Pada shared hosting tanpa daemon worker permanen, antrean diproses per putaran cron (`gavreka:queue-tick`, maks ~45 detik per menit). Untuk volume sangat tinggi atau latensi sub-detik, aktifkan dedicated `php artisan queue:work` di VPS/Supervisor.
- Sakelar **Kirim email keluar melalui Antrean Email (`queue_async_mail`)** kini **aktif secara bawaan** agar seluruh email & WhatsApp keluar melalui antrean; pastikan `php artisan schedule:run` (`gavreka:queue-tick`) atau `php artisan queue:work` aktif di server produksi, atau gunakan tombol **Proses Antrean** di `/admin/queues`.
- Untuk keamanan, job yang membawa kode OTP verifikasi atau tautan aktivasi sekali pakai (`KIND_ACCOUNT_VERIFICATION`, `KIND_CLIENT_INVITATION`, `PURPOSE_VERIFICATION_OTP`) tidak menyimpan `retry_spec` maupun menyalin isi kode/tautan ke `payload_summary`.
- Pengiriman email SMTP nyata dan WhatsApp gateway nyata sampai perangkat tujuan memerlukan kredensial produksi di **Pengaturan → Email & Notifikasi**.
