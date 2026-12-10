<?php

namespace App\Models;

use App\Services\SiteSettings;
use Illuminate\Support\Facades\Cache;

class Setting extends BusinessModel
{
    public static function participatesInTrashRetention(): bool
    {
        return false;
    }

    protected function casts(): array
    {
        return ['value' => 'encrypted:json', 'is_secret' => 'boolean'];
    }

    protected static function booted(): void
    {
        $flush = static function (): void {
            Cache::forget('gavreka.settings');
            if (app()->resolved(SiteSettings::class)) {
                app(SiteSettings::class)->flushMemo();
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }
}
