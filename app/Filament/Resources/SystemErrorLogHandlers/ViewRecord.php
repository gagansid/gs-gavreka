<?php

namespace App\Filament\Resources\SystemErrorLogHandlers;

use App\Filament\Resources\SystemErrorLogResource;
use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\ResourceTable;
use App\Models\SystemErrorLog;
use App\Models\User;
use App\Services\ErrorTracking\ErrorWorkflowService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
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

    protected static string $resource = SystemErrorLogResource::class;

    protected string $view = 'filament.admin.error-log-detail';

    public int $occurrencesLimit = 15;

    protected function fillForm(): void
    {
        // Detail view uses custom Blade presentation and modal workflow actions.
    }

    protected function resolveRecord(int|string $key): Model
    {
        $record = SystemErrorLog::withTrashed()
            ->with(['severity', 'status', 'user', 'assignee', 'resolver'])
            ->find($key);

        if (! $record) {
            abort(404);
        }

        abort_unless(Gate::allows('view', $record), 403);

        return $record;
    }

    public function getTitle(): string|Htmlable
    {
        /** @var SystemErrorLog $record */
        $record = $this->getRecord();

        return $record->reference_code;
    }

    public function loadMoreOccurrences(): void
    {
        $this->occurrencesLimit = min(100, $this->occurrencesLimit + 25);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resolveError')
                ->label(__('error_logs.actions.resolve'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('primary')
                ->visible(fn (): bool => ! $this->getRecord()->trashed() && ! $this->getRecord()->isResolved() && Gate::allows('resolve', $this->getRecord()))
                ->modalWidth(Width::Large)
                ->modalIcon(Heroicon::OutlinedCheckCircle)
                ->modalIconColor('success')
                ->modalHeading(fn (): string => __('error_logs.modals.resolve_heading', ['code' => $this->getRecord()->reference_code]))
                ->modalSubmitActionLabel(__('error_logs.actions.resolve'))
                ->fillForm(fn (): array => ['resolution_notes' => $this->getRecord()->resolution_notes ?? ''])
                ->schema([
                    Textarea::make('resolution_notes')
                        ->label(__('error_logs.fields.resolution_notes'))
                        ->placeholder(__('error_logs.resolution_notes_placeholder'))
                        ->rows(4)
                        ->maxLength(4000),
                ])
                ->action(function (array $data): void {
                    /** @var SystemErrorLog $current */
                    $current = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $this->record = app(ErrorWorkflowService::class)->resolve($current, $actor, $data['resolution_notes'] ?? null);
                    Notification::make()->success()->title(__('error_logs.notices.resolved'))->send();
                }),

            Action::make('reopenError')
                ->label(__('error_logs.actions.reopen'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color(fn (): string => $this->getRecord()->isResolved() ? 'primary' : 'gray')
                ->visible(fn (): bool => ! $this->getRecord()->trashed() && $this->getRecord()->isClosed() && Gate::allows('resolve', $this->getRecord()))
                ->modalWidth(Width::Medium)
                ->modalHeading(fn (): string => __('error_logs.modals.reopen_heading', ['code' => $this->getRecord()->reference_code]))
                ->schema([
                    Textarea::make('resolution_notes')
                        ->label(__('error_logs.fields.resolution_notes'))
                        ->rows(3)
                        ->maxLength(4000),
                ])
                ->action(function (array $data): void {
                    /** @var SystemErrorLog $current */
                    $current = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $this->record = app(ErrorWorkflowService::class)->reopen($current, $actor, $data['resolution_notes'] ?? null);
                    Notification::make()->success()->title(__('error_logs.notices.reopened'))->send();
                }),

            Action::make('assignPic')
                ->label(__('error_logs.actions.assign'))
                ->icon(Heroicon::OutlinedUserPlus)
                ->color('gray')
                ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('update', $this->getRecord()))
                ->modalWidth(Width::Medium)
                ->modalHeading(fn (): string => __('error_logs.modals.assign_heading', ['code' => $this->getRecord()->reference_code]))
                ->fillForm(fn (): array => ['assigned_to' => $this->getRecord()->assigned_to])
                ->schema([
                    Select::make('assigned_to')
                        ->label(__('error_logs.fields.assigned_to'))
                        ->options(fn (): array => SystemErrorLogResource::assigneeOptions())
                        ->searchable()
                        ->placeholder(__('error_logs.unassigned')),
                ])
                ->action(function (array $data): void {
                    /** @var SystemErrorLog $current */
                    $current = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $this->record = app(ErrorWorkflowService::class)->assign($current, $actor, $data['assigned_to'] ?? null);
                    Notification::make()->success()->title(__('error_logs.notices.assigned'))->send();
                }),

            RestoreAction::make()
                ->color('primary')
                ->visible(fn (): bool => $this->getRecord()->trashed() && Gate::allows('restore', $this->getRecord())),

            ForceDeleteAction::make()
                ->color('danger')
                ->outlined()
                ->visible(fn (): bool => $this->getRecord()->trashed() && Gate::allows('forceDelete', $this->getRecord())),

            ActionGroup::make([
                ActionGroup::make([
                    Action::make('investigateError')
                        ->label(__('error_logs.actions.investigate'))
                        ->icon(Heroicon::OutlinedMagnifyingGlass)
                        ->color('gray')
                        ->visible(fn (): bool => ! $this->getRecord()->trashed() && ! $this->getRecord()->isInvestigating() && Gate::allows('update', $this->getRecord()))
                        ->modalWidth(Width::Large)
                        ->modalHeading(fn (): string => __('error_logs.modals.investigate_heading', ['code' => $this->getRecord()->reference_code]))
                        ->fillForm(fn (): array => [
                            'assigned_to' => $this->getRecord()->assigned_to ?? auth()->id(),
                            'resolution_notes' => $this->getRecord()->resolution_notes ?? '',
                        ])
                        ->schema([
                            Select::make('assigned_to')
                                ->label(__('error_logs.fields.assigned_to'))
                                ->options(fn (): array => SystemErrorLogResource::assigneeOptions())
                                ->searchable()
                                ->placeholder(__('error_logs.unassigned')),
                            Textarea::make('resolution_notes')
                                ->label(__('error_logs.fields.resolution_notes'))
                                ->rows(3)
                                ->maxLength(4000),
                        ])
                        ->action(function (array $data): void {
                            /** @var SystemErrorLog $current */
                            $current = $this->getRecord();
                            /** @var User $actor */
                            $actor = auth()->user();
                            $this->record = app(ErrorWorkflowService::class)->investigate($current, $actor, $data['assigned_to'] ?? null, $data['resolution_notes'] ?? null);
                            Notification::make()->success()->title(__('error_logs.notices.investigating'))->send();
                        }),

                    Action::make('ignoreError')
                        ->label(__('error_logs.actions.ignore'))
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->color('gray')
                        ->visible(fn (): bool => ! $this->getRecord()->trashed() && ! $this->getRecord()->isIgnored() && Gate::allows('update', $this->getRecord()))
                        ->modalWidth(Width::Medium)
                        ->modalHeading(fn (): string => __('error_logs.modals.ignore_heading', ['code' => $this->getRecord()->reference_code]))
                        ->fillForm(fn (): array => ['resolution_notes' => $this->getRecord()->resolution_notes ?? ''])
                        ->schema([
                            Textarea::make('resolution_notes')
                                ->label(__('error_logs.fields.resolution_notes'))
                                ->rows(3)
                                ->maxLength(4000),
                        ])
                        ->action(function (array $data): void {
                            /** @var SystemErrorLog $current */
                            $current = $this->getRecord();
                            /** @var User $actor */
                            $actor = auth()->user();
                            $this->record = app(ErrorWorkflowService::class)->ignore($current, $actor, $data['resolution_notes'] ?? null);
                            Notification::make()->success()->title(__('error_logs.notices.ignored'))->send();
                        }),
                ])->dropdown(false),

                ActionGroup::make([
                    DeleteAction::make()
                        ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('delete', $this->getRecord())),
                ])->dropdown(false),
            ])
                ->button()
                ->color('gray')
                ->size(Size::Small)
                ->icon(Heroicon::OutlinedEllipsisHorizontal)
                ->label(__('error_logs.actions.more'))
                ->dropdownPlacement('bottom-end'),
        ];
    }

    /**
     * Build view data for the detail Blade template.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var SystemErrorLog $record */
        $record = $this->getRecord();
        $record->loadMissing(['severity', 'status', 'user', 'assignee', 'resolver']);

        $zone = ResourceTable::zone();
        $format = ResourceTable::dateTimeFormat();
        $suggestion = $record->suggestion();
        $frames = $record->decodedStackFrames();
        $occurrencesTotal = $record->occurrences()->count();
        $occurrences = $record->occurrences()->limit($this->occurrencesLimit)->get();

        $summaryLines = array_filter([
            'Reference: '.$record->reference_code,
            'Severity: '.($record->severity?->label ?? '—'),
            'Status: '.($record->status?->label ?? '—').($record->is_regressed ? ' (Regressed)' : ''),
            'Source: '.__('error_logs.sources.'.($record->source ?: 'system')).($record->http_status ? ' (HTTP '.$record->http_status.')' : ''),
            'Occurrences: '.$record->occurrence_count,
            'First seen: '.($record->first_occurred_at?->copy()->timezone($zone)->format($format.':s') ?? '—').' ('.$zone.')',
            'Last seen: '.($record->last_occurred_at?->copy()->timezone($zone)->format($format.':s') ?? '—').' ('.$zone.')',
            'Exception: '.($record->exception_class ?? '—'),
            'Location: '.($record->fileLocation() ?? '—'),
            'Route / URL: '.trim(($record->request_method ? $record->request_method.' ' : '').($record->request_url ?? '—')),
            'Message: '.$record->message,
            'Suggested fix ('.$suggestion->ruleCode.'): '.$suggestion->title,
        ]);

        return [
            'record' => $record,
            'zone' => $zone,
            'format' => $format,
            'suggestion' => $suggestion,
            'frames' => $frames,
            'occurrences' => $occurrences,
            'occurrencesTotal' => $occurrencesTotal,
            'copySummary' => implode("\n", $summaryLines),
        ];
    }
}
