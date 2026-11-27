<?php

namespace App\Models;

use App\Services\ErrorTracking\ErrorAdvisor;
use App\Services\ErrorTracking\ErrorSuggestion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class SystemErrorLog extends BusinessModel
{
    public const SOURCES = [
        'public',
        'admin',
        'client',
        'webhook',
        'cli',
        'queue',
        'mail',
        'payment',
        'system',
    ];

    public const CATEGORIES = [
        'database',
        'http',
        'auth',
        'mail',
        'payment',
        'storage',
        'view',
        'runtime',
        'external',
        'unknown',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $log): void {
            if (blank($log->reference_code)) {
                $log->reference_code = self::generateReferenceCode();
            }
            if ($log->first_occurred_at === null) {
                $log->first_occurred_at = now('UTC');
            }
            if ($log->last_occurred_at === null) {
                $log->last_occurred_at = $log->first_occurred_at;
            }
        });

        static::saving(function (self $log): void {
            if ($log->error_severity_id && ($log->isDirty('error_severity_id') || ! $log->severity_weight)) {
                $weight = ErrorSeverity::withTrashed()->whereKey($log->error_severity_id)->value('weight');
                if ($weight !== null) {
                    $log->severity_weight = (int) $weight;
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'severity_weight' => 'integer',
            'http_status' => 'integer',
            'file_line' => 'integer',
            'ip_address' => 'encrypted',
            'context' => 'array',
            'suggestion_params' => 'array',
            'occurrence_count' => 'integer',
            'first_occurred_at' => 'datetime',
            'last_occurred_at' => 'datetime',
            'is_regressed' => 'boolean',
            'reopened_count' => 'integer',
            'reopened_at' => 'datetime',
            'last_notified_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public static function generateReferenceCode(): string
    {
        $date = now('UTC')->format('Ymd');
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $code = 'ERR-'.$date.'-'.Str::upper(Str::random(6));
            if (! static::withTrashed()->where('reference_code', $code)->exists()) {
                return $code;
            }
        }

        return 'ERR-'.$date.'-'.Str::upper(Str::random(8));
    }

    public function severity(): BelongsTo
    {
        return $this->belongsTo(ErrorSeverity::class, 'error_severity_id')->withTrashed();
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(ErrorStatus::class, 'error_status_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by')->withTrashed();
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(SystemErrorOccurrence::class, 'system_error_log_id')->orderByDesc('occurred_at');
    }

    public function scopeUnresolved(Builder $query): Builder
    {
        return $query->whereHas('status', fn (Builder $status) => $status->where('is_closed', false));
    }

    public function scopeClosed(Builder $query): Builder
    {
        return $query->whereHas('status', fn (Builder $status) => $status->where('is_closed', true));
    }

    public function scopeHighImpact(Builder $query): Builder
    {
        return $query->where('severity_weight', '>=', 400);
    }

    public function isClosed(): bool
    {
        return (bool) ($this->status?->is_closed ?? false);
    }

    public function isResolved(): bool
    {
        return $this->status?->code === ErrorStatus::CODE_RESOLVED;
    }

    public function isIgnored(): bool
    {
        return $this->status?->code === ErrorStatus::CODE_IGNORED;
    }

    public function isInvestigating(): bool
    {
        return $this->status?->code === ErrorStatus::CODE_INVESTIGATING;
    }

    public function isOpen(): bool
    {
        return $this->status?->code === ErrorStatus::CODE_OPEN;
    }

    public function fileLocation(): ?string
    {
        if (blank($this->file_path)) {
            return null;
        }

        return $this->file_line ? $this->file_path.':'.$this->file_line : $this->file_path;
    }

    /**
     * @return array<int, array{index: int, file: string, line: ?int, call: string, is_app: bool}>
     */
    public function decodedStackFrames(): array
    {
        if (blank($this->stack_trace)) {
            return [];
        }

        $decoded = json_decode((string) $this->stack_trace, true);
        if (is_array($decoded) && array_is_list($decoded)) {
            return array_values(array_filter($decoded, fn ($item) => is_array($item)));
        }

        return [];
    }

    public function suggestion(?string $locale = null): ErrorSuggestion
    {
        return app(ErrorAdvisor::class)->present($this, $locale);
    }
}
