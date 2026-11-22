<?php

namespace App\Support;

/** Public locales come from config('gavreka.locales'); the first entry is the default. */
final class Locales
{
    /** @return array<int, string> */
    public static function codes(): array
    {
        return array_keys(config('gavreka.locales', ['id' => 'Indonesia']));
    }

    public static function default(): string
    {
        return self::codes()[0];
    }

    public static function supports(?string $locale): bool
    {
        return in_array($locale, self::codes(), true);
    }

    /** Route constraint, e.g. "id|en". */
    public static function pattern(): string
    {
        return implode('|', array_map(fn ($code) => preg_quote($code, '#'), self::codes()));
    }

    /** Rewrites the leading locale segment of a public path. */
    public static function switchPath(string $path, string $locale): string
    {
        return preg_replace('#^/('.self::pattern().')(/|$)#', '/'.$locale.'$2', $path);
    }
}
