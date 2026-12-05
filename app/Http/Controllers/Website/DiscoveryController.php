<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\PageTranslation;
use App\Models\PostTranslation;
use App\Models\ProjectTranslation;
use App\Models\User;
use App\Services\PublicProfiles;
use App\Services\SiteSettings;
use App\Support\Locales;
use App\Support\SurfaceDomains;
use Illuminate\Http\Request;

class DiscoveryController extends Controller
{
    public function robots(Request $request)
    {
        if (SurfaceDomains::isAdminHost($request) || SurfaceDomains::isClientHost($request)) {
            return $this->disallowRobots();
        }

        if (! app(SiteSettings::class)->get('search_indexing', false)) {
            return response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain']);
        }

        $lines = ['User-agent: *'];
        if (SurfaceDomains::adminDomain() === null) {
            $lines[] = 'Disallow: /admin';
        }
        if (SurfaceDomains::clientDomain() === null) {
            $lines[] = 'Disallow: /client';
        }
        $lines[] = 'Sitemap: '.url('/sitemap.xml');

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain']);
    }

    public function disallowRobots()
    {
        return response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain']);
    }

    /** Number of latest articles in the RSS feed. */
    public const FEED_ITEMS = 20;

    public function feed(string $locale)
    {
        $items = SiteController::query('blog', $locale)->limit(self::FEED_ITEMS)->get();

        return response()->view('website.feed', ['items' => $items, 'locale' => $locale], 200)
            ->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }

    public function sitemap()
    {
        // Indexing disabled: robots.txt disallows everything and the sitemap lists nothing.
        if (! app(SiteSettings::class)->get('search_indexing', false)) {
            return response()->view('website.sitemap', ['entries' => []], 200)->header('Content-Type', 'application/xml');
        }
        $locales = Locales::codes();
        $everywhere = fn (callable $url) => collect($locales)->mapWithKeys(fn ($locale) => [$locale => $url($locale)])->all();
        $entries = [];
        $static = [fn ($l) => route('site.home', $l), fn ($l) => route('site.index', [$l, 'blog']), fn ($l) => route('site.index', [$l, 'projects'])];
        foreach ($static as $url) {
            $alternates = $everywhere($url);
            foreach ($alternates as $loc) {
                $entries[] = ['loc' => $loc, 'lastmod' => null, 'alternates' => $alternates];
            }
        }
        foreach (PageTranslation::published()->get(['page_id', 'locale', 'slug', 'updated_at'])->groupBy('page_id') as $pages) {
            $alternates = $pages->mapWithKeys(fn ($t) => [$t->locale => route('site.page', [$t->locale, $t->slug])])->all();
            foreach ($pages as $page) {
                $entries[] = ['loc' => $alternates[$page->locale], 'lastmod' => $page->updated_at?->toAtomString(), 'alternates' => count($alternates) > 1 ? $alternates : []];
            }
        }
        $tags = [];
        foreach (['blog' => PostTranslation::class, 'projects' => ProjectTranslation::class] as $kind => $class) {
            $foreign = $kind === 'blog' ? 'post_id' : 'project_id';
            $class::published()->with('content.tags')->select(['id', $foreign, 'locale', 'slug', 'updated_at'])->chunkById(200, function ($rows) use (&$entries, &$tags, $kind, $class, $foreign) {
                $siblings = $class::published()->whereIn($foreign, $rows->pluck($foreign))->get([$foreign, 'locale', 'slug'])->groupBy($foreign);
                foreach ($rows as $row) {
                    $alternates = $siblings[$row->{$foreign}]->mapWithKeys(fn ($t) => [$t->locale => route('site.show', [$t->locale, $kind, $t->slug])])->all();
                    $entries[] = ['loc' => route('site.show', [$row->locale, $kind, $row->slug]), 'lastmod' => $row->updated_at?->toAtomString(), 'alternates' => count($alternates) > 1 ? $alternates : []];
                    foreach ($row->content->tags as $tag) {
                        $tags[$row->locale][$tag->slug] = max($tags[$row->locale][$tag->slug] ?? '', (string) $row->updated_at?->toAtomString());
                    }
                }
            });
        }
        foreach ($tags as $locale => $slugs) {
            foreach ($slugs as $slug => $lastmod) {
                $entries[] = ['loc' => route('site.tag', [$locale, $slug]), 'lastmod' => $lastmod ?: null, 'alternates' => []];
            }
        }
        foreach ($locales as $locale) {
            foreach (PublicProfiles::scope(User::query(), $locale)->pluck('id') as $id) {
                $entries[] = ['loc' => route('site.author', [$locale, $id]), 'lastmod' => null, 'alternates' => []];
            }
        }

        return response()->view('website.sitemap', compact('entries'), 200)->header('Content-Type', 'application/xml');
    }
}
