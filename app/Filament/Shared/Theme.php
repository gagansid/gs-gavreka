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

    public static function primaryPalette(): array
    {
        $hex = self::hex('primary_color', '#2d4282');
        if (strtolower($hex) !== '#2d4282') {
            return array_replace(Color::hex($hex), [600 => $hex]);
        }

        return [50 => '#f2f5fb', 100 => '#e3e9f6', 200 => '#c8d3ec', 300 => '#a1b3dc', 400 => '#6f86c2', 500 => '#4b65a8', 600 => '#2d4282', 700 => '#25386f', 800 => '#1b2a55', 900 => '#152145', 950 => '#0d152d'];
    }

    public static function colors(): array
    {
        return ['primary' => self::primaryPalette(), 'gray' => Color::Slate, 'success' => Color::Green, 'warning' => Color::Amber, 'danger' => Color::Red, 'info' => Color::Blue];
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
