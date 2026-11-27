<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

/** Granular permissions for the Queue & Jobs Monitor module (Owner: all 8; Admin: all except manage & force_delete). */
return new class extends Migration
{
    public function up(): void
    {
        $ownerGrants = [
            'queues.view',
            'queues.retry',
            'queues.cancel',
            'queues.dispatch',
            'queues.manage',
            'queues.delete',
            'queues.restore',
            'queues.force_delete',
        ];
        $adminGrants = array_values(array_filter(
            $ownerGrants,
            fn (string $name): bool => ! in_array($name, ['queues.manage', 'queues.force_delete'], true),
        ));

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
                    ->log('Queue management permissions added');
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep permissions and customized role grants on rollback; they expose nothing without the module.
    }
};
