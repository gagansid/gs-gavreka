<?php

namespace App\Models;

use App\Services\ContentHistory;
use App\Services\Publishing;
use Illuminate\Database\Eloquent\Builder;

class ProjectTranslation extends BusinessModel
{
    public bool $resettingForRestore = false;

    public function content()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function publicationStatus()
    {
        return $this->belongsTo(PublicationStatus::class);
    }

    protected function casts(): array
    {
        return ['scheduled_at' => 'immutable_datetime', 'published_at' => 'immutable_datetime'];
    }

    public function scopePublished(Builder $q): void
    {
        $q->whereHas('publicationStatus', fn ($s) => $s->where('code', 'published'))->whereNotNull('published_at')->where('published_at', '<=', now())->whereHas('content');
    }

    protected static function booted(): void
    {
        static::saving(fn ($m) => Publishing::validate($m));
        static::saving(fn ($m) => ContentHistory::validateSlug($m));
        static::created(fn ($m) => ContentHistory::record($m));
        static::updated(fn ($m) => ContentHistory::changed($m));
        static::restoring(function ($m) {
            $m->publication_status_id = PublicationStatus::where('code', 'draft')->value('id');
            $m->scheduled_at = null;
            $m->published_at = null;
        });
    }
}
