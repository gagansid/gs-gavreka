<?php

namespace App\Models;

use Illuminate\Validation\ValidationException;

class Post extends BusinessModel
{
    protected static function booted(): void
    {
        static::restoring(function ($content) {
            foreach ($content->translations as $translation) {
                $translation->resettingForRestore = true;
                $translation->update(['publication_status_id' => PublicationStatus::where('code', 'draft')->value('id'), 'scheduled_at' => null, 'published_at' => null]);
                $translation->resettingForRestore = false;
            }
        });
        static::deleting(function ($content) {
            if ($content->isForceDeleting()) {
                foreach ($content->translations()->withTrashed()->get() as $translation) {
                    $translation->forceDelete();
                }$content->tags()->detach();
            }
        });
        static::saving(function ($m) {
            if ($m->category_id && ! Category::whereKey($m->category_id)->where('type', 'post')->exists()) {
                throw ValidationException::withMessages(['category_id' => __('workflow.category_type')]);
            }
        });
    }

    public function visits()
    {
        return $this->hasMany(WebsiteVisit::class, 'content_id')->where('content_type', 'post');
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function translations()
    {
        return $this->hasMany(PostTranslation::class);
    }

    public function tags()
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }
}
