<?php

namespace App\Models;

use App\Models\Concerns\HasPresentation;
use App\Services\TrashedSlugs;
use Illuminate\Validation\ValidationException;

class Post extends BusinessModel
{
    use HasPresentation;

    protected static function booted(): void
    {
        static::restoring(function ($content) {
            foreach ($content->translations as $translation) {
                $translation->resettingForRestore = true;
                $translation->fill(['publication_status_id' => PublicationStatus::where('code', 'draft')->value('id'), 'scheduled_at' => null, 'published_at' => null]);
                TrashedSlugs::reclaimForParentRestore($translation);
                $translation->save();
                TrashedSlugs::audit($translation);
                $translation->resettingForRestore = false;
            }
        });
        static::deleted(function ($content) {
            if (! $content->isForceDeleting()) {
                TrashedSlugs::releaseFor($content);
            }
        });
        static::deleting(function ($content) {
            if ($content->isForceDeleting()) {
                foreach ($content->translations()->withTrashed()->get() as $translation) {
                    $translation->forceDelete();
                }
                EditorDraft::where('content_type', 'post')->where('record_key', (string) $content->getKey())->delete();
                $content->tags()->detach();
            }
        });
        static::saving(function ($m) {
            if ($m->category_id && ! Category::whereKey($m->category_id)->where('type', 'post')->exists()) {
                throw ValidationException::withMessages(['category_id' => __('workflow.category_type')]);
            }
            if ($m->author_id) {
                $author = User::withTrashed()->find($m->author_id);
                if ($author && $author->isBuyerAccount()) {
                    throw ValidationException::withMessages(['author_id' => __('workflow.buyer_content_forbidden')]);
                }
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
