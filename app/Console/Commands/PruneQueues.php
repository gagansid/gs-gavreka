<?php

namespace App\Console\Commands;

use App\Services\Retention;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PruneQueues extends Command
{
    protected $signature = 'gavreka:prune-queues
        {--force : Permanently delete eligible terminal queue job runs older than the retention period}
        {--include-failed : Also delete failed queue job runs older than the retention period}';

    protected $aliases = ['core:prune-queues'];

    protected $description = 'Preview (default) or apply queue job run retention. Never scheduled; never deletes active jobs.';

    public function handle(Retention $retention): int
    {
        $includeFailed = (bool) $this->option('include-failed');
        $result = $retention->pruneQueues((bool) $this->option('force'), $includeFailed);

        if ($result['days'] === 0) {
            $this->info(__('operations.queue_retention_off'));

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            $this->info(__('operations.queue_prune_preview', [
                'count' => $result['candidates'],
                'days' => $result['days'],
            ]));

            return self::SUCCESS;
        }

        activity('gavreka')
            ->event('queues_pruned')
            ->withProperties([
                'deleted_count' => $result['deleted'],
                'retention_days' => $result['days'],
                'include_failed' => $includeFailed,
            ])
            ->log('Queue retention applied');

        Log::channel('operations')->warning('Queue retention applied', [
            'deleted' => $result['deleted'],
            'retention_days' => $result['days'],
            'include_failed' => $includeFailed,
        ]);

        $this->info(__('operations.queue_prune_done', ['count' => $result['deleted']]));

        return self::SUCCESS;
    }
}
