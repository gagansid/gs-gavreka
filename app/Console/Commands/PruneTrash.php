<?php

namespace App\Console\Commands;

use App\Services\Retention;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PruneTrash extends Command
{
    protected $signature = 'gavreka:prune-trash {--force : Permanently delete Trash records older than the retention period}';

    protected $aliases = ['core:prune-trash'];

    protected $description = 'Preview (default) or apply Trash retention with the same protections as permanent deletion in the dashboard. Never scheduled.';

    public function handle(Retention $retention): int
    {
        $result = $retention->pruneTrash((bool) $this->option('force'));
        if ($result['days'] === 0) {
            $this->info(__('operations.trash_retention_off'));

            return self::SUCCESS;
        }
        if (! $this->option('force')) {
            $this->info(__('operations.trash_prune_preview', ['count' => $result['deleted'], 'protected' => $result['protected'], 'days' => $result['days']]));

            return self::SUCCESS;
        }
        activity('gavreka')->event('trash_pruned')->withProperties(['deleted_count' => $result['deleted'], 'protected_count' => $result['protected'], 'retention_days' => $result['days'], 'models' => $result['models']])->log('Trash retention applied');
        Log::channel('operations')->warning('Trash retention applied', ['deleted' => $result['deleted'], 'protected' => $result['protected'], 'retention_days' => $result['days']]);
        $this->info(__('operations.trash_prune_done', ['count' => $result['deleted'], 'protected' => $result['protected']]));

        return self::SUCCESS;
    }
}
