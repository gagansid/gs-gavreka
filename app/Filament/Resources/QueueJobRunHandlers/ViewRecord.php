<?php

namespace App\Filament\Resources\QueueJobRunHandlers;

use App\Filament\Resources\QueueJobRunResource;
use App\Filament\Resources\SystemErrorLogResource;
use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\ResourceTable;
use App\Models\QueueJobRun;
use App\Models\User;
use App\Services\Queue\QueueWorkflowService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord as BaseViewRecord;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class ViewRecord extends BaseViewRecord
{
    use HasIconBreadcrumbs;

    protected static string $resource = QueueJobRunResource::class;

    protected string $view = 'filament.admin.queue-job-detail';

    public int $eventsLimit = 20;

    protected function fillForm(): void
    {
        // Detail view uses custom Blade presentation and modal workflow actions.
    }

    protected function resolveRecord(int|string $key): Model
    {
        $record = QueueJobRun::withTrashed()
            ->with(['channel', 'status', 'triggeredBy', 'systemErrorLog', 'parentRun', 'retryChildren.status'])
            ->find($key);

        if (! $record) {
            abort(404);
        }

        abort_unless(Gate::allows('view', $record), 403);

        return $record;
    }

    public function getTitle(): string|Htmlable
    {
        /** @var QueueJobRun $record */
        $record = $this->getRecord();

        return $record->reference_code;
    }

    public function loadMoreEvents(): void
    {
        $this->eventsLimit = min(100, $this->eventsLimit + 25);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('retryJob')
                ->label(__('queues.actions.retry'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('primary')
                ->visible(fn (): bool => $this->getRecord()->canBeRetried() && Gate::allows('retry', $this->getRecord()))
                ->requiresConfirmation()
                ->modalIcon(Heroicon::OutlinedArrowPath)
                ->modalIconColor('primary')
                ->modalHeading(fn (): string => __('queues.modals.retry_heading', ['code' => $this->getRecord()->reference_code]))
                ->modalDescription(__('queues.modals.retry_desc'))
                ->modalSubmitActionLabel(__('queues.actions.retry'))
                ->action(function (): void {
                    /** @var QueueJobRun $current */
                    $current = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $newRun = app(QueueWorkflowService::class)->retry($current, $actor);
                    $this->record = $current->fresh(['channel', 'status', 'triggeredBy', 'systemErrorLog', 'parentRun', 'retryChildren.status']);
                    Notification::make()->success()->title(__('queues.notices.retried', ['code' => $newRun->reference_code]))->send();
                }),

            Action::make('cancelJob')
                ->label(__('queues.actions.cancel'))
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('primary')
                ->visible(fn (): bool => $this->getRecord()->canBeCancelled() && Gate::allows('cancel', $this->getRecord()))
                ->modalWidth(Width::Medium)
                ->modalIcon(Heroicon::OutlinedNoSymbol)
                ->modalIconColor('warning')
                ->modalHeading(fn (): string => __('queues.modals.cancel_heading', ['code' => $this->getRecord()->reference_code]))
                ->modalSubmitActionLabel(__('queues.actions.cancel'))
                ->schema([
                    Textarea::make('cancellation_reason')
                        ->label(__('queues.fields.cancellation_reason'))
                        ->placeholder(__('queues.cancellation_reason_placeholder'))
                        ->rows(3)
                        ->maxLength(1000),
                ])
                ->action(function (array $data): void {
                    /** @var QueueJobRun $current */
                    $current = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $updated = app(QueueWorkflowService::class)->cancel($current, $actor, $data['cancellation_reason'] ?? null);
                    $this->record = $updated->fresh(['channel', 'status', 'triggeredBy', 'systemErrorLog', 'parentRun', 'retryChildren.status']);
                    Notification::make()->success()->title($updated->isCancelled() ? __('queues.notices.cancelled') : __('queues.notices.cancel_requested'))->send();
                }),

            Action::make('openErrorLog')
                ->label(__('queues.actions.open_error_log'))
                ->icon(Heroicon::OutlinedBugAnt)
                ->color('gray')
                ->visible(fn (): bool => filled($this->getRecord()->system_error_log_id) && (auth()->user()?->can('error_logs.view') ?? false))
                ->url(fn (): string => SystemErrorLogResource::getUrl('view', ['record' => $this->getRecord()->system_error_log_id])),

            RestoreAction::make()
                ->color('primary')
                ->visible(fn (): bool => $this->getRecord()->trashed() && Gate::allows('restore', $this->getRecord())),

            ForceDeleteAction::make()
                ->color('danger')
                ->outlined()
                ->visible(fn (): bool => $this->getRecord()->trashed() && Gate::allows('forceDelete', $this->getRecord())),

            ActionGroup::make([
                ActionGroup::make([
                    DeleteAction::make()
                        ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('delete', $this->getRecord())),
                ])->dropdown(false),
            ])
                ->button()
                ->color('gray')
                ->size(Size::Small)
                ->icon(Heroicon::OutlinedEllipsisHorizontal)
                ->label(__('queues.actions.more'))
                ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('delete', $this->getRecord()))
                ->dropdownPlacement('bottom-end'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var QueueJobRun $record */
        $record = $this->getRecord();
        $record->refresh()->loadMissing(['channel', 'status', 'triggeredBy', 'systemErrorLog', 'parentRun', 'retryChildren.status']);

        $zone = ResourceTable::zone();
        $format = ResourceTable::dateTimeFormat();
        $frames = $record->decodedErrorTrace();
        $eventsTotal = $record->events()->count();
        $events = $record->events()->limit($this->eventsLimit)->get();
        $batchSummary = $record->batchSummary();
        $batchSiblings = filled($record->batch_id)
            ? QueueJobRun::query()
                ->withoutTrashed()
                ->with(['status', 'channel'])
                ->where('batch_id', $record->batch_id)
                ->orderBy('queued_at')
                ->limit(25)
                ->get()
            : collect();

        $summaryLines = array_filter([
            'Reference: '.$record->reference_code,
            'Channel: '.($record->channel?->label ?? $record->queue_name),
            'Job: '.$record->display_name.' ('.$record->job_class.')',
            'Status: '.($record->status?->label ?? '—').' ('.$record->progress_percent.'%)',
            'Current step: '.($record->current_step ?: '—'),
            'Attempts: '.$record->attempts.'/'.$record->max_tries,
            'Duration: '.$record->formattedDuration(),
            'Queued: '.($record->queued_at?->copy()->timezone($zone)->format($format.':s') ?? '—').' ('.$zone.')',
            $record->error_message ? 'Error: '.$record->error_message : null,
        ]);

        return [
            'record' => $record,
            'zone' => $zone,
            'format' => $format,
            'frames' => $frames,
            'events' => $events,
            'eventsTotal' => $eventsTotal,
            'batchSummary' => $batchSummary,
            'batchSiblings' => $batchSiblings,
            'copySummary' => implode("\n", $summaryLines),
            'errorLogUrl' => filled($record->system_error_log_id) && (auth()->user()?->can('error_logs.view') ?? false)
                ? SystemErrorLogResource::getUrl('view', ['record' => $record->system_error_log_id])
                : null,
        ];
    }
}
