<?php

namespace App\Filament\Shared;

use App\Models\Permission;
use App\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Prevents privilege escalation from the role editor: a user can only grant or revoke permissions
 * they hold themselves. Locked permissions keep their stored state whatever the submitted form says.
 */
final class PermissionGrants
{
    public static function canGrant(string $permission): bool
    {
        return (bool) auth()->user()?->checkPermissionTo($permission);
    }

    /** @param  array<int, string>  $selected */
    public static function sync(Role $role, array $selected): void
    {
        // Owner role permissions are immutable to preserve emergency recovery access.
        if ($role->name === 'Owner') {
            return;
        }

        $current = $role->permissions()->pluck('permissions.id')->map(fn ($id) => (string) $id)->all();
        $names = Permission::whereIn('id', array_unique(array_merge($current, $selected)))->pluck('name', 'id');
        $selected = array_map('strval', $selected);

        $final = $names->keys()->map(fn ($id) => (string) $id)->filter(function (string $id) use ($names, $current, $selected) {
            return self::canGrant($names[$id]) ? in_array($id, $selected, true) : in_array($id, $current, true);
        })->values()->all();

        $role->permissions()->sync($final);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
