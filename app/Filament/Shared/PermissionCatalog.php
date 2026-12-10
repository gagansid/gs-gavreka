<?php

namespace App\Filament\Shared;

use App\Support\PlatformFeatures;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/** Display order of permission modules and actions (docs/ADMIN-UI-STANDARD.md § Role & Permission). */
final class PermissionCatalog
{
    public const MODULES = [
        // Mengikuti urutan grup sidebar (AdminNavigation::GROUPS).
        'dashboard', 'client_portal',
        'posts', 'projects', 'pages', 'publication', 'media',
        'taxonomy',
        'client_projects', 'client_progress', 'buyers', 'client_invitations', 'client_payments', 'client_reviews',
        'messages', 'analytics',
        'users', 'access',
        'statuses',
        'settings', 'operations', 'queues', 'error_logs', 'audit',
    ];

    public const ACTIONS = [
        'access', 'view', 'view_all', 'create', 'update', 'delete', 'restore', 'force_delete',
        'submit', 'review', 'publish', 'reply', 'resolve',
        'retry', 'cancel', 'dispatch', 'manage',
        'assign_team', 'collaborate_all', 'transition', 'view_financials',
        'resend', 'revoke',
        'comment', 'internal_note',
        'verify', 'refund',
        'moderate',
        'general.update', 'appearance.update', 'security.update', 'email.update', 'payment.update',
    ];

    /**
     * Column (1–7) per action so the same action lines up vertically in every module: CRUD actions fill a
     * fixed row; workflow actions start the next row. Unknown actions flow into the next free cell.
     */
    public const COLUMNS = [
        'access' => 1, 'view' => 1, 'view_all' => 2, 'create' => 3, 'update' => 4, 'delete' => 5, 'restore' => 6, 'force_delete' => 7,
        'submit' => 1, 'review' => 2, 'publish' => 3, 'reply' => 1, 'resolve' => 1,
        'retry' => 1, 'cancel' => 2, 'dispatch' => 3, 'manage' => 4,
        'assign_team' => 1, 'collaborate_all' => 2, 'transition' => 3, 'view_financials' => 4,
        'resend' => 1, 'revoke' => 2,
        'comment' => 1, 'internal_note' => 2,
        'verify' => 1, 'refund' => 2,
        'moderate' => 2,
    ];

    public static function column(string $name): ?int
    {
        return self::COLUMNS[self::action($name)] ?? null;
    }

    public static function module(string $name): string
    {
        return explode('.', $name)[0];
    }

    public static function action(string $name): string
    {
        return substr($name, strlen(self::module($name)) + 1);
    }

    /**
     * @param  iterable<int, string>  $names
     * @return array<int, array{module: string, label: string, items: array<int, array{name: string, label: string}>}>
     */
    public static function groups(iterable $names): array
    {
        $position = fn (array $order, string $key) => ($index = array_search($key, $order, true)) === false ? 999 : $index;

        return collect($names)->groupBy(fn ($name) => self::module($name))
            ->filter(fn ($items, $module) => PlatformFeatures::isPermissionModuleEnabled((string) $module))
            ->sortBy(fn ($items, $module) => $position(self::MODULES, $module))
            ->map(fn ($items, $module) => [
                'module' => $module,
                'label' => Lang::has('modules.'.$module) ? __('modules.'.$module) : Str::headline((string) $module),
                'items' => $items->sortBy(fn ($name) => $position(self::ACTIONS, self::action($name)))
                    ->map(fn ($name) => ['name' => $name, 'label' => __('permissions.'.self::action($name))])->values()->all(),
            ])->values()->all();
    }
}
