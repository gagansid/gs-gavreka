<?php

namespace App\Jobs\Backup;

use App\Jobs\ManagedJob;
use App\Models\QueueChannel;
use App\Services\Backup\OffsiteBackupReplicator;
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

    public function handle(LocalBackup $backup, OffsiteBackupReplicator $offsite): void
    {
        $this->checkCancellation();
        $totalSteps = $offsite->isEnabled() ? 6 : 5;
        $this->reportProgress(5, __('queues.backup_steps.preparing'), 0, $totalSteps);

        $stepIndex = 0;
        $dir = $backup->create(function (int $percent, string $step) use (&$stepIndex, $totalSteps, $offsite): void {
            $this->checkCancellation();
            $stepIndex = min(5, $stepIndex + 1);
            $scaledPercent = $offsite->isEnabled() ? min(92, $percent) : $percent;
            $this->reportProgress($scaledPercent, $step, $stepIndex, $totalSteps);
        });

        $offsiteSummary = null;
        if ($offsite->isEnabled()) {
            $this->checkCancellation();
            $this->reportProgress(95, __('queues.backup_steps.offsite_sync'), 5, $totalSteps);
            $offsiteSummary = $offsite->syncVerifiedBackup($dir);
            $this->reportProgress(100, __('queues.backup_steps.done'), $totalSteps, $totalSteps);
        }

        $verificationPath = $dir.'/verification.json';
        $verification = is_file($verificationPath)
            ? json_decode((string) file_get_contents($verificationPath), true)
            : null;

        // Only expose safe folder basename and counts — never absolute server paths or secrets.
        $this->setResultSummary(array_filter([
            'backup_name' => basename($dir),
            'files_checked' => is_array($verification) ? ($verification['files_checked'] ?? null) : null,
            'encrypted_values_checked' => is_array($verification) ? ($verification['encrypted_values_checked'] ?? null) : null,
            'restored_to' => ':memory:',
            'offsite_object_key' => $offsiteSummary['object_key'] ?? null,
        ], static fn (mixed $v): bool => $v !== null));
    }
}
