<?php

namespace App\Jobs\Backup;

use App\Jobs\ManagedJob;
use App\Models\QueueChannel;
use App\Services\LocalBackup;

/**
 * Queued local backup + in-memory restore verification job on the `backup` channel
 * with step-by-step progress reporting and cooperative cancellation checkpoints.
 */
class RunLocalBackupJob extends ManagedJob
{
    public function __construct(
        public string $reason = 'manual',
    ) {
        parent::__construct();
    }

    public function queueChannelCode(): string
    {
        return QueueChannel::CODE_BACKUP;
    }

    public function displayTitle(): string
    {
        return __('queues.jobs.local_backup');
    }

    public function safePayloadSummary(): array
    {
        return [
            'reason' => $this->reason,
            'restore_drill' => ':memory:',
        ];
    }

    public function subjectReference(): ?array
    {
        return [
            'type' => 'LocalBackup',
            'label' => __('queues.jobs.local_backup'),
        ];
    }

    public function retrySpec(): ?array
    {
        return ['reason' => $this->reason];
    }

    public static function fromRetrySpec(array $spec): ?static
    {
        return new static(reason: (string) ($spec['reason'] ?? 'manual'));
    }

    public function handle(LocalBackup $backup): void
    {
        $this->checkCancellation();
        $this->reportProgress(5, __('queues.backup_steps.preparing'), 0, 5);

        $stepIndex = 0;
        $dir = $backup->create(function (int $percent, string $step) use (&$stepIndex): void {
            $this->checkCancellation();
            $stepIndex = min(5, $stepIndex + 1);
            $this->reportProgress($percent, $step, $stepIndex, 5);
        });

        $verificationPath = $dir.'/verification.json';
        $verification = is_file($verificationPath)
            ? json_decode((string) file_get_contents($verificationPath), true)
            : null;

        // Only expose safe folder basename and counts — never absolute server paths or secrets.
        $this->setResultSummary([
            'backup_name' => basename($dir),
            'files_checked' => is_array($verification) ? ($verification['files_checked'] ?? null) : null,
            'encrypted_values_checked' => is_array($verification) ? ($verification['encrypted_values_checked'] ?? null) : null,
            'restored_to' => ':memory:',
        ]);
    }
}
