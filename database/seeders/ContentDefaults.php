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

    public static function terms(string $locale): string
    {
        return $locale === 'en' ? <<<'TEXT'
These Terms of Service govern the use of the Gavreka website, client project portal, and digital product or software development services provided by Gavreka.

## Scope of services and estimation

Each client engagement begins with a written scope of work, project estimation, and schedule shared through the Client Portal. Work commences after the client formally approves the estimation and completes the initial payment term where applicable.

Any request outside the approved scope, feature set, or revision allowance is documented through a written addendum displaying the cost and schedule impact, and takes effect only after explicit client approval.

## Billing and payments

Invoices are issued per approved project milestone or installment term and display the invoice number, currency, tax treatment, and due date. Payments are accepted only through official payment gateway channels integrated in the Client Portal or official bank accounts listed on the invoice.

Clients receive an electronic receipt once a payment is confirmed via gateway settlement or manual verification. Payments marked as Sandbox are strictly for integration testing and carry no monetary obligation.

## Client responsibilities and intellectual property

Clients are responsible for providing accurate project requirements, timely feedback, and lawful content or assets. Unless agreed otherwise in writing, final deliverables and agreed intellectual property rights transfer to the client upon full settlement of all project payment terms.

## Confidentiality and portal access

Access to the Client Portal is issued via personal invitation and may not be shared with unauthorized parties. Both parties agree to keep project files, credentials, and commercial terms confidential.

## Limitation of liability and updates

Services are delivered in accordance with agreed specifications. Neither party is liable for indirect losses or delays caused by third-party infrastructure outages or force majeure. These terms may be updated to reflect operational or regulatory changes, with the latest version published on this page.

For service inquiries or legal correspondence, please reach us through the Contact page.
TEXT
        : <<<'TEXT'
Syarat & Ketentuan Layanan ini mengatur penggunaan situs web Gavreka, Portal Klien, serta layanan pengembangan perangkat lunak dan produk digital yang disediakan oleh Gavreka.

## Ruang lingkup layanan dan estimasi

Setiap kerja sama proyek klien diawali dengan ruang lingkup pekerjaan, rincian estimasi biaya, dan target jadwal yang dibagikan melalui Portal Klien. Pengerjaan dimulai setelah klien menyetujui estimasi secara resmi serta menyelesaikan termin pembayaran awal apabila dipersyaratkan.

Setiap permintaan di luar ruang lingkup, fitur, atau kuota revisi yang disetujui dicatat melalui addendum tertulis yang memuat dampak biaya dan waktu, dan baru berlaku setelah disetujui secara eksplisit oleh klien.

## Penagihan dan pembayaran

Invoice diterbitkan berdasarkan termin atau milestone proyek yang disepakati dengan mencantumkan nomor invoice, mata uang, ketentuan pajak, dan tanggal jatuh tempo. Pembayaran hanya diakui melalui kanal payment gateway resmi yang terintegrasi di Portal Klien atau rekening bank resmi yang tertera pada invoice.

Kwitansi elektronik diterbitkan setelah pembayaran terkonfirmasi melalui notifikasi settlement gateway atau verifikasi transfer manual. Transaksi berlabel Sandbox hanya digunakan untuk pengujian teknis dan tidak menimbulkan kewajiban finansial.

## Tanggung jawab klien dan hak kekayaan intelektual

Klien bertanggung jawab menyediakan kebutuhan proyek yang akurat, umpan balik tepat waktu, serta materi yang sah secara hukum. Kecuali diperjanjikan lain secara tertulis, hak atas hasil akhir pekerjaan diserahkan kepada klien setelah seluruh termin pembayaran dilunasi.

## Kerahasiaan dan akses portal

Akses Portal Klien diberikan melalui tautan undangan pribadi dan tidak diperkenankan dibagikan kepada pihak yang tidak berwenang. Kedua pihak sepakat menjaga kerahasiaan berkas proyek, kredensial, serta rincian komersial.

## Batasan tanggung jawab dan pembaruan ketentuan

Layanan dilaksanakan sesuai spesifikasi yang disepakati. Tidak ada pihak yang bertanggung jawab atas kerugian tidak langsung atau keterlambatan akibat gangguan infrastruktur pihak ketiga maupun keadaan kahar (force majeure). Ketentuan ini dapat diperbarui sewaktu-waktu sesuai kebutuhan operasional atau regulasi, dengan versi terbaru dimuat pada halaman ini.

Untuk pertanyaan layanan atau korespondensi resmi, silakan hubungi kami melalui halaman Kontak.
TEXT;
    }

    public static function refund(string $locale): string
    {
        return $locale === 'en' ? <<<'TEXT'
This Refund & Cancellation Policy explains how project cancellations, payment adjustments, and refund requests are handled for services billed through Gavreka.

## General principle

Because software development and digital design services allocate dedicated engineering and production capacity per project, payments for completed milestones, approved deliverables, or work already performed are generally non-refundable.

## Eligible refund cases

A full or partial refund may be granted under the following verified circumstances:

- **Duplicate or overcharged payment:** A technical payment gateway error causes the same invoice to be charged more than once or above the invoiced amount.
- **Unstarted project cancellation:** The client cancels an approved project in writing before engineering or design work has started and before any milestone deliverable is submitted.
- **Service inability:** Gavreka is unable to deliver the agreed project scope due to internal operational inability and no mutually agreed replacement schedule is reached.

## Cancellation during active work

If a client requests cancellation while the project is in progress, Gavreka calculates the proportion of completed milestones and documented work up to the cancellation date. Any paid balance exceeding the value of completed work is eligible for a prorated refund, while unpaid completed milestones remain payable.

## Refund request and processing timeline

1. Submit a written request through the Contact page or your assigned Lead PIC quoting the **Project Code**, **Invoice Number**, **Receipt Number**, and reason for refund.
2. Our finance team reviews and verifies the claim within **3–5 business days**.
3. Approved refunds are marked as `Refunded` in the Client Portal and returned to the original payment channel or verified client bank account within **7–14 business days**, depending on bank or payment gateway settlement rules.

Third-party payment gateway administration fees or bank transfer fees already incurred may be deducted where applicable, except in cases of duplicate billing caused by system error.

For refund support or dispute resolution, contact our team through the Contact page.
TEXT
        : <<<'TEXT'
Kebijakan Pengembalian Dana & Pembatalan ini menjelaskan ketentuan pembatalan proyek, penyesuaian tagihan, serta prosedur pengembalian dana (refund) atas layanan yang ditagihkan melalui Gavreka.

## Prinsip umum

Karena layanan pengembangan perangkat lunak dan desain digital mengalokasikan kapasitas tim teknis khusus untuk setiap proyek, pembayaran atas milestone yang telah selesai, hasil kerja yang sudah disetujui, atau pengerjaan yang telah dilaksanakan pada prinsipnya tidak dapat dikembalikan.

## Kondisi pengembalian dana yang dapat diajukan

Pengembalian dana penuh atau sebagian dapat disetujui pada kondisi terverifikasi berikut:

- **Pembayaran ganda atau kelebihan bayar:** Gangguan teknis payment gateway atau transfer menyebabkan satu invoice terbayar lebih dari satu kali atau melebihi nominal tagihan.
- **Pembatalan sebelum pengerjaan dimulai:** Klien mengajukan pembatalan tertulis setelah pembayaran awal namun sebelum aktivitas desain/pengembangan dimulai dan belum ada progres yang diserahkan.
- **Ketidakmampuan penyediaan layanan:** Gavreka tidak dapat melanjutkan ruang lingkup proyek yang telah disepakati karena kendala operasional internal dan tidak tercapai kesepakatan jadwal pengganti.

## Pembatalan saat proyek sedang berjalan

Apabila klien membatalkan proyek saat pengerjaan sedang berlangsung, Gavreka akan menghitung nilai milestone yang telah selesai dan progres terdokumentasi hingga tanggal pembatalan. Kelebihan dana yang telah dibayarkan di atas nilai pekerjaan yang telah diselesaikan dapat dikembalikan secara proporsional, sedangkan pekerjaan yang telah selesai tetap menjadi kewajiban pembayaran.

## Prosedur pengajuan dan jangka waktu pemrosesan

1. Ajukan permohonan tertulis melalui halaman Kontak atau Lead PIC terkait dengan mencantumkan **Kode Proyek**, **Nomor Invoice**, **Nomor Kwitansi**, serta alasan pengajuan refund.
2. Tim keuangan kami meninjau dan memverifikasi klaim dalam **3–5 hari kerja**.
3. Pengembalian dana yang disetujui akan dicatat berstatus `Refunded` pada Portal Klien dan dikembalikan ke kanal pembayaran asal atau rekening bank resmi klien dalam **7–14 hari kerja**, menyesuaikan ketentuan bank atau payment gateway terkait.

Biaya administrasi payment gateway atau biaya transfer bank pihak ketiga yang telah timbul dapat diperhitungkan sebagai pengurang, kecuali pada kasus pembayaran ganda akibat kesalahan sistem.

Untuk bantuan pengembalian dana atau penyelesaian kendala pembayaran, hubungi tim kami melalui halaman Kontak.
TEXT;
    }
}
