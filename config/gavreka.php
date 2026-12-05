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
    'trusted_proxies' => ($rawProxies = trim((string) env('TRUSTED_PROXIES', ''))) === ''
        ? null
        : ($rawProxies === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $rawProxies))))),
    'whatsapp_allowed_hosts' => array_values(array_filter(array_map(
        static fn (string $host): string => strtolower(trim($host)),
        explode(',', (string) env('WHATSAPP_ALLOWED_HOSTS', '')),
    ))),
];
