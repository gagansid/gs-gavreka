<?php

namespace App\Console\Commands;

use App\Services\Retention;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PruneErrorLogs extends Command
{
    protected $signature = 'gavreka:prune-error-logs
        {--force : Permanently delete eligible error logs older than the retention period}
        {--include-open : Also delete unresolved error logs older than the retention period}';

    protected $aliases = ['core:prune-error-logs'];

    protected $description = 'Preview (default) or apply system error log retention. Never scheduled.';

    public function handle(Retention $retention): int
    {
        $includeOpen = (bool) $this->option('include-open');
        $result = $retention->pruneErrorLogs((bool) $this->option('force'), $includeOpen);

        if ($result['days'] === 0) {
            $this->info(__('operations.error_log_retention_off'));

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            $this->info(__('operations.error_log_prune_preview', [
                'count' => $result['candidates'],
                'days' => $result['days'],
            ]));

            return self::SUCCESS;
        }

        activity('gavreka')
            ->event('error_logs_pruned')
            ->withProperties([
                'deleted_count' => $result['deleted'],
                'retention_days' => $result['days'],
                'include_open' => $includeOpen,
            ])
            ->log('Error log retention applied');

        Log::channel('operations')->warning('Error log retention applied', [
            'deleted' => $result['deleted'],
            'retention_days' => $result['days'],
            'include_open' => $includeOpen,
        ]);

        $this->info(__('operations.error_log_prune_done', ['count' => $result['deleted']]));

        return self::SUCCESS;
    }
}
