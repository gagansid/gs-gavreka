<?php

namespace App\Models;

use Illuminate\Validation\ValidationException;

class Category extends BusinessModel
{
    protected function casts(): array
    {
        return ['name' => 'array'];
    }

    public function getLabelAttribute(): string
    {
        return $this->name[app()->getLocale()] ?? $this->name['id'] ?? $this->slug;
    }

    /** Categories referenced by any content, including content in Trash, cannot be deleted. */
    protected static function booted(): void
    {
        static::deleting(function (self $category) {
            if (Post::withTrashed()->where('category_id', $category->id)->exists() || Project::withTrashed()->where('category_id', $category->id)->exists()) {
                throw ValidationException::withMessages(['record' => __('workflow.record_used')]);
            }
        });
    }
}
