<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\ModelRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class AccessSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permissions = [
            'dashboard.access',
            'client_portal.access',
            'publication.submit',
            'publication.review',
            'publication.publish',
            'settings.appearance.update',
            'settings.general.update',
            'settings.security.update',
            'settings.email.update',
            'settings.payment.update',
            'audit.view',
            'queues.view',
            'queues.retry',
            'queues.cancel',
            'queues.dispatch',
            'queues.manage',
            'queues.delete',
            'queues.restore',
            'queues.force_delete',
            'error_logs.view',
            'error_logs.update',
            'error_logs.resolve',
            'error_logs.delete',
            'error_logs.restore',
            'error_logs.force_delete',
            'analytics.view',
            'operations.view',
            'messages.reply',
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
        $crudModules = array_values(array_unique(array_merge(
            ['posts', 'projects', 'taxonomy', 'statuses', 'pages', 'messages', 'users', 'access', 'media'],
            ModelRegistry::permissionPrefixes(),
        )));
        foreach ($crudModules as $module) {
            foreach (['view', 'view_all', 'create', 'update', 'delete', 'restore', 'force_delete'] as $action) {
                $permissions[] = "$module.$action";
            }
        }
        $permissions = array_values(array_unique($permissions));
        $newlyCreatedPermissions = [];
        foreach ($permissions as $name) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            if ($permission->wasRecentlyCreated) {
                $newlyCreatedPermissions[] = $name;
            }
        }
        $own = ['dashboard.access', 'publication.submit', 'media.view', 'media.create', 'media.update', 'media.delete', 'media.restore'];
        $content = fn ($module) => array_map(fn ($a) => "$module.$a", ['view', 'create', 'update', 'delete', 'restore']);
        $roles = [
            'Owner' => array_values(array_filter($permissions, fn ($x) => $x !== 'client_portal.access')),
            'Admin' => array_values(array_filter($permissions, fn ($x) => ! str_starts_with($x, 'access.') && $x !== 'settings.security.update' && $x !== 'client_portal.access' && $x !== 'queues.manage' && ! str_starts_with($x, 'users.') && ! str_ends_with($x, '.force_delete'))),
            'Editor' => array_merge($own, ['publication.review', 'publication.publish', 'posts.view_all', 'projects.view_all', 'taxonomy.view', 'taxonomy.create', 'taxonomy.update', 'statuses.view', 'users.view', 'media.view_all'], $content('posts'), $content('projects')),
            'Content Writer' => array_merge($own, $content('posts')),
            'Project Contributor' => array_merge($own, $content('projects')),
            'Creator' => array_merge($own, $content('posts'), $content('projects')),
            'Account / Lead PIC' => [
                'dashboard.access',
                'buyers.view', 'buyers.update', 'buyers.assign_team',
                'client_invitations.view', 'client_invitations.resend',
                'client_projects.view', 'client_projects.update', 'client_projects.assign_team', 'client_projects.transition', 'client_projects.view_financials',
                'client_progress.view', 'client_progress.create', 'client_progress.update', 'client_progress.delete', 'client_progress.comment', 'client_progress.internal_note',
                'client_payments.view', 'client_payments.create', 'client_payments.update',
                'client_reviews.view', 'client_reviews.reply',
            ],
            'Project Developer' => [
                'dashboard.access',
                'client_projects.view',
                'client_progress.view', 'client_progress.create', 'client_progress.update', 'client_progress.delete', 'client_progress.comment', 'client_progress.internal_note',
                'client_reviews.view',
            ],
            'Finance / Billing' => [
                'dashboard.access',
                'buyers.view', 'buyers.view_all',
                'client_projects.view', 'client_projects.view_all', 'client_projects.view_financials',
                'client_payments.view', 'client_payments.view_all', 'client_payments.create', 'client_payments.update', 'client_payments.delete', 'client_payments.verify', 'client_payments.refund',
            ],
            'Buyer' => ['client_portal.access'],
        ];
        // Do not overwrite roles customized through the dashboard on a later seed.
        foreach ($roles as $name => $grants) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($grants);
            } elseif ($name === 'Owner' && $newlyCreatedPermissions !== []) {
                $ownerNewGrants = array_values(array_intersect($grants, $newlyCreatedPermissions));
                if ($ownerNewGrants !== []) {
                    $role->givePermissionTo($ownerNewGrants);
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
