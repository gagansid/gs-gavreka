<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

/** Granular permissions for the System Error Tracker module (Owner: all, Admin: all except force_delete). */
return new class extends Migration
{
    public function up(): void
    {
        $ownerGrants = [
            'error_logs.view',
            'error_logs.update',
            'error_logs.resolve',
            'error_logs.delete',
            'error_logs.restore',
            'error_logs.force_delete',
        ];
        $adminGrants = array_values(array_filter($ownerGrants, fn (string $name): bool => $name !== 'error_logs.force_delete'));

        foreach ($ownerGrants as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        foreach (['Owner' => $ownerGrants, 'Admin' => $adminGrants] as $roleName => $grants) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if (! $role) {
                continue;
            }
            $added = [];
            foreach ($grants as $grant) {
                if (! $role->hasPermissionTo($grant)) {
                    $role->givePermissionTo($grant);
                    $added[] = $grant;
                }
            }
            if ($added !== []) {
                activity('gavreka')
                    ->performedOn($role)
                    ->event('relations_updated')
                    ->withProperties(['added_permissions' => $added])
                    ->log('Error log permissions added');
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep permissions and customized role grants on rollback; they expose nothing without the module.
    }
};
