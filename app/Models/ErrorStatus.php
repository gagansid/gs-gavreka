<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class ErrorStatus extends BusinessModel
{
    public const CORE = ['open', 'investigating', 'resolved', 'ignored'];

    public const CODE_OPEN = 'open';

    public const CODE_INVESTIGATING = 'investigating';

    public const CODE_RESOLVED = 'resolved';

    public const CODE_IGNORED = 'ignored';

    protected static function booted(): void
    {
        static::updating(function (self $status): void {
            if (
                in_array($status->getOriginal('code'), self::CORE, true)
                && ($status->isDirty('code') || $status->isDirty('is_closed') || ! $status->is_active)
            ) {
                throw ValidationException::withMessages(['code' => __('workflow.status_locked')]);
            }
        });

        static::deleting(function (self $status): void {
            if (in_array($status->code, self::CORE, true) || $status->is_system) {
                throw ValidationException::withMessages(['status' => __('workflow.status_delete')]);
            }

            if (SystemErrorLog::withTrashed()->where('error_status_id', $status->id)->exists()) {
                throw ValidationException::withMessages(['status' => __('workflow.status_used')]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'is_closed' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    public function errorLogs(): HasMany
    {
        return $this->hasMany(SystemErrorLog::class, 'error_status_id');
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
