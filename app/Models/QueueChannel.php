<?php

namespace App\Models;

use BladeUI\Icons\Factory as IconFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class QueueChannel extends BusinessModel
{
    public const CORE = ['payment', 'email', 'whatsapp', 'backup', 'system'];

    public const CODE_PAYMENT = 'payment';

    public const CODE_EMAIL = 'email';

    public const CODE_WHATSAPP = 'whatsapp';

    public const CODE_BACKUP = 'backup';

    public const CODE_SYSTEM = 'system';

    protected static function booted(): void
    {
        static::updating(function (self $channel): void {
            if (
                in_array($channel->getOriginal('code'), self::CORE, true)
                && ($channel->isDirty('code') || ! $channel->is_active)
            ) {
                throw ValidationException::withMessages(['code' => __('queues.channel_locked')]);
            }
        });

        static::deleting(function (self $channel): void {
            if (in_array($channel->code, self::CORE, true) || $channel->is_system) {
                throw ValidationException::withMessages(['channel' => __('queues.channel_delete')]);
            }

            if (QueueJobRun::withTrashed()->where('queue_channel_id', $channel->id)->exists()) {
                throw ValidationException::withMessages(['channel' => __('queues.channel_used')]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'priority' => 'integer',
            'default_max_tries' => 'integer',
            'default_timeout_seconds' => 'integer',
            'backoff_seconds' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    public const DEFAULT_ICON = 'heroicon-o-queue-list';

    public static function isValidIcon(?string $icon): bool
    {
        if (! is_string($icon) || trim($icon) === '') {
            return false;
        }
        $clean = trim($icon);
        if (! preg_match('/^[a-z0-9-]+$/', $clean)) {
            return false;
        }
        try {
            app(IconFactory::class)->svg($clean);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function resolveSafeIcon(?string $icon): string
    {
        return self::isValidIcon($icon) ? trim((string) $icon) : self::DEFAULT_ICON;
    }

    public function safeIcon(): string
    {
        return self::resolveSafeIcon($this->icon);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(QueueJobRun::class, 'queue_channel_id');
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

    /**
     * Ordered Laravel queue names by channel priority descending (highest priority processed first).
     *
     * @return list<string>
     */
    public static function orderedActiveQueueNames(): array
    {
        $names = static::query()
            ->where('is_active', true)
            ->orderByDesc('priority')
            ->orderBy('sort_order')
            ->pluck('queue_name')
            ->filter(fn ($q): bool => is_string($q) && trim($q) !== '')
            ->map(fn ($q): string => trim((string) $q))
            ->unique()
            ->values()
            ->all();

        if (! in_array('default', $names, true)) {
            $names[] = 'default';
        }

        return $names;
    }

    /**
     * Normalized backoff schedule in seconds for Laravel queue workers.
     *
     * @return list<int>
     */
    public function normalizedBackoff(): array
    {
        $raw = is_array($this->backoff_seconds) ? $this->backoff_seconds : [];
        $values = array_values(array_filter(
            array_map(fn ($v): int => max(1, (int) $v), $raw),
            fn (int $v): bool => $v > 0,
        ));

        return $values !== [] ? $values : [10, 60, 300];
    }
}
