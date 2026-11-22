<?php

namespace App\Services;

use App\Models\NavigationItem;
use Illuminate\Support\Collection;

/**
 * Resolves managed navigation links for the current locale. Page links render only while that page has a
 * published translation in the locale, so drafts never leak through the menu. One query per location.
 */
class NavigationMenu
{
    public function items(string $location): Collection
    {
        $locale = app()->getLocale();
        // Memoized on the request, so header and repeated calls share one query without outliving it.
        $key = 'navigation_menu.'.$location.'.'.$locale;
        if (request()->attributes->has($key)) {
            return request()->attributes->get($key);
        }
        $items = NavigationItem::where('location', $location)->where('is_active', true)->orderBy('sort_order')
            ->with(['page.translations' => fn ($q) => $q->published()->where('locale', $locale)])->get()
            ->map(function (NavigationItem $item) use ($locale) {
                $href = match ($item->link_type) {
                    'route' => match ($item->route_name) {
                        'home' => route('site.home', $locale), 'blog', 'projects' => route('site.index', [$locale, $item->route_name]),
                        'contact' => route('site.contact', $locale), 'search' => route('site.search', $locale), 'feed' => route('site.feed', $locale), default => null,
                    },
                    'page' => ($translation = $item->page?->translations->first()) ? route('site.page', [$locale, $translation->slug]) : null,
                    default => $item->url,
                };
                if (! $href) {
                    return null;
                }
                $current = url()->current();
                $internal = $item->link_type !== 'url';

                return (object) [
                    'label' => $item->label[$locale] ?? ($item->link_type === 'page' ? $item->page->translations->first()->title : $item->label_text),
                    'href' => $href, 'external' => ! $internal, 'new_tab' => $item->new_tab,
                    'active' => $internal && ($current === $href || ($item->route_name !== 'home' && str_starts_with($current, $href.'/'))),
                ];
            })->filter()->values();
        request()->attributes->set($key, $items);

        return $items;
    }
}
