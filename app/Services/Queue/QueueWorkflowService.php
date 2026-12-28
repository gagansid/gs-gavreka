<?php

namespace App\Services\Queue;

use App\Jobs\Backup\RunLocalBackupJob;
use App\Jobs\Email\SendQueuedMailJob;
use App\Jobs\ManagedJob;
use App\Jobs\Payment\ProcessPaymentFollowUpJob;
use App\Jobs\WhatsApp\SendWhatsAppMessageJob;
use App\Models\QueueChannel;
use App\Models\QueueJobEvent;
use App\Models\QueueJobRun;
use App\Models\QueueStatus;
use App\Models\User;
use App\Services\MailSenderResolver;
use App\Services\WhatsAppChannel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Server-authorized transactional operations for retrying, cancelling, dispatching,
 * and processing queued jobs, plus worker heartbeat reporting.
 */
class QueueWorkflowService
{
    public const HEARTBEAT_RELATIVE_PATH = 'app/operations/queue-worker-heartbeat.json';

    public const HEARTBEAT_HEALTHY_SECONDS = 300;

    public function __construct(
        private readonly QueueTracker $tracker,
    ) {}

    /**
     * Retry a failed or cancelled QueueJobRun, creating a tracked child run or re-queuing
     * via Laravel's failed_jobs table.
     */
    public function retry(QueueJobRun $run, User $actor): QueueJobRun
    {
        abort_unless(Gate::forUser($actor)->allows('retry', $run), 403);

        $run->loadMissing(['status', 'channel']);

        if (! $run->canBeRetried()) {
            throw ValidationException::withMessages([
                'status' => __('queues.errors.cannot_retry'),
            ]);
        }

        // Strategy 1: Reconstruct ManagedJob safely from encrypted retry_spec (preferred: clean child lineage).
        if (is_array($run->retry_spec) && is_string($run->retry_spec['job_class'] ?? null)) {
            $class = $run->retry_spec['job_class'];
            if (is_subclass_of($class, ManagedJob::class)) {
                /** @var ManagedJob|null $job */
                $job = $class::fromRetrySpec($run->retry_spec);
                if ($job instanceof ManagedJob) {
                    $job->parentRunId = $run->id;
                    $job->triggeredById = (string) $actor->getKey();
                    $job->triggeredByName = $actor->name;
                    QueueTracker::rememberManagedJob($job);

                    $this->tracker->appendEvent(
                        $run,
                        QueueJobEvent::EVENT_MANUAL_RETRY,
                        (int) $run->attempts,
                        (int) $run->progress_percent,
                        __('queues.events.manual_retry_message', ['actor' => $actor->name]),
                    );

                    activity('gavreka')
                        ->causedBy($actor)
                        ->performedOn($run)
                        ->event('queue_job_retried')
                        ->withProperties([
                            'actor_name' => $actor->name,
                            'reference_code' => $run->reference_code,
                            'channel' => $run->channel?->code,
                            'new_run_id' => $job->queueRunId(),
                        ])
                        ->log('Queue job retried manually');

                    // Remove stale failed_jobs entry if present so Laravel does not keep duplicates.
                    if (filled($run->failed_job_uuid) && Schema::hasTable('failed_jobs')) {
                        DB::table('failed_jobs')->where('uuid', $run->failed_job_uuid)->delete();
                    }

                    dispatch($job);

                    return QueueJobRun::withTrashed()->find($job->queueRunId()) ?? $run->fresh(['channel', 'status']);
                }
            }
        }

        // Strategy 2: Fallback to Laravel's native queue:retry for raw failed_jobs entries.
        if (filled($run->failed_job_uuid) && Schema::hasTable('failed_jobs') && DB::table('failed_jobs')->where('uuid', $run->failed_job_uuid)->exists()) {
            $this->tracker->appendEvent(
                $run,
                QueueJobEvent::EVENT_MANUAL_RETRY,
                (int) $run->attempts,
                (int) $run->progress_percent,
                __('queues.events.manual_retry_message', ['actor' => $actor->name]),
            );

            activity('gavreka')
                ->causedBy($actor)
                ->performedOn($run)
                ->event('queue_job_retried')
                ->withProperties([
                    'actor_name' => $actor->name,
                    'reference_code' => $run->reference_code,
                    'failed_job_uuid' => $run->failed_job_uuid,
                ])
                ->log('Queue job retried via failed_jobs');

            Artisan::call('queue:retry', ['id' => [$run->failed_job_uuid]]);

            return $run->fresh(['channel', 'status']);
        }

        throw ValidationException::withMessages([
            'status' => __('queues.errors.retry_payload_missing'),
        ]);
    }

    /**
     * Cancel a queued/retrying job immediately (removing it from Laravel's jobs table),
     * or flag a currently processing job for cooperative checkpoint cancellation.
     */
    public function cancel(QueueJobRun $run, User $actor, ?string $reason = null): QueueJobRun
    {
        abort_unless(Gate::forUser($actor)->allows('cancel', $run), 403);

        return DB::transaction(function () use ($run, $actor, $reason): QueueJobRun {
            /** @var QueueJobRun $locked */
            $locked = QueueJobRun::query()->with(['status', 'channel'])->lockForUpdate()->findOrFail($run->getKey());

            if (! $locked->canBeCancelled()) {
                throw ValidationException::withMessages([
                    'status' => __('queues.errors.cannot_cancel'),
                ]);
            }

            $cleanReason = filled($reason) ? QueuePayloadSanitizer::sanitizeString($reason, 1000) : null;
            $previousStatusId = $locked->queue_status_id;

            if ($locked->isQueued() || $locked->isRetrying()) {
                $this->removeFromJobsTable($locked);
                $this->tracker->markCancelled($locked, $cleanReason);

                activity('gavreka')
                    ->causedBy($actor)
                    ->performedOn($locked)
                    ->event('queue_job_cancelled')
                    ->withProperties([
                        'actor_name' => $actor->name,
                        'old' => ['queue_status_id' => $previousStatusId],
                        'attributes' => ['queue_status_id' => $locked->queue_status_id, 'cancellation_reason' => $cleanReason],
                        'changed_fields' => ['queue_status_id', 'cancelled_at', 'cancellation_reason'],
                    ])
                    ->log('Queue job cancelled');

                return $locked->fresh(['channel', 'status']);
            }

            // Processing job: flag cooperative cancellation so ManagedJob::checkCancellation() stops safely.
            $locked->forceFill([
                'is_cancellation_requested' => true,
                'cancellation_reason' => $cleanReason,
            ])->saveQuietly();

            $this->tracker->appendEvent(
                $locked,
                QueueJobEvent::EVENT_CANCEL_REQUESTED,
                (int) $locked->attempts,
                (int) $locked->progress_percent,
                __('queues.events.cancel_requested_message', ['actor' => $actor->name]),
                $cleanReason ? ['reason' => $cleanReason] : null,
            );

            activity('gavreka')
                ->causedBy($actor)
                ->performedOn($locked)
                ->event('queue_job_cancel_requested')
                ->withProperties([
                    'actor_name' => $actor->name,
                    'old' => ['is_cancellation_requested' => false],
                    'attributes' => ['is_cancellation_requested' => true, 'cancellation_reason' => $cleanReason],
                    'changed_fields' => ['is_cancellation_requested', 'cancellation_reason'],
                ])
                ->log('Queue job cancellation requested');

            return $locked->fresh(['channel', 'status']);
        });
    }

    /**
     * Dispatch a local backup job via the `backup` queue channel with server authorization & audit.
     */
    public function dispatchBackup(User $actor): QueueJobRun
    {
        abort_unless(Gate::forUser($actor)->allows('dispatch', QueueJobRun::class), 403);

        $job = new RunLocalBackupJob;
        $job->triggeredById = (string) $actor->getKey();
        $job->triggeredByName = $actor->name;
        QueueTracker::rememberManagedJob($job);

        dispatch($job);

        $run = QueueJobRun::withTrashed()->findOrFail($job->queueRunId());

        activity('gavreka')
            ->causedBy($actor)
            ->performedOn($run)
            ->event('queue_job_dispatched')
            ->withProperties([
                'actor_name' => $actor->name,
                'reference_code' => $run->reference_code,
                'channel' => QueueChannel::CODE_BACKUP,
                'job_class' => RunLocalBackupJob::class,
            ])
            ->log('Backup job dispatched');

        return $run;
    }

    /**
     * Queue an outbound email job on the `email` channel using a chosen sender account or staff User.
     */
    public function dispatchEmail(
        User $actor,
        string $recipientEmail,
        string $subject,
        string $body,
        ?string $senderKey = null,
        string $purpose = 'general',
    ): QueueJobRun {
        abort_unless(Gate::forUser($actor)->allows('dispatch', QueueJobRun::class), 403);

        $resolver = app(MailSenderResolver::class);
        $cleanSender = filled($senderKey) ? trim((string) $senderKey) : null;
        if (! $resolver->isAvailable($cleanSender, $purpose)) {
            throw ValidationException::withMessages([
                'mail_sender' => __('fields.test_email_smtp_required'),
            ]);
        }

        $resolved = $resolver->resolve($cleanSender, $purpose);
        $job = new SendQueuedMailJob(
            kind: SendQueuedMailJob::KIND_GENERIC,
            recipientEmail: trim($recipientEmail),
            subjectLabel: trim($subject),
            mailData: [
                'body' => $body,
                'locale' => $actor->locale ?: config('app.locale', 'id'),
            ],
            senderKey: $cleanSender,
            purpose: $purpose,
        );
        $job->triggeredById = (string) $actor->getKey();
        $job->triggeredByName = $actor->name;
        QueueTracker::rememberManagedJob($job);

        dispatch($job);

        $run = QueueJobRun::withTrashed()->findOrFail($job->queueRunId());

        activity('gavreka')
            ->causedBy($actor)
            ->performedOn($run)
            ->event('queue_job_dispatched')
            ->withProperties([
                'actor_name' => $actor->name,
                'reference_code' => $run->reference_code,
                'channel' => QueueChannel::CODE_EMAIL,
                'job_class' => SendQueuedMailJob::class,
                'sender' => $resolved['label'],
                'recipient' => QueuePayloadSanitizer::maskEmail($recipientEmail),
            ])
            ->log('Email job dispatched');

        return $run;
    }

    /**
     * Queue an outbound WhatsApp message job on the `whatsapp` channel.
     */
    public function dispatchWhatsApp(
        User $actor,
        string $phone,
        string $message,
        string $purpose = SendWhatsAppMessageJob::PURPOSE_CUSTOM,
    ): QueueJobRun {
        abort_unless(Gate::forUser($actor)->allows('dispatch', QueueJobRun::class), 403);

        if (! app(WhatsAppChannel::class)->available()) {
            throw ValidationException::withMessages([
                'phone' => __('security.whatsapp_unavailable'),
            ]);
        }

        $normalized = User::normalizePhone($phone);
        if ($normalized === null) {
            throw ValidationException::withMessages([
                'phone' => __('security.phone_invalid'),
            ]);
        }

        $job = new SendWhatsAppMessageJob(
            phone: $normalized,
            message: trim($message),
            purpose: $purpose,
            locale: $actor->locale ?: config('app.locale', 'id'),
            subjectLabel: QueuePayloadSanitizer::maskPhone($normalized),
        );
        $job->triggeredById = (string) $actor->getKey();
        $job->triggeredByName = $actor->name;
        QueueTracker::rememberManagedJob($job);

        dispatch($job);

        $run = QueueJobRun::withTrashed()->findOrFail($job->queueRunId());

        activity('gavreka')
            ->causedBy($actor)
            ->performedOn($run)
            ->event('queue_job_dispatched')
            ->withProperties([
                'actor_name' => $actor->name,
                'reference_code' => $run->reference_code,
                'channel' => QueueChannel::CODE_WHATSAPP,
                'job_class' => SendWhatsAppMessageJob::class,
                'recipient' => QueuePayloadSanitizer::maskPhone($normalized),
            ])
            ->log('WhatsApp job dispatched');

        return $run;
    }

    /**
     * Queue a payment reconciliation job on the `payment` channel.
     */
    public function dispatchPaymentReconcile(User $actor): QueueJobRun
    {
        abort_unless(Gate::forUser($actor)->allows('dispatch', QueueJobRun::class), 403);

        $job = new ProcessPaymentFollowUpJob(mode: ProcessPaymentFollowUpJob::MODE_RECONCILE_OVERDUE);
        $job->triggeredById = (string) $actor->getKey();
        $job->triggeredByName = $actor->name;
        QueueTracker::rememberManagedJob($job);

        dispatch($job);

        $run = QueueJobRun::withTrashed()->findOrFail($job->queueRunId());

        activity('gavreka')
            ->causedBy($actor)
            ->performedOn($run)
            ->event('queue_job_dispatched')
            ->withProperties([
                'actor_name' => $actor->name,
                'reference_code' => $run->reference_code,
                'channel' => QueueChannel::CODE_PAYMENT,
                'job_class' => ProcessPaymentFollowUpJob::class,
            ])
            ->log('Payment reconciliation job dispatched');

        return $run;
    }

    /**
     * Execute one bounded non-daemon worker tick over active channels ordered by priority.
     * Safe for shared hosting cron (`schedule:run`) and manual admin trigger.
     *
     * @return array{connection: string, queues: list<string>, pending_before: int, pending_after: int, processed: int, stale: int}
     */
    public function runWorkerTick(int $maxSeconds = 45, int $maxJobs = 50, ?string $queueList = null): array
    {
        $connection = (string) config('queue.default', 'database');
        $queues = $queueList !== null && trim($queueList) !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $queueList))))
            : (Schema::hasTable('queue_channels')
                ? QueueChannel::orderedActiveQueueNames()
                : ['payment', 'email', 'whatsapp', 'backup', 'default']);

        $hasJobsTable = Schema::hasTable('jobs');
        $pendingBefore = $hasJobsTable ? (int) DB::table('jobs')->count() : 0;

        if ($connection === 'database' && $hasJobsTable && $pendingBefore > 0) {
            $memoryLimitMb = max(256, (int) ceil(memory_get_usage(true) / 1048576) + 64);

            $this->preservingRequestScope(function () use ($connection, $queues, $maxSeconds, $maxJobs, $memoryLimitMb): void {
                Artisan::call('queue:work', [
                    'connection' => $connection,
                    '--queue' => implode(',', $queues),
                    '--stop-when-empty' => true,
                    '--max-time' => max(5, min(55, $maxSeconds)),
                    '--max-jobs' => max(1, min(200, $maxJobs)),
                    '--memory' => $memoryLimitMb,
                    '--sleep' => 0,
                ]);
            });
        }

        $pendingAfter = $hasJobsTable ? (int) DB::table('jobs')->count() : 0;
        $processed = max(0, $pendingBefore - $pendingAfter);
        $stale = $this->staleCount();

        $summary = [
            'ran_at' => now('UTC')->toIso8601String(),
            'connection' => $connection,
            'queues' => $queues,
            'pending_before' => $pendingBefore,
            'pending_after' => $pendingAfter,
            'processed' => $processed,
            'stale' => $stale,
        ];

        $this->writeHeartbeat($summary);

        return [
            'connection' => $connection,
            'queues' => $queues,
            'pending_before' => $pendingBefore,
            'pending_after' => $pendingAfter,
            'processed' => $processed,
            'stale' => $stale,
        ];
    }

    /**
     * The worker drops every scoped container instance around each job. When the tick runs inside a web request,
     * that also drops the caller's own state (Filament would then answer its Livewire request with a 404), so put it back.
     */
    private function preservingRequestScope(\Closure $callback): void
    {
        $app = app();
        $scoped = (fn (): array => array_intersect_key(
            $this->instances,
            array_flip(array_filter($this->scopedInstances, 'is_string')),
        ))->call($app);

        try {
            $callback();
        } finally {
            $app->forgetScopedInstances();
            foreach ($scoped as $abstract => $instance) {
                $app->instance($abstract, $instance);
            }
            Facade::clearResolvedInstances();
        }
    }

    public function staleCount(): int
    {
        if (! Schema::hasTable('queue_job_runs') || ! Schema::hasTable('queue_statuses')) {
            return 0;
        }

        return QueueJobRun::query()
            ->withoutTrashed()
            ->with('status')
            ->withStatusCode(QueueStatus::CODE_PROCESSING)
            ->get()
            ->filter(fn (QueueJobRun $run): bool => $run->isStale())
            ->count();
    }

    /**
     * @return array{ran_at: ?string, age_seconds: ?int, healthy: bool, connection: string, queues: list<string>}
     */
    public function heartbeatStatus(): array
    {
        $path = storage_path(self::HEARTBEAT_RELATIVE_PATH);
        $connection = (string) config('queue.default', 'database');

        if (! is_file($path)) {
            return [
                'ran_at' => null,
                'age_seconds' => null,
                'healthy' => false,
                'connection' => $connection,
                'queues' => [],
            ];
        }

        $data = json_decode((string) file_get_contents($path), true);
        $mtime = filemtime($path);
        $age = $mtime !== false ? max(0, time() - $mtime) : null;

        return [
            'ran_at' => is_array($data) && is_string($data['ran_at'] ?? null) ? $data['ran_at'] : null,
            'age_seconds' => $age,
            'healthy' => $age !== null && $age <= self::HEARTBEAT_HEALTHY_SECONDS,
            'connection' => is_array($data) && is_string($data['connection'] ?? null) ? $data['connection'] : $connection,
            'queues' => is_array($data) && is_array($data['queues'] ?? null) ? array_values($data['queues']) : [],
        ];
    }

    private function removeFromJobsTable(QueueJobRun $run): void
    {
        if (! Schema::hasTable('jobs')) {
            return;
        }

        if (filled($run->laravel_job_id) && ctype_digit((string) $run->laravel_job_id)) {
            DB::table('jobs')->where('id', (int) $run->laravel_job_id)->delete();

            return;
        }

        if (filled($run->laravel_job_uuid)) {
            DB::table('jobs')->where('payload', 'like', '%"uuid":"'.$run->laravel_job_uuid.'"%')->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writeHeartbeat(array $payload): void
    {
        $path = storage_path(self::HEARTBEAT_RELATIVE_PATH);
        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        if (file_put_contents($path, json_encode($payload, JSON_THROW_ON_ERROR), LOCK_EX) !== false) {
            chmod($path, 0600);
        }
    }
}
