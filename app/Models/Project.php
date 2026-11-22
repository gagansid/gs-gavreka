<?php

namespace App\Models;

use App\Models\Concerns\HasPresentation;
use App\Services\TrashedSlugs;
use Illuminate\Validation\ValidationException;

class Project extends BusinessModel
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
                }$content->tags()->detach();
                $content->members()->detach();
            }
        });
        static::saving(function ($m) {
            if ($m->category_id && ! Category::whereKey($m->category_id)->where('type', 'project')->exists()) {
                throw ValidationException::withMessages(['category_id' => __('workflow.category_type')]);
            }
        });
    }

    public function visits()
    {
        return $this->hasMany(WebsiteVisit::class, 'content_id')->where('content_type', 'project');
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
        return $this->hasMany(ProjectTranslation::class);
    }

    public function tags()
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    public function status()
    {
        return $this->belongsTo(ProjectStatus::class, 'project_status_id');
    }

    public function members()
    {
        return $this->belongsToMany(User::class);
    }

    protected function casts(): array
    {
        return ['technologies' => 'array', 'gallery' => 'array'];
    }
}
