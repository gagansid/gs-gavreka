<?php

namespace App\Models;

use Illuminate\Validation\ValidationException;

class PageTranslation extends BusinessModel
{
    protected static function booted(): void
    {
        static::saving(function ($m) {
            if (! in_array($m->locale, ['id', 'en'], true)) {
                throw ValidationException::withMessages(['locale' => __('workflow.unsupported_locale')]);
            }
        });
    }

    public function page()
    {
        return $this->belongsTo(Page::class);
    }
}
