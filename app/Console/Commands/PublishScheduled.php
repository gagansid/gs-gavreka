<?php

namespace App\Console\Commands;

use App\Models\PageTranslation;
use App\Models\PostTranslation;
use App\Models\ProjectTranslation;
use App\Models\PublicationStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PublishScheduled extends Command
{
    protected $signature = 'gavreka:publish-scheduled';

    protected $aliases = ['core:publish-scheduled'];

    protected $description = 'Publish approved translations whose UTC schedule is due';

    public function handle(): int
    {
        $scheduled = PublicationStatus::where('code', 'scheduled')->value('id');
        $published = PublicationStatus::where('code', 'published')->value('id');
        if (! $scheduled || ! $published) {
            $this->error('Seed master statuses first.');

            return self::FAILURE;
        }
        $count = 0;
        foreach ([PostTranslation::class, ProjectTranslation::class, PageTranslation::class] as $class) {
            $class::where('publication_status_id', $scheduled)->where('scheduled_at', '<=', now())->whereHas('content')->chunkById(100, function ($items) use ($class, $scheduled, $published, &$count) {
                foreach ($items as $item) {
                    DB::transaction(function () use ($class, $item, $scheduled, $published, &$count) {
                        $row = $class::lockForUpdate()->find($item->id);
                        if ($row && $row->publication_status_id === $scheduled && $row->scheduled_at?->lte(now()) && $row->content) {
                            $row->update(['publication_status_id' => $published]);
                            $count++;
                        }
                    });
                }
            });
        }
        $this->info("Published {$count} translations.");

        return self::SUCCESS;
    }
}
