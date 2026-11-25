# Indeks Master Prompt Implementasi: Manajemen Proyek Klien & Portal Buyer Gavreka (Fase 1–6)

**Tanggal disusun:** 25 November 2026  
**Spesifikasi sumber:** [`docs/CLIENT-PROJECTS.md`](../CLIENT-PROJECTS.md) *(seluruh keputusan pemilik `K1`–`K15` telah terkunci).*

---

## Cara Menggunakan Prompt per Fase

Agar pengerjaan tetap bersih, terkendali, terverifikasi penuh, dan tidak melebihi batas konteks agen coding, implementasi dipecah menjadi **6 fase berurutan**. Jalankan **satu fase per sesi** (atau lanjutkan ke fase berikutnya hanya setelah seluruh test, Pint, build, dan commit fase sebelumnya dinyatakan lulus):

| Urutan | Fase | Prompt Mandiri Siap Salin | Prasyarat | Hasil Utama |
|---|---|---|---|---|
| **1** | **Fase 1 — Fondasi, Subdomain, Master Status, RBAC & Storage Privat** | [`client-projects/FASE-1-FONDASI-RBAC-SUBDOMAIN.md`](client-projects/FASE-1-FONDASI-RBAC-SUBDOMAIN.md) | Branch kerja baru bersih dari HEAD terkini | Dual-routing `gavreka.id`/`admin`/`client`, 5 master status non-ENUM, permission & preset role baru, disk `client_private` + backup, audit masking key/secret, tab pengaturan billing. |
| **2** | **Fase 2 — Buyer, Multi-PIC, Invite-Only & Portal Buyer (UI Admin `gs.POS`)** | [`client-projects/FASE-2-BUYER-INVITE-PORTAL-UI.md`](client-projects/FASE-2-BUYER-INVITE-PORTAL-UI.md) | Fase 1 lulus & ter-commit | Direktori Buyer, multi-PIC `buyer_handlers`, alur undangan token SHA-256 (+ fallback salin link bila SMTP off), & Panel Filament kedua `ClientPanelProvider` dengan UI seragam Admin `gs.POS`. |
| **3** | **Fase 3 — Proyek Klien, Estimasi/RAB, Addendum & Isolasi 3-Arah** | [`client-projects/FASE-3-PROYEK-ESTIMASI-ISOLASI.md`](client-projects/FASE-3-PROYEK-ESTIMASI-ISOLASI.md) | Fase 2 lulus & ter-commit | Proyek Klien, RAB, addendum, state machine workflow, isolasi Admin solo / 1 PIC / multi-PIC Developer / Admin kolaborator / Buyer anti-IDOR, workspace proyek Admin & Portal Buyer. |
| **4** | **Fase 4 — Progres 3-Lapis, Check Progres, Revisi, Komentar & Berkas Privat** | [`client-projects/FASE-4-PROGRES-CHECKLIST-KOMENTAR.md`](client-projects/FASE-4-PROGRES-CHECKLIST-KOMENTAR.md) | Fase 3 lulus & ter-commit | Milestone, check progres & sign-off buyer, persentase otomatis, timeline update, komentar inline buyer vs box catatan internal anti-bocor, putaran revisi, `ClientAttachmentController` privat. |
| **5** | **Fase 5 — Multiple Payment Gateway (Sandbox/Production + Panduan Setting) & Pembayaran Bertahap** | [`client-projects/FASE-5-PAYMENT-GATEWAY-MULTI-TERMIN.md`](client-projects/FASE-5-PAYMENT-GATEWAY-MULTI-TERMIN.md) | Fase 4 lulus & ter-commit | Resource Payment Gateway (bisa > 1 via select provider, form terpisah Sandbox & Production, kredensial terenkripsi, panduan cara setting dinamis bilingual per provider, uji koneksi, webhook signature), termin bertahap, checkout multi-gateway, transfer manual + verifikasi, cetak Invoice & Kwitansi. |
| **6** | **Fase 6 — Review Buyer, 18 Notifikasi, Scheduler, Widget Beranda & QA Akhir** | [`client-projects/FASE-6-REVIEW-NOTIFIKASI-SCHEDULER-QA.md`](client-projects/FASE-6-REVIEW-NOTIFIKASI-SCHEDULER-QA.md) | Fase 5 lulus & ter-commit | Review & penilaian buyer (consent & moderasi), 18 event notifikasi (`mail/layout.blade.php` + In-App + routing anti-spam multi-PIC), scheduler `gavreka:client-project-tick`, widget Beranda Admin, QA browser 4 viewport ID/EN, & pembaruan `SPEC.md`/`PROGRESS.md`. |

---

## Ringkasan Aturan Global Berlaku di Semua Fase (`AGENTS.md`)

1. **Test in-memory wajib:** Selalu hapus `bootstrap/cache/config.php` sebelum `php artisan test`. Jangan pernah menyentuh `database/database.sqlite` saat testing atau QA browser.
2. **Migrasi instalasi menunggu persetujuan:** Jalankan migrasi pada database instalasi **hanya** setelah pemilik menyetujui dan backup `php artisan gavreka:backup` terverifikasi lulus.
3. **Verifikasi wajib di akhir setiap fase:**
   ```bash
   rm -f bootstrap/cache/config.php
   composer validate --strict
   vendor/bin/pint --test
   php artisan test
   npm run test:ui
   npm run build
   git diff --check
   ```
4. **Dilarang:** `migrate:fresh`, `db:wipe`, mengganti `APP_KEY`, `git push`, deploy, mengubah DNS, menambahkan Owner bypass global, mencatat secret/key/token di audit atau log, atau mengunggah SVG.
