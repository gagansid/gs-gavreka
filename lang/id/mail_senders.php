<?php

return [
    'default_option' => 'Sesuai aturan (:label)',
    'routing_auto_option' => 'Otomatis (Ikuti profil default / SMTP global)',
    'user_option' => 'User: :name <:email> · SMTP Global',
    'smtp_custom_short' => 'SMTP Khusus',
    'smtp_global_short' => 'SMTP Global',
    'default_badge' => 'Default',
    'stored_badge' => 'Tersimpan terenkripsi',

    'sections' => [
        'identity' => 'Identitas Pengirim & User Terkait',
        'identity_desc' => 'Atur profil pengirim email yang dapat dipilih saat mengirim email keluar atau dipetakan otomatis berdasarkan jenis email.',
        'smtp' => 'Konfigurasi Server SMTP',
        'smtp_desc' => 'Gunakan SMTP global dari Pengaturan atau tentukan kredensial SMTP khusus per profil/user.',
    ],

    'fields' => [
        'name' => 'Nama Profil Pengirim',
        'user' => 'Tautkan ke User (Opsional)',
        'from_name' => 'Nama Pengirim (From Name)',
        'from_address' => 'Email Pengirim (From Address)',
        'reply_to_address' => 'Alamat Balasan (Reply-To)',
        'purposes' => 'Penggunaan Otomatis',
        'is_default' => 'Jadikan pengirim email utama (default)',
        'is_default_col' => 'Default',
        'use_custom_smtp' => 'Gunakan server SMTP khusus untuk profil ini',
        'smtp_mode' => 'Sumber SMTP',
        'recipient_email' => 'Email tujuan',
    ],

    'placeholders' => [
        'name' => 'Mis. Tim Sales, Finance Billing, atau Nama Staf',
    ],

    'helpers' => [
        'user' => 'Saat user ini dipilih sebagai pengirim email, profil ini akan dipakai otomatis. Mengisi user akan melengkapi kolom kosong.',
        'reply_to' => 'Opsional. Balasan penerima akan diarahkan ke alamat ini.',
        'purposes' => 'Pilih jenis email otomatis yang akan memakai profil ini (bila tidak ada pengirim yang dipilih secara manual).',
        'is_default' => 'Jika aktif, profil ini menjadi pengirim bawaan untuk seluruh email keluar yang tidak memilih profil khusus.',
        'use_custom_smtp' => 'Matikan untuk memakai SMTP global di Pengaturan → Email dengan identitas From/Reply-To milik profil ini.',
        'smtp_password_stored' => 'Password SMTP tersimpan terenkripsi. Kosongkan bila tidak ingin mengubahnya.',
        'select_sender' => 'Pilih akun pengirim atau user yang bertindak sebagai pengirim email. Email diproses melalui Antrean Email.',
        'locked_by_routing' => 'Dikunci oleh aturan Pengaturan → Email: jenis email ini wajib dikirim memakai akun pengirim yang telah ditetapkan.',
    ],

    'routing_help' => [
        'general' => 'Dipakai untuk email uji SMTP dan email manual bertipe umum.',
        'contact_reply' => 'Dipakai saat admin membalas pesan dari halaman Pesan Masuk.',
        'client_project' => 'Dipakai untuk notifikasi estimasi, progres, komentar, revisi, dan review proyek klien.',
        'billing' => 'Dipakai untuk invoice, pengingat jatuh tempo, verifikasi pembayaran, dan kwitansi.',
        'invitation' => 'Dipakai saat mengirim atau mengirim ulang undangan aktivasi Portal Buyer.',
        'verification' => 'Dipakai untuk kode OTP dan tautan verifikasi alamat email akun.',
        'error_alert' => 'Dipakai untuk email peringatan otomatis saat terjadi error Kritis / Darurat.',
    ],

    'purposes' => [
        'general' => 'Umum & Email Uji',
        'contact_reply' => 'Balasan Pesan Kontak',
        'client_project' => 'Notifikasi Proyek Klien',
        'billing' => 'Tagihan & Pembayaran',
        'invitation' => 'Undangan Buyer Portal',
        'verification' => 'Verifikasi Akun & OTP',
        'error_alert' => 'Peringatan Error Sistem',
    ],

    'actions' => [
        'send_test' => 'Kirim email uji lewat antrean',
        'add_sender' => 'Tambah Pengirim',
        'manage_senders' => 'Kelola Pengirim',
        'manage_senders_count' => 'Kelola (:count)',
    ],

    'modals' => [
        'test_heading' => 'Kirim Email Uji — :name',
        'test_desc' => 'Email uji akan dimasukkan ke Antrean Email dan dikirim memakai profil pengirim ini.',
        'create_heading' => 'Tambah Profil Pengirim Email',
        'create_desc' => 'Buat nama & alamat pengirim baru (bisa ditautkan ke User dan memakai SMTP global maupun SMTP khusus), lalu langsung pilih pada kolom Pemetaan.',
    ],

    'notices' => [
        'test_queued_body' => 'Job telah masuk ke Antrean (:code) dan akan diproses oleh worker.',
        'sender_added' => 'Profil pengirim email ditambahkan dan siap dipilih di Pemetaan.',
    ],
];
