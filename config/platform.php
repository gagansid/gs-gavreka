<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Core Platform Identity & Versioning
    |--------------------------------------------------------------------------
    |
    | Central identity defaults used when cloning this repository as a starter
    | core system for new applications. Runtime SiteSettings override display
    | branding once the database is initialized.
    |
    */
    'version' => (string) env('APP_VERSION', '1.0.0'),

    'code_prefix' => strtoupper((string) (preg_replace('/[^A-Za-z0-9]/', '', (string) env('PLATFORM_CODE_PREFIX', 'GVR')) ?: 'GVR')),

    /*
    |--------------------------------------------------------------------------
    | Auto-Discovered BusinessModel Directories
    |--------------------------------------------------------------------------
    |
    | Subclasses of App\Models\BusinessModel placed inside these directories
    | are automatically registered into UserReferences, Trash Retention,
    | LocalBackup encrypted-column drills, and RecordPolicy authorization.
    |
    */
    'model_paths' => [
        app_path('Models'),
        app_path('Domains'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Modular Domain Feature Flags
    |--------------------------------------------------------------------------
    |
    | Toggle optional domain modules on or off when starting a new project from
    | this core without deleting code:
    | - cms_website: Public bilingual website, Blog, Portfolio, Pages, Media, Nav
    | - visitor_analytics: Privacy-safe visitor history & content read stats
    | - payment_engine: Multi-gateway online checkout & printable A4 invoices
    | - client_projects: B2B Client Project Workspace & /client Buyer Portal
    |
    */
    'features' => [
        'cms_website' => (bool) env('FEATURE_CMS_WEBSITE', true),
        'visitor_analytics' => (bool) env('FEATURE_ANALYTICS', true),
        'payment_engine' => (bool) env('FEATURE_PAYMENTS', true),
        'client_projects' => (bool) env('FEATURE_CLIENT_PROJECTS', true),
    ],
];
