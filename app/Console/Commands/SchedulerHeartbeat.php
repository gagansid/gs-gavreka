<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class SchedulerHeartbeat extends Command
{
    protected $signature = 'gavreka:heartbeat';

    protected $aliases = ['core:heartbeat'];

    protected $description = 'Record scheduler liveness without changing business data';

    public function handle(): int
    {
        $dir = storage_path('app/operations');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $path = $dir.'/scheduler-heartbeat.json';
        if (file_put_contents($path, json_encode(['ran_at' => now()->toIso8601String()]), LOCK_EX) === false) {
            return self::FAILURE;
        }
        chmod($path, 0600);

        return self::SUCCESS;
    }
}
