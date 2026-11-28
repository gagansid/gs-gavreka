<?php

namespace App\Filament\Shared;

use Filament\FontProviders\Contracts\FontProvider;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * Loads web fonts from Bunny Fonts without blocking first paint on hard reload.
 * Eliminates the brief white-screen stall when external font CSS takes longer than local assets.
 */
class NonBlockingFontProvider implements FontProvider
{
    public function getHtml(string $family, ?string $url = null): Htmlable
    {
        $slug = (string) str($family)->replace(' ', '-')->lower()->kebab();
        $href = e($url ?? "https://fonts.bunny.net/css?family={$slug}:400,500,600,700&display=swap");

        return new HtmlString(
            "<link rel=\"preconnect\" href=\"https://fonts.bunny.net\" crossorigin />\n"
            ."<link rel=\"preload\" as=\"style\" href=\"{$href}\" onload=\"this.onload=null;this.rel='stylesheet'\" />\n"
            ."<noscript><link rel=\"stylesheet\" href=\"{$href}\" /></noscript>"
        );
    }
}
