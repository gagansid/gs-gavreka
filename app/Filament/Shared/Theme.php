<?php

namespace App\Filament\Shared;

use App\Services\SiteSettings;
use Filament\Support\Colors\Color;

class Theme
{
    public static function hex(string $key, string $default): string
    {
        $hex = app(SiteSettings::class)->get($key, $default);

        return is_string($hex) && preg_match('/^#[0-9a-fA-F]{6}$/', $hex) ? $hex : $default;
    }

    public static function colors(): array
    {
        return ['primary' => Color::hex(self::hex('primary_color', '#2d4282')), 'gray' => Color::Slate, 'success' => Color::Green, 'warning' => Color::Amber, 'danger' => Color::Red, 'info' => Color::Blue];
    }

    public static function text(string $hex): string
    {
        $rgb = sscanf($hex, '#%02x%02x%02x');
        $l = 0;
        foreach ($rgb as $i => $v) {
            $c = $v / 255;
            $l += ($c <= 0.04045 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4)) * [0.2126, 0.7152, 0.0722][$i];
        }

return $l > 0.179 ? '#111827' : '#ffffff';
    }
}
