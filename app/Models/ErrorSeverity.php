<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class ErrorSeverity extends BusinessModel
{
    public const CORE = ['emergency', 'critical', 'error', 'warning', 'notice'];

    public const CODE_EMERGENCY = 'emergency';

    public const CODE_CRITICAL = 'critical';

    public const CODE_ERROR = 'error';

    public const CODE_WARNING = 'warning';

    public const CODE_NOTICE = 'notice';

    protected static function booted(): void
    {
        static::updating(function (self $severity): void {
            if (in_array($severity->getOriginal('code'), self::CORE, true) && ($severity->isDirty('code') || ! $severity->is_active)) {
                throw ValidationException::withMessages(['code' => __('workflow.status_locked')]);
            }
        });

        static::deleting(function (self $severity): void {
            if (in_array($severity->code, self::CORE, true) || $severity->is_system) {
                throw ValidationException::withMessages(['severity' => __('workflow.status_delete')]);
            }

            if (SystemErrorLog::withTrashed()->where('error_severity_id', $severity->id)->exists()) {
                throw ValidationException::withMessages(['severity' => __('workflow.status_used')]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'weight' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    public function errorLogs(): HasMany
    {
        return $this->hasMany(SystemErrorLog::class, 'error_severity_id');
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

    public function isHighImpact(): bool
    {
        return in_array($this->code, [self::CODE_EMERGENCY, self::CODE_CRITICAL], true) || $this->weight >= 400;
    }
}
