<?php

namespace Database\Seeders;

use App\Models\QueueChannel;
use App\Models\QueueStatus;
use Illuminate\Database\Seeder;

class QueueMastersSeeder extends Seeder
{
    public function run(): void
    {
        $channels = [
            [
                'code' => QueueChannel::CODE_PAYMENT,
                'queue_name' => 'payment',
                'name' => ['id' => 'Antrean Payment', 'en' => 'Payment Queue'],
                'description' => [
                    'id' => 'Pemrosesan lanjutan pembayaran, sinkronisasi status transaksi gateway, dan pengingat termin.',
                    'en' => 'Asynchronous payment processing, gateway status reconciliation, and installment due reminders.',
                ],
                'color' => 'warning',
                'icon' => 'heroicon-o-credit-card',
                'priority' => 100,
                'default_max_tries' => 3,
                'default_timeout_seconds' => 120,
                'backoff_seconds' => [10, 60, 300],
                'sort_order' => 10,
            ],
            [
                'code' => QueueChannel::CODE_EMAIL,
                'queue_name' => 'email',
                'name' => ['id' => 'Antrean Email', 'en' => 'Email Queue'],
                'description' => [
                    'id' => 'Pengiriman email SMTP keluar (notifikasi proyek klien, balasan pesan kontak, dan alert sistem).',
                    'en' => 'Outbound SMTP email delivery (client project notifications, contact replies, and system alerts).',
                ],
                'color' => 'info',
                'icon' => 'heroicon-o-envelope',
                'priority' => 80,
                'default_max_tries' => 3,
                'default_timeout_seconds' => 90,
                'backoff_seconds' => [15, 60, 300],
                'sort_order' => 20,
            ],
            [
                'code' => QueueChannel::CODE_WHATSAPP,
                'queue_name' => 'whatsapp',
                'name' => ['id' => 'Antrean WhatsApp', 'en' => 'WhatsApp Queue'],
                'description' => [
                    'id' => 'Pengiriman pesan & notifikasi WhatsApp melalui Meta Cloud API atau HTTP Gateway terkonfigurasi.',
                    'en' => 'Outbound WhatsApp messages and notifications via Meta Cloud API or configured HTTP Gateway.',
                ],
                'color' => 'success',
                'icon' => 'heroicon-o-chat-bubble-left-right',
                'priority' => 80,
                'default_max_tries' => 3,
                'default_timeout_seconds' => 60,
                'backoff_seconds' => [15, 60, 180],
                'sort_order' => 30,
            ],
            [
                'code' => QueueChannel::CODE_BACKUP,
                'queue_name' => 'backup',
                'name' => ['id' => 'Antrean Backup', 'en' => 'Backup Queue'],
                'description' => [
                    'id' => 'Snapshot backup database, arsip media/berkas privat, manifest checksum, dan uji pemulihan in-memory.',
                    'en' => 'Database backup snapshots, media/private file archives, checksum manifests, and in-memory restore drills.',
                ],
                'color' => 'primary',
                'icon' => 'heroicon-o-archive-box-arrow-down',
                'priority' => 50,
                'default_max_tries' => 2,
                'default_timeout_seconds' => 600,
                'backoff_seconds' => [60, 300],
                'sort_order' => 40,
            ],
            [
                'code' => QueueChannel::CODE_SYSTEM,
                'queue_name' => 'default',
                'name' => ['id' => 'Antrean Sistem', 'en' => 'System Queue'],
                'description' => [
                    'id' => 'Tugas latar belakang umum, pemrosesan batch, pemeliharaan terjadwal, dan antrean lainnya.',
                    'en' => 'General background jobs, batch processing, scheduled maintenance, and miscellaneous queues.',
                ],
                'color' => 'gray',
                'icon' => 'heroicon-o-cog-6-tooth',
                'priority' => 30,
                'default_max_tries' => 3,
                'default_timeout_seconds' => 120,
                'backoff_seconds' => [10, 60, 300],
                'sort_order' => 50,
            ],
        ];

        foreach ($channels as $item) {
            QueueChannel::firstOrCreate(
                ['code' => $item['code']],
                array_merge($item, ['is_active' => true, 'is_system' => true]),
            );
        }

        $statuses = [
            [
                'code' => QueueStatus::CODE_QUEUED,
                'name' => ['id' => 'Menunggu', 'en' => 'Queued'],
                'description' => [
                    'id' => 'Job telah masuk antrean dan menunggu diproses oleh worker atau scheduler.',
                    'en' => 'The job is queued and waiting to be picked up by a worker or scheduler tick.',
                ],
                'color' => 'info',
                'icon' => 'heroicon-o-clock',
                'is_terminal' => false,
                'sort_order' => 10,
            ],
            [
                'code' => QueueStatus::CODE_PROCESSING,
                'name' => ['id' => 'Sedang Berjalan', 'en' => 'Processing'],
                'description' => [
                    'id' => 'Job sedang dieksekusi oleh worker dengan pelacakan progres aktif.',
                    'en' => 'The job is currently being executed with active progress tracking.',
                ],
                'color' => 'primary',
                'icon' => 'heroicon-o-play-circle',
                'is_terminal' => false,
                'sort_order' => 20,
            ],
            [
                'code' => QueueStatus::CODE_RETRYING,
                'name' => ['id' => 'Mencoba Ulang', 'en' => 'Retrying'],
                'description' => [
                    'id' => 'Percobaan sebelumnya gagal sementara dan job dijadwalkan untuk dicoba ulang.',
                    'en' => 'A previous attempt failed temporarily and the job is scheduled to retry.',
                ],
                'color' => 'warning',
                'icon' => 'heroicon-o-arrow-path',
                'is_terminal' => false,
                'sort_order' => 30,
            ],
            [
                'code' => QueueStatus::CODE_COMPLETED,
                'name' => ['id' => 'Selesai', 'en' => 'Completed'],
                'description' => [
                    'id' => 'Job berhasil dijalankan hingga 100% tanpa error.',
                    'en' => 'The job finished successfully to 100% without errors.',
                ],
                'color' => 'success',
                'icon' => 'heroicon-o-check-circle',
                'is_terminal' => true,
                'sort_order' => 40,
            ],
            [
                'code' => QueueStatus::CODE_FAILED,
                'name' => ['id' => 'Gagal', 'en' => 'Failed'],
                'description' => [
                    'id' => 'Job gagal permanen setelah melampaui batas percobaan dan memerlukan peninjauan.',
                    'en' => 'The job failed permanently after exhausting retry attempts and needs review.',
                ],
                'color' => 'danger',
                'icon' => 'heroicon-o-x-circle',
                'is_terminal' => true,
                'sort_order' => 50,
            ],
            [
                'code' => QueueStatus::CODE_CANCELLED,
                'name' => ['id' => 'Dibatalkan', 'en' => 'Cancelled'],
                'description' => [
                    'id' => 'Job dibatalkan oleh pengelola sebelum selesai diproses.',
                    'en' => 'The job was cancelled by an administrator before completion.',
                ],
                'color' => 'gray',
                'icon' => 'heroicon-o-no-symbol',
                'is_terminal' => true,
                'sort_order' => 60,
            ],
        ];

        foreach ($statuses as $item) {
            QueueStatus::firstOrCreate(
                ['code' => $item['code']],
                array_merge($item, ['is_active' => true, 'is_system' => true]),
            );
        }
    }
}
