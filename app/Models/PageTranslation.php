<?php

namespace App\Models;

use App\Services\Publishing;
use App\Services\TrashedSlugs;
use App\Support\LegalPages;
use App\Support\Locales;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class PageTranslation extends BusinessModel
{
    /** Public paths owned by other routes; a page slug can never take them. */
    public const RESERVED_SLUGS = ['admin', 'authors', 'blog', 'client', 'contact', 'feed', 'livewire', 'preview', 'projects', 'robots', 'search', 'sitemap', 'storage', 'tags', 'up', 'verify', 'webhooks'];

    public bool $resettingForRestore = false;

    public bool $skipSlugAlias = true;

    public ?string $slugRenamedOnRestore = null;

    protected function casts(): array
    {
        return ['scheduled_at' => 'immutable_datetime', 'published_at' => 'immutable_datetime', 'first_published_at' => 'immutable_datetime'];
    }

    public function page()
    {
        return $this->belongsTo(Page::class);
    }

    /** Shared name with article/project translations so workflow and slug services treat pages alike. */
    public function content()
    {
        return $this->page();
    }

    public function publicationStatus()
    {
        return $this->belongsTo(PublicationStatus::class);
    }

    public function publicDate(): ?CarbonImmutable
    {
        return $this->first_published_at ?? $this->published_at;
    }

    public function scopePublished(Builder $q): void
    {
        $q->whereHas('publicationStatus', fn ($s) => $s->where('code', 'published'))->whereNotNull('published_at')->where('published_at', '<=', now())->whereHas('page');
    }

    protected static function booted(): void
    {
        static::saving(function ($m) {
            if (! Locales::supports($m->locale)) {
                throw ValidationException::withMessages(['locale' => __('workflow.unsupported_locale')]);
            }
            if (in_array(strtolower((string) $m->slug), self::RESERVED_SLUGS, true)) {
                throw ValidationException::withMessages(['slug' => __('workflow.page_slug_reserved')]);
            }
            if (! $m->resettingForRestore && filled($m->slug) && TrashedSlugs::taken($m, $m->slug)) {
                throw ValidationException::withMessages(['slug' => __('validation.unique', ['attribute' => __('admin.fields.slug')])]);
            }
        });
        static::saving(fn ($m) => Publishing::validate($m));
        static::restoring(function ($m) {
            $m->publication_status_id = PublicationStatus::where('code', 'draft')->value('id');
            $m->scheduled_at = null;
            $m->published_at = null;
            TrashedSlugs::reclaim($m);
        });
        static::restored(fn ($m) => TrashedSlugs::audit($m));
        static::saved(fn () => LegalPages::flush());
        static::deleted(function ($m) {
            LegalPages::flush();
            if (! $m->isForceDeleting()) {
                TrashedSlugs::release($m);
            }
        });
    }
}
