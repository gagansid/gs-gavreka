<?php

namespace App\Jobs\System;

use App\Jobs\ManagedJob;
use App\Models\QueueChannel;
use App\Services\OperationalHealth;

/**
 * Queued operational health diagnostics job on the `system` channel.
 */
class RunOperationalHealthJob extends ManagedJob
{
    public function __construct(
        public bool $storeReport = true,
    ) {
        parent::__construct();
    }

    public function queueChannelCode(): string
    {
        return QueueChannel::CODE_SYSTEM;
    }

    public function displayTitle(): string
    {
        return __('queues.jobs.operational_health');
    }

    public function safePayloadSummary(): array
    {
        return ['store_report' => $this->storeReport];
    }

    public function retrySpec(): ?array
    {
        return ['store_report' => $this->storeReport];
    }

    public static function fromRetrySpec(array $spec): ?static
    {
        return new static(storeReport: (bool) ($spec['store_report'] ?? true));
    }

    public function handle(OperationalHealth $health): void
    {
        $this->checkCancellation();
        $this->reportProgress(25, __('queues.system_steps.running_checks'), 0, 2);

        $report = $health->report();
        $checks = $report['checks'] ?? [];
        $ok = 0;
        $warn = 0;
        $fail = 0;
        foreach ($checks as $entry) {
            match ($entry['status'] ?? 'fail') {
                'ok' => $ok++,
                'warn' => $warn++,
                default => $fail++,
            };
        }

        $this->checkCancellation();
        $this->reportProgress(75, __('queues.system_steps.saving_report'), 1, 2);

        if ($this->storeReport) {
            $dir = storage_path('app/operations');
            if (! is_dir($dir)) {
                mkdir($dir, 0700, true);
            }
            $path = $dir.'/health-latest.json';
            if (file_put_contents($path, json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), LOCK_EX) !== false) {
                chmod($path, 0600);
            }
        }

        $this->setResultSummary([
            'total_checks' => count($checks),
            'ok' => $ok,
            'warn' => $warn,
            'fail' => $fail,
        ]);
        $this->reportProgress(100, __('queues.system_steps.health_done'), 2, 2);
    }
}
