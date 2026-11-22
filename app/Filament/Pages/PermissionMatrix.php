<?php

namespace App\Filament\Pages;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\PermissionCatalog;
use App\Models\Permission;
use App\Models\Role;
use Filament\Pages\Page;

/** Read-only role × permission overview. Changes stay in the Role form (PermissionGrants). */
class PermissionMatrix extends Page
{
    use HasIconBreadcrumbs;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-table-cells';

    protected string $view = 'filament.pages.permission-matrix';

    public static function canAccess(): bool
    {
        return (bool) (auth()->user()?->is_active && auth()->user()->can('dashboard.access') && auth()->user()->can('access.view'));
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin.management');
    }

    public static function getNavigationSort(): ?int
    {
        return 13;
    }

    public static function getNavigationLabel(): string
    {
        return __('workspace.matrix_title');
    }

    public function getTitle(): string
    {
        return __('workspace.matrix_title');
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $roles = Role::with('permissions:id,name')->get()->sortBy(fn (Role $role) => [$role->name === 'Owner' ? 0 : 1, $role->name])->values();

        return [
            'roles' => $roles->map(fn (Role $role) => ['name' => $role->name, 'grants' => $role->permissions->pluck('name')->flip()->all()])->all(),
            'groups' => PermissionCatalog::groups(Permission::orderBy('name')->pluck('name')),
        ];
    }
}
