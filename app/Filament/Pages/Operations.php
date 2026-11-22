<?php

namespace App\Filament\Pages;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Services\OperationalHealth;
use Filament\Pages\Page;

/**
 * Read-only operational overview. Backup, prune and migrate stay CLI commands: this page offers no action
 * that changes data, and shows no secrets, account emails or private paths.
 */
class Operations extends Page
{
    use HasIconBreadcrumbs;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static ?int $navigationSort = 92;

    protected string $view = 'filament.pages.operations';

    public static function canAccess(): bool
    {
        return (bool) (auth()->user()?->is_active && auth()->user()->can('dashboard.access') && auth()->user()->can('operations.view'));
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('ui.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('operations.page_title');
    }

    public function getTitle(): string
    {
        return __('operations.page_title');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $report = app(OperationalHealth::class)->report();
        $latest = collect(glob(storage_path('backups/*/verification.json')) ?: [])
            ->map(fn ($path) => json_decode((string) file_get_contents($path), true) ?: [])
            ->sortByDesc(fn ($backup) => $backup['backup_created_at'] ?? '')->first();

        return [
            'checks' => $report['checks'],
            'checkedAt' => $report['checked_at'],
            'backup' => $latest ? [
                'created_at' => $latest['backup_created_at'] ?? null,
                'verified_at' => $latest['verified_at'] ?? null,
                'files' => $latest['files_checked'] ?? null,
                'restored_to' => $latest['restored_to'] ?? null,
            ] : null,
            'retention' => $report['checks']['retention']['details'] ?? [],
        ];
    }
}
