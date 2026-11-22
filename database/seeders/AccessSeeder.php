<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class AccessSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permissions = ['dashboard.access', 'publication.submit', 'publication.review', 'publication.publish', 'settings.appearance.update', 'settings.general.update', 'settings.security.update', 'settings.email.update', 'audit.view', 'analytics.view', 'operations.view', 'messages.reply'];
        foreach (['posts', 'projects', 'taxonomy', 'statuses', 'pages', 'messages', 'users', 'access', 'media'] as $module) {
            foreach (['view', 'view_all', 'create', 'update', 'delete', 'restore', 'force_delete'] as $action) {
                $permissions[] = "$module.$action";
            }
        }
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $own = ['dashboard.access', 'publication.submit', 'media.view', 'media.create', 'media.update', 'media.delete', 'media.restore'];
        $content = fn ($module) => array_map(fn ($a) => "$module.$a", ['view', 'create', 'update', 'delete', 'restore']);
        $roles = [
            'Owner' => $permissions,
            'Admin' => array_values(array_filter($permissions, fn ($x) => ! str_starts_with($x, 'access.') && $x !== 'settings.security.update' && ! str_starts_with($x, 'users.') && ! str_ends_with($x, '.force_delete'))),
            'Editor' => array_merge($own, ['publication.review', 'publication.publish', 'posts.view_all', 'projects.view_all', 'taxonomy.view', 'taxonomy.create', 'taxonomy.update', 'statuses.view', 'users.view', 'media.view_all'], $content('posts'), $content('projects')),
            'Content Writer' => array_merge($own, $content('posts')),
            'Project Contributor' => array_merge($own, $content('projects')),
            'Creator' => array_merge($own, $content('posts'), $content('projects')),
        ];
        // Do not overwrite roles customized through the dashboard on a later seed.
        foreach ($roles as $name => $grants) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($grants);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
