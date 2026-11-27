# Sistem Pencatatan & Pelacakan Log Error Gavreka

Dokumen ini menjelaskan arsitektur, aturan keamanan, klasifikasi tingkat keparahan, mesin rekomendasi perbaikan (`ErrorAdvisor`), dan prosedur operasional fitur **Log Error** di Gavreka.

## 1. Tujuan & Keputusan Desain (K1–K6)

1. **Cakupan pencatatan (K1):** Menangkap unhandled exception (HTTP 5xx & runtime), anomali akses/keamanan HTTP (`403`, `405`, `419`, `429`), log level `warning` ke atas (`MessageLogged`), serta kegagalan operasional penting (SMTP balasan kontak & `gavreka:backup`). `ValidationException`, `AuthenticationException`, dan 404 publik dikecualikan secara bawaan agar log tetap fokus (pencatatan 404 dapat diaktifkan sementara di **Pengaturan → Pelacakan log error**).
2. **Deduplikasi & riwayat kejadian (K2):** Error dengan `fingerprint` SHA-256 yang sama (menormalisasi UUID, timestamp, IP, email, angka dinamis) digabungkan menjadi satu entri rekap di `system_error_logs` sambil menghitung `occurrence_count`, menyimpan `first_occurred_at`/`last_occurred_at`, dan mencatat kronologi kejadian individual pada tabel append-only `system_error_occurrences` (burst-protected: maks 10 kejadian/menit & maks 100 baris riwayat tersimpan per error log).
3. **Auto-reopen saat regresi (K3):** Bila error yang sudah berstatus `resolved` muncul kembali, sistem otomatis membukanya kembali ke status `open`, menandai `is_regressed = true`, menambah `reopened_count`, mencatat audit `error_reopened_on_recurrence`, dan mengirim notifikasi regresi.
4. **RBAC granular tanpa bypass Owner (K4):** Enam permission baru (`error_logs.{view,update,resolve,delete,restore,force_delete}`) terdaftar di `PermissionCatalog`, migrasi `2026_11_27_100002_add_error_log_permissions`, dan `AccessSeeder`. `Owner` memperoleh semua; `Admin` memperoleh semua kecuali `force_delete`; role lain tidak memiliki akses bawaan.
5. **Notifikasi error prioritas tinggi (K5):** Error baru/regresi bertingkat `critical`/`emergency` mengirim notifikasi lonceng In-App `/admin` ke pengguna aktif berizin `error_logs.view` dengan cooldown 15 menit per fingerprint. Alert email bilingual (`SystemErrorAlertMail`) bersifat opsional (bawaan mati di Pengaturan, aktif hanya jika SMTP terkonfigurasi) dan **tidak pernah** menyertakan stack trace atau payload.
6. **Rekomendasi perbaikan lokal (K6):** `ErrorAdvisor` adalah engine diagnostik deterministik 100% lokal (18 aturan bilingual ID/EN) tanpa mengirim stack trace atau data aplikasi ke API eksternal.

## 2. Struktur Tabel

- **`error_severities`** (*BusinessModel*, master non-ENUM, kode inti terkunci): `emergency` (500), `critical` (400), `error` (300), `warning` (200), `notice` (100).
- **`error_statuses`** (*BusinessModel*, master non-ENUM, kode inti terkunci): `open` (aktif), `investigating` (aktif), `resolved` (tutup), `ignored` (tutup).
- **`system_error_logs`** (*BusinessModel*): entri rekap ter-deduplikasi per fingerprint dengan kode referensi unik (`ERR-YYYYMMDD-XXXXXX`), severity, status, frekuensi, waktu pertama/terakhir UTC, konteks tersanitasi, IP terenkripsi + `ip_hash`, saran perbaikan, penanggung jawab (`assigned_to`), dan catatan resolusi (`resolved_by`, `resolved_at`, `resolution_notes`). Pencatatan otomatis memakai `saveQuietly()` agar tidak membanjiri `activity_log`; mutasi workflow oleh admin diaudit penuh.
- **`system_error_occurrences`** (tabel teknis append-only, UUID v7, tanpa soft delete/audit kolom): kronologi per kejadian.

## 3. Keamanan, Redaksi Rahasia, & Fail-Safe

- **`ErrorSanitizer`** menyamarkan semua field sensitif (`password`, `token`, `secret`, `recovery`, `two_factor`, `server_key`, `client_key`, `api_key`, `private_key`, `authorization`, `cookie`, `csrf`, `signature`, `turnstile`, `app_key`, DSN `scheme://user:pass@`, serta `Bearer`/`Basic` token) menjadi `[REDACTED]`, menormalisasi path absolut ke path relatif `base_path()`, dan **tidak pernah** menyimpan argumen fungsi pada stack trace.
- IP disimpan terenkripsi (`encrypted` cast) dan diverifikasi dekripsinya pada restore drill `LocalBackup::verify()`, serta dapat dicari lewat HMAC `ip_hash`.
- **`ErrorRecorder`** dilengkapi anti-recursion guard (`$recording`), deduplikasi `WeakMap` agar `reportable()` dan `MessageLogged` tidak mencatat ganda, serta `try/catch` total sehingga gangguan database tidak pernah memicu error berantai atau merusak halaman error publik (`PublicError`).

## 4. Pengoperasian & Retensi Manual

Sesuai `docs/SPEC.md`, retensi tidak pernah berjalan otomatis lewat cron. Gunakan CLI:

```bash
# Pratinjau kandidat log error (default hanya status selesai/diabaikan/Sampah yang melewati hari retensi)
php artisan gavreka:prune-error-logs

# Eksekusi pembersihan permanen
php artisan gavreka:prune-error-logs --force

# Sertakan log error aktif yang sudah melewati batas hari retensi
php artisan gavreka:prune-error-logs --force --include-open
```

## 5. Batas Operasional

- Alert email untuk error kritis/darurat baru dapat terverifikasi sampai inbox nyata setelah SMTP produksi dikonfigurasi di **Pengaturan → Email & Notifikasi**.
- Fatal crash PHP di luar runtime Laravel (mis. segfault atau batas memori OS sebelum handler berjalan) tetap memerlukan pemantauan log PHP/web server hosting.
