<?php

namespace App\Filament\Shared\Concerns;

use App\Filament\Shared\AdminNavigation;

/** Mengambil grup dan urutan sidebar dari peta terpusat `AdminNavigation`. */
trait HasAdminNavigation
{
    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return AdminNavigation::group(static::class);
    }

    public static function getNavigationSort(): ?int
    {
        return AdminNavigation::sort(static::class);
    }
}
