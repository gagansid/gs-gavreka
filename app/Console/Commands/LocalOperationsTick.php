<?php

namespace App\Console\Commands;

use App\Services\BackupReplica;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class LocalOperationsTick extends Command
{
    protected $signature = 'gavreka:local-operations';

    protected $description = 'Run local monitoring and a daily backup without publishing content';

    public function handle(): int
    {
        $dir = storage_path('app/operations');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $lock = fopen($dir.'/local-operations.lock', 'c');
        chmod($dir.'/local-operations.lock', 0600);
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);

            return self::SUCCESS;
        }
        try {
            $this->callSilent('gavreka:heartbeat');
            $latest = 0;
            foreach (glob(storage_path('backups/*/verification.json')) as $path) {
                $report = json_decode(file_get_contents($path), true);
                $latest = max($latest, strtotime($report['backup_created_at'] ?? '') ?: 0);
            }
            $lastExit = $dir.'/backup-last-exit';
            $backupStatus = is_file($lastExit) ? (int) file_get_contents($lastExit) : self::SUCCESS;
            if (! is_file($dir.'/automatic-backup.json') || time() - $latest >= 86400) {
                // Avoid retrying a failing backup every minute (for example a full disk).
                $retry = $dir.'/backup-attempt';
                if (! is_file($retry) || time() - filemtime($retry) >= 3600) {
                    touch($retry);
                    chmod($retry, 0600);
                    $backupStatus = $this->callSilent('gavreka:backup');
                    file_put_contents($lastExit, (string) $backupStatus, LOCK_EX);
                    chmod($lastExit, 0600);
                    if ($backupStatus === self::SUCCESS) {
                        file_put_contents($dir.'/automatic-backup.json', json_encode(['completed_at' => now()->toIso8601String()]));
                        chmod($dir.'/automatic-backup.json', 0600);
                    }
                }
            }
            $replicaStatus = self::SUCCESS;
            try {
                app(BackupReplica::class)->sync();
            } catch (\Throwable) {
                $replicaStatus = self::FAILURE;
                Log::channel('operations')->warning('Backup replica failed');
            }
            $healthStatus = $this->callSilent('gavreka:health', ['--store' => true]);
            file_put_contents($dir.'/local-run.json', json_encode(['finished_at' => now()->toIso8601String(), 'backup_exit' => $backupStatus, 'health_exit' => $healthStatus, 'replica_exit' => $replicaStatus]), LOCK_EX);
            chmod($dir.'/local-run.json', 0600);

            return max($backupStatus, $healthStatus, $replicaStatus);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
