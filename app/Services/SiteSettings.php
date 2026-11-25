<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SiteSettings
{
    /** Once the table exists it stays; avoids a schema query on every get() call during rendering. */
    private bool $tableReady = false;

    public function all(): array
    {
        if (! $this->tableReady) {
            if (! Schema::hasTable('settings')) {
                return [];
            }
            $this->tableReady = true;
        }

        return Cache::remember('gavreka.settings', 300, fn () => Setting::where('is_secret', false)->get()->pluck('value', 'key')->all());
    }

    public const SECRET_KEYS = ['smtp_password', 'turnstile_secret_key', 'whatsapp_token'];

    public function get(string $key, mixed $default = null): mixed
    {
        if (in_array($key, self::SECRET_KEYS, true)) {
            return Setting::where('key', $key)->first()?->value ?? $default;
        }

        return $this->all()[$key] ?? $default;
    }

    public function put(string $key, mixed $value, string $group = 'general', bool $secret = false): void
    {
        Setting::updateOrCreate(['key' => $key], ['group' => $group, 'value' => $value, 'is_secret' => $secret || in_array($key, self::SECRET_KEYS, true)]);
    }
}
