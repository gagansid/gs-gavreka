<?php

namespace App\Models;

use Illuminate\Validation\ValidationException;

class Media extends BusinessModel
{
    protected $table = 'media';

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** Whether any article or project (Trash included) uses this file as cover or gallery image. */
    public function inUse(): bool
    {
        return Post::withTrashed()->where('cover_image', $this->path)->exists()
            || Project::withTrashed()->where(fn ($q) => $q->where('cover_image', $this->path)->orWhereJsonContains('gallery', $this->path))->exists();
    }

    protected static function booted(): void
    {
        static::deleting(function (self $media) {
            if ($media->inUse()) {
                throw ValidationException::withMessages(['record' => __('workflow.media_used')]);
            }
        });
    }
}
