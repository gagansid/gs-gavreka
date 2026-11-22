<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'analytics.view', 'guard_name' => 'web']);
        foreach (Role::whereIn('name', ['Owner', 'Admin'])->get() as $role) {
            if (! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
                activity('gavreka')->performedOn($role)->event('relations_updated')
                    ->withProperties(['added_permissions' => ['analytics.view']])->log('Visitor history permission added');
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep permission/customized grants on rollback; it exposes no data without the resource/table.
    }
};
