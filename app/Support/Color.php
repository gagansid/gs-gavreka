<?php

namespace App\Support;

/** WCAG colour helpers for the public theme colour (white text sits on the derived navy scale). */
final class Color
{
    public const PUBLIC_DEFAULT = '#2d4282';

    public const MIN_CONTRAST = 4.5;

    public static function isHex(?string $value): bool
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1;
    }

    public static function luminance(string $hex): float
    {
        $channels = array_map(function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    public static function contrast(string $first, string $second): float
    {
        $a = self::luminance($first);
        $b = self::luminance($second);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /** White text on this colour reaches WCAG AA for normal text. */
    public static function readableWithWhite(?string $hex): bool
    {
        return self::isHex($hex) && self::contrast('#ffffff', $hex) >= self::MIN_CONTRAST;
    }

    /** The configured public colour, or the brand default when it is missing or unreadable. */
    public static function publicBrand(?string $hex): string
    {
        return self::readableWithWhite($hex) ? strtolower($hex) : self::PUBLIC_DEFAULT;
    }
}
