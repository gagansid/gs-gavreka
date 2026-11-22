<?php

namespace App\Models;

use App\Support\Locales;
use Illuminate\Validation\ValidationException;

class PageTranslation extends BusinessModel
{
    protected static function booted(): void
    {
        static::saving(function ($m) {
            if (! Locales::supports($m->locale)) {
                throw ValidationException::withMessages(['locale' => __('workflow.unsupported_locale')]);
            }
        });
    }

    public function page()
    {
        return $this->belongsTo(Page::class);
    }
}
