<?php

namespace App\Services\Analytics;

class ClientDetails
{
    /** UA-derived labels are estimates, never proof of identity or bot authenticity. */
    public function parse(string $ua): array
    {
        $bot = $ua === '' || preg_match('/bot|crawl|spider|slurp|preview|headless|curl|wget|python|httpclient|monitor/i', $ua);
        $browser = 'Unknown';
        $version = null;
        foreach (['Edge' => '/(?:Edg|Edge|EdgiOS|EdgA)\/([\d.]+)/', 'Opera' => '/(?:OPR|Opera)\/([\d.]+)/', 'Samsung Internet' => '/SamsungBrowser\/([\d.]+)/', 'Firefox' => '/(?:Firefox|FxiOS)\/([\d.]+)/', 'Chrome' => '/(?:Chrome|CriOS)\/([\d.]+)/', 'Safari' => '/Version\/([\d.]+).*Safari/', 'Internet Explorer' => '/(?:MSIE |rv:)([\d.]+)/'] as $name => $pattern) {
            if (preg_match($pattern, $ua, $match)) {
                $browser = $name;
                $version = substr($match[1], 0, 32);
                break;
            }
        }
        $os = match (true) {
            (bool) preg_match('/iPhone|iPad|iPod/', $ua) => 'iOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'CrOS') => 'Chrome OS',
            str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Unknown',
        };
        $device = $bot ? 'bot' : (preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $ua) ? 'tablet' : (preg_match('/Mobile|iPhone|iPod/i', $ua) ? 'mobile' : 'desktop'));

        return ['browser' => $browser, 'browser_version' => $version, 'os' => $os, 'device' => $device, 'is_bot' => (bool) $bot];
    }
}
