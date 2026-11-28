# Spesifikasi Gavreka

## Identitas dan tujuan

Brand mandiri Gavreka; repository `gs-gavreka`. `gagans.id` terpisah untuk portofolio pribadi. Situs ini menampilkan tulisan, tentang, karya/proyek, dan kontributor. Nama legal PT maupun domain Gavreka belum dipesan atau diverifikasi melalui AHU/registrar/merek.

## Bahasa

Indonesia bawaan, Inggris tersedia. Dashboard mengikuti preferensi pengguna. URL publik `/id` dan `/en`. Konten tidak wajib memiliki dua terjemahan. Versi yang belum terbit tidak ditampilkan atau dialihkan diam-diam ke bahasa lain. Master kategori/tag/status memiliki label per bahasa.

## Konten dan proyek

Satu kategori utama per konten. Kategori blog/proyek terpisah berdasarkan jenis. Banyak tag bersama. Proyek memiliki cover, galeri, teknologi, demo/repository URL, status pengerjaan, dan anggota tim. Versi bahasa menyimpan judul, slug, ringkasan, Markdown, SEO, status, catatan review, dan tanggal penerbitan.

## Workflow

Master bawaan: `draft`, `in_review`, `needs_revision`, `scheduled`, `published`, `archived`. Ini data tabel, bukan ENUM database. Status inti tidak boleh dihapus/nonaktif/diubah kodenya; label, deskripsi, warna, urutan dapat dikelola. Status tambahan memerlukan transisi yang diatur pengelola.

Draft → Review → Revisi/Published/Scheduled. Pengguna berizin publish dapat langsung menerbitkan atau menjadwalkan dari Draft. Scheduled → Draft untuk membatalkan atau Published untuk menerbitkan sekarang. Published → Archived/Draft. Archived → Draft/Published.

Hanya kode inti `published` dengan `published_at <= now UTC` dan parent aktif yang tampil publik. Status tambahan tidak otomatis tampil publik. Scheduled tidak terlihat publik dan diproses cron setiap menit. Jadwal ditampilkan dalam zona waktu situs, disimpan UTC. Perubahan waktu jadwal harus tetap di masa depan dan memerlukan izin publish.

## Hak akses

Permission berdasarkan tindakan, bukan pemeriksaan nama role langsung untuk akses fitur. Role preset dirangkai dari permission. Owner menerima semua permission awal. Admin mengelola operasional tetapi tidak akun/role/keamanan kritis/hapus permanen. Editor melihat semua tulisan/proyek, menangani review dan penerbitan. Writer/Project Contributor/Creator dibatasi ke karya sendiri atau keanggotaan proyek.

Nama Role Owner dipertahankan dan tidak dapat dihapus. Tidak ada pendaftaran publik atau default password. SMTP dan 2FA dipisahkan permission-nya. Tema global diatur pengelola; mode light/dark dapat dipilih tiap pengguna lewat kontrol Filament.

## Penghapusan dan audit

Business records menggunakan soft delete. Sampah tersedia lewat filter tabel. Restore konten mengembalikan versinya ke Draft; tidak otomatis membuka konten lama ke publik. Hapus permanen hanya dari Sampah, dengan permission `*.force_delete` dan konfirmasi. Master yang dipakai atau status inti dilindungi. Referensi ke konten pengguna mencegah penghapusan fisik pengguna pemiliknya.

Audit berisi pelaku (nama snapshot), waktu, modul/ID, jenis aktivitas, locale, before/after, dan changed_fields. Teks dibandingkan per baris; field yang sama disembunyikan bawaan dan dapat ditampilkan. Perubahan tag, anggota proyek, role dan permission dicatat melalui audit relasi. Rahasia disamarkan, bahkan pada event perubahan. Audit tidak dapat diedit dari UI.

## Pengaturan

Identitas, tagline dan hero bilingual, kontak/sosial, logo/favicon, tema admin dan publik terpisah, preview/reset warna, zona waktu, item per halaman, ukuran media, SEO/Open Graph/indexing, mode pemeliharaan/pesan bilingual, retensi operasional, SMTP/test email, database notification, kewajiban 2FA, Cloudflare Turnstile untuk login/kontak dengan sakelar terpisah dan key/hostname terkelola.

Pendaftaran selalu tertutup. Permission unggah menerima gambar JPEG/PNG/WebP. Tidak ada SVG unggahan dari pengguna; identitas SVG bawaan merupakan aset tepercaya dalam repository. Retensi tidak menjalankan purge otomatis. Backup memakai fasilitas hosting dan salinan terpisah; konfigurasinya menunggu akses hosting.

## Ruang lingkup rilis ini

Aplikasi lokal, CRUD, tema dan logo, workflow, schedule, audit, serta test. Tidak mencakup deploy/DNS, pengajuan PT/merek/domain, API mobile, newsletter, revisi terjadwal untuk konten yang sudah terbit, atau sistem multi-tenant per organisasi.

## Tambahan yang disetujui — November 2026

Istilah tampilan Tulisan menjadi Artikel, tanpa mengganti URL blog/model/CMS. Histori kunjungan dan statistik artikel/proyek hanya tersedia di admin. IP terenkripsi, GeoIP lokal opsional (fallback belum tersedia), pengunjung unik berupa perkiraan IP/browser, bot ditandai dan dikecualikan dari total baca. Retensi default 90 hari diterapkan manual, total baca konten dipertahankan. Form kontak memiliki antispam berlapis; error HTML menggunakan identitas Gavreka bilingual. Definisi dan batas tercantum pada `docs/VISITOR-ANALYTICS.md`.

Cloudflare Turnstile opsional: verifikasi server wajib saat aktif, key privat terenkripsi/tidak diaudit, izin settings.security.update, rate limit dan MFA tetap berlaku. Kedua sakelar bawaan mati. Konfigurasi dan batas verifikasi: `docs/TURNSTILE.md`.

## Perangkat editorial (8 November 2026)

Artikel/proyek menyediakan salinan teks privat terenkripsi, perlindungan konflik editor, preview tersimpan berizin, alias slug per bahasa, serta snapshot teks dan pemulihan sebagai Draft. Pesan kontak menyediakan status tindak lanjut dari master, penanggung jawab berizin, catatan internal, filter, dan notifikasi admin setelah commit. Detail cakupan, alur, dan batas di [EDITORIAL-TOOLS.md](EDITORIAL-TOOLS.md).

## Tindak lanjut audit (22 November 2026)

- Transisi ke `published`/`scheduled` selalu memerlukan `publication.publish`, apa pun permission baris transisinya; form dan model transisi menolak kombinasi lain.
- `first_published_at` (UTC) menyimpan tanggal terbit pertama dan dipertahankan saat diarsipkan/terbit ulang atau dipulihkan dari Sampah. Tanggal publik dan urutan daftar memakai `first_published_at`, visibilitas tetap `published` + `published_at <= now UTC` + parent aktif. Cron memakai `scheduled_at` sebagai `published_at` bila diproses ≤ 60 menit setelah jadwal; lewat dari itu memakai waktu proses.
- Slug unik per bahasa hanya di antara terjemahan aktif. Terjemahan di Sampah atau dengan parent di Sampah melepas slug-nya; saat dipulihkan, slug yang sudah dipakai diberi akhiran `-2`, `-3`, dst. dan dicatat audit `slug_renamed_on_restore` tanpa membuat alias. Alias milik konten lain tetap tidak dapat diambil.
- Hapus permanen pengguna diblokir selama masih direferensikan: konten sebagai penulis, media, keanggotaan proyek, penanggung jawab pesan, riwayat versi, atau kolom audit `created_by/updated_by/deleted_by` pada tabel bisnis. Akun seperti itu dinonaktifkan. Salinan kerja privat (`editor_drafts`) ikut terhapus.
- Role Owner hanya dapat diberi/dicabut oleh pemegang Owner; role lain hanya oleh pengguna yang memiliki seluruh permission role tersebut. Owner aktif terakhir tidak dapat dinonaktifkan, dihapus, atau kehilangan role.
- Master yang dipakai (tag, kategori, status) dilindungi dari soft delete maupun hapus permanen; status kontak inti `new/in_progress/resolved` tidak dapat dihapus atau diubah kodenya.
- Profil kontributor publik hanya untuk akun aktif yang memiliki artikel/proyek terbit (penulis atau anggota) pada bahasa tersebut; selain itu 404 dan nama tampil tanpa tautan.
- SEO publik: Open Graph/Twitter, JSON-LD Organization/WebSite/BlogPosting/CreativeWork/BreadcrumbList, `hreflang` + `x-default` ke bahasa bawaan, sitemap dengan `lastmod`, alternatif bahasa, tag dan penulis berkonten terbit; sitemap kosong bila indexing dimatikan.
- Feed RSS per bahasa `/{locale}/feed.xml` (20 artikel terbit terbaru) dan pencarian `/{locale}/search` atas judul/ringkasan/isi artikel dan proyek terbit (minimal 2 karakter, throttle 30/menit, `noindex`).
- Retensi Sampah dan audit diterapkan manual: `gavreka:prune-trash` dan `gavreka:prune-audit` (pratinjau bawaan, `--force` untuk eksekusi, 0 hari = nonaktif), tidak dijadwalkan.

## Backlog admin (23 November 2026)

Keputusan pemilik K1–K6 mengikuti rekomendasi:

- **Halaman kustom (K1, K2):** halaman dapat diakses `/{locale}/{slug}` (slug per bahasa, unik di antara terjemahan aktif, daftar slug terlarang untuk route lain). Terjemahan halaman memakai workflow publikasi yang sama dengan artikel/proyek; halaman lama dimigrasikan sebagai Published dengan slug = kode. URL lewat kode atau slug bahasa lain dialihkan 301 ke slug terkini. Halaman sistem `about`/`privacy` tidak dapat dihapus atau diganti kodenya. Pencarian global tetap hanya artikel dan proyek.
- **SEO halaman:** judul/deskripsi SEO per terjemahan dan gambar share per halaman, fallback ke pengaturan situs.
- **Alias slug:** alias dapat dilepas dari editor artikel/proyek oleh pemegang izin edit + `publication.publish`, dengan audit `slug_alias_released`.
- **Status pesan kontak:** master terkelola (label, warna, urutan, aktif) dengan izin `statuses.*`; kode inti terkunci dan selalu aktif.
- **Operasional (K6):** halaman baca saja dengan izin baru `operations.view` (Owner, Admin); tanpa tombol backup/prune/migrasi.
- **Matriks permission:** baca saja dengan izin `access.view`. **Terjadwal:** antrean lintas artikel/proyek mengikuti kepemilikan.
- **Navigasi:** header dan footer "Jelajahi" dikelola dengan izin `pages.*` (rute bawaan, halaman kustom, URL http/https). Tautan halaman hanya tampil pada bahasa yang terbit. Kolom footer "Terhubung" tetap dari pengaturan kontak/sosial.
- **Unggulan (K3):** proyek dan artikel, urutan 1–3 per jenis, memerlukan `publication.publish`; beranda memakai unggulan yang terbit pada bahasa itu, fallback ke terbaru.
- **Teks alternatif:** cover dan galeri per bahasa, fallback ke judul.
- **Pustaka media (K5):** cover/galeri dapat dipilih dari Media yang boleh dilihat pengguna; media yang masih dipakai konten (termasuk di Sampah) tidak dapat dihapus.
- **Balas pesan (K4):** izin baru `messages.reply` (Owner, Admin); dikirim lewat SMTP pengaturan dengan pengirim `mail_from_address` dan reply-to `contact_email`; riwayat balasan disimpan. Tanpa SMTP, aksi nonaktif. Status pesan tidak berubah otomatis.

## Redesign website publik enterprise (22 November 2026)

Keputusan pemilik K1–K4 mengikuti rekomendasi ([prompt](prompts/PUBLIC-UI-ENTERPRISE-2026-11-22.md)):

- **Video (K1):** kolom opsional `video_url` per proyek dan baris Markdown yang hanya berisi tautan YouTube/Vimeo menjadi kartu video. Hanya host YouTube/Vimeo dengan ID valid; URL embed dibangun ulang server (youtube-nocookie, Vimeo `dnt=1`). Tidak ada request ke penyedia sebelum pengunjung menekan Putar. Halaman privasi menjelaskan video tersemat. Unggah file video tidak didukung.
- **Beranda (K2):** bila konten unggulan kurang dari 3 per jenis, slot sisa diisi konten terbit terbaru di bahasa itu, unggulan tetap di depan, tanpa duplikat.
- **Pencarian (K3):** filter jenis Semua / Artikel / Proyek dengan jumlah per jenis; nilai `type` lain diabaikan.
- **Mode gelap (K4):** belum; token semantik disiapkan.
- Artikel menampilkan maksimal tiga artikel terkait (kategori sama dulu, lalu terbaru), hanya yang terbit pada bahasa yang sama.
- Warna publik wajib menjaga kontras teks putih ≥ 4,5:1; nilai tersimpan yang tidak terbaca diganti tampilan bawaan tanpa mengubah data.
- Form publik tidak memakai validasi bawaan browser; server tetap sumber kebenaran.

## Manajemen Proyek Klien & Portal Buyer (25–26 November 2026)

Detail arsitektur dan keputusan desain lengkap tercantum pada [CLIENT-PROJECTS.md](CLIENT-PROJECTS.md). Ringkasan aturan bisnis yang diterapkan pada Fase 1–6:

- **Isolasi Publik & Dual-Routing (`K14`):** Seluruh data buyer, proyek klien, estimasi, progres, lampiran, pembayaran, dan review tidak pernah muncul di website publik (`/{locale}/...`), sitemap, feed RSS, profil kontributor, maupun pencarian publik. Panel `/admin` dan Portal Buyer `/client` mendukung routing subdomain terpisah opsional (`admin.gavreka.id` dan `client.gavreka.id`) dengan fallback path lokal; tautan CTA notifikasi otomatis menyesuaikan host panel masing-masing.
- **RBAC & Isolasi 3-Arah:** 43 permission baru di `PermissionCatalog` dan 4 role preset (`Account / Lead PIC`, `Project Developer`, `Finance / Billing`, `Buyer`). Akses diperiksa di server tanpa bypass global Owner: (1) Buyer hanya melihat proyek miliknya; (2) Account/Lead PIC dan Project Developer hanya melihat proyek tempat mereka ditugaskan (Developer tidak pernah melihat nominal finansial, estimasi biaya, tagihan, atau pembayaran); (3) Admin/Owner dengan `client_projects.collaborate_all` dapat membantu proyek tim lain secara transparan dengan indikator *Mode Kolaborasi Aktif*, jejak audit, dan CC notifikasi otomatis ke Lead PIC.
- **Buyer, Multi-PIC, & Undangan Aman:** Profil buyer memiliki penugasan tim multi-PIC (`lead`/`member`). Aktivasi akun buyer menggunakan token acak 64 karakter yang hanya disimpan sebagai hash SHA-256 dengan masa berlaku konfigurabel; penebusan ulang, token kedaluwarsa, atau token dicabut ditolak dan diaudit.
- **Siklus Hidup Proyek, Estimasi, & Addendum:** Status proyek, undangan, pembayaran, dan transaksi gateway berasal dari master database (bukan ENUM) dengan kode inti terkunci. Proyek berjalan melalui `draft` → `awaiting_estimation_approval` → `active` / `in_revision` / `on_hold` → `completed` / `cancelled`. Perubahan ruang lingkup pasca-persetujuan menggunakan alur addendum dengan persetujuan eksplisit buyer.
- **Progres, Checklist, Komentar, Revisi, & Lampiran Privat:** Update progres, item checklist interaktif, permintaan revisi buyer, dan komentar berutas mendukung unggahan file privat pada disk `client_private` (`storage/app/private/client-projects`) yang disajikan hanya lewat endpoint berotorisasi. Catatan internal tim (`is_internal = true`) dipisahkan ketat dan tidak pernah diekspos ke Portal Buyer.
- **Multiple Payment Gateway & Penagihan:** Mendukung Midtrans, Xendit, Duitku, TriPay, serta Transfer Bank Manual dengan kredensial **Sandbox** dan **Production** terpisah & terenkripsi, panduan setup interaktif + salin URL webhook di `/admin`. Transaksi gateway memverifikasi tanda tangan kriptografis webhook, idempotensi event (`payment_webhook_logs`), dan mencegah double-payment per termin. Pembayaran manual mendukung unggah bukti transfer + verifikasi/penolakan admin. Invoice dan kwitansi tersedia dalam format HTML siap cetak.
- **Review & Penilaian Buyer (`K11`):** Setelah proyek `completed`, buyer dapat mengirim rating keseluruhan 1–5, empat sub-kriteria (kualitas, komunikasi, ketepatan waktu, transparansi), ulasan publik, masukan privat internal (*tidak pernah tampil publik*), serta persetujuan publikasi eksplisit (`allow_public_display`). Moderasi `is_approved_for_public` ditolak keras di server bila buyer tidak memberi consent; saat disetujui, review otomatis terkunci (`locked_at`) bagi buyer dan hanya dapat dibuka kuncinya oleh pengguna berizin `client_reviews.moderate`.
- **Notifikasi Multikanal (18 Event) & Scheduler Otomatis:** `ClientNotifier` mengirim notifikasi database In-App (lonceng `/admin` & `/client`) dan email bilingual HTML/plain-text (`resources/views/mail/layout.blade.php`) sesuai locale tiap penerima, dengan anti-self-notify, isolasi finansial (tidak ke Developer), routing komentar multi-PIC, CC kolaborasi Admin → Lead PIC, serta pencatatan jujur status SMTP (`sent`/`failed`/`unavailable`) pada tabel append-only `client_notification_logs` tanpa menyimpan alamat email/token/rahasia. Command `gavreka:client-project-tick` (terdaftar tiap 5 menit di `routes/console.php`, tanpa daemon baru) kedaluwarsakan undangan/transaksi gateway, menandai termin `overdue`, mengirim pengingat jatuh tempo idempoten (H-3/H-0/H+1/H+7 via `dedupe_key`), dan menulis heartbeat ke `OperationalHealth`.
- **Beranda Admin & Retensi:** Metrik Proyek Klien di Beranda `/admin` mengikuti scope permission/kepemilikan dan memisahkan omzet terbayar **Production/Manual** dari transaksi **Sandbox**. `UserReferences`, `Retention`, dan `LocalBackup` mencakup seluruh tabel proyek klien dan berkas `client_private`.

## Pelacakan & Rekap Log Error Sistem (27 November 2026)

Detail lengkap tercantum di [ERROR-TRACKING.md](ERROR-TRACKING.md). Ringkasan aturan bisnis (`K1`–`K6` mengikuti rekomendasi):

- **Master Non-ENUM & Deduplikasi (`K1`, `K2`, `K3`):** Tingkat keparahan (`error_severities`: `emergency`, `critical`, `error`, `warning`, `notice`) dan status penyelesaian (`error_statuses`: `open`, `investigating`, `resolved`, `ignored`) disimpan sebagai master database berkode inti terkunci. Error dikelompokkan berdasarkan `fingerprint` SHA-256 pada `system_error_logs` (`BusinessModel`) beserta riwayat kejadian individual burst-protected pada tabel append-only `system_error_occurrences`. Error `resolved` yang muncul kembali otomatis terbuka kembali (`open`, `is_regressed = true`) dan diaudit `error_reopened_on_recurrence`. Validasi form biasa, `AuthenticationException`, dan 404 publik dikecualikan secara bawaan (404 dapat diaktifkan opsional di Pengaturan).
- **Redaksi Rahasia & Fail-Safe:** `ErrorSanitizer` menyamarkan password, token, cookie, header Authorization/CSRF, kredensial SMTP/Turnstile/WhatsApp/Payment Gateway, DSN, serta argumen stack trace; IP disimpan terenkripsi + `ip_hash` dan ikut diverifikasi pada restore drill `LocalBackup`. `ErrorRecorder` dilengkapi anti-recursion guard dan fail-safe penuh agar tidak pernah mematahkan respons error publik (`PublicError`).
- **Solusi Perbaikan Lokal (`K6`):** `ErrorAdvisor` menyediakan 18 aturan diagnostik deterministik bilingual (ID/EN) 100% lokal tanpa mengirim stack trace ke pihak ketiga.
- **RBAC, Notifikasi, Operasional, & Retensi (`K4`, `K5`):** Enam permission baru `error_logs.{view,update,resolve,delete,restore,force_delete}` (`Owner` semua, `Admin` tanpa `force_delete`) di `PermissionCatalog` & `AccessSeeder`. Menu `/admin/error-logs` menampilkan navigation badge dinamis, KPI, tab cepat, filter lengkap, halaman detail, dan aksi workflow teraudit. Error `critical`/`emergency` memicu notifikasi In-App ber-cooldown 15 menit (dan alert email opsional tanpa stack trace bila diaktifkan + SMTP siap). `OperationalHealth`, `DashboardMetrics`, `UserReferences`, `AuditPresentation`, dan perintah retensi manual `gavreka:prune-error-logs` terintegrasi penuh.

## Manajemen & Pemantauan Antrean / Queue Monitor (27 November 2026)

Detail lengkap tercantum di [QUEUE-MANAGEMENT.md](QUEUE-MANAGEMENT.md). Ringkasan aturan bisnis (`K1`–`K6` mengikuti rekomendasi):

- **Master Non-ENUM & Grup Antrean Extensible (`K1`):** Master channel `queue_channels` (`payment`, `email`, `whatsapp`, `backup`, `system` berkode inti terkunci, dapat ditambah channel baru lewat `/admin/queue-channels` di grup `Master Data`) dan master status `queue_statuses` (`queued`, `processing`, `retrying`, `completed`, `failed`, `cancelled`). Seluruh antrean dipantau dalam satu menu terpadu **Antrean** (`/admin/queues`, grup `Sistem`) dengan navigation badge dinamis, 4 kartu KPI, strip filter interaktif per channel, tab status persisten, progress bar visual, auto-refresh polling ringan saat aktif, dan halaman detail 2 kolom + kronologi langkah.
- **Laravel Jobs, Pelacakan Progres, Queue-First Outbound, & Pemilih Pengirim Email (`K2`, `K3`):** Base `ManagedJob` + trait `TracksQueueProgress` menyediakan pelaporan progres nyata (`0–100%`, item `processed/total`, langkah aktif), dukungan `Bus::batch`, dan pembatalan kooperatif (`checkCancellation`). `QueueTracker` melacak siklus hidup seluruh Laravel Jobs secara fail-safe pada `queue_job_runs` (`BusinessModel`) dan tabel kronologi append-only `queue_job_events` (burst-protected maks 100/run). Command `gavreka:queue-tick` (terdaftar tiap menit di `routes/console.php`, `--stop-when-empty`) ramah shared hosting tanpa daemon wajib sekaligus kompatibel dengan `php artisan queue:work` di VPS. Seluruh alur pengiriman keluar Email (`SiteSettings`, `ContactReplies`, `ClientInvitationService`, `ClientNotifier`, `AccountVerificationService`, `ErrorAlertNotifier`, dan aksi *Antrekan Email* di `/admin/queues`) serta WhatsApp (`SiteSettings`, `AccountVerificationService`, dan *Antrekan WhatsApp* di `/admin/queues`) **masuk ke Antrean terlebih dahulu secara bawaan** (`queue_async_mail` bawaan `true`), sementara notifikasi lonceng In-App tetap sinkron via `notifyNow()`. Menu **Pengirim Email** (`/admin/mail-senders`, `mail_sender_accounts` + `MailSenderResolver`) memungkinkan pengelolaan banyak profil pengirim (SMTP global atau SMTP khusus terenkripsi) yang ditautkan ke `User`, pemilihan pengirim/user secara langsung pada setiap form pengiriman email, serta pengaturan **Pemetaan Pengirim per Jenis Email** di **Pengaturan → Email** (`mail_sender_{general,contact_reply,client_project,billing,invitation,verification,error_alert}` + sakelar pengunci `mail_sender_strict` yang menegakkan pemetaan di server). Job nyata juga tersedia untuk `backup` (`RunLocalBackupJob`), `payment` (`ProcessPaymentFollowUpJob`), serta `system` (`RunOperationalHealthJob`, `ProcessBatchItemJob`).
- **RBAC, Keamanan Sanitasi, Log Error, & Retensi (`K4`, `K5`, `K6`):** Delapan permission `queues.{view,retry,cancel,dispatch,manage,delete,restore,force_delete}` (`Owner` semua, `Admin` tanpa `manage` & `force_delete`) di `PermissionCatalog` & `AccessSeeder` dengan `QueueJobRunPolicy`/`QueueChannelPolicy`. `QueuePayloadSanitizer` menyamarkan seluruh rahasia/token/password serta memasking ringkasan email/nomor HP; `retry_spec` tersimpan terenkripsi dan ikut diverifikasi pada restore drill `LocalBackup`. Kegagalan permanen otomatis tercatat ke `system_error_logs` (`source = 'queue'`, tautan dua arah) dan memicu notifikasi In-App ber-cooldown 15 menit. `OperationalHealth` (`queue_worker` + retensi), `DashboardMetrics::queues()`, `UserReferences`, `AuditPresentation`, dan CLI retensi manual `gavreka:prune-queues` terintegrasi penuh.
