<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Tag extends BusinessModel
{
    protected function casts(): array
    {
        return ['name' => 'array'];
    }

    public function getLabelAttribute(): string
    {
        return $this->name[app()->getLocale()] ?? $this->name['id'] ?? $this->slug;
    }

    /** Used tags are protected from both soft and permanent deletion (SPEC: master in use). */
    protected static function booted(): void
    {
        static::deleting(function (self $tag) {
            if (DB::table('taggables')->where('tag_id', $tag->id)->exists()) {
                throw ValidationException::withMessages(['record' => __('workflow.record_used')]);
            }
        });
    }
}
