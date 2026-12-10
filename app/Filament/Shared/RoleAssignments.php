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

    /**
     * Prevents vertical/lateral privilege escalation when editing, deleting, or restoring User accounts:
     * - Only an Owner can manage another Owner.
     * - An actor cannot modify an internal user who holds any permission that the actor themselves lacks.
     * - Managing a Buyer portal account (`client_portal.access`) requires `buyers.update` (or Owner).
     */
    public static function canManageUser(User $actor, User $target): bool
    {
        if ($target->hasRole(self::OWNER) && ! $actor->hasRole(self::OWNER)) {
            return false;
        }

        if ($actor->id === $target->id) {
            return true;
        }

        foreach ($target->getAllPermissions() as $permission) {
            if ($permission->name === 'client_portal.access') {
                if (! $actor->hasRole(self::OWNER) && ! $actor->checkPermissionTo('buyers.update')) {
                    return false;
                }

                continue;
            }

            if (! $actor->checkPermissionTo($permission->name)) {
                return false;
            }
        }

        return true;
    }

    /** @return array<int, string> names of roles whose membership the submitted state would change but the actor may not */
    public static function lockedChanges(?User $user, array $selected): array
    {
        $current = $user ? $user->roles()->pluck('roles.id')->map(fn ($id) => (string) $id)->all() : [];
        $selected = array_map('strval', $selected);
        $changed = array_merge(array_diff($selected, $current), array_diff($current, $selected));

        return Role::with('permissions')->whereIn('id', $changed)->get()->reject(fn (Role $role) => self::canAssign($role))->pluck('name')->values()->all();
    }

    /** @param array<int, string|int> $selected */
    public static function hasMixedPortalAndInternalRoles(array $selected): bool
    {
        $ids = array_values(array_unique(array_map('strval', $selected)));
        if (count($ids) < 2) {
            return false;
        }

        $roles = Role::with('permissions')->whereIn('id', $ids)->get();
        $hasInternal = $roles->contains(fn (Role $role): bool => $role->permissions->contains('name', 'dashboard.access'));
        $hasBuyerPortal = $roles->contains(fn (Role $role): bool => $role->permissions->contains('name', 'client_portal.access'));

        return $hasInternal && $hasBuyerPortal;
    }

    public static function sync(User $user, array $selected): void
    {
        if (self::hasMixedPortalAndInternalRoles($selected)) {
            throw ValidationException::withMessages(['data.roles' => __('client.role_mix_forbidden')]);
        }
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
