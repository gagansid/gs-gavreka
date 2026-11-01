<?php

namespace App\Filament\Pages;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Widgets\HomeDashboard;

class Dashboard extends \Filament\Pages\Dashboard
{
    use HasIconBreadcrumbs;

    public static function getNavigationLabel(): string
    {
        return __('admin.dashboard');
    }

    public function getTitle(): string
    {
        return __('admin.dashboard');
    }

    public function getColumns(): int|array
    {
        return 1;
    }

    public function getWidgets(): array
    {
        return [HomeDashboard::class];
    }
}
