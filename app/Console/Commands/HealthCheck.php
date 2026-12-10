<?php

namespace App\Console\Commands;

use App\Services\OperationalHealth;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class HealthCheck extends Command
{
    protected $signature = 'gavreka:health {--json} {--store : Save a private report and log degraded checks} {--strict : Return nonzero for warnings too}';

    protected $aliases = ['core:health'];

    protected $description = 'Read-only operational and account security checks without exposing secrets';

    public function handle(OperationalHealth $health): int
    {
        $report = $health->report();
        if ($this->option('store')) {
            $dir = storage_path('app/operations');
            if (! is_dir($dir)) {
                mkdir($dir, 0700, true);
            }
            file_put_contents($dir.'/health.json', json_encode($report, JSON_PRETTY_PRINT), LOCK_EX);
            chmod($dir.'/health.json', 0600);
            $degraded = array_keys(array_filter($report['checks'], fn ($check) => $check['status'] !== 'ok'));
            if ($degraded) {
                Log::channel('operations')->warning('Operational checks require attention', ['checks' => $degraded]);
            }
        }
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT));
        } else {
            foreach ($report['checks'] as $name => $check) {
                $this->line('['.strtoupper($check['status']).'] '.__('operations.'.$name));
            }
        }
        $statuses = array_column($report['checks'], 'status');

        return in_array('fail', $statuses) || ($this->option('strict') && in_array('warn', $statuses)) ? self::FAILURE : self::SUCCESS;
    }
}
