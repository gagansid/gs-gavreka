<?php

namespace App\Services\Queue;

use App\Jobs\ManagedJob;
use App\Models\QueueChannel;
use App\Models\QueueJobEvent;
use App\Models\QueueJobRun;
use App\Models\QueueStatus;
use App\Services\ErrorTracking\ErrorRecorder;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Fail-safe lifecycle tracker and real-time progress recorder for all Laravel Queue jobs.
 * Captures both ManagedJob instances (with granular progress checkpoints) and standard Laravel jobs.
 */
class QueueTracker
{
    public const MAX_EVENTS_PER_RUN = 100;

    public const PROGRESS_EVENT_MIN_DELTA = 5;

    public const PROGRESS_EVENT_MIN_SECONDS = 2;

    private static bool $tracking = false;

    /**
     * Bounded in-memory cache of recently constructed ManagedJob metadata so sync queue runs
     * (which skip JobQueued) receive the same rich metadata without unserializing payloads.
     *
     * @var array<string, array<string, mixed>>
     */
    private static array $rememberedMetadata = [];

    /** @var array<string, array{percent: int, time: float}> */
    private static array $lastProgressEvent = [];

    public function __construct(
        private readonly ErrorRecorder $errorRecorder,
        private readonly QueueAlertNotifier $notifier,
    ) {}

    public static function resetGuards(): void
    {
        self::$tracking = false;
        self::$rememberedMetadata = [];
        self::$lastProgressEvent = [];
    }

    public static function rememberManagedJob(object $job): void
    {
        if (! method_exists($job, 'queueRunId')) {
            return;
        }

        try {
            $runId = (string) $job->queueRunId();
            if ($runId === '') {
                return;
            }

            if (count(self::$rememberedMetadata) >= 200) {
                array_shift(self::$rememberedMetadata);
            }

            $subject = method_exists($job, 'subjectReference') ? $job->subjectReference() : null;
            $payloadSummary = method_exists($job, 'safePayloadSummary') ? $job->safePayloadSummary() : [];
            $retrySpec = method_exists($job, 'retrySpec') ? $job->retrySpec() : null;

            self::$rememberedMetadata[$runId] = [
                'channel_code' => method_exists($job, 'queueChannelCode') ? (string) $job->queueChannelCode() : QueueChannel::CODE_SYSTEM,
                'display_name' => method_exists($job, 'displayTitle') ? (string) $job->displayTitle() : class_basename($job::class),
                'job_class' => $job::class,
                'payload_summary' => is_array($payloadSummary) ? QueuePayloadSanitizer::sanitizeArray($payloadSummary) : null,
                'subject_type' => is_array($subject) && isset($subject['type']) ? Str::limit((string) $subject['type'], 120, '') : null,
                'subject_id' => is_array($subject) && isset($subject['id']) ? Str::limit((string) $subject['id'], 64, '') : null,
                'subject_label' => is_array($subject) && isset($subject['label']) ? QueuePayloadSanitizer::sanitizeString((string) $subject['label'], 255) : null,
                'retry_spec' => is_array($retrySpec) ? array_merge(['job_class' => $job::class], $retrySpec) : null,
                'batch_id' => property_exists($job, 'batchId') && filled($job->batchId) ? (string) $job->batchId : null,
                'parent_run_id' => property_exists($job, 'parentRunId') && filled($job->parentRunId) ? (string) $job->parentRunId : null,
                'triggered_by' => property_exists($job, 'triggeredById') && filled($job->triggeredById) ? (string) $job->triggeredById : null,
                'triggered_by_name' => property_exists($job, 'triggeredByName') && filled($job->triggeredByName) ? Str::limit((string) $job->triggeredByName, 255, '') : null,
                'tries' => property_exists($job, 'tries') && is_numeric($job->tries) ? (int) $job->tries : null,
                'timeout' => property_exists($job, 'timeout') && is_numeric($job->timeout) ? (int) $job->timeout : null,
            ];
        } catch (\Throwable) {
            // Never disrupt job instantiation.
        }
    }

    public function resolveChannel(?string $channelCode, ?string $queueName): ?QueueChannel
    {
        if (! $this->tablesReady()) {
            return null;
        }

        if (filled($channelCode)) {
            $byCode = QueueChannel::query()->where('code', strtolower(trim((string) $channelCode)))->first();
            if ($byCode) {
                return $byCode;
            }
        }

        if (filled($queueName)) {
            $normalized = strtolower(trim((string) $queueName));
            $byQueue = QueueChannel::query()->where('queue_name', $normalized)->first()
                ?? QueueChannel::query()->where('code', $normalized)->first();
            if ($byQueue) {
                return $byQueue;
            }
        }

        return QueueChannel::query()->where('code', QueueChannel::CODE_SYSTEM)->first()
            ?? QueueChannel::query()->orderBy('sort_order')->first();
    }

    public function resolveStatus(string $code): ?QueueStatus
    {
        if (! $this->tablesReady()) {
            return null;
        }

        return QueueStatus::query()->where('code', $code)->first();
    }

    public function handleJobQueued(JobQueued $event): void
    {
        $this->runGuarded(function () use ($event): void {
            $payload = $event->payload();
            $jobObject = is_object($event->job) ? $event->job : null;

            if ($jobObject !== null) {
                self::rememberManagedJob($jobObject);
            }

            $runUuid = $this->extractRunUuid($jobObject, $payload);
            $jobUuid = isset($payload['uuid']) && is_string($payload['uuid']) ? $payload['uuid'] : null;
            $laravelJobId = $event->id !== null ? (string) $event->id : null;
            $queueName = $this->extractQueueName($jobObject, $payload);
            $meta = $runUuid !== null ? (self::$rememberedMetadata[$runUuid] ?? null) : null;

            $channel = $this->resolveChannel($meta['channel_code'] ?? null, $queueName);
            $queuedStatus = $this->resolveStatus(QueueStatus::CODE_QUEUED);
            if (! $channel || ! $queuedStatus) {
                return;
            }

            // If this run UUID already exists in a terminal state (e.g. raw `queue:retry`), spawn a child run.
            $existing = $runUuid !== null ? QueueJobRun::withTrashed()->find($runUuid) : null;
            $parentRunId = $meta['parent_run_id'] ?? null;

            if ($existing !== null) {
                if (! $existing->isTerminal()) {
                    $existing->forceFill([
                        'connection' => $event->connectionName,
                        'queue_name' => $queueName,
                        'laravel_job_id' => $laravelJobId ?? $existing->laravel_job_id,
                        'laravel_job_uuid' => $jobUuid ?? $existing->laravel_job_uuid,
                        'batch_id' => $meta['batch_id'] ?? $existing->batch_id,
                    ])->saveQuietly();

                    return;
                }

                $parentRunId = $existing->id;
                $runUuid = (string) Str::uuid7();
            }

            $now = now('UTC');
            $jobClass = (string) ($meta['job_class']
                ?? ($payload['data']['commandName'] ?? null)
                ?? ($payload['displayName'] ?? null)
                ?? ($jobObject ? $jobObject::class : 'UnknownJob'));
            $displayName = (string) ($meta['display_name'] ?? class_basename($jobClass));
            $maxTries = (int) ($meta['tries'] ?? $payload['maxTries'] ?? $channel->default_max_tries ?? 3);
            $timeout = (int) ($meta['timeout'] ?? $payload['timeout'] ?? $channel->default_timeout_seconds ?? 120);

            $run = new QueueJobRun;
            if ($runUuid !== null && Str::isUuid($runUuid)) {
                $run->id = $runUuid;
            }
            $run->forceFill([
                'reference_code' => QueueJobRun::generateReferenceCode(),
                'queue_channel_id' => $channel->id,
                'queue_status_id' => $queuedStatus->id,
                'connection' => Str::limit($event->connectionName, 48, ''),
                'queue_name' => Str::limit($queueName, 48, ''),
                'laravel_job_id' => $laravelJobId,
                'laravel_job_uuid' => $jobUuid,
                'batch_id' => $meta['batch_id'] ?? ($this->extractBatchId($jobObject, $payload)),
                'parent_run_id' => $parentRunId,
                'job_class' => Str::limit($jobClass, 255, ''),
                'display_name' => QueuePayloadSanitizer::sanitizeString($displayName, 255),
                'subject_type' => $meta['subject_type'] ?? null,
                'subject_id' => $meta['subject_id'] ?? null,
                'subject_label' => $meta['subject_label'] ?? null,
                'priority' => $channel->priority,
                'attempts' => 0,
                'max_tries' => max(1, $maxTries),
                'timeout_seconds' => max(15, $timeout),
                'progress_percent' => 0,
                'processed_items' => 0,
                'total_items' => null,
                'current_step' => __('queues.steps.queued'),
                'payload_summary' => $meta['payload_summary'] ?? null,
                'retry_spec' => $meta['retry_spec'] ?? null,
                'triggered_by' => $meta['triggered_by'] ?? null,
                'triggered_by_name' => $meta['triggered_by_name'] ?? null,
                'queued_at' => $now,
                'available_at' => $now,
            ]);
            $run->saveQuietly();

            $this->appendEvent($run, QueueJobEvent::EVENT_QUEUED, 0, 0, __('queues.events.queued_message', ['queue' => $queueName]), [
                'connection' => $event->connectionName,
                'queue' => $queueName,
            ]);
        });
    }

    public function handleJobProcessing(JobProcessing $event): void
    {
        $this->runGuarded(function () use ($event): void {
            $payload = $event->job->payload();
            $run = $this->findOrCreateRunForJob($event->connectionName, $event->job, $payload);
            if (! $run) {
                return;
            }

            $run->loadMissing('status');

            // If cancelled before worker picked it up, abort cleanly without running.
            if ($run->isCancelled() || $run->is_cancellation_requested) {
                $event->job->delete();
                if (! $run->isCancelled()) {
                    $this->markCancelled($run, $run->cancellation_reason);
                }

                return;
            }

            $processingStatus = $this->resolveStatus(QueueStatus::CODE_PROCESSING);
            if (! $processingStatus) {
                return;
            }

            $now = now('UTC');
            $attempts = max($run->attempts + 1, (int) $event->job->attempts());

            $run->forceFill([
                'queue_status_id' => $processingStatus->id,
                'laravel_job_id' => $event->job->getJobId() !== '' ? (string) $event->job->getJobId() : $run->laravel_job_id,
                'laravel_job_uuid' => $event->job->uuid() ?: $run->laravel_job_uuid,
                'attempts' => $attempts,
                'started_at' => $run->started_at ?? $now,
                'last_heartbeat_at' => $now,
                'worker_host' => Str::limit((string) gethostname(), 120, ''),
                'current_step' => __('queues.steps.processing'),
                'error_class' => null,
                'error_message' => null,
            ])->saveQuietly();
            $run->setRelation('status', $processingStatus);

            $this->appendEvent($run, QueueJobEvent::EVENT_STARTED, $attempts, (int) $run->progress_percent, __('queues.events.started_message', ['attempt' => $attempts]), [
                'worker_host' => $run->worker_host,
            ]);
        });
    }

    public function handleJobProcessed(JobProcessed $event): void
    {
        $this->runGuarded(function () use ($event): void {
            $payload = $event->job->payload();
            $run = $this->findRunFromPayload($event->job, $payload);
            if (! $run) {
                return;
            }

            $run->loadMissing('status');
            if ($run->isCancelled() || $run->isFailed()) {
                return;
            }

            $completedStatus = $this->resolveStatus(QueueStatus::CODE_COMPLETED);
            if (! $completedStatus) {
                return;
            }

            $now = now('UTC');
            $durationMs = $run->started_at ? (int) max(0, $run->started_at->diffInMilliseconds($now)) : 0;

            $run->forceFill([
                'queue_status_id' => $completedStatus->id,
                'progress_percent' => 100,
                'processed_items' => $run->total_items !== null ? $run->total_items : $run->processed_items,
                'current_step' => __('queues.steps.completed'),
                'finished_at' => $now,
                'last_heartbeat_at' => $now,
                'duration_ms' => $durationMs,
            ])->saveQuietly();
            $run->setRelation('status', $completedStatus);

            $this->appendEvent($run, QueueJobEvent::EVENT_COMPLETED, (int) $run->attempts, 100, __('queues.events.completed_message', ['duration' => $run->formattedDuration()]), [
                'duration_ms' => $durationMs,
            ]);

            unset(self::$rememberedMetadata[$run->id], self::$lastProgressEvent[$run->id]);
        });
    }

    public function handleJobExceptionOccurred(JobExceptionOccurred $event): void
    {
        $this->runGuarded(function () use ($event): void {
            $payload = $event->job->payload();
            $run = $this->findRunFromPayload($event->job, $payload);
            if (! $run) {
                return;
            }

            if ($event->exception instanceof JobCancelledException) {
                $this->markCancelled($run, $run->cancellation_reason);

                return;
            }

            $attempts = max((int) $run->attempts, (int) $event->job->attempts());
            $maxTries = max(1, (int) ($run->max_tries ?: ($event->job->maxTries() ?? 1)));
            $willRetry = $event->connectionName !== 'sync' && $attempts < $maxTries && ! $event->job->hasFailed();

            $sanitizedMessage = QueuePayloadSanitizer::sanitizeString($event->exception->getMessage(), 4000);

            if ($willRetry) {
                $retryingStatus = $this->resolveStatus(QueueStatus::CODE_RETRYING);
                if (! $retryingStatus) {
                    return;
                }

                $run->forceFill([
                    'queue_status_id' => $retryingStatus->id,
                    'attempts' => $attempts,
                    'error_class' => Str::limit($event->exception::class, 255, ''),
                    'error_message' => $sanitizedMessage,
                    'current_step' => __('queues.steps.retrying', ['attempt' => $attempts, 'max' => $maxTries]),
                    'last_heartbeat_at' => now('UTC'),
                ])->saveQuietly();
                $run->setRelation('status', $retryingStatus);

                $this->appendEvent($run, QueueJobEvent::EVENT_RETRYING, $attempts, (int) $run->progress_percent, __('queues.events.retrying_message', [
                    'attempt' => $attempts,
                    'max' => $maxTries,
                    'error' => Str::limit($sanitizedMessage, 240),
                ]));

                return;
            }

            // On sync queue (or single-attempt failure without separate failed event), record failure immediately.
            if ($event->connectionName === 'sync') {
                $this->recordFailure($run, $event->exception, $event->job->uuid(), $attempts);
            }
        });
    }

    public function handleJobFailed(JobFailed $event): void
    {
        $this->runGuarded(function () use ($event): void {
            $payload = $event->job->payload();
            $run = $this->findOrCreateRunForJob($event->connectionName, $event->job, $payload);
            if (! $run) {
                return;
            }

            if ($event->exception instanceof JobCancelledException) {
                $this->markCancelled($run, $run->cancellation_reason);

                return;
            }

            $attempts = max((int) $run->attempts, (int) $event->job->attempts());
            $this->recordFailure($run, $event->exception, $event->job->uuid(), $attempts);
        });
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function updateProgress(
        string $runId,
        int $percent,
        ?string $step = null,
        ?int $processed = null,
        ?int $total = null,
        array $meta = [],
    ): void {
        $this->runGuarded(function () use ($runId, $percent, $step, $processed, $total, $meta): void {
            $run = QueueJobRun::withTrashed()->find($runId);
            if (! $run) {
                return;
            }

            $clamped = max(0, min(100, $percent));
            $now = now('UTC');
            $cleanStep = $step !== null ? QueuePayloadSanitizer::sanitizeString($step, 255) : $run->current_step;

            $updates = [
                'progress_percent' => $clamped,
                'current_step' => $cleanStep,
                'last_heartbeat_at' => $now,
            ];
            if ($processed !== null) {
                $updates['processed_items'] = max(0, $processed);
            }
            if ($total !== null) {
                $updates['total_items'] = max(0, $total);
            }

            $previousStep = $run->current_step;
            $run->forceFill($updates)->saveQuietly();

            // Throttle progress timeline events to protect database during tight loops.
            $last = self::$lastProgressEvent[$runId] ?? null;
            $nowFloat = microtime(true);
            $stepChanged = $step !== null && $cleanStep !== $previousStep;
            $percentDelta = $last === null ? 100 : abs($clamped - $last['percent']);
            $elapsed = $last === null ? 999.0 : ($nowFloat - $last['time']);

            if ($stepChanged || $clamped === 100 || $percentDelta >= self::PROGRESS_EVENT_MIN_DELTA || $elapsed >= self::PROGRESS_EVENT_MIN_SECONDS) {
                self::$lastProgressEvent[$runId] = ['percent' => $clamped, 'time' => $nowFloat];

                $msg = filled($cleanStep)
                    ? $cleanStep
                    : __('queues.events.progress_message', ['percent' => $clamped]);

                $context = $meta !== [] ? QueuePayloadSanitizer::sanitizeArray($meta) : null;
                if ($processed !== null && $total !== null) {
                    $context = array_merge($context ?? [], ['processed' => $processed, 'total' => $total]);
                }

                $this->appendEvent($run, QueueJobEvent::EVENT_PROGRESS, (int) $run->attempts, $clamped, $msg, $context);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function recordStep(string $runId, string $message, array $context = [], ?int $percent = null): void
    {
        $this->runGuarded(function () use ($runId, $message, $context, $percent): void {
            $run = QueueJobRun::withTrashed()->find($runId);
            if (! $run) {
                return;
            }

            $cleanMessage = QueuePayloadSanitizer::sanitizeString($message, 500);
            $updates = [
                'current_step' => Str::limit($cleanMessage, 255, '…'),
                'last_heartbeat_at' => now('UTC'),
            ];
            if ($percent !== null) {
                $updates['progress_percent'] = max(0, min(100, $percent));
            }
            $run->forceFill($updates)->saveQuietly();

            $this->appendEvent(
                $run,
                QueueJobEvent::EVENT_STEP,
                (int) $run->attempts,
                (int) $run->progress_percent,
                $cleanMessage,
                $context !== [] ? QueuePayloadSanitizer::sanitizeArray($context) : null,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    public function setResultSummary(string $runId, array $summary): void
    {
        $this->runGuarded(function () use ($runId, $summary): void {
            $run = QueueJobRun::withTrashed()->find($runId);
            if (! $run) {
                return;
            }

            $run->forceFill([
                'result_summary' => QueuePayloadSanitizer::sanitizeArray($summary),
                'last_heartbeat_at' => now('UTC'),
            ])->saveQuietly();
        });
    }

    public function isCancellationRequested(string $runId): bool
    {
        if (! $this->tablesReady()) {
            return false;
        }

        try {
            $row = QueueJobRun::withTrashed()
                ->with('status')
                ->whereKey($runId)
                ->first(['id', 'queue_status_id', 'is_cancellation_requested']);

            if (! $row) {
                return false;
            }

            return $row->is_cancellation_requested || $row->status?->code === QueueStatus::CODE_CANCELLED;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    public function appendEvent(
        QueueJobRun $run,
        string $eventType,
        int $attempt,
        int $progressPercent,
        string $message,
        ?array $context = null,
    ): void {
        if (! Schema::hasTable('queue_job_events')) {
            return;
        }

        QueueJobEvent::create([
            'queue_job_run_id' => $run->id,
            'event_type' => $eventType,
            'attempt' => max(0, $attempt),
            'progress_percent' => max(0, min(100, $progressPercent)),
            'message' => Str::limit(QueuePayloadSanitizer::sanitizeString($message, 500), 500, '…'),
            'context' => $context !== null && $context !== [] ? QueuePayloadSanitizer::sanitizeArray($context) : null,
            'occurred_at' => now('UTC'),
        ]);

        // Cap stored timeline events per job run to prevent unbounded table growth.
        $excess = QueueJobEvent::query()
            ->where('queue_job_run_id', $run->id)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->skip(self::MAX_EVENTS_PER_RUN)
            ->take(25)
            ->pluck('id');

        if ($excess->isNotEmpty()) {
            QueueJobEvent::query()->whereIn('id', $excess)->delete();
        }
    }

    public function markCancelled(QueueJobRun $run, ?string $reason = null): void
    {
        $cancelledStatus = $this->resolveStatus(QueueStatus::CODE_CANCELLED);
        if (! $cancelledStatus) {
            return;
        }

        $now = now('UTC');
        $durationMs = $run->started_at ? (int) max(0, $run->started_at->diffInMilliseconds($now)) : null;

        $run->forceFill([
            'queue_status_id' => $cancelledStatus->id,
            'is_cancellation_requested' => true,
            'cancelled_at' => $run->cancelled_at ?? $now,
            'finished_at' => $run->finished_at ?? $now,
            'duration_ms' => $durationMs,
            'current_step' => __('queues.steps.cancelled'),
            'cancellation_reason' => $reason !== null ? QueuePayloadSanitizer::sanitizeString($reason, 1000) : $run->cancellation_reason,
        ])->saveQuietly();
        $run->setRelation('status', $cancelledStatus);

        $this->appendEvent($run, QueueJobEvent::EVENT_CANCELLED, (int) $run->attempts, (int) $run->progress_percent, __('queues.events.cancelled_message'), $reason ? ['reason' => $reason] : null);
        unset(self::$rememberedMetadata[$run->id], self::$lastProgressEvent[$run->id]);
    }

    private function recordFailure(QueueJobRun $run, \Throwable $exception, ?string $failedJobUuid, int $attempts): void
    {
        $run->loadMissing(['status', 'channel']);
        if ($run->isFailed() && $run->finished_at !== null) {
            // Avoid double-recording if both JobExceptionOccurred (sync) and JobFailed fire.
            if (filled($failedJobUuid) && blank($run->failed_job_uuid)) {
                $run->forceFill(['failed_job_uuid' => $failedJobUuid])->saveQuietly();
            }

            return;
        }

        $failedStatus = $this->resolveStatus(QueueStatus::CODE_FAILED);
        if (! $failedStatus) {
            return;
        }

        $now = now('UTC');
        $durationMs = $run->started_at ? (int) max(0, $run->started_at->diffInMilliseconds($now)) : 0;
        $sanitizedMessage = QueuePayloadSanitizer::sanitizeString($exception->getMessage() !== '' ? $exception->getMessage() : class_basename($exception), 4000);
        $frames = QueuePayloadSanitizer::formatTrace($exception);

        $errorLog = $this->errorRecorder->captureThrowable(
            e: $exception,
            extraContext: [
                'queue_reference' => $run->reference_code,
                'queue_channel' => $run->channel?->code ?? $run->queue_name,
                'job_class' => $run->job_class,
                'attempts' => $attempts,
            ],
            explicitSource: 'queue',
            force: true,
        );

        $run->forceFill([
            'queue_status_id' => $failedStatus->id,
            'attempts' => $attempts,
            'error_class' => Str::limit($exception::class, 255, ''),
            'error_message' => $sanitizedMessage,
            'error_trace' => json_encode($frames, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null,
            'failed_job_uuid' => $failedJobUuid ?: $run->failed_job_uuid,
            'system_error_log_id' => $errorLog?->id ?? $run->system_error_log_id,
            'current_step' => __('queues.steps.failed'),
            'finished_at' => $now,
            'last_heartbeat_at' => $now,
            'duration_ms' => $durationMs,
        ])->saveQuietly();
        $run->setRelation('status', $failedStatus);

        $this->appendEvent($run, QueueJobEvent::EVENT_FAILED, $attempts, (int) $run->progress_percent, __('queues.events.failed_message', [
            'error' => Str::limit($sanitizedMessage, 280),
        ]), [
            'error_class' => class_basename($exception),
            'error_log_reference' => $errorLog?->reference_code,
        ]);

        $this->notifier->notifyFailed($run);
        unset(self::$rememberedMetadata[$run->id], self::$lastProgressEvent[$run->id]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function findOrCreateRunForJob(string $connectionName, Job $job, array $payload): ?QueueJobRun
    {
        $existing = $this->findRunFromPayload($job, $payload);
        if ($existing !== null) {
            return $existing;
        }

        $runUuid = $this->extractRunUuid(null, $payload);
        $meta = $runUuid !== null ? (self::$rememberedMetadata[$runUuid] ?? null) : null;
        $queueName = $job->getQueue() ?: $this->extractQueueName(null, $payload);

        $channel = $this->resolveChannel($meta['channel_code'] ?? null, $queueName);
        $queuedStatus = $this->resolveStatus(QueueStatus::CODE_QUEUED);
        if (! $channel || ! $queuedStatus) {
            return null;
        }

        $now = now('UTC');
        $jobClass = (string) ($meta['job_class'] ?? ($payload['data']['commandName'] ?? null) ?? ($payload['displayName'] ?? $job->resolveName()));
        $displayName = (string) ($meta['display_name'] ?? class_basename($jobClass));
        $maxTries = (int) ($meta['tries'] ?? $payload['maxTries'] ?? $job->maxTries() ?? $channel->default_max_tries ?? 3);
        $timeout = (int) ($meta['timeout'] ?? $payload['timeout'] ?? $job->timeout() ?? $channel->default_timeout_seconds ?? 120);

        $run = new QueueJobRun;
        if ($runUuid !== null && Str::isUuid($runUuid) && ! QueueJobRun::withTrashed()->whereKey($runUuid)->exists()) {
            $run->id = $runUuid;
        }
        $run->forceFill([
            'reference_code' => QueueJobRun::generateReferenceCode(),
            'queue_channel_id' => $channel->id,
            'queue_status_id' => $queuedStatus->id,
            'connection' => Str::limit($connectionName, 48, ''),
            'queue_name' => Str::limit($queueName, 48, ''),
            'laravel_job_id' => $job->getJobId() !== '' ? (string) $job->getJobId() : null,
            'laravel_job_uuid' => $job->uuid() ?: ($payload['uuid'] ?? null),
            'batch_id' => $meta['batch_id'] ?? $this->extractBatchId(null, $payload),
            'parent_run_id' => $meta['parent_run_id'] ?? null,
            'job_class' => Str::limit($jobClass, 255, ''),
            'display_name' => QueuePayloadSanitizer::sanitizeString($displayName, 255),
            'subject_type' => $meta['subject_type'] ?? null,
            'subject_id' => $meta['subject_id'] ?? null,
            'subject_label' => $meta['subject_label'] ?? null,
            'priority' => $channel->priority,
            'attempts' => 0,
            'max_tries' => max(1, $maxTries),
            'timeout_seconds' => max(15, $timeout),
            'progress_percent' => 0,
            'processed_items' => 0,
            'current_step' => __('queues.steps.queued'),
            'payload_summary' => $meta['payload_summary'] ?? null,
            'retry_spec' => $meta['retry_spec'] ?? null,
            'triggered_by' => $meta['triggered_by'] ?? null,
            'triggered_by_name' => $meta['triggered_by_name'] ?? null,
            'queued_at' => $now,
            'available_at' => $now,
        ]);
        $run->saveQuietly();

        $this->appendEvent($run, QueueJobEvent::EVENT_QUEUED, 0, 0, __('queues.events.queued_message', ['queue' => $queueName]), [
            'connection' => $connectionName,
            'queue' => $queueName,
        ]);

        return $run;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function findRunFromPayload(Job $job, array $payload): ?QueueJobRun
    {
        // Match exact laravel_job_uuid first so Strategy 2 `queue:retry` binds to the newly
        // spawned child QueueJobRun instead of mutating the original terminal run whose old
        // queueRunUuid still lives inside the serialized command.
        $jobUuid = $job->uuid() ?: (isset($payload['uuid']) && is_string($payload['uuid']) ? $payload['uuid'] : null);
        if (filled($jobUuid)) {
            $byUuid = QueueJobRun::withTrashed()->where('laravel_job_uuid', $jobUuid)->latest('queued_at')->first();
            if ($byUuid) {
                return $byUuid;
            }
        }

        $runUuid = $this->extractRunUuid(null, $payload);
        if ($runUuid !== null) {
            $byRunId = QueueJobRun::withTrashed()->find($runUuid);
            if ($byRunId) {
                return $byRunId;
            }
        }

        $jobId = $job->getJobId();
        if (filled($jobId)) {
            return QueueJobRun::withTrashed()->where('laravel_job_id', (string) $jobId)->latest('queued_at')->first();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function serializedCommand(array $payload): ?string
    {
        $serialized = $payload['data']['command'] ?? null;
        if (! is_string($serialized) || $serialized === '') {
            return null;
        }

        if (str_starts_with($serialized, 'O:')) {
            return $serialized;
        }

        try {
            $decrypted = Crypt::decrypt($serialized);

            return is_string($decrypted) ? $decrypted : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractRunUuid(?object $jobObject, array $payload): ?string
    {
        if ($jobObject !== null && property_exists($jobObject, 'queueRunUuid') && is_string($jobObject->queueRunUuid) && Str::isUuid($jobObject->queueRunUuid)) {
            return $jobObject->queueRunUuid;
        }

        $serialized = $this->serializedCommand($payload);
        if (is_string($serialized) && preg_match('/"queueRunUuid";s:\d+:"([0-9a-f\-]{36})"/i', $serialized, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractBatchId(?object $jobObject, array $payload): ?string
    {
        if ($jobObject !== null && property_exists($jobObject, 'batchId') && is_string($jobObject->batchId) && $jobObject->batchId !== '') {
            return $jobObject->batchId;
        }

        $serialized = $this->serializedCommand($payload);
        if (is_string($serialized) && preg_match('/"batchId";s:\d+:"([0-9a-f\-]{36})"/i', $serialized, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractQueueName(?object $jobObject, array $payload): string
    {
        if ($jobObject !== null && property_exists($jobObject, 'queue') && is_string($jobObject->queue) && trim($jobObject->queue) !== '') {
            return trim($jobObject->queue);
        }

        $serialized = $this->serializedCommand($payload);
        if (is_string($serialized) && preg_match('/"queue";s:\d+:"([a-z0-9_\-]+)"/i', $serialized, $m) === 1) {
            return strtolower($m[1]);
        }

        return (string) config('queue.connections.'.config('queue.default', 'database').'.queue', 'default');
    }

    private function runGuarded(callable $callback): void
    {
        if (self::$tracking) {
            return;
        }

        self::$tracking = true;
        try {
            if (! $this->tablesReady()) {
                return;
            }

            $callback();
        } catch (\Throwable $e) {
            try {
                Log::channel('operations')->warning('Queue tracker fallback triggered', [
                    '_error_tracker_internal' => true,
                    'error' => class_basename($e),
                ]);
            } catch (\Throwable) {
                // Guarantee zero cascading failures inside queue lifecycle listeners.
            }
        } finally {
            self::$tracking = false;
        }
    }

    private function tablesReady(): bool
    {
        try {
            return Schema::hasTable('queue_job_runs')
                && Schema::hasTable('queue_channels')
                && Schema::hasTable('queue_statuses');
        } catch (\Throwable) {
            return false;
        }
    }
}
