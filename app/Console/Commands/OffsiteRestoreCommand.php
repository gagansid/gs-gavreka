<?php

namespace App\Console\Commands;

use App\Services\Backup\OffsiteBackupReplicator;
use Illuminate\Console\Command;

class OffsiteRestoreCommand extends Command
{
    protected $signature = 'gavreka:offsite-restore {source : Object key in the bucket or path to a local .zip.enc file}';

    protected $aliases = ['core:offsite-restore'];

    protected $description = 'Decrypt and verify an off-site backup into a private folder without changing live data';

    public function handle(OffsiteBackupReplicator $offsite): int
    {
        try {
            $result = $offsite->restoreArchive((string) $this->argument('source'));
        } catch (\Throwable $e) {
            $this->error(__('operations.offsite_restore_failed', ['reason' => $e->getMessage()]));

            return self::FAILURE;
        }

        $this->info(__('operations.offsite_restore_ok', ['count' => $result['files_checked'], 'directory' => $result['directory']]));
        if ($result['skipped'] !== []) {
            $this->warn(__('operations.offsite_restore_skipped', ['files' => implode(', ', $result['skipped'])]));
        }

        return self::SUCCESS;
    }
}
