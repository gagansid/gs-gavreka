<?php

namespace App\Jobs\Concerns;

use App\Models\QueueChannel;
use App\Services\Queue\JobCancelledException;
use App\Services\Queue\QueueTracker;
use Illuminate\Support\Str;

/**
 * Provides standardized progress reporting, step logging, cancellation checkpoints,
 * and safe metadata extraction for any Laravel ShouldQueue job in Gavreka.
 */
trait TracksQueueProgress
{
    public string $queueRunUuid = '';

    public ?string $parentRunId = null;

    public ?string $triggeredById = null;

    public ?string $triggeredByName = null;

    protected function initializeQueueTracking(): void
    {
        if ($this->queueRunUuid === '') {
            $this->queueRunUuid = (string) Str::uuid7();
        }

        if ($this->triggeredById === null) {
            try {
                $user = auth()->user();
                if ($user) {
                    $this->triggeredById = (string) $user->getKey();
                    $this->triggeredByName = (string) ($user->name ?? '');
                }
            } catch (\Throwable) {
                // Ignore auth lookup errors in CLI/worker contexts.
            }
        }

        try {
            $channel = app(QueueTracker::class)->resolveChannel($this->queueChannelCode(), null);
            if ($channel instanceof QueueChannel) {
                if (property_exists($this, 'queue') && blank($this->queue)) {
                    $this->onQueue($channel->queue_name);
                }
                if (property_exists($this, 'tries') && $this->tries === null) {
                    $this->tries = max(1, (int) $channel->default_max_tries);
                }
                if (property_exists($this, 'timeout') && $this->timeout === null) {
                    $this->timeout = max(15, (int) $channel->default_timeout_seconds);
                }
            }
        } catch (\Throwable) {
            // Keep job constructable even before queue tables are migrated.
        }

        QueueTracker::rememberManagedJob($this);
    }

    public function queueRunId(): string
    {
        if ($this->queueRunUuid === '') {
            $this->queueRunUuid = (string) Str::uuid7();
        }

        return $this->queueRunUuid;
    }

    public function queueChannelCode(): string
    {
        return QueueChannel::CODE_SYSTEM;
    }

    public function displayTitle(): string
    {
        return class_basename(static::class);
    }

    /**
     * Safe metadata displayed in the Queue Monitor UI (always sanitized before storage).
     *
     * @return array<string, mixed>
     */
    public function safePayloadSummary(): array
    {
        return [];
    }

    /**
     * Optional domain subject metadata: ['type' => 'ClientPaymentTerm', 'id' => '...', 'label' => '...'].
     *
     * @return array{type?: string, id?: string, label?: string}|null
     */
    public function subjectReference(): ?array
    {
        return null;
    }

    /**
     * Non-secret reconstructable retry parameters stored encrypted on queue_job_runs so
     * cancelled or sync-failed ManagedJobs can be safely re-dispatched by authorized admins.
     *
     * @return array<string, mixed>|null
     */
    public function retrySpec(): ?array
    {
        return null;
    }

    /**
     * Reconstruct a fresh instance of this job from a stored retrySpec payload.
     *
     * @param  array<string, mixed>  $spec
     */
    public static function fromRetrySpec(array $spec): ?static
    {
        return null;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function reportProgress(
        int $percent,
        ?string $step = null,
        ?int $processed = null,
        ?int $total = null,
        array $meta = [],
    ): void {
        app(QueueTracker::class)->updateProgress(
            runId: $this->queueRunId(),
            percent: max(0, min(100, $percent)),
            step: $step,
            processed: $processed,
            total: $total,
            meta: $meta,
        );
    }

    protected function advanceProgress(int $processed, int $total, ?string $step = null): void
    {
        $safeTotal = max(1, $total);
        $safeProcessed = max(0, min($safeTotal, $processed));
        $percent = (int) round(($safeProcessed / $safeTotal) * 100);

        $this->reportProgress($percent, $step, $safeProcessed, $safeTotal);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    protected function recordStep(string $message, array $context = [], ?int $percent = null): void
    {
        app(QueueTracker::class)->recordStep($this->queueRunId(), $message, $context, $percent);
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    protected function setResultSummary(array $summary): void
    {
        app(QueueTracker::class)->setResultSummary($this->queueRunId(), $summary);
    }

    /**
     * Checks whether an administrator requested cancellation of this running job.
     *
     * @throws JobCancelledException
     */
    protected function checkCancellation(): void
    {
        if (app(QueueTracker::class)->isCancellationRequested($this->queueRunId())) {
            if (property_exists($this, 'job') && $this->job !== null) {
                $this->job->delete();
            }

            throw new JobCancelledException('Job execution cancelled by administrator.');
        }
    }
}
