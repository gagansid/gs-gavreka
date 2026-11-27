<?php

namespace Database\Seeders;

use App\Models\ErrorSeverity;
use App\Models\ErrorStatus;
use Illuminate\Database\Seeder;

class ErrorLogMastersSeeder extends Seeder
{
    public function run(): void
    {
        $severities = [
            [
                'code' => ErrorSeverity::CODE_EMERGENCY,
                'name' => ['id' => 'Darurat', 'en' => 'Emergency'],
                'description' => [
                    'id' => 'Kegagalan fatal sistem yang melumpuhkan layanan utama atau koneksi database.',
                    'en' => 'Fatal system failure disrupting core services or primary database connectivity.',
                ],
                'color' => 'danger',
                'icon' => 'heroicon-o-fire',
                'weight' => 500,
                'sort_order' => 10,
            ],
            [
                'code' => ErrorSeverity::CODE_CRITICAL,
                'name' => ['id' => 'Kritis', 'en' => 'Critical'],
                'description' => [
                    'id' => 'Error berdampak tinggi pada panel admin, portal buyer, pembayaran, backup, atau integritas data.',
                    'en' => 'High-impact error affecting admin panel, buyer portal, payments, backups, or data integrity.',
                ],
                'color' => 'danger',
                'icon' => 'heroicon-o-shield-exclamation',
                'weight' => 400,
                'sort_order' => 20,
            ],
            [
                'code' => ErrorSeverity::CODE_ERROR,
                'name' => ['id' => 'Error', 'en' => 'Error'],
                'description' => [
                    'id' => 'Kesalahan runtime atau pengecualian tak tertangani yang perlu segera diperiksa dan diperbaiki.',
                    'en' => 'Runtime error or unhandled exception that needs timely investigation and resolution.',
                ],
                'color' => 'danger',
                'icon' => 'heroicon-o-x-circle',
                'weight' => 300,
                'sort_order' => 30,
            ],
            [
                'code' => ErrorSeverity::CODE_WARNING,
                'name' => ['id' => 'Peringatan', 'en' => 'Warning'],
                'description' => [
                    'id' => 'Kondisi abnormal non-fatal (seperti 403/419/429, signature tidak valid, atau peringatan log).',
                    'en' => 'Non-fatal abnormal condition (such as 403/419/429, invalid signature, or warning log).',
                ],
                'color' => 'warning',
                'icon' => 'heroicon-o-exclamation-triangle',
                'weight' => 200,
                'sort_order' => 40,
            ],
            [
                'code' => ErrorSeverity::CODE_NOTICE,
                'name' => ['id' => 'Pemberitahuan', 'en' => 'Notice'],
                'description' => [
                    'id' => 'Peristiwa ringan untuk pemantauan (seperti 404 saat diaktifkan atau log notice).',
                    'en' => 'Low-impact event tracked for observability (such as optional 404 tracking or notice logs).',
                ],
                'color' => 'info',
                'icon' => 'heroicon-o-information-circle',
                'weight' => 100,
                'sort_order' => 50,
            ],
        ];

        foreach ($severities as $item) {
            ErrorSeverity::firstOrCreate(
                ['code' => $item['code']],
                array_merge($item, ['is_active' => true, 'is_system' => true]),
            );
        }

        $statuses = [
            [
                'code' => ErrorStatus::CODE_OPEN,
                'name' => ['id' => 'Belum Selesai', 'en' => 'Open'],
                'description' => [
                    'id' => 'Error baru atau terbuka kembali dan menunggu tindak lanjut.',
                    'en' => 'New or reopened error awaiting investigation and resolution.',
                ],
                'color' => 'danger',
                'icon' => 'heroicon-o-exclamation-circle',
                'is_closed' => false,
                'sort_order' => 10,
            ],
            [
                'code' => ErrorStatus::CODE_INVESTIGATING,
                'name' => ['id' => 'Sedang Diselidiki', 'en' => 'Investigating'],
                'description' => [
                    'id' => 'Tim sedang menganalisis akar masalah dan menyiapkan perbaikan.',
                    'en' => 'The team is analyzing the root cause and preparing a fix.',
                ],
                'color' => 'warning',
                'icon' => 'heroicon-o-magnifying-glass',
                'is_closed' => false,
                'sort_order' => 20,
            ],
            [
                'code' => ErrorStatus::CODE_RESOLVED,
                'name' => ['id' => 'Terselesaikan', 'en' => 'Resolved'],
                'description' => [
                    'id' => 'Masalah telah diperbaiki dan diverifikasi selesai.',
                    'en' => 'The issue has been fixed and verified as resolved.',
                ],
                'color' => 'success',
                'icon' => 'heroicon-o-check-circle',
                'is_closed' => true,
                'sort_order' => 30,
            ],
            [
                'code' => ErrorStatus::CODE_IGNORED,
                'name' => ['id' => 'Diabaikan', 'en' => 'Ignored'],
                'description' => [
                    'id' => 'Error diketahui tidak membutuhkan perbaikan (mis. noise eksternal).',
                    'en' => 'Known error that does not require action (e.g. external noise).',
                ],
                'color' => 'gray',
                'icon' => 'heroicon-o-eye-slash',
                'is_closed' => true,
                'sort_order' => 40,
            ],
        ];

        foreach ($statuses as $item) {
            ErrorStatus::firstOrCreate(
                ['code' => $item['code']],
                array_merge($item, ['is_active' => true, 'is_system' => true]),
            );
        }
    }
}
