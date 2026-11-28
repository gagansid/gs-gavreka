<?php

namespace App\Models;

use App\Services\ContentHistory;
use App\Services\Publishing;
use App\Services\TrashedSlugs;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ProjectTranslation extends BusinessModel
{
    public bool $resettingForRestore = false;

    public bool $skipSlugAlias = false;

    public ?string $slugRenamedOnRestore = null;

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
        return ['scheduled_at' => 'immutable_datetime', 'published_at' => 'immutable_datetime', 'first_published_at' => 'immutable_datetime'];
    }

    /** Public date shown to visitors and used for ordering: the first publication, kept across republishing. */
    public function publicDate(): ?CarbonImmutable
    {
        return $this->first_published_at ?? $this->published_at;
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
            TrashedSlugs::reclaim($m);
        });
        static::restored(fn ($m) => TrashedSlugs::audit($m));
        static::deleted(function ($m) {
            if ($m->isForceDeleting()) {
                DB::table('content_slug_aliases')->where('content_type', 'project')->where('translation_id', $m->getKey())->delete();
                ContentRevision::where('content_type', 'project')->where('translation_id', $m->getKey())->delete();
            } else {
                TrashedSlugs::release($m);
            }
        });
    }
}
