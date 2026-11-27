<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class QueueStatus extends BusinessModel
{
    public const CORE = ['queued', 'processing', 'retrying', 'completed', 'failed', 'cancelled'];

    public const CODE_QUEUED = 'queued';

    public const CODE_PROCESSING = 'processing';

    public const CODE_RETRYING = 'retrying';

    public const CODE_COMPLETED = 'completed';

    public const CODE_FAILED = 'failed';

    public const CODE_CANCELLED = 'cancelled';

    protected static function booted(): void
    {
        static::updating(function (self $status): void {
            if (
                in_array($status->getOriginal('code'), self::CORE, true)
                && ($status->isDirty('code') || $status->isDirty('is_terminal') || ! $status->is_active)
            ) {
                throw ValidationException::withMessages(['code' => __('workflow.status_locked')]);
            }
        });

        static::deleting(function (self $status): void {
            if (in_array($status->code, self::CORE, true) || $status->is_system) {
                throw ValidationException::withMessages(['status' => __('workflow.status_delete')]);
            }

            if (QueueJobRun::withTrashed()->where('queue_status_id', $status->id)->exists()) {
                throw ValidationException::withMessages(['status' => __('workflow.status_used')]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'is_terminal' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    public function runs(): HasMany
    {
        return $this->hasMany(QueueJobRun::class, 'queue_status_id');
    }

    public function getLabelAttribute(): string
    {
        return (string) ($this->name[app()->getLocale()] ?? $this->name['id'] ?? $this->code);
    }

    public function getDescriptionTextAttribute(): ?string
    {
        if (! is_array($this->description)) {
            return null;
        }

        $value = $this->description[app()->getLocale()] ?? $this->description['id'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
