<?php

namespace App\Filament\Shared;

use Filament\FontProviders\Contracts\FontProvider;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * Serves self-hosted local WOFF2 variable fonts without third-party CDN calls or render-blocking stalls.
 * Safe for air-gapped intranet deployments and eliminates visitor/staff IP disclosure to external font CDNs.
 */
class NonBlockingFontProvider implements FontProvider
{
    public function getHtml(string $family, ?string $url = null): Htmlable
    {
        $href = e($url ?? asset('fonts/local-fonts.css'));
        $woff2 = e(asset('fonts/filament/filament/inter/inter-latin-wght-normal-DIHYUR35.woff2'));

        return new HtmlString(
            "<link rel=\"preload\" href=\"{$woff2}\" as=\"font\" type=\"font/woff2\" crossorigin />\n"
            ."<link rel=\"stylesheet\" href=\"{$href}\" />"
        );
    }
}
