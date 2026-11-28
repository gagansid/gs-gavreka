<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class QueueJobRun extends BusinessModel
{
    public const STALE_GRACE_SECONDS = 60;

    protected static function booted(): void
    {
        static::creating(function (self $run): void {
            if (blank($run->reference_code)) {
                $run->reference_code = self::generateReferenceCode();
            }
            if ($run->queued_at === null) {
                $run->queued_at = now('UTC');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'attempts' => 'integer',
            'max_tries' => 'integer',
            'timeout_seconds' => 'integer',
            'progress_percent' => 'integer',
            'processed_items' => 'integer',
            'total_items' => 'integer',
            'payload_summary' => 'array',
            'result_summary' => 'array',
            'retry_spec' => 'encrypted:array',
            'is_cancellation_requested' => 'boolean',
            'duration_ms' => 'integer',
            'queued_at' => 'datetime',
            'available_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'last_heartbeat_at' => 'datetime',
            'last_notified_at' => 'datetime',
        ];
    }

    public static function generateReferenceCode(): string
    {
        $date = now('UTC')->format('Ymd');
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $code = 'JOB-'.$date.'-'.Str::upper(Str::random(6));
            if (! static::withTrashed()->where('reference_code', $code)->exists()) {
                return $code;
            }
        }

        return 'JOB-'.$date.'-'.Str::upper(Str::random(8));
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(QueueChannel::class, 'queue_channel_id')->withTrashed();
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(QueueStatus::class, 'queue_status_id')->withTrashed();
    }

    public function events(): HasMany
    {
        return $this->hasMany(QueueJobEvent::class, 'queue_job_run_id')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');
    }

    public function systemErrorLog(): BelongsTo
    {
        return $this->belongsTo(SystemErrorLog::class, 'system_error_log_id')->withTrashed();
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by')->withTrashed();
    }

    public function parentRun(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_run_id')->withTrashed();
    }

    public function retryChildren(): HasMany
    {
        return $this->hasMany(self::class, 'parent_run_id')->withTrashed()->orderByDesc('queued_at');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereHas('status', fn (Builder $s) => $s->where('is_terminal', false));
    }

    public function scopeTerminal(Builder $query): Builder
    {
        return $query->whereHas('status', fn (Builder $s) => $s->where('is_terminal', true));
    }

    public function scopeWithStatusCode(Builder $query, string $code): Builder
    {
        return $query->whereHas('status', fn (Builder $s) => $s->where('code', $code));
    }

    public function scopeWithChannelCode(Builder $query, string $code): Builder
    {
        return $query->whereHas('channel', fn (Builder $c) => $c->where('code', $code));
    }

    public function scopeStale(Builder $query): Builder
    {
        return $query->withStatusCode(QueueStatus::CODE_PROCESSING)
            ->where(function (Builder $q): void {
                // Conservative database filter: older than default grace window; exact per-run check via isStale().
                $cutoff = now('UTC')->subSeconds(180);
                $q->where(function (Builder $hb) use ($cutoff): void {
                    $hb->whereNotNull('last_heartbeat_at')->where('last_heartbeat_at', '<', $cutoff);
                })->orWhere(function (Builder $st) use ($cutoff): void {
                    $st->whereNull('last_heartbeat_at')->whereNotNull('started_at')->where('started_at', '<', $cutoff);
                });
            });
    }

    public function statusCode(): string
    {
        return (string) ($this->status?->code ?? QueueStatus::CODE_QUEUED);
    }

    public function isTerminal(): bool
    {
        return (bool) ($this->status?->is_terminal ?? false);
    }

    public function isQueued(): bool
    {
        return $this->statusCode() === QueueStatus::CODE_QUEUED;
    }

    public function isProcessing(): bool
    {
        return $this->statusCode() === QueueStatus::CODE_PROCESSING;
    }

    public function isRetrying(): bool
    {
        return $this->statusCode() === QueueStatus::CODE_RETRYING;
    }

    public function isCompleted(): bool
    {
        return $this->statusCode() === QueueStatus::CODE_COMPLETED;
    }

    public function isFailed(): bool
    {
        return $this->statusCode() === QueueStatus::CODE_FAILED;
    }

    public function isCancelled(): bool
    {
        return $this->statusCode() === QueueStatus::CODE_CANCELLED;
    }

    public function isStale(): bool
    {
        if (! $this->isProcessing()) {
            return false;
        }

        $anchor = $this->last_heartbeat_at ?? $this->started_at;
        if ($anchor === null) {
            return false;
        }

        $thresholdSeconds = max(60, (int) ($this->timeout_seconds ?: 120)) + self::STALE_GRACE_SECONDS;

        return $anchor->lt(now('UTC')->subSeconds($thresholdSeconds));
    }

    public function carriesEphemeralSecrets(): bool
    {
        $summary = is_array($this->payload_summary) ? $this->payload_summary : [];
        $kind = (string) ($summary['kind'] ?? '');
        $purpose = (string) ($summary['purpose'] ?? '');

        if (str_ends_with((string) $this->job_class, 'SendQueuedMailJob') && (
            in_array($kind, ['account_verification', 'client_invitation'], true)
            || in_array($purpose, ['verification', 'invitation'], true)
        )) {
            return true;
        }

        if (str_ends_with((string) $this->job_class, 'SendWhatsAppMessageJob') && $purpose === 'verification_otp') {
            return true;
        }

        return false;
    }

    public function canBeRetried(): bool
    {
        if ($this->trashed()) {
            return false;
        }

        if ($this->carriesEphemeralSecrets()) {
            return false;
        }

        if (! in_array($this->statusCode(), [QueueStatus::CODE_FAILED, QueueStatus::CODE_CANCELLED], true)) {
            return false;
        }

        return filled($this->failed_job_uuid) || is_array($this->retry_spec);
    }

    public function canBeCancelled(): bool
    {
        if ($this->trashed()) {
            return false;
        }

        return in_array($this->statusCode(), [
            QueueStatus::CODE_QUEUED,
            QueueStatus::CODE_PROCESSING,
            QueueStatus::CODE_RETRYING,
        ], true) && ! $this->is_cancellation_requested;
    }

    /**
     * @return array<int, array{index: int, file: string, line: ?int, call: string, is_app: bool}>
     */
    public function decodedErrorTrace(): array
    {
        if (! is_string($this->error_trace) || trim($this->error_trace) === '') {
            return [];
        }

        $decoded = json_decode($this->error_trace, true);

        return is_array($decoded) ? $decoded : [];
    }

    public function formattedDuration(): string
    {
        $ms = $this->duration_ms;
        if ($ms === null && $this->isProcessing() && $this->started_at !== null) {
            $ms = (int) max(0, $this->started_at->diffInMilliseconds(now('UTC')));
        }
        if ($ms === null) {
            return '—';
        }
        if ($ms < 1000) {
            return $ms.' ms';
        }
        $seconds = $ms / 1000;
        if ($seconds < 60) {
            return number_format($seconds, 1).' s';
        }
        $minutes = (int) floor($seconds / 60);
        $remSeconds = (int) round($seconds - ($minutes * 60));

        return sprintf('%dm %02ds', $minutes, $remSeconds);
    }

    public function progressTone(): string
    {
        return match ($this->statusCode()) {
            QueueStatus::CODE_COMPLETED => 'success',
            QueueStatus::CODE_FAILED => 'danger',
            QueueStatus::CODE_PROCESSING => 'primary',
            QueueStatus::CODE_RETRYING => 'warning',
            QueueStatus::CODE_QUEUED => 'info',
            default => 'gray',
        };
    }

    /**
     * Aggregate progress for the Laravel Job Batch this run belongs to, if any.
     *
     * @return array{id: string, name: string, total_jobs: int, processed_jobs: int, pending_jobs: int, failed_jobs: int, progress: int, finished: bool, cancelled: bool}|null
     */
    public function batchSummary(): ?array
    {
        if (blank($this->batch_id)) {
            return null;
        }

        if (Schema::hasTable('job_batches')) {
            $batch = DB::table('job_batches')->where('id', $this->batch_id)->first();
            if ($batch) {
                $total = max(0, (int) $batch->total_jobs);
                $pending = max(0, (int) $batch->pending_jobs);
                $failed = max(0, (int) $batch->failed_jobs);
                $processed = max(0, $total - $pending);
                $progress = $total > 0 ? (int) min(100, round(($processed / $total) * 100)) : 0;

                return [
                    'id' => (string) $batch->id,
                    'name' => (string) ($batch->name ?: $batch->id),
                    'total_jobs' => $total,
                    'processed_jobs' => $processed,
                    'pending_jobs' => $pending,
                    'failed_jobs' => $failed,
                    'progress' => $progress,
                    'finished' => $batch->finished_at !== null,
                    'cancelled' => $batch->cancelled_at !== null,
                ];
            }
        }

        // Fallback aggregate directly from queue_job_runs sharing the same batch_id.
        $siblings = static::query()->withoutTrashed()->where('batch_id', $this->batch_id)->with('status')->get();
        if ($siblings->isEmpty()) {
            return null;
        }

        $total = $siblings->count();
        $completed = $siblings->filter(fn (self $r): bool => $r->isCompleted())->count();
        $failed = $siblings->filter(fn (self $r): bool => $r->isFailed())->count();
        $cancelled = $siblings->filter(fn (self $r): bool => $r->isCancelled())->count();
        $pending = max(0, $total - $completed - $failed - $cancelled);
        $avgProgress = (int) round($siblings->avg('progress_percent') ?? 0);

        return [
            'id' => (string) $this->batch_id,
            'name' => (string) $this->batch_id,
            'total_jobs' => $total,
            'processed_jobs' => $completed + $failed + $cancelled,
            'pending_jobs' => $pending,
            'failed_jobs' => $failed,
            'progress' => max(0, min(100, $avgProgress)),
            'finished' => $pending === 0,
            'cancelled' => $cancelled === $total && $total > 0,
        ];
    }
}
