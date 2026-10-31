<?php

namespace App\Filament\Pages;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Widgets\Overview;
use App\Filament\Widgets\PublishingWorkspace;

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

    public function getWidgets(): array
    {
        return [Overview::class, PublishingWorkspace::class];
    }
}
