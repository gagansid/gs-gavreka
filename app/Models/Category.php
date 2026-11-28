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
        static::updating(function (self $category): void {
            if (! $category->isDirty('type')) {
                return;
            }
            $newType = (string) $category->type;
            $hasPosts = Post::withTrashed()->where('category_id', $category->id)->exists();
            $hasProjects = Project::withTrashed()->where('category_id', $category->id)->exists();

            if (($hasPosts && ! in_array($newType, ['post', 'both'], true)) || ($hasProjects && ! in_array($newType, ['project', 'both'], true))) {
                throw ValidationException::withMessages(['type' => __('workflow.record_used')]);
            }
        });

        static::deleting(function (self $category) {
            if (Post::withTrashed()->where('category_id', $category->id)->exists() || Project::withTrashed()->where('category_id', $category->id)->exists()) {
                throw ValidationException::withMessages(['record' => __('workflow.record_used')]);
            }
        });
    }
}
