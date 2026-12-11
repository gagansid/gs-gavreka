<?php

namespace App\Console\Commands;

use App\Services\Backup\OffsiteBackupReplicator;
use App\Services\ErrorTracking\ErrorRecorder;
use App\Services\LocalBackup;
use Illuminate\Console\Command;

class LocalBackupCommand extends Command
{
    protected $signature = 'gavreka:backup
        {--verify= : Verify and restore an existing backup into memory/stream only}
        {--keep= : Override how many newest local backups to retain during rotation}
        {--offsite : Force encrypted off-site S3/R2 replication after local backup verification}';

    protected $aliases = ['core:backup'];

    protected $description = 'Create a private local SQLite/MySQL/media/key backup (with optional S3/R2 encrypted sync) or run a non-destructive verify drill';

    public function handle(LocalBackup $backup, OffsiteBackupReplicator $offsite): int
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

                if ($this->option('offsite') || $offsite->isEnabled()) {
                    $sync = $offsite->syncVerifiedBackup($created);
                    $this->info(__('operations.offsite_backup_ok', ['key' => $sync['object_key']]));
                }
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            app(ErrorRecorder::class)->captureThrowable($e, ['command' => 'gavreka:backup', 'verify' => (bool) $this->option('verify')], 'cli', true);
            $this->error(__('operations.backup_failed'));

            return self::FAILURE;
        }
    }
}
