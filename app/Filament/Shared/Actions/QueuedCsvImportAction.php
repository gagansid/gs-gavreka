<?php

namespace App\Filament\Shared\Actions;

use App\Contracts\CsvImportHandler;
use App\Jobs\System\ProcessCsvImportJob;
use App\Models\QueueJobRun;
use App\Models\User;
use App\Support\TabularCsv;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Standardized Filament header action for bulk CSV imports backed by ProcessCsvImportJob
 * and tracked in real time inside `/admin/queues`.
 */
final class QueuedCsvImportAction
{
    /**
     * @param  class-string<CsvImportHandler>  $handlerClass
     */
    public static function make(string $handlerClass, string $name = 'importCsv'): Action
    {
        if (! class_exists($handlerClass) || ! is_subclass_of($handlerClass, CsvImportHandler::class)) {
            throw new InvalidArgumentException("Class [{$handlerClass}] must implement ".CsvImportHandler::class.'.');
        }

        $resolveHandler = static function () use ($handlerClass): CsvImportHandler {
            /** @var CsvImportHandler $instance */
            $instance = app($handlerClass);

            return $instance;
        };

        $canImport = static function () use ($resolveHandler): bool {
            $user = auth()->user();
            if (! $user instanceof User || ! $user->is_active || $user->trashed() || ! $user->can('dashboard.access')) {
                return false;
            }

            return $user->can($resolveHandler()->requiredPermission());
        };

        return Action::make($name)
            ->label(__('queues.csv.import_action'))
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->outlined()
            ->visible($canImport)
            ->authorize($canImport)
            ->modalWidth(Width::Large)
            ->modalIcon(Heroicon::OutlinedArrowUpTray)
            ->modalHeading(static fn (): string => __('queues.csv.import_modal_heading', ['module' => $resolveHandler()->label()]))
            ->modalDescription(static fn (): string => __('queues.csv.import_modal_desc', [
                'columns' => implode(', ', $resolveHandler()->expectedColumns()),
            ]))
            ->modalSubmitActionLabel(__('queues.csv.import_submit'))
            ->registerModalActions([
                Action::make('downloadCsvTemplate')
                    ->label(__('queues.csv.download_template'))
                    ->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->color('gray')
                    ->action(static function () use ($resolveHandler): StreamedResponse {
                        $handler = $resolveHandler();
                        $slug = Str::slug($handler->label()) ?: 'import';

                        return TabularCsv::streamDownload(
                            filename: $slug.'-template.csv',
                            headers: $handler->expectedColumns(),
                            rows: $handler->sampleRows(),
                        );
                    }),
            ])
            ->schema([
                FileUpload::make('csv_file')
                    ->label(__('queues.csv.file_label'))
                    ->disk('local')
                    ->directory('private/imports-upload-tmp')
                    ->visibility('private')
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                    ->maxSize(5120)
                    ->required()
                    ->helperText(__('queues.csv.file_help'))
                    ->hintAction(
                        Action::make('templateHint')
                            ->label(__('queues.csv.download_template'))
                            ->icon(Heroicon::OutlinedDocumentArrowDown)
                            ->action(static function () use ($resolveHandler): StreamedResponse {
                                $handler = $resolveHandler();
                                $slug = Str::slug($handler->label()) ?: 'import';

                                return TabularCsv::streamDownload(
                                    filename: $slug.'-template.csv',
                                    headers: $handler->expectedColumns(),
                                    rows: $handler->sampleRows(),
                                );
                            })
                    ),
            ])
            ->action(static function (array $data) use ($handlerClass, $resolveHandler): void {
                /** @var User $actor */
                $actor = auth()->user();
                $handler = $resolveHandler();
                $relativeUpload = (string) ($data['csv_file'] ?? '');
                $sourcePath = Storage::disk('local')->path($relativeUpload);

                try {
                    // Quick header & syntax preflight before enqueueing so typos fail fast in the modal.
                    $parsed = TabularCsv::parseFile($sourcePath);
                    $missing = array_values(array_diff($handler->expectedColumns(), $parsed['headers']));
                    if ($missing !== []) {
                        Notification::make()
                            ->danger()
                            ->title(__('queues.csv.missing_columns', ['columns' => implode(', ', $missing)]))
                            ->send();

                        return;
                    }

                    $storedBasename = TabularCsv::storePrivateImportUpload($sourcePath);
                } finally {
                    if ($relativeUpload !== '' && Storage::disk('local')->exists($relativeUpload)) {
                        Storage::disk('local')->delete($relativeUpload);
                    }
                }

                $job = new ProcessCsvImportJob(
                    handlerClass: $handlerClass,
                    storedBasename: $storedBasename,
                    actorId: (string) $actor->getKey(),
                    originalFilename: basename($relativeUpload),
                );

                dispatch($job);

                activity('gavreka')
                    ->causedBy($actor)
                    ->event('csv_import_queued')
                    ->withProperties([
                        'actor_name' => $actor->name,
                        'locale' => app()->getLocale(),
                        'attributes' => [
                            'name' => $handler->label(),
                        ],
                        'changed_fields' => ['name'],
                    ])
                    ->log('CSV import queued');

                $run = QueueJobRun::withTrashed()->with('status')->find($job->queueRunId());
                if ($run?->isCompleted()) {
                    $imported = (int) ($run->result_summary['imported_count'] ?? 0);
                    $failed = (int) ($run->result_summary['failed_count'] ?? 0);
                    Notification::make()
                        ->title(__('queues.csv.notify_done_title', ['module' => $handler->label()]))
                        ->body(__('queues.csv.notify_done_body', ['imported' => $imported, 'failed' => $failed]))
                        ->color($failed > 0 ? 'warning' : 'success')
                        ->send();
                } else {
                    Notification::make()
                        ->info()
                        ->title(__('queues.csv.queued_notice_title'))
                        ->body(__('queues.csv.queued_notice_body', ['code' => $run?->reference_code ?? '—']))
                        ->send();
                }
            });
    }
}
