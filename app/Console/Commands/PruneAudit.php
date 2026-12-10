<?php

namespace App\Console\Commands;

use App\Services\Retention;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PruneAudit extends Command
{
    protected $signature = 'gavreka:prune-audit {--force : Permanently delete audit entries older than the retention period}';

    protected $aliases = ['core:prune-audit'];

    protected $description = 'Preview (default) or apply audit log retention. Never scheduled.';

    public function handle(Retention $retention): int
    {
        $result = $retention->pruneAudit((bool) $this->option('force'));
        if ($result['days'] === 0) {
            $this->info(__('operations.audit_retention_off'));

            return self::SUCCESS;
        }
        if (! $this->option('force')) {
            $this->info(__('operations.audit_prune_preview', ['count' => $result['candidates'], 'days' => $result['days']]));

            return self::SUCCESS;
        }
        // Recorded after the deletion so the trail of this operation itself is kept.
        activity('gavreka')->event('audit_pruned')->withProperties(['deleted_count' => $result['deleted'], 'retention_days' => $result['days']])->log('Audit retention applied');
        Log::channel('operations')->warning('Audit retention applied', ['deleted' => $result['deleted'], 'retention_days' => $result['days']]);
        $this->info(__('operations.audit_prune_done', ['count' => $result['deleted']]));

        return self::SUCCESS;
    }
}
