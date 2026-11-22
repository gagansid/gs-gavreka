<?php

return [
    'enabled' => env('ANALYTICS_ENABLED', true),
    'geoip_database' => env('GEOIP_DATABASE', storage_path('app/private/geoip/GeoLite2-City.mmdb')),
];
