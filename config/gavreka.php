<?php

return [
    'locales' => ['id' => 'Indonesia', 'en' => 'English'],
    'timezone' => env('SITE_TIMEZONE', 'Asia/Jakarta'),
    'reference_project' => 'gs-point-of-sale-platform',
    'domains' => [
        'public' => env('GAVREKA_PUBLIC_DOMAIN') ?: null,
        'admin' => env('GAVREKA_ADMIN_DOMAIN') ?: null,
        'client' => env('GAVREKA_CLIENT_DOMAIN') ?: null,
    ],
];
