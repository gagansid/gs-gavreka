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
    'mail_allowed_hosts' => array_values(array_filter(array_map(
        static fn (string $host): string => strtolower(trim($host)),
        explode(',', (string) env('MAIL_ALLOWED_HOSTS', '')),
    ))),
    'backup' => [
        'keep_count' => max(1, (int) env('GAVREKA_BACKUP_KEEP_COUNT', 14)),
        'mysqldump_binary' => (string) env('GAVREKA_MYSQLDUMP_BINARY', 'mysqldump'),
        'mysql_no_tablespaces' => (bool) env('GAVREKA_MYSQL_NO_TABLESPACES', true),
        'verify_sample_limit' => max(50, (int) env('GAVREKA_BACKUP_VERIFY_SAMPLE_LIMIT', 500)),
        'offsite' => [
            'enabled' => (bool) env('GAVREKA_OFFSITE_BACKUP_ENABLED', false),
            'endpoint' => (string) env('GAVREKA_OFFSITE_BACKUP_ENDPOINT', ''),
            'region' => (string) env('GAVREKA_OFFSITE_BACKUP_REGION', 'auto'),
            'bucket' => (string) env('GAVREKA_OFFSITE_BACKUP_BUCKET', ''),
            'prefix' => (string) env('GAVREKA_OFFSITE_BACKUP_PREFIX', 'backups'),
            'access_key_id' => (string) env('GAVREKA_OFFSITE_BACKUP_ACCESS_KEY_ID', ''),
            'secret_access_key' => (string) env('GAVREKA_OFFSITE_BACKUP_SECRET_ACCESS_KEY', ''),
            'path_style' => (bool) env('GAVREKA_OFFSITE_BACKUP_PATH_STYLE', true),
            'keep_count' => max(1, (int) env('GAVREKA_OFFSITE_BACKUP_KEEP_COUNT', 14)),
            'include_recovery_key' => (bool) env('GAVREKA_OFFSITE_BACKUP_INCLUDE_RECOVERY_KEY', false),
            'encryption_key' => env('GAVREKA_OFFSITE_BACKUP_ENCRYPTION_KEY') ?: null,
        ],
    ],
];
