<?php

namespace App\Models;

use Illuminate\Validation\ValidationException;

class NavigationItem extends BusinessModel
{
    public const LOCATIONS = ['header', 'footer'];

    public const TYPES = ['route', 'page', 'url'];

    /** Built-in public destinations a link may target. */
    public const ROUTES = ['home', 'blog', 'projects', 'contact', 'search', 'feed'];

    protected function casts(): array
    {
        return ['label' => 'array', 'is_active' => 'boolean', 'new_tab' => 'boolean'];
    }

    public function page()
    {
        return $this->belongsTo(Page::class);
    }

    public function getLabelTextAttribute(): string
    {
        return $this->label[app()->getLocale()] ?? $this->label['id'] ?? match ($this->link_type) {
            'route' => self::routeLabel($this->route_name),
            'page' => $this->page?->translations->firstWhere('locale', app()->getLocale())?->title ?? $this->page?->code ?? '',
            default => (string) parse_url((string) $this->url, PHP_URL_HOST),
        };
    }

    public static function routeLabel(?string $route): string
    {
        return match ($route) {
            'feed' => 'RSS', 'search' => __('site.search_page'), default => $route ? __('site.'.$route) : ''
        };
    }

    protected static function booted(): void
    {
        static::saving(function (self $item) {
            $fail = fn (string $key, string $message) => throw ValidationException::withMessages([$key => $message]);
            if (! in_array($item->location, self::LOCATIONS, true)) {
                $fail('location', __('validation.in', ['attribute' => __('navigation.location')]));
            }
            if (! in_array($item->link_type, self::TYPES, true)) {
                $fail('link_type', __('validation.in', ['attribute' => __('navigation.link_type')]));
            }
            if ($item->link_type === 'route' && ! in_array($item->route_name, self::ROUTES, true)) {
                $fail('route_name', __('validation.in', ['attribute' => __('navigation.route_name')]));
            }
            if ($item->link_type === 'page' && ! Page::whereKey($item->page_id)->exists()) {
                $fail('page_id', __('validation.exists', ['attribute' => __('admin.models.Page')]));
            }
            if ($item->link_type === 'url' && ! (filter_var($item->url, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($item->url, PHP_URL_SCHEME)), ['http', 'https'], true))) {
                $fail('url', __('validation.url', ['attribute' => 'URL']));
            }
            // Only the field of the chosen type is kept.
            $item->route_name = $item->link_type === 'route' ? $item->route_name : null;
            $item->page_id = $item->link_type === 'page' ? $item->page_id : null;
            $item->url = $item->link_type === 'url' ? $item->url : null;
        });
    }
}
