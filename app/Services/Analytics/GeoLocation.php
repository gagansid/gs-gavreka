<?php

namespace App\Services\Analytics;

use MaxMind\Db\Reader;
use Throwable;

class GeoLocation
{
    public function lookup(string $ip): array
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return ['is_local' => true, 'geo_status' => 'local'];
        }
        $path = config('analytics.geoip_database');
        if (! is_string($path) || ! is_readable($path)) {
            return ['is_local' => false, 'geo_status' => 'unavailable'];
        }
        try {
            $reader = new Reader($path);
            try {
                $row = $reader->get($ip);
            } finally {
                $reader->close();
            }
            if (! $row) {
                return ['geo_status' => 'not_found'];
            }

            return [
                'geo_status' => 'resolved', 'country_code' => $row['country']['iso_code'] ?? null,
                'country' => $row['country']['names']['en'] ?? null,
                'region' => $row['subdivisions'][0]['names']['en'] ?? null,
                'city' => $row['city']['names']['en'] ?? null,
                'timezone' => $row['location']['time_zone'] ?? null,
            ];
        } catch (Throwable) {
            // Missing/corrupt optional GeoIP must never prevent serving a page.
            return ['geo_status' => 'unavailable'];
        }
    }
}
