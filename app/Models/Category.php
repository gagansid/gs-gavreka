<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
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

    protected static function booted(): void
    {
        static::deleting(function ($record) {
            $used = class_basename($record) === 'Category' ? Post::withTrashed()->where('category_id', $record->id)->exists() || Project::withTrashed()->where('category_id', $record->id)->exists() : DB::table('taggables')->where('tag_id', $record->id)->exists();
            if ($used) {
                throw ValidationException::withMessages(['record' => __('workflow.record_used')]);
            }
        });
    }
}
