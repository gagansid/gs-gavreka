<?php

namespace App\Support;

use App\Services\SiteSettings;

/** Favicon URL and MIME type: uploads are raster (JPEG/PNG/WebP); SVG only for the bundled brand asset. */
final class Favicon
{
    private const TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];

    private static function uploaded(): ?string
    {
        $path = app(SiteSettings::class)->get('favicon');

        return is_string($path) && isset(self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))]) ? $path : null;
    }

    public static function url(): string
    {
        return ($path = self::uploaded()) ? asset('storage/'.$path) : asset('brand/favicon.svg');
    }

    public static function type(): string
    {
        return ($path = self::uploaded()) ? self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] : 'image/svg+xml';
    }
}
