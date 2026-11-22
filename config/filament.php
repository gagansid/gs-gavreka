<?php

return [
    'cache_path' => env('APP_ENV') === 'testing' ? base_path('bootstrap/cache/testing-filament') : base_path('bootstrap/cache/filament'),
];
