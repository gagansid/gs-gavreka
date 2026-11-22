<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\PostTranslation;
use App\Models\ProjectTranslation;
use App\Services\SiteSettings;
use App\Support\Locales;

class DiscoveryController extends Controller
{
    public function robots()
    {
        return response(app(SiteSettings::class)->get('search_indexing', false) ? "User-agent: *\nDisallow: /admin\nSitemap: ".url('/sitemap.xml')."\n" : "User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain']);
    }

    public function sitemap()
    {
        $urls = [];
        foreach (Locales::codes() as $locale) {
            $urls[] = route('site.home', $locale);
            foreach (['about', 'privacy'] as $code) {
                $urls[] = route('site.page', [$locale, $code]);
            }foreach (['blog', 'projects'] as $kind) {
                $urls[] = route('site.index', [$locale, $kind]);
            }
        }
        foreach (['blog' => PostTranslation::class, 'projects' => ProjectTranslation::class] as $kind => $class) {
            $class::published()->select(['id', 'locale', 'slug'])->chunkById(100, function ($rows) use (&$urls, $kind) {
                foreach ($rows as $row) {
                    $urls[] = route('site.show', [$row->locale, $kind, $row->slug]);
                }
            });
        }

        return response()->view('website.sitemap', compact('urls'), 200)->header('Content-Type', 'application/xml');
    }
}
