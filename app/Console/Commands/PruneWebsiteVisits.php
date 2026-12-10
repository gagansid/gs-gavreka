<?php

namespace App\Console\Commands;

use App\Models\WebsiteVisit;
use App\Services\SiteSettings;
use Illuminate\Console\Command;

class PruneWebsiteVisits extends Command
{
    protected $signature = 'gavreka:prune-visits
        {--force : Permanently remove visits beyond the retention period}
        {--execute : Legacy alias for --force}';

    protected $aliases = ['core:prune-visits'];

    protected $description = 'Preview expired visitor history; --force (or --execute) explicitly applies retention (content totals are retained).';

    public function handle(): int
    {
        $days = max(1, min(3650, (int) app(SiteSettings::class)->get('analytics_retention_days', 90)));
        $query = WebsiteVisit::where('visited_at', '<', now('UTC')->subDays($days));
        $count = (clone $query)->count();
        if (! $this->option('force') && ! $this->option('execute')) {
            $this->info(__('analytics.prune_preview', ['count' => $count, 'days' => $days]));

            return self::SUCCESS;
        }
        $deleted = $query->delete();
        activity('gavreka')->event('visits_pruned')->withProperties(['deleted_count' => $deleted, 'retention_days' => $days])->log('Visitor retention applied');
        $this->info(__('analytics.prune_done', ['count' => $deleted]));

        return self::SUCCESS;
    }
}
