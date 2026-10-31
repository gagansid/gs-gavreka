<?php

namespace Database\Seeders;

class ContentDefaults
{
    public static function privacy(string $locale): string
    {
        return $locale === 'en' ? <<<'TEXT'
This page describes the data handled by the current Gavreka website.

## Information you provide

The contact form records your name, email address, subject, and message so the site administrator can read and respond to your enquiry. Please avoid including passwords, financial details, or other confidential information in your message.

Contributor accounts store profile information, account access settings, and the content submitted by the contributor. Public profile fields and published work can be viewed by website visitors.

## Cookies and security

The website uses session cookies for authentication, form security, and temporary messages. Account passwords are stored as hashes. Administrative changes are recorded in an activity log; password, token, and authentication-secret values are redacted from that log.

## Hosting and email

The website runs on a hosting service and may use an email provider for account notifications and password resets when email delivery is configured. Those services are part of operating the website.

## Storage and questions

Messages, accounts, and operational records are retained until the administrator removes them according to the site's operating needs. Some deleted records may remain in the recovery area or backups until those copies are removed.

For questions about information you have submitted, contact the administrator through the Contact page. This page may be updated when the website's features or operating practices change.
TEXT
        : <<<'TEXT'
Halaman ini menjelaskan data yang dikelola oleh website Gavreka saat ini.

## Informasi yang kamu berikan

Formulir kontak menyimpan nama, alamat email, subjek, dan pesan agar pengelola dapat membaca serta menanggapi pertanyaanmu. Hindari menyertakan password, informasi keuangan, atau informasi rahasia lainnya dalam pesan.

Akun kontributor menyimpan informasi profil, pengaturan akses akun, dan konten yang dikirimkan. Informasi profil publik serta karya yang sudah diterbitkan dapat dilihat pengunjung website.

## Cookie dan keamanan

Website menggunakan cookie sesi untuk autentikasi, keamanan formulir, dan pesan sementara. Password akun disimpan dalam bentuk hash. Perubahan administratif dicatat dalam log aktivitas; nilai password, token, dan rahasia autentikasi disamarkan dalam log tersebut.

## Hosting dan email

Website berjalan pada layanan hosting dan dapat menggunakan penyedia email untuk pemberitahuan akun serta reset password ketika pengiriman email dikonfigurasi. Layanan tersebut digunakan untuk menjalankan website.

## Penyimpanan dan pertanyaan

Pesan, akun, dan catatan operasional disimpan sampai pengelola menghapusnya sesuai kebutuhan operasional situs. Sebagian data yang dihapus dapat tetap berada di area pemulihan atau backup sampai salinan tersebut dihapus.

Untuk pertanyaan mengenai informasi yang pernah kamu kirim, hubungi pengelola melalui halaman Kontak. Halaman ini dapat diperbarui ketika fitur atau praktik operasional website berubah.
TEXT;
    }
}
