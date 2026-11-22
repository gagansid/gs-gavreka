<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

/** Read-only Operations page (health, backup, retention) for Owner and Admin. */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'operations.view', 'guard_name' => 'web']);
        foreach (Role::whereIn('name', ['Owner', 'Admin'])->get() as $role) {
            if (! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
                activity('gavreka')->performedOn($role)->event('relations_updated')
                    ->withProperties(['added_permissions' => ['operations.view']])->log('Operations permission added');
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the permission and customized grants on rollback; it exposes nothing without the page.
    }
};
