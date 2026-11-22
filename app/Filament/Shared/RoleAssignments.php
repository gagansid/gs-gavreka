<?php

namespace App\Filament\Shared;

use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Guards role assignment on user accounts. An actor may add or remove a role only when they hold
 * every permission of that role (no escalation through role assignment). The protected Owner role
 * additionally requires the actor to hold Owner themselves, and the last active Owner keeps it.
 */
final class RoleAssignments
{
    public const OWNER = 'Owner';

    public static function canAssign(Role $role, ?User $actor = null): bool
    {
        $actor ??= auth()->user();
        if (! $actor || ! $actor->can('access.update')) {
            return false;
        }
        if ($role->name === self::OWNER && ! $actor->hasRole(self::OWNER)) {
            return false;
        }

        return $role->permissions->every(fn ($permission) => $actor->checkPermissionTo($permission->name));
    }

    /** @return array<int, string> names of roles whose membership the submitted state would change but the actor may not */
    public static function lockedChanges(?User $user, array $selected): array
    {
        $current = $user ? $user->roles()->pluck('roles.id')->map(fn ($id) => (string) $id)->all() : [];
        $selected = array_map('strval', $selected);
        $changed = array_merge(array_diff($selected, $current), array_diff($current, $selected));

        return Role::with('permissions')->whereIn('id', $changed)->get()->reject(fn (Role $role) => self::canAssign($role))->pluck('name')->values()->all();
    }

    public static function sync(User $user, array $selected): void
    {
        if ($locked = self::lockedChanges($user, $selected)) {
            throw ValidationException::withMessages(['data.roles' => __('workflow.role_assign_denied', ['roles' => implode(', ', $locked)])]);
        }
        $user->roles()->sync(array_map('strval', $selected));
        $user->unsetRelation('roles');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        self::ensureActiveOwner();
    }

    public static function ensureActiveOwner(): void
    {
        if (! User::role(self::OWNER)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['data.roles' => __('workflow.owner_required')]);
        }
    }
}
