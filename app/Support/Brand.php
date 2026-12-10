<?php

namespace App\Support;

use App\Filament\Shared\Theme;
use App\Services\SiteSettings;

/**
 * Centralized brand and version resolver so projects cloned from this Core System
 * never leak hardcoded "Gavreka" strings across panels, 2FA QR codes, emails, or error pages.
 */
final class Brand
{
    /**
     * Outage-safe brand name read strictly from in-memory config (never touches DB).
     */
    public static function fallbackName(): string
    {
        $configured = trim((string) config('app.name', 'Gavreka'));

        return $configured !== '' ? $configured : 'Gavreka';
    }

    /**
     * Active brand name from SiteSettings with graceful fallback before migrations or during DB outages.
     */
    public static function name(): string
    {
        try {
            $stored = trim((string) app(SiteSettings::class)->get('site_name', ''));
            if ($stored !== '') {
                return $stored;
            }
        } catch (\Throwable) {
            // Fall back to config('app.name').
        }

        return self::fallbackName();
    }

    public static function version(): string
    {
        $ver = ltrim(trim((string) config('platform.version', '1.0.0')), 'vV');

        return 'v'.($ver !== '' ? $ver : '1.0.0');
    }

    public static function codePrefix(): string
    {
        $configured = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) config('platform.code_prefix', '')));
        if ($configured !== '') {
            return substr($configured, 0, 6);
        }

        $words = preg_split('/\s+/', strtoupper((string) preg_replace('/[^A-Za-z0-9\s]/', '', self::fallbackName())), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) >= 2) {
            $initials = implode('', array_map(static fn (string $w): string => $w[0], array_slice($words, 0, 4)));

            return strlen($initials) >= 2 ? $initials : 'APP';
        }

        $clean = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', self::fallbackName()));

        return substr($clean !== '' ? $clean : 'GVR', 0, 3);
    }

    public static function primaryColor(): string
    {
        try {
            return Theme::hex('primary_color', '#2d4282');
        } catch (\Throwable) {
            return '#2d4282';
        }
    }

    public static function logoPath(): ?string
    {
        try {
            $logo = app(SiteSettings::class)->get('logo');

            return is_string($logo) && trim($logo) !== '' ? trim($logo) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function isDefaultIdentity(?string $brandName = null): bool
    {
        return strcasecmp(trim($brandName ?? self::name()), 'Gavreka') === 0;
    }

    public static function initial(?string $brandName = null): string
    {
        $name = trim($brandName ?? self::name());

        return $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) : 'G';
    }
}
