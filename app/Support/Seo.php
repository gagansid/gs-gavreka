<?php

namespace App\Support;

use App\Services\SiteSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Public SEO metadata: titles from the site name setting, Open Graph/Twitter fields, hreflang alternates
 * (published translations only) and JSON-LD. Values are escaped by Blade or encoded with JSON_HEX_* flags.
 */
final class Seo
{
    private const OG_LOCALES = ['id' => 'id_ID', 'en' => 'en_US'];

    public static function siteName(): string
    {
        return (string) app(SiteSettings::class)->get('site_name', config('app.name', 'Gavreka')) ?: 'Gavreka';
    }

    public static function title(?string $page = null): string
    {
        return filled($page) ? $page.' — '.self::siteName() : self::siteName();
    }

    public static function description(): string
    {
        return (string) (app(SiteSettings::class)->get('seo_description_'.app()->getLocale()) ?: __('site.tagline'));
    }

    public static function defaultImage(): string
    {
        $image = app(SiteSettings::class)->get('share_image');

        return $image ? asset('storage/'.$image) : asset('brand/social-card.png');
    }

    public static function ogLocale(string $locale): string
    {
        return self::OG_LOCALES[$locale] ?? str_replace('-', '_', $locale);
    }

    /**
     * hreflang map for the current page: content pages list published translations only; other pages may
     * restrict the locales (e.g. contributor profiles). x-default points to the default locale when present.
     *
     * @return array<string, string>
     */
    public static function alternates(?Collection $translations = null, ?string $kind = null, ?array $locales = null, ?array $links = null): array
    {
        // Explicit per-locale URLs win (e.g. pages whose slug differs per locale).
        $links ??= $translations !== null
            ? $translations->mapWithKeys(fn ($t, $locale) => [$locale => route('site.show', [$locale, $kind, $t->slug])])->all()
            : collect($locales ?? Locales::codes())->mapWithKeys(fn ($locale) => [$locale => url(Locales::switchPath(request()->getPathInfo(), $locale))])->all();
        $ordered = array_intersect_key(array_merge(array_flip(Locales::codes()), $links), $links);
        if ($ordered) {
            $ordered['x-default'] = $ordered[Locales::default()] ?? reset($ordered);
        }

        return $ordered;
    }

    public static function json(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    }

    public static function organization(): array
    {
        $settings = app(SiteSettings::class);
        $home = route('site.home', app()->getLocale());
        $logo = $settings->get('logo') ? asset('storage/'.$settings->get('logo')) : asset('brand/icon-512.png');
        $sameAs = collect(['social_github', 'social_instagram', 'social_linkedin'])->map(fn ($key) => $settings->get($key))->filter(fn ($url) => is_string($url) && Str::startsWith($url, ['https://', 'http://']))->values()->all();

        return ['@context' => 'https://schema.org', '@graph' => [
            array_filter(['@type' => 'Organization', '@id' => url('/').'#organization', 'name' => self::siteName(), 'url' => url('/'), 'logo' => $logo, 'sameAs' => $sameAs ?: null]),
            ['@type' => 'WebSite', '@id' => url('/').'#website', 'name' => self::siteName(), 'url' => $home, 'inLanguage' => app()->getLocale(), 'publisher' => ['@id' => url('/').'#organization'],
                'potentialAction' => ['@type' => 'SearchAction', 'target' => route('site.search', app()->getLocale()).'?q={search_term_string}', 'query-input' => 'required name=search_term_string']],
        ]];
    }

    /** Meta and structured data for a published page (About, Privacy, custom pages). */
    public static function page($translation): array
    {
        $url = route('site.page', [$translation->locale, $translation->slug]);
        $image = $translation->page->share_image ? asset('storage/'.$translation->page->share_image) : self::defaultImage();

        return [
            'type' => 'website',
            'image' => $image,
            'json_ld' => ['@context' => 'https://schema.org', '@graph' => [
                array_filter(['@type' => 'WebPage', 'name' => $translation->seo_title ?: $translation->title, 'description' => $translation->seo_description ?: null, 'url' => $url, 'inLanguage' => $translation->locale,
                    'isPartOf' => ['@id' => url('/').'#website'], 'dateModified' => $translation->updated_at?->toAtomString()]),
                ['@type' => 'BreadcrumbList', 'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => self::siteName(), 'item' => route('site.home', $translation->locale)],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => $translation->title, 'item' => $url],
                ]],
            ]],
        ];
    }

    /** Meta and structured data for a published article or project detail page. */
    public static function content($item, string $kind): array
    {
        $locale = $item->locale;
        $url = route('site.show', [$locale, $kind, $item->slug]);
        $image = $item->content->cover_image ? asset('storage/'.$item->content->cover_image) : self::defaultImage();
        $published = $item->publicDate();
        $modified = $item->updated_at;
        $author = $item->content->author?->name;
        $section = __('site.'.$kind);
        $schema = array_filter([
            '@type' => $kind === 'blog' ? 'BlogPosting' : 'CreativeWork',
            'headline' => Str::limit($item->title, 110, ''),
            'name' => $item->title,
            'description' => $item->seo_description ?: $item->excerpt,
            'image' => [array_filter(['@type' => 'ImageObject', 'url' => $image, 'caption' => $item->content->cover_image ? $item->content->coverAlt($locale) : null])],
            'url' => $url,
            'mainEntityOfPage' => $url,
            'inLanguage' => $locale,
            'datePublished' => $published?->toAtomString(),
            'dateModified' => $modified?->toAtomString(),
            'author' => $author ? ['@type' => 'Person', 'name' => $author] : null,
            'publisher' => ['@id' => url('/').'#organization'],
            'keywords' => $item->content->tags->map->label->join(', ') ?: null,
        ]);
        $breadcrumbs = ['@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => self::siteName(), 'item' => route('site.home', $locale)],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $section, 'item' => route('site.index', [$locale, $kind])],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $item->title, 'item' => $url],
        ]];

        return [
            'type' => $kind === 'blog' ? 'article' : 'website',
            'image' => $image,
            'published_time' => $published?->toAtomString(),
            'modified_time' => $modified?->toAtomString(),
            'section' => $item->content->category?->label,
            'tags' => $item->content->tags->map->label->all(),
            'json_ld' => ['@context' => 'https://schema.org', '@graph' => [$schema, $breadcrumbs]],
        ];
    }
}
