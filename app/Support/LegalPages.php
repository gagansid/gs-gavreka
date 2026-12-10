<?php

namespace App\Support;

use App\Models\Page;
use App\Models\PageTranslation;

/**
 * Resolves published legal pages (`privacy`, `terms`, `refund`) for the active locale without leaking drafts.
 * Memoized on the current request attributes (same pattern as NavigationMenu) using a single joined query.
 */
class LegalPages
{
    /**
     * @return list<array{code: string, title: string, slug: string, url: string}>
     */
    public static function links(string $locale): array
    {
        $rows = self::systemRows($locale);
        $links = [];
        foreach (Page::LEGAL_CODES as $code) {
            $row = $rows[$code] ?? null;
            if (! $row || blank($row['slug'])) {
                continue;
            }
            $links[] = $row;
        }

        return $links;
    }

    public static function systemUrl(string $code, string $locale): string
    {
        $rows = self::systemRows($locale);

        return $rows[$code]['url'] ?? route('site.page', [$locale, $code]);
    }

    /**
     * @return array<string, array{code: string, title: string, slug: string, url: string}>
     */
    private static function systemRows(string $locale): array
    {
        $requestKey = 'gavreka.legal_pages.'.$locale;
        if (app()->bound('request') && request()->attributes->has($requestKey)) {
            return (array) request()->attributes->get($requestKey);
        }

        try {
            $rows = PageTranslation::published()
                ->join('pages', 'pages.id', '=', 'page_translations.page_id')
                ->where('page_translations.locale', $locale)
                ->whereNull('pages.deleted_at')
                ->whereIn('pages.code', Page::SYSTEM_CODES)
                ->get(['pages.code', 'page_translations.title', 'page_translations.slug'])
                ->keyBy('code');

            $mapped = [];
            foreach (Page::SYSTEM_CODES as $code) {
                $row = $rows->get($code);
                if (! $row || blank($row->slug)) {
                    continue;
                }
                $mapped[$code] = [
                    'code' => $code,
                    'title' => (string) $row->title,
                    'slug' => (string) $row->slug,
                    'url' => route('site.page', [$locale, (string) $row->slug]),
                ];
            }
        } catch (\Throwable) {
            $mapped = [];
        }

        if (app()->bound('request')) {
            request()->attributes->set($requestKey, $mapped);
        }

        return $mapped;
    }

    public static function url(string $code, string $locale): ?string
    {
        foreach (self::links($locale) as $link) {
            if ($link['code'] === $code) {
                return $link['url'];
            }
        }

        return null;
    }

    public static function flush(): void
    {
        if (! app()->bound('request')) {
            return;
        }

        foreach (array_keys(request()->attributes->all()) as $key) {
            if (str_starts_with((string) $key, 'gavreka.legal_pages.')) {
                request()->attributes->remove($key);
            }
        }
    }
}
