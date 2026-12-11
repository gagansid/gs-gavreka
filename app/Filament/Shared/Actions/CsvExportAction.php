<?php

namespace App\Filament\Shared\Actions;

use App\Models\User;
use App\Support\TabularCsv;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Standardized Filament header action for permission-scoped, formula-injection-safe CSV exports.
 */
final class CsvExportAction
{
    /**
     * @param  list<string>  $headers
     * @param  \Closure(User): iterable<int, list<mixed>>  $rowsResolver
     */
    public static function make(
        string $filenamePrefix,
        array $headers,
        \Closure $rowsResolver,
        ?string $permission = null,
        string $name = 'exportCsv',
    ): Action {
        $canExport = static function () use ($permission): bool {
            $user = auth()->user();
            if (! $user instanceof User || ! $user->is_active || $user->trashed() || ! $user->can('dashboard.access')) {
                return false;
            }

            return $permission === null || $permission === '' || $user->can($permission);
        };

        return Action::make($name)
            ->label(__('queues.csv.export_action'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->outlined()
            ->visible($canExport)
            ->authorize($canExport)
            ->action(static function () use ($filenamePrefix, $headers, $rowsResolver): StreamedResponse {
                /** @var User $actor */
                $actor = auth()->user();
                $filename = $filenamePrefix.'-'.now('UTC')->format('Ymd-His').'.csv';

                activity('gavreka')
                    ->causedBy($actor)
                    ->event('csv_exported')
                    ->withProperties([
                        'actor_name' => $actor->name,
                        'locale' => app()->getLocale(),
                        'attributes' => [
                            'file' => $filename,
                        ],
                        'changed_fields' => ['file'],
                    ])
                    ->log('Table data exported to CSV');

                return TabularCsv::streamDownload(
                    filename: $filename,
                    headers: $headers,
                    rows: static fn (): iterable => $rowsResolver($actor),
                );
            });
    }
}
