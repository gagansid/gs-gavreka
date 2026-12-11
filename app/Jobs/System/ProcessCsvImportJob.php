<?php

namespace App\Jobs\System;

use App\Contracts\CsvImportHandler;
use App\Jobs\ManagedJob;
use App\Models\QueueChannel;
use App\Models\User;
use App\Support\TabularCsv;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Processes bulk CSV imports asynchronously through the managed Queue & Jobs Monitor,
 * reporting row-by-row progress (0-100%), validating each row, capturing structured
 * row errors, notifying the actor in-app, and always deleting the private temp CSV file.
 */
class ProcessCsvImportJob extends ManagedJob
{
    private const MAX_RECORDED_ERRORS = 30;

    /**
     * @param  class-string<CsvImportHandler>  $handlerClass
     */
    public function __construct(
        public string $handlerClass,
        public string $storedBasename,
        public string $actorId,
        public string $originalFilename = 'import.csv',
    ) {
        $this->triggeredById = $actorId;
        parent::__construct();
    }

    public function queueChannelCode(): string
    {
        return QueueChannel::CODE_SYSTEM;
    }

    public function displayTitle(): string
    {
        $handler = $this->resolveHandler();

        return __('queues.jobs.csv_import', [
            'module' => $handler->label(),
            'file' => mb_substr(basename($this->originalFilename), 0, 60),
        ]);
    }

    public function safePayloadSummary(): array
    {
        return [
            'handler' => class_basename($this->handlerClass),
            'original_filename' => mb_substr(basename($this->originalFilename), 0, 120),
        ];
    }

    public function handle(): void
    {
        $path = null;
        try {
            $handler = $this->resolveHandler();
            $actor = User::query()->find($this->actorId);

            if (! $actor instanceof User || ! $actor->is_active || $actor->trashed()) {
                throw new RuntimeException('Import actor account is inactive or unavailable.');
            }

            if (! $actor->can('dashboard.access') || ! $actor->can($handler->requiredPermission())) {
                throw new RuntimeException('Actor no longer holds permission ['.$handler->requiredPermission().'] to execute this CSV import.');
            }

            $path = TabularCsv::resolvePrivateImportPath($this->storedBasename);
            $this->reportProgress(5, __('queues.csv.step_parsing'));

            $parsed = TabularCsv::parseFile($path);
            $missingColumns = array_values(array_diff($handler->expectedColumns(), $parsed['headers']));
            if ($missingColumns !== []) {
                throw new RuntimeException(__('queues.csv.missing_columns', [
                    'columns' => implode(', ', $missingColumns),
                ]));
            }

            $rows = $parsed['rows'];
            $total = count($rows);
            $imported = 0;
            $failed = 0;
            $rowErrors = [];

            $previousUser = Auth::user();
            Auth::setUser($actor);

            try {
                foreach ($rows as $index => $entry) {
                    if ($index % 25 === 0) {
                        $this->checkCancellation();
                    }

                    $line = $entry['line'];
                    $data = $entry['data'];

                    try {
                        $validated = Validator::make($data, $handler->rules())->validate();
                        DB::transaction(static function () use ($handler, $validated, $actor): void {
                            $handler->importRow($validated, $actor);
                        });
                        $imported++;
                    } catch (ValidationException $e) {
                        $failed++;
                        if (count($rowErrors) < self::MAX_RECORDED_ERRORS) {
                            $firstMessage = (string) (collect($e->errors())->flatten()->first() ?: 'Validation error');
                            $rowErrors[] = [
                                'line' => $line,
                                'message' => mb_substr($firstMessage, 0, 200),
                            ];
                        }
                    } catch (\Throwable $e) {
                        $failed++;
                        if (count($rowErrors) < self::MAX_RECORDED_ERRORS) {
                            $rowErrors[] = [
                                'line' => $line,
                                'message' => mb_substr($e->getMessage(), 0, 200),
                            ];
                        }
                    }

                    if ($total <= 20 || ($index + 1) % 10 === 0 || ($index + 1) === $total) {
                        $this->advanceProgress(
                            processed: $index + 1,
                            total: max(1, $total),
                            step: __('queues.csv.step_importing', [
                                'current' => $index + 1,
                                'total' => $total,
                            ]),
                        );
                    }
                }
            } finally {
                if ($previousUser instanceof User) {
                    Auth::setUser($previousUser);
                } else {
                    Auth::forgetGuards();
                }
            }

            $summary = [
                'module' => $handler->label(),
                'total_rows' => $total,
                'imported_count' => $imported,
                'failed_count' => $failed,
                'row_errors' => $rowErrors,
            ];

            $this->setResultSummary($summary);
            $this->reportProgress(100, __('queues.csv.step_done', [
                'imported' => $imported,
                'failed' => $failed,
            ]), $total, $total);

            activity('gavreka')
                ->causedBy($actor)
                ->event('csv_import_completed')
                ->withProperties([
                    'actor_name' => $actor->name,
                    'locale' => $actor->locale ?: app()->getLocale(),
                    'attributes' => [
                        'name' => $handler->label(),
                        'imported_count' => $imported,
                        'failed_count' => $failed,
                    ],
                    'changed_fields' => ['imported_count', 'failed_count'],
                ])
                ->log('CSV import completed');

            $notification = Notification::make()
                ->title(__('queues.csv.notify_done_title', ['module' => $handler->label()]))
                ->body(__('queues.csv.notify_done_body', [
                    'imported' => $imported,
                    'failed' => $failed,
                ]));

            if ($failed > 0) {
                $notification->warning();
            } else {
                $notification->success();
            }

            $actor->notifyNow($notification->toDatabase());
        } finally {
            if (is_string($path) && is_file($path)) {
                @unlink($path);
            } else {
                try {
                    $fallbackPath = TabularCsv::resolvePrivateImportPath($this->storedBasename);
                    if (is_file($fallbackPath)) {
                        @unlink($fallbackPath);
                    }
                } catch (\Throwable) {
                    // Already removed or never staged.
                }
            }
        }
    }

    private function resolveHandler(): CsvImportHandler
    {
        if (! class_exists($this->handlerClass) || ! is_subclass_of($this->handlerClass, CsvImportHandler::class)) {
            throw new RuntimeException('Invalid or unregistered CsvImportHandler class.');
        }

        /** @var CsvImportHandler $handler */
        $handler = app($this->handlerClass);

        return $handler;
    }
}
