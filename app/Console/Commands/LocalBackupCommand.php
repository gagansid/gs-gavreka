<?php

namespace App\Console\Commands;

use App\Services\ErrorTracking\ErrorRecorder;
use App\Services\LocalBackup;
use Illuminate\Console\Command;

class LocalBackupCommand extends Command
{
    protected $signature = 'gavreka:backup
        {--verify= : Verify and restore an existing backup into memory/stream only}
        {--keep= : Override how many newest local backups to retain during rotation}';

    protected $aliases = ['core:backup'];

    protected $description = 'Create a private local SQLite/MySQL/media/key backup (with rotation) or run a non-destructive verify drill';

    public function handle(LocalBackup $backup): int
    {
        try {
            if ($path = $this->option('verify')) {
                $this->line(json_encode($backup->verify($path), JSON_PRETTY_PRINT));
            } else {
                $created = $backup->create();
                if ($this->option('keep') !== null && is_numeric($this->option('keep'))) {
                    $backup->rotateBackups(null, max(1, (int) $this->option('keep')), $created);
                }
                $this->info(__('operations.backup_ok').$created);
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            app(ErrorRecorder::class)->captureThrowable($e, ['command' => 'gavreka:backup', 'verify' => (bool) $this->option('verify')], 'cli', true);
            $this->error(__('operations.backup_failed'));

            return self::FAILURE;
        }
    }
}
