<?php

namespace App\Console\Commands;

use App\Services\Retention;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PruneTechnicalLogs extends Command
{
    protected $signature = 'gavreka:prune-technical-logs
        {--force : Permanently delete eligible technical logs older than the retention period}
        {--days= : Override retention days for this run}';

    protected $aliases = ['core:prune-technical-logs'];

    protected $description = 'Preview (default) or prune unbounded technical logs (webhook/notification logs, expired verifications, failed jobs, read notifications). Never scheduled.';

    public function handle(Retention $retention): int
    {
        $daysOption = $this->option('days');
        $daysOverride = $daysOption !== null && is_numeric($daysOption) ? (int) $daysOption : null;
        $result = $retention->pruneTechnicalLogs((bool) $this->option('force'), $daysOverride);

        if ($result['days'] === 0) {
            $this->info(__('operations.technical_log_retention_off'));

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            $this->info(__('operations.technical_log_prune_preview', [
                'count' => $result['candidates'],
                'days' => $result['days'],
            ]));

            return self::SUCCESS;
        }

        activity('gavreka')
            ->event('technical_logs_pruned')
            ->withProperties([
                'deleted_count' => $result['deleted'],
                'retention_days' => $result['days'],
                'tables' => $result['tables'],
            ])
            ->log('Technical log retention applied');

        Log::channel('operations')->warning('Technical log retention applied', [
            'deleted' => $result['deleted'],
            'retention_days' => $result['days'],
            'tables' => $result['tables'],
        ]);

        $this->info(__('operations.technical_log_prune_done', ['count' => $result['deleted']]));

        return self::SUCCESS;
    }
}
