<?php

return [
    'nav_label' => 'Log Error',
    'singular' => 'log error',
    'nav_badge_tooltip' => 'Jumlah error sistem yang belum diselesaikan',
    'open_detail' => 'Lihat detail error',
    'first_seen_tooltip' => 'Pertama terjadi: :time',
    'regressed_badge' => 'Terulang',
    'regressed_filter' => 'Terulang pasca-selesai (regresi)',
    'unassigned' => 'Belum ditugaskan',
    'guest_or_system' => 'Tamu / Sistem',
    'copied' => 'Tersalin',
    'invalid_assignee' => 'Penanggung jawab harus pengguna aktif yang valid.',
    'resolution_notes_placeholder' => 'Catat akar masalah, tindakan perbaikan yang dilakukan, atau alasan pengabaian…',
    'no_resolution_notes' => 'Belum ada catatan penyelesaian.',

    'trashed_banner_title' => 'Log error berada di Sampah',
    'trashed_banner_desc' => 'Dihapus sementara pada :time. Pulihkan untuk melanjutkan tindak lanjut atau hapus permanen bila tidak dibutuhkan.',
    'regressed_banner_title' => 'Error ini terulang kembali setelah sebelumnya ditandai selesai (Regresi)',
    'regressed_banner_desc' => 'Terbuka kembali :count kali (terakhir pada :time). Pastikan perbaikan sebelumnya mencakup seluruh jalur kode terkait.',

    'kpi' => [
        'unresolved' => 'Belum Selesai',
        'unresolved_meta' => 'Status Belum Selesai & Sedang Diselidiki',
        'regressed_meta' => ':count di antaranya terulang pasca-selesai',
        'high_impact' => 'Kritis & Darurat Aktif',
        'high_impact_meta' => 'Prioritas penanganan segera',
        'last_24h' => 'Terjadi 24 Jam Terakhir',
        'last_24h_meta' => 'Error baru atau berulang dalam 24 jam',
        'resolved_30d' => 'Terselesaikan (30 Hari)',
        'resolved_30d_meta' => 'Error berhasil ditangani 30 hari terakhir',
    ],

    'tabs' => [
        'all' => 'Semua',
        'unresolved' => 'Belum Selesai',
        'high_impact' => 'Kritis & Darurat',
        'regressed' => 'Terulang',
        'investigating' => 'Sedang Diselidiki',
        'resolved' => 'Terselesaikan',
        'ignored' => 'Diabaikan',
    ],

    'fields' => [
        'reference_code' => 'Kode Referensi',
        'severity' => 'Tingkat Error',
        'status' => 'Status',
        'error' => 'Error & Keterangan',
        'summary' => 'Ringkasan Error',
        'source' => 'Sumber',
        'category' => 'Kategori',
        'http_status' => 'Kode HTTP',
        'error_code' => 'Kode Error / SQL',
        'occurrence_count' => 'Frekuensi',
        'first_occurred_at' => 'Pertama Terjadi',
        'last_occurred_at' => 'Terakhir Terjadi',
        'reopened_count' => 'Terbuka Kembali',
        'request_method' => 'Metode',
        'request_url' => 'URL / Permintaan',
        'route_name' => 'Nama Route',
        'affected_user' => 'Pengguna Terkait',
        'user_agent' => 'Browser / User-Agent',
        'environment' => 'Lingkungan',
        'assigned_to' => 'Penanggung Jawab',
        'resolved_by' => 'Diselesaikan Oleh',
        'resolved_at' => 'Waktu Selesai',
        'resolution_notes' => 'Catatan Penyelesaian',
        'message_excerpt' => 'Ringkasan Pesan',
    ],

    'sources' => [
        'public' => 'Website Publik',
        'admin' => 'Panel Admin',
        'client' => 'Portal Buyer',
        'webhook' => 'Webhook',
        'cli' => 'CLI / Scheduler',
        'queue' => 'Antrean / Job',
        'mail' => 'Email / SMTP',
        'payment' => 'Pembayaran',
        'system' => 'Sistem',
    ],

    'categories' => [
        'database' => 'Database',
        'http' => 'HTTP & Routing',
        'auth' => 'Akses & Keamanan',
        'mail' => 'Email & SMTP',
        'payment' => 'Payment Gateway',
        'storage' => 'Storage & Berkas',
        'view' => 'Tampilan & Blade',
        'runtime' => 'PHP Runtime',
        'external' => 'Layanan Eksternal',
        'unknown' => 'Umum',
    ],

    'http_groups' => [
        '5xx' => 'Server Error (5xx)',
        '4xx' => 'Client / Akses (4xx)',
        'none' => 'Non-HTTP (CLI / Sistem)',
    ],

    'actions' => [
        'back_to_list' => 'Kembali ke Daftar',
        'resolve' => 'Tandai Selesai',
        'investigate' => 'Selidiki',
        'assign' => 'Tugaskan PIC',
        'ignore' => 'Abaikan',
        'reopen' => 'Buka Kembali',
        'more' => 'Lainnya',
        'copy_summary' => 'Salin Ringkasan',
        'copy_trace' => 'Salin Stack Trace',
        'load_more_occurrences' => 'Muat lebih banyak riwayat',
        'bulk_resolve' => 'Tandai Selesai Terpilih',
        'bulk_assign' => 'Tugaskan PIC Terpilih',
        'bulk_ignore' => 'Abaikan Terpilih',
    ],

    'modals' => [
        'resolve_heading' => 'Tandai Selesai — :code',
        'investigate_heading' => 'Mulai Penyelidikan — :code',
        'assign_heading' => 'Atur Penanggung Jawab — :code',
        'ignore_heading' => 'Abaikan Error — :code',
        'reopen_heading' => 'Buka Kembali Error — :code',
    ],

    'notices' => [
        'resolved' => 'Error ditandai selesai.',
        'investigating' => 'Status diubah menjadi Sedang Diselidiki.',
        'assigned' => 'Penanggung jawab error diperbarui.',
        'ignored' => 'Error ditandai sebagai Diabaikan.',
        'reopened' => 'Error dibuka kembali untuk ditindaklanjuti.',
        'bulk_resolved' => ':count log error ditandai selesai.',
        'bulk_assigned' => 'Penanggung jawab diperbarui untuk :count log error.',
        'bulk_ignored' => ':count log error ditandai diabaikan.',
    ],

    'message_heading' => 'Keterangan & Pesan Error',
    'message_desc' => 'Pesan asli yang telah disanitasi dari data rahasia dan path absolut server.',
    'stack_trace_heading' => 'Stack Trace',
    'stack_trace_desc' => 'Menampilkan :count frame teratas tanpa nilai argumen sensitif. Frame aplikasi ditandai badge APP.',
    'context_heading' => 'Konteks Permintaan & Payload Tersanitasi',
    'context_desc' => 'Header aman, input permintaan, dan parameter diagnostik; seluruh token/password otomatis disamarkan ([REDACTED]).',
    'timeline_heading' => 'Waktu & Metadata Error',
    'timezone_note' => 'Ditampilkan dalam zona waktu :zone (disimpan UTC).',
    'request_heading' => 'Konteks Permintaan & Lingkungan',
    'resolution_heading' => 'Status Penyelesaian & Tindak Lanjut',
    'occurrences_heading' => 'Riwayat Kemunculan',
    'occurrences_desc' => 'Menampilkan :shown dari :stored riwayat tersimpan (total tercatat :total kejadian).',
    'occurrences_empty' => 'Belum ada riwayat kemunculan individual.',

    'notify_critical_title' => 'Error :severity terdeteksi (:code)',
    'notify_regressed_title' => 'Error terulang pasca-selesai (:code · :severity)',
    'mail_eyebrow' => 'Peringatan Error Sistem · :severity',
    'mail_subject_critical' => '[:brand] Error :severity terdeteksi (:code)',
    'mail_subject_regressed' => '[:brand] Error terulang (:code · :severity)',
    'mail_heading_critical' => 'Error sistem terdeteksi (:code)',
    'mail_heading_regressed' => 'Error yang sempat selesai muncul kembali (:code)',
    'mail_intro' => 'Halo :name, sistem Gavreka mendeteksi error prioritas tinggi yang perlu segera ditinjau di Panel Admin.',
    'mail_security_note' => 'Demi keamanan, email ini tidak menyertakan stack trace mentah atau payload permintaan. Buka halaman detail di Panel Admin untuk melihat keterangan lengkap dan solusi perbaikan yang disarankan.',

    'suggestion_heading' => 'Solusi Perbaikan yang Disarankan',
    'suggestion_cause' => 'Kemungkinan Penyebab',
    'suggestion_steps' => 'Langkah Pemeriksaan & Perbaikan',
    'suggestion_verification' => 'Cara Verifikasi',
    'confidence' => [
        'high' => 'Keyakinan Tinggi',
        'medium' => 'Keyakinan Sedang',
        'low' => 'Panduan Triase',
    ],
    'related' => [
        'site_settings' => 'Buka Pengaturan Situs',
        'payment_gateways' => 'Buka Payment Gateway',
        'permission_matrix' => 'Buka Matriks Permission',
        'operations' => 'Buka Halaman Operasional',
    ],

    'suggestions' => [
        'db' => [
            'table_missing' => [
                'title' => 'Tabel database belum tersedia atau migrasi tertunda',
                'cause' => 'Query mencoba mengakses tabel/kolom yang belum ada pada skema database aktif (kemungkinan migrasi terbaru belum dijalankan).',
                'steps' => [
                    'Periksa status migrasi yang tertunda dengan perintah: php artisan migrate:status',
                    'Sebelum menjalankan migrasi pada instalasi aktif, buat backup terverifikasi terlebih dahulu: php artisan gavreka:backup',
                    'Jalankan migrasi aditif secara aman (JANGAN gunakan migrate:fresh atau db:wipe): php artisan migrate',
                    'Pastikan koneksi database pada .env mengarah ke file/host database yang benar.',
                ],
                'verification' => 'Jalankan php artisan gavreka:health dan pastikan pemeriksaan migrations berstatus OK, lalu uji ulang halaman/fitur terkait.',
            ],
            'locked' => [
                'title' => 'Konkurensi penulisan SQLite (Database Locked)',
                'cause' => 'Dua proses menulis ke file SQLite secara bersamaan (misalnya scheduler/backup bertumpuk dengan transaksi HTTP).',
                'steps' => [
                    'Periksa apakah ada cron/scheduler yang berjalan bersamaan dan pastikan semua jadwal memakai withoutOverlapping() di routes/console.php.',
                    'Pastikan mode WAL dan busy_timeout pada koneksi SQLite sudah memadai serta tidak ada proses PHP/Artisan yang menggantung.',
                    'Hindari menjalankan operasi berat (seperti ekspor besar) di dalam transaksi database yang terbuka terlalu lama.',
                ],
                'verification' => 'Pantau selama 15–30 menit apakah error di lokasi :location berhenti berulang pada jam sibuk/cron.',
            ],
            'constraint_unique' => [
                'title' => 'Duplikasi data pada kolom unik database',
                'cause' => 'Sistem mencoba menyimpan nilai yang sudah digunakan oleh data aktif lain (seperti slug terjemahan aktif, email, kode referensi, atau dedupe_key).',
                'steps' => [
                    'Inspeksi lokasi kode :location dan pesan error untuk mengidentifikasi nama kolom unik yang bertabrakan.',
                    'Pastikan validasi server (Form/Service) memeriksa keunikan data sebelum menyimpan dan tangani race condition dengan tepat.',
                    'Untuk slug konten, pastikan mekanisme TrashedSlugs (trashed_key) berjalan konsisten agar data di Sampah tidak memblokir slug baru.',
                ],
                'verification' => 'Ulangi skenario input yang sama dan pastikan sistem mengembalikan pesan validasi yang ramah tanpa melempar QueryException.',
            ],
            'constraint_foreign' => [
                'title' => 'Pelanggaran integritas relasi (Foreign Key)',
                'cause' => 'Data mencoba mereferensikan ID induk yang tidak ada/sudah terhapus, atau mencoba menghapus data induk yang masih direferensikan.',
                'steps' => [
                    'Periksa tabel dan kolom relasi pada pesan error di :location.',
                    'Pastikan guard penghapusan (seperti UserReferences, status terpakai, atau media terpakai) memeriksa seluruh relasi sebelum forceDelete.',
                    'Pastikan urutan penyimpanan parent-child dilakukan di dalam DB::transaction().',
                ],
                'verification' => 'Jalankan pemeriksaan integritas (PRAGMA foreign_key_check / backup restore drill) dan uji ulang alur simpan/hapus.',
            ],
            'connection_failed' => [
                'title' => 'Koneksi atau driver database gagal dijangkau',
                'cause' => 'Aplikasi tidak dapat membuka file database SQLite, ekstensi PDO tidak aktif, atau server database menolak koneksi.',
                'steps' => [
                    'Periksa konfigurasi DB_CONNECTION dan DB_DATABASE pada .env (pastikan cache config tidak usang: php artisan config:clear).',
                    'Untuk SQLite, pastikan file database ada, folder database/ memiliki izin tulis bagi user PHP, dan ekstensi php-sqlite3 aktif.',
                    'Cek kapasitas disk server agar file database dan jurnal WAL dapat ditulis.',
                ],
                'verification' => 'Jalankan php artisan gavreka:health dan pastikan check database bernilai OK.',
            ],
        ],
        'security' => [
            'decrypt_or_key' => [
                'title' => 'Kegagalan dekripsi data atau ketidakcocokan APP_KEY',
                'cause' => 'Payload terenkripsi (cookie sesi, pengaturan terenkripsi, atau kredensial gateway) rusak atau tidak cocok dengan APP_KEY yang aktif.',
                'steps' => [
                    'PERINGATAN: JANGAN mengganti APP_KEY pada instalasi yang sudah berjalan karena akan merusak akses data terenkripsi lainnya.',
                    'Jika hanya berasal dari cookie browser lama, bersihkan cache/cookie browser dan coba login ulang.',
                    'Jika terjadi pada kolom database terenkripsi (settings / payment_gateways / users), bandingkan APP_KEY dengan recovery.json pada backup terverifikasi terakhir.',
                ],
                'verification' => 'Jalankan php artisan gavreka:backup --verify=<folder-backup> untuk memastikan seluruh kolom terenkripsi dapat didekripsi normal.',
            ],
        ],
        'assets' => [
            'vite_manifest' => [
                'title' => 'Aset frontend Vite belum di-build (manifest.json hilang)',
                'cause' => 'File public/build/manifest.json tidak ditemukan atau belum diperbarui setelah perubahan CSS/JS.',
                'steps' => [
                    'Jalankan perintah build aset: npm run build',
                    'Pastikan file public/build/manifest.json dan direktori public/build/assets/ terbaca oleh web server.',
                    'Pastikan tidak ada file public/hot yang tertinggal saat tidak menjalankan dev server Vite.',
                ],
                'verification' => 'Buka Halaman Operasional (check assets harus OK) dan muat ulang halaman terkait tanpa error konsol.',
            ],
        ],
        'mail' => [
            'smtp_transport' => [
                'title' => 'Pengiriman email melalui SMTP gagal',
                'cause' => 'Kredensial SMTP ditolak, host/port/enkripsi TLS tidak cocok, atau firewall server memblokir koneksi keluar ke server email.',
                'steps' => [
                    'Buka Pengaturan → Email & Notifikasi dan periksa Host SMTP, Port (587 untuk STARTTLS atau 465 untuk SMTPS), Username, serta Password/App Password.',
                    'Pastikan alamat pengirim (mail_from_address) sesuai dengan domain/akun yang diizinkan oleh penyedia SMTP.',
                    'Gunakan tombol "Kirim email uji" di Pengaturan untuk mendapatkan diagnosis koneksi secara langsung.',
                ],
                'verification' => 'Klik "Kirim email uji" sampai berhasil terkirim tanpa error baru pada Log Error.',
            ],
        ],
        'payment' => [
            'gateway_or_webhook' => [
                'title' => 'Kegagalan koneksi Payment Gateway atau verifikasi Webhook',
                'cause' => 'Kredensial Sandbox/Production belum lengkap atau tertukar, tanda tangan webhook tidak cocok, atau API provider mengalami timeout.',
                'steps' => [
                    'Buka menu Payment Gateway dan pastikan mode aktif (Sandbox vs Production) sesuai dengan kredensial yang diisi.',
                    'Salin ulang Webhook Secret dan URL Webhook dari panel Gavreka ke dashboard provider (Midtrans / Xendit / Duitku / TriPay).',
                    'Gunakan tombol Uji Koneksi pada halaman Payment Gateway dan periksa riwayat Webhook Logs untuk detail penolakan.',
                ],
                'verification' => 'Jalankan Uji Koneksi gateway hingga status berhasil dan uji simulasi callback Sandbox.',
            ],
        ],
        'storage' => [
            'permission_or_missing' => [
                'title' => 'Masalah izin tulis storage, disk penuh, atau berkas tidak ditemukan',
                'cause' => 'Web server tidak memiliki izin tulis ke storage/, bootstrap/cache/, atau disk client_private, atau tautan storage publik terputus.',
                'steps' => [
                    'Periksa izin direktori storage/, bootstrap/cache/, dan storage/app/private/client-projects agar dapat ditulis oleh user PHP.',
                    'Periksa ruang disk kosong server dan jalankan php artisan storage:link bila tautan public/storage hilang.',
                    'Untuk kegagalan unggah, cocokkan batas unggahan di Pengaturan dengan upload_max_filesize dan post_max_size PHP.',
                ],
                'verification' => 'Cek Halaman Operasional: pemeriksaan storage, client_private_storage, disk_space, dan storage_link harus berstatus OK.',
            ],
        ],
        'http' => [
            'csrf_mismatch' => [
                'title' => 'Token CSRF tidak cocok atau sesi kedaluwarsa (HTTP 419)',
                'cause' => 'Halaman form dibiarkan terbuka melewati masa berlaku sesi, atau konfigurasi cookie/domain sesi tidak selaras dengan subdomain panel.',
                'steps' => [
                    'Periksa SESSION_DOMAIN, SESSION_SECURE_COOKIE, dan APP_URL di .env terutama jika memakai subdomain terpisah (admin.gavreka.id / client.gavreka.id).',
                    'Pastikan reverse proxy / Cloudflare tidak meng-cache halaman HTML form login, kontak, atau Livewire.',
                    'Jika hanya sesekali dialami pengguna yang membiarkan tab terbuka lama, muat ulang halaman biasanya menyelesaikan masalah.',
                ],
                'verification' => 'Uji login, submit form kontak, dan aksi Livewire pada sesi browser baru (incognito) dan pastikan tidak muncul 419.',
            ],
            'forbidden' => [
                'title' => 'Akses ditolak oleh otorisasi server (HTTP 403)',
                'cause' => 'Pengguna mencoba mengakses menu/aksi tanpa permission yang sesuai, atau melanggar isolasi kepemilikan data (Proyek Klien / konten milik akun lain).',
                'steps' => [
                    'Periksa pengguna terkait dan URL/route yang diakses pada panel Konteks Permintaan.',
                    'Buka Matriks Permission untuk memastikan role pengguna memang seharusnya memiliki akses ke modul/aksi tersebut.',
                    'Jika akses seharusnya memang ditolak (mis. percobaan akses ilegal), tandai error ini sebagai Diabaikan dengan catatan audit.',
                ],
                'verification' => 'Konfirmasi lewat akun uji ber-role terkait apakah perilaku 403 sudah sesuai kebijakan hak akses.',
            ],
            'rate_limited' => [
                'title' => 'Batas permintaan (Rate Limit / HTTP 429) terlampaui',
                'cause' => 'Terlalu banyak permintaan dalam waktu singkat ke endpoint yang dibatasi (login, kontak, pencarian, undangan, atau webhook).',
                'steps' => [
                    'Periksa IP, URL, dan frekuensi kemunculan untuk membedakan antara trafik bot/brute-force atau penggunaan sah yang padat.',
                    'Pastikan Cloudflare Turnstile aktif untuk login/kontak bila serangan spam meningkat.',
                    'Jika berasal dari webhook pembayaran sah yang padat, evaluasi konfigurasi limiter payment-webhook di AppServiceProvider.',
                ],
                'verification' => 'Pastikan pengguna sah dapat mengakses endpoint normal kembali setelah jendela throttle berakhir.',
            ],
            'route_or_method' => [
                'title' => 'Route tidak ditemukan atau metode HTTP tidak didukung (:http_status)',
                'cause' => 'Tautan merujuk ke URL/route yang sudah berubah, cache route belum diperbarui, atau form mengirim metode HTTP yang keliru.',
                'steps' => [
                    'Periksa URL dan metode permintaan pada panel Konteks Permintaan, lalu bandingkan dengan daftar route aktif (php artisan route:list).',
                    'Bersihkan cache route bila pernah di-cache: php artisan route:clear',
                    'Perbaiki tautan internal/menu navigasi yang rusak jika URL berasal dari halaman internal Gavreka.',
                ],
                'verification' => 'Akses ulang URL/aksi terkait dan pastikan merespons 200/redirect yang tepat.',
            ],
        ],
        'view' => [
            'blade_or_livewire' => [
                'title' => 'Kesalahan rendering tampilan Blade atau komponen Livewire',
                'cause' => 'Variabel view tidak terdefinisi, properti null diakses di template Blade, atau komponen Livewire kehilangan sinkronisasi state.',
                'steps' => [
                    'Buka frame aplikasi teratas (badge APP) pada Stack Trace di lokasi :location.',
                    'Periksa null-safety variabel yang dikirim ke template Blade/Filament serta pastikan komponen Livewire menggunakan state yang valid.',
                    'Bersihkan cache view terkompilasi dengan perintah: php artisan view:clear',
                ],
                'verification' => 'Muat ulang halaman terkait dalam bahasa ID dan EN serta mode Terang/Gelap tanpa error konsol.',
            ],
        ],
        'external' => [
            'http_timeout' => [
                'title' => 'Koneksi ke layanan eksternal gagal atau timeout',
                'cause' => 'Endpoint layanan pihak ketiga (Cloudflare Turnstile, WhatsApp API, atau Payment Gateway) tidak merespons tepat waktu atau DNS server bermasalah.',
                'steps' => [
                    'Periksa URL endpoint dan kredensial layanan eksternal di Pengaturan Situs.',
                    'Pastikan server memiliki koneksi outbound HTTPS yang stabil serta resolusi DNS bekerja normal.',
                    'Cek halaman status penyedia layanan pihak ketiga jika gangguan terjadi serentak.',
                ],
                'verification' => 'Uji ulang konektivitas fitur terkait (mis. kirim WhatsApp uji / verifikasi Turnstile) dan pastikan berhasil.',
            ],
        ],
        'php' => [
            'runtime_or_memory' => [
                'title' => 'Kesalahan runtime PHP, tipe data, atau batas memori/eksekusi',
                'cause' => 'Terjadi TypeError, akses properti/array pada nilai null, fungsi tidak ditemukan, atau batas memori/waktu eksekusi PHP terlampaui di :location.',
                'steps' => [
                    'Periksa file dan nomor baris pada frame APP teratas di Stack Trace (:location).',
                    'Tambahkan pemeriksaan null / validasi tipe data yang ketat sebelum memproses input atau relasi model.',
                    'Jika berkaitan dengan memori atau timeout, optimalkan query (eager loading / chunking) agar tidak memuat terlalu banyak record sekaligus.',
                ],
                'verification' => 'Tambahkan test regresi untuk kasus pemicu di tests/Feature/ dan jalankan php artisan test hingga seluruh test lulus.',
            ],
        ],
        'generic' => [
            'triage' => [
                'title' => 'Panduan triase diagnostik umum (:exception)',
                'cause' => 'Error terjadi pada area :source (kategori :category) di lokasi :location dengan detail seperti tercantum pada pesan error.',
                'steps' => [
                    'Pelajari pesan error lengkap dan frame aplikasi (badge APP) pada Stack Trace untuk menemukan baris pemicu utama.',
                    'Bandingkan pola Riwayat Kemunculan (URL, pengguna, dan waktu) untuk mereproduksi error pada lingkungan lokal/QA.',
                    'Periksa Halaman Operasional (php artisan gavreka:health) dan storage/logs/laravel.log untuk konteks tambahan di waktu yang sama.',
                    'Setelah perbaikan diterapkan dan diuji, catat akar masalah di kolom Catatan Penyelesaian lalu klik Tandai Selesai.',
                ],
                'verification' => 'Reproduksi ulang alur yang memicu error dan pastikan tidak muncul kejadian baru di Log Error.',
            ],
        ],
    ],
];
