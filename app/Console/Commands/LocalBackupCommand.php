<?php

namespace App\Console\Commands;

use App\Services\ErrorTracking\ErrorRecorder;
use App\Services\LocalBackup;
use Illuminate\Console\Command;

class LocalBackupCommand extends Command
{
    protected $signature = 'gavreka:backup {--verify= : Verify and restore an existing backup into memory only}';

    protected $description = 'Create a private local SQLite/media/key backup or run a non-destructive restore drill';

    public function handle(LocalBackup $backup): int
    {
        try {
            if ($path = $this->option('verify')) {
                $this->line(json_encode($backup->verify($path), JSON_PRETTY_PRINT));
            } else {
                $this->info(__('operations.backup_ok').$backup->create());
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            app(ErrorRecorder::class)->captureThrowable($e, ['command' => 'gavreka:backup', 'verify' => (bool) $this->option('verify')], 'cli', true);
            $this->error(__('operations.backup_failed'));

            return self::FAILURE;
        }
    }
}
