<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** @return array<int, string> */
    private function newPermissions(): array
    {
        return [
            'client_portal.access',
            'settings.payment.update',
            'buyers.view',
            'buyers.view_all',
            'buyers.create',
            'buyers.update',
            'buyers.delete',
            'buyers.restore',
            'buyers.force_delete',
            'buyers.assign_team',
            'client_invitations.view',
            'client_invitations.view_all',
            'client_invitations.create',
            'client_invitations.resend',
            'client_invitations.revoke',
            'client_projects.view',
            'client_projects.view_all',
            'client_projects.create',
            'client_projects.update',
            'client_projects.delete',
            'client_projects.restore',
            'client_projects.force_delete',
            'client_projects.collaborate_all',
            'client_projects.assign_team',
            'client_projects.transition',
            'client_projects.view_financials',
            'client_progress.view',
            'client_progress.create',
            'client_progress.update',
            'client_progress.delete',
            'client_progress.comment',
            'client_progress.internal_note',
            'client_payments.view',
            'client_payments.view_all',
            'client_payments.create',
            'client_payments.update',
            'client_payments.delete',
            'client_payments.verify',
            'client_payments.refund',
            'client_reviews.view',
            'client_reviews.view_all',
            'client_reviews.reply',
            'client_reviews.moderate',
        ];
    }

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $allNew = $this->newPermissions();
        foreach ($allNew as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $ownerGrants = array_values(array_filter($allNew, fn (string $p): bool => $p !== 'client_portal.access'));
        $adminGrants = array_values(array_filter($ownerGrants, fn (string $p): bool => ! str_ends_with($p, '.force_delete')));

        foreach (['Owner' => $ownerGrants, 'Admin' => $adminGrants] as $roleName => $grants) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if (! $role) {
                continue;
            }
            $added = [];
            foreach ($grants as $permission) {
                if (! $role->hasPermissionTo($permission)) {
                    $role->givePermissionTo($permission);
                    $added[] = $permission;
                }
            }
            if ($added !== []) {
                activity('gavreka')->performedOn($role)->event('relations_updated')
                    ->withProperties(['added_permissions' => $added])
                    ->log('Client project permissions added');
            }
        }

        $presetRoles = [
            'Account / Lead PIC' => [
                'dashboard.access',
                'buyers.view',
                'buyers.update',
                'buyers.assign_team',
                'client_invitations.view',
                'client_invitations.resend',
                'client_projects.view',
                'client_projects.update',
                'client_projects.assign_team',
                'client_projects.transition',
                'client_projects.view_financials',
                'client_progress.view',
                'client_progress.create',
                'client_progress.update',
                'client_progress.delete',
                'client_progress.comment',
                'client_progress.internal_note',
                'client_payments.view',
                'client_payments.create',
                'client_payments.update',
                'client_reviews.view',
                'client_reviews.reply',
            ],
            'Project Developer' => [
                'dashboard.access',
                'client_projects.view',
                'client_progress.view',
                'client_progress.create',
                'client_progress.update',
                'client_progress.delete',
                'client_progress.comment',
                'client_progress.internal_note',
                'client_reviews.view',
            ],
            'Finance / Billing' => [
                'dashboard.access',
                'buyers.view',
                'buyers.view_all',
                'client_projects.view',
                'client_projects.view_all',
                'client_projects.view_financials',
                'client_payments.view',
                'client_payments.view_all',
                'client_payments.create',
                'client_payments.update',
                'client_payments.delete',
                'client_payments.verify',
                'client_payments.refund',
            ],
            'Buyer' => [
                'client_portal.access',
            ],
        ];

        // Create dashboard.access if running against an empty database before AccessSeeder.
        Permission::firstOrCreate(['name' => 'dashboard.access', 'guard_name' => 'web']);

        foreach ($presetRoles as $roleName => $grants) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($grants);
                activity('gavreka')->performedOn($role)->event('relations_updated')
                    ->withProperties(['added_permissions' => $grants])
                    ->log('Client project preset role permissions assigned');
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep permissions and customized role grants on rollback; they expose nothing without client resources.
    }
};
