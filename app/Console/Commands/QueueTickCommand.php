<?php

namespace App\Console\Commands;

use App\Services\Queue\QueueWorkflowService;
use Illuminate\Console\Command;

/**
 * Shared-hosting friendly queue processor tick (registered every minute in routes/console.php).
 * Processes pending jobs across active channels in priority order with --stop-when-empty
 * and records a secret-free heartbeat for OperationalHealth and Queue Monitor.
 */
class QueueTickCommand extends Command
{
    protected $signature = 'gavreka:queue-tick
        {--max-time=45 : Maximum execution time in seconds per tick}
        {--max-jobs=50 : Maximum number of jobs to process per tick}
        {--queue= : Optional comma-separated queue override}';

    protected $aliases = ['core:queue-tick'];

    protected $description = 'Process queued Gavreka jobs in priority order (shared-hosting cron friendly) and update worker heartbeat';

    public function handle(QueueWorkflowService $workflow): int
    {
        $result = $workflow->runWorkerTick(
            maxSeconds: (int) $this->option('max-time'),
            maxJobs: (int) $this->option('max-jobs'),
            queueList: is_string($this->option('queue')) ? $this->option('queue') : null,
        );

        $this->info(sprintf(
            'Queue tick complete (%s): %d processed, %d remaining, %d stale.',
            $result['connection'],
            $result['processed'],
            $result['pending_after'],
            $result['stale'],
        ));

        return self::SUCCESS;
    }
}
