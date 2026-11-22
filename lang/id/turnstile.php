<?php

return [
    'privacy_title' => 'Verifikasi keamanan',
    'privacy' => 'Saat diaktifkan, Cloudflare Turnstile memproses informasi teknis browser dan jaringan untuk membedakan pengunjung dari bot pada form yang dilindungi. Isi pesan dan kata sandi tidak dikirim oleh aplikasi ke layanan verifikasi ini.',
    'title' => 'Cloudflare Turnstile',
    'description' => 'Perlindungan bot untuk login admin dan form kontak. Gunakan Site Key dan Secret Key dari widget Turnstile di akun Cloudflare Anda. Tidak memerlukan Client ID atau API Token.',
    'login' => 'Aktifkan pada login admin',
    'contact' => 'Aktifkan pada form kontak',
    'site_help' => 'Kunci publik widget; pasangan kunci yang sama digunakan pada kedua form.',
    'secret_help' => 'Tersimpan terenkripsi. Kosongkan untuk mempertahankan kunci yang sudah disimpan.',
    'hostnames' => 'Hostname yang diizinkan',
    'hostnames_help' => 'Pisahkan dengan baris baru atau koma, tanpa https://, port, path, atau wildcard. Contoh: gavreka.com, www.gavreka.com. Daftarkan hostname yang sama di Cloudflare.',
    'invalid_hostname' => 'Masukkan hostname yang valid tanpa protokol, port, path, atau wildcard.',
    'configuration_required' => 'Lengkapi Site Key, Secret Key, dan hostname sebelum mengaktifkan Turnstile.',
    'failed' => 'Verifikasi keamanan belum berhasil. Selesaikan verifikasi baru, lalu kirim kembali.',
    'loading' => 'Memuat verifikasi keamanan…',
    'unavailable' => 'Verifikasi tidak dapat dimuat. Periksa koneksi atau pemblokir konten, lalu coba lagi.',
    'expired' => 'Verifikasi kedaluwarsa. Silakan ulangi verifikasi.',
    'verified' => 'Verifikasi keamanan selesai.',
    'retry' => 'Ulangi verifikasi',
    'no_script' => 'Aktifkan JavaScript untuk menyelesaikan verifikasi keamanan.',
];
