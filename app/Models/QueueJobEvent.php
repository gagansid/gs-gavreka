<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only chronological timeline of progress checkpoints and lifecycle transitions
 * for a QueueJobRun. Technical table (UUID v7, no soft deletes).
 */
class QueueJobEvent extends Model
{
    use HasUuids;

    public const EVENT_QUEUED = 'queued';

    public const EVENT_STARTED = 'started';

    public const EVENT_PROGRESS = 'progress';

    public const EVENT_STEP = 'step';

    public const EVENT_RETRYING = 'retrying';

    public const EVENT_COMPLETED = 'completed';

    public const EVENT_FAILED = 'failed';

    public const EVENT_CANCELLED = 'cancelled';

    public const EVENT_CANCEL_REQUESTED = 'cancel_requested';

    public const EVENT_MANUAL_RETRY = 'manual_retry';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'attempt' => 'integer',
            'progress_percent' => 'integer',
            'context' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(QueueJobRun::class, 'queue_job_run_id')->withTrashed();
    }

    public function tone(): string
    {
        return match ($this->event_type) {
            self::EVENT_COMPLETED => 'success',
            self::EVENT_FAILED => 'danger',
            self::EVENT_RETRYING, self::EVENT_CANCEL_REQUESTED => 'warning',
            self::EVENT_STARTED, self::EVENT_PROGRESS, self::EVENT_STEP, self::EVENT_MANUAL_RETRY => 'primary',
            self::EVENT_QUEUED => 'info',
            default => 'gray',
        };
    }
}
