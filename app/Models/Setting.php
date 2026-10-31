<?php

namespace App\Models;

use Illuminate\Support\Facades\Cache;

class Setting extends BusinessModel
{
    protected function casts(): array
    {
        return ['value' => 'encrypted:json', 'is_secret' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('gavreka.settings'));
    }
}
