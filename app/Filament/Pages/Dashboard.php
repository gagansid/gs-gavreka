<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Overview;
use Filament\Widgets\AccountWidget;

class Dashboard extends \Filament\Pages\Dashboard
{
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
        return [Overview::class, AccountWidget::class];
    }
}
