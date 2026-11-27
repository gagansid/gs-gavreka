<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only technical occurrence history for a deduplicated SystemErrorLog entry.
 */
class SystemErrorOccurrence extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'http_status' => 'integer',
            'ip_address' => 'encrypted',
            'context' => 'array',
        ];
    }

    public function errorLog(): BelongsTo
    {
        return $this->belongsTo(SystemErrorLog::class, 'system_error_log_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }
}
