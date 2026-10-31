<?php

namespace Database\Seeders;

use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\PublicationStatusTransition;
use Illuminate\Database\Seeder;

class StatusSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['draft', 'Draft', 'Draft', 'gray'], ['in_review', 'Dalam Review', 'In Review', 'warning'], ['needs_revision', 'Perlu Revisi', 'Needs Revision', 'danger'],
            ['scheduled', 'Terjadwal', 'Scheduled', 'info'], ['published', 'Terbit', 'Published', 'success'], ['archived', 'Diarsipkan', 'Archived', 'gray'],
        ] as $i => [$code,$id,$en,$color]) {
            PublicationStatus::firstOrCreate(['code' => $code], ['name' => compact('id', 'en'), 'color' => $color, 'sort_order' => $i, 'is_system' => true]);
        }
        foreach ([['in_development', 'Dalam Pengembangan', 'In Development'], ['active', 'Aktif', 'Active'], ['archived', 'Diarsipkan', 'Archived']] as $i => [$code,$id,$en]) {
            ProjectStatus::firstOrCreate(['code' => $code], ['name' => compact('id', 'en'), 'sort_order' => $i, 'is_system' => true]);
        }
        $paths = [
            'draft' => ['in_review' => 'publication.submit', 'published' => 'publication.publish', 'scheduled' => 'publication.publish'],
            'in_review' => ['needs_revision' => 'publication.review', 'published' => 'publication.publish', 'scheduled' => 'publication.publish', 'draft' => 'publication.submit'],
            'needs_revision' => ['in_review' => 'publication.submit', 'draft' => 'publication.submit', 'published' => 'publication.publish', 'scheduled' => 'publication.publish'],
            'scheduled' => ['draft' => 'publication.publish', 'published' => 'publication.publish'],
            'published' => ['archived' => 'publication.publish', 'draft' => 'publication.publish'],
            'archived' => ['draft' => 'publication.publish', 'published' => 'publication.publish'],
        ];
        foreach ($paths as $from => $targets) {
            foreach ($targets as $to => $permission) {
                PublicationStatusTransition::firstOrCreate(['from_status_id' => PublicationStatus::where('code', $from)->value('id'), 'to_status_id' => PublicationStatus::where('code', $to)->value('id')], ['permission' => $permission]);
            }
        }
    }
}
