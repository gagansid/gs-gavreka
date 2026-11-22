<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Featured order and image alt text shared by articles and projects. */
trait HasPresentation
{
    /** Maximum featured items per content type on the home page. */
    public const FEATURED_MAX = 3;

    public function initializeHasPresentation(): void
    {
        $this->mergeCasts(['cover_alt' => 'array', 'gallery_alt' => 'array', 'featured_order' => 'integer']);
    }

    protected static function bootHasPresentation(): void
    {
        static::saving(function ($content) {
            if (! $content->isDirty('featured_order')) {
                return;
            }
            if (Auth::user() && ! Auth::user()->can('publication.publish')) {
                abort(403);
            }
            $order = $content->featured_order;
            if ($order === null) {
                return;
            }
            if ($order < 1 || $order > self::FEATURED_MAX) {
                throw ValidationException::withMessages(['featured_order' => __('validation.between.numeric', ['attribute' => __('fields.featured_order'), 'min' => 1, 'max' => self::FEATURED_MAX])]);
            }
            if (static::where('featured_order', $order)->whereKeyNot($content->getKey())->exists()) {
                throw ValidationException::withMessages(['featured_order' => __('fields.featured_taken', ['order' => $order])]);
            }
        });
    }

    public function coverAlt(?string $locale = null): ?string
    {
        return ($this->cover_alt ?? [])[$locale ?? app()->getLocale()] ?? null;
    }

    public function galleryAlt(int $index, ?string $locale = null): ?string
    {
        return array_values($this->gallery_alt ?? [])[$index][$locale ?? app()->getLocale()] ?? null;
    }
}
