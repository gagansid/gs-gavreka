<?php

namespace Database\Seeders;

use App\Models\ClientInvitationStatus;
use App\Models\ClientMilestoneStatus;
use App\Models\ClientPaymentStatus;
use App\Models\ClientProjectStatus;
use App\Models\ClientProjectStatusTransition;
use Illuminate\Database\Seeder;

class ClientProjectMastersSeeder extends Seeder
{
    public function run(): void
    {
        $invitationStatuses = [
            ['pending', 'Menunggu', 'Pending', 'warning'],
            ['accepted', 'Diterima', 'Accepted', 'success'],
            ['expired', 'Kedaluwarsa', 'Expired', 'gray'],
            ['revoked', 'Dicabut', 'Revoked', 'danger'],
        ];
        foreach ($invitationStatuses as $i => [$code, $id, $en, $color]) {
            ClientInvitationStatus::firstOrCreate(
                ['code' => $code],
                ['name' => compact('id', 'en'), 'color' => $color, 'sort_order' => $i, 'is_active' => true, 'is_system' => true],
            );
        }

        $projectStatuses = [
            ['draft', 'Draft', 'Draft', 'gray', false, 'Disusun internal dan belum terlihat oleh buyer.', 'Prepared internally and hidden from the buyer.'],
            ['estimation', 'Estimasi', 'Estimation', 'info', true, 'Menunggu peninjauan dan persetujuan estimasi oleh buyer.', 'Awaiting buyer review and estimation approval.'],
            ['in_progress', 'Dalam Pengerjaan', 'In Progress', 'primary', true, 'Proyek sedang dikerjakan oleh tim Gavreka.', 'The project is actively being worked on by the Gavreka team.'],
            ['in_review', 'Dalam Review', 'In Review', 'warning', true, 'Hasil pekerjaan siap ditinjau dan diverifikasi buyer.', 'Deliverables are ready for buyer review and verification.'],
            ['revision', 'Revisi', 'Revision', 'danger', true, 'Tim sedang menindaklanjuti permintaan revisi dari buyer.', 'The team is addressing buyer revision requests.'],
            ['completed', 'Selesai', 'Completed', 'success', true, 'Proyek telah selesai dan diserahterimakan.', 'The project has been completed and handed over.'],
            ['on_hold', 'Ditunda', 'On Hold', 'warning', true, 'Proyek dijeda sementara dengan alasan tercatat.', 'The project is temporarily paused with a recorded reason.'],
            ['cancelled', 'Dibatalkan', 'Cancelled', 'gray', true, 'Proyek dibatalkan dengan alasan tercatat.', 'The project has been cancelled with a recorded reason.'],
        ];
        foreach ($projectStatuses as $i => [$code, $id, $en, $color, $visible, $descId, $descEn]) {
            ClientProjectStatus::firstOrCreate(
                ['code' => $code],
                [
                    'name' => compact('id', 'en'),
                    'description' => ['id' => $descId, 'en' => $descEn],
                    'color' => $color,
                    'sort_order' => $i,
                    'is_active' => true,
                    'is_system' => true,
                    'is_visible_to_buyer' => $visible,
                ],
            );
        }

        $statusIds = ClientProjectStatus::pluck('id', 'code');
        $transitions = [
            'draft' => [
                'estimation' => ['client_projects.transition', 'internal'],
                'cancelled' => ['client_projects.transition', 'internal'],
            ],
            'estimation' => [
                'draft' => ['client_projects.transition', 'internal'],
                'in_progress' => ['client_projects.transition', 'both'],
                'on_hold' => ['client_projects.transition', 'internal'],
                'cancelled' => ['client_projects.transition', 'internal'],
            ],
            'in_progress' => [
                'in_review' => ['client_projects.transition', 'internal'],
                'on_hold' => ['client_projects.transition', 'internal'],
                'cancelled' => ['client_projects.transition', 'internal'],
            ],
            'in_review' => [
                'in_progress' => ['client_projects.transition', 'internal'],
                'revision' => ['client_projects.transition', 'both'],
                'completed' => ['client_projects.transition', 'both'],
                'on_hold' => ['client_projects.transition', 'internal'],
            ],
            'revision' => [
                'in_progress' => ['client_projects.transition', 'internal'],
                'in_review' => ['client_projects.transition', 'internal'],
                'on_hold' => ['client_projects.transition', 'internal'],
                'cancelled' => ['client_projects.transition', 'internal'],
            ],
            'on_hold' => [
                'estimation' => ['client_projects.transition', 'internal'],
                'in_progress' => ['client_projects.transition', 'internal'],
                'in_review' => ['client_projects.transition', 'internal'],
                'revision' => ['client_projects.transition', 'internal'],
                'cancelled' => ['client_projects.transition', 'internal'],
            ],
        ];
        foreach ($transitions as $from => $targets) {
            foreach ($targets as $to => [$permission, $actor]) {
                $fromId = $statusIds[$from] ?? null;
                $toId = $statusIds[$to] ?? null;
                if (! $fromId || ! $toId) {
                    continue;
                }
                ClientProjectStatusTransition::firstOrCreate(
                    ['from_status_id' => $fromId, 'to_status_id' => $toId],
                    ['permission' => $permission, 'allowed_actor' => $actor],
                );
            }
        }

        $milestoneStatuses = [
            ['pending', 'Menunggu', 'Pending', 'gray'],
            ['in_progress', 'Dalam Pengerjaan', 'In Progress', 'primary'],
            ['ready_for_review', 'Siap Direview', 'Ready for Review', 'warning'],
            ['revision_requested', 'Perlu Revisi', 'Revision Requested', 'danger'],
            ['approved', 'Disetujui', 'Approved', 'success'],
        ];
        foreach ($milestoneStatuses as $i => [$code, $id, $en, $color]) {
            ClientMilestoneStatus::firstOrCreate(
                ['code' => $code],
                ['name' => compact('id', 'en'), 'color' => $color, 'sort_order' => $i, 'is_active' => true, 'is_system' => true],
            );
        }

        $paymentStatuses = [
            ['unpaid', 'Belum Dibayar', 'Unpaid', 'warning'],
            ['pending_verification', 'Menunggu Verifikasi', 'Pending Verification', 'info'],
            ['paid', 'Lunas', 'Paid', 'success'],
            ['rejected', 'Ditolak', 'Rejected', 'danger'],
            ['overdue', 'Jatuh Tempo', 'Overdue', 'danger'],
            ['cancelled', 'Dibatalkan', 'Cancelled', 'gray'],
            ['refunded', 'Dikembalikan', 'Refunded', 'gray'],
        ];
        foreach ($paymentStatuses as $i => [$code, $id, $en, $color]) {
            ClientPaymentStatus::firstOrCreate(
                ['code' => $code],
                ['name' => compact('id', 'en'), 'color' => $color, 'sort_order' => $i, 'is_active' => true, 'is_system' => true],
            );
        }
    }
}
