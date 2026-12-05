<?php

namespace App\Filament\Resources;

use App\Filament\Shared\BadgeColumn;
use App\Filament\Shared\Concerns\HasAdminNavigation;
use App\Filament\Shared\ResourceTable;
use App\Models\QueueChannel;
use App\Models\QueueJobRun;
use App\Models\QueueStatus;
use App\Models\User;
use App\Services\Queue\QueueWorkflowService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class QueueJobRunResource extends Resource
{
    use HasAdminNavigation;

    protected static ?string $model = QueueJobRun::class;

    protected static ?string $slug = 'queues';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    public static function getModelLabel(): string
    {
        return __('queues.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('queues.nav_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('queues.nav_label');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('viewAny', QueueJobRun::class) ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    private static bool $tablesVerified = false;

    private static function queueTablesReady(): bool
    {
        if (self::$tablesVerified) {
            return true;
        }

        if (Schema::hasTable('queue_job_runs') && Schema::hasTable('queue_statuses') && Schema::hasTable('queue_channels')) {
            self::$tablesVerified = true;

            return true;
        }

        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        try {
            if (! self::queueTablesReady()) {
                return null;
            }
            $statusIds = QueueStatus::query()->pluck('id', 'code');
            $failedId = $statusIds[QueueStatus::CODE_FAILED] ?? null;
            $activeIds = array_values(array_filter([
                $statusIds[QueueStatus::CODE_QUEUED] ?? null,
                $statusIds[QueueStatus::CODE_PROCESSING] ?? null,
                $statusIds[QueueStatus::CODE_RETRYING] ?? null,
            ]));

            $targetIds = array_values(array_filter(array_merge([$failedId], $activeIds)));
            if ($targetIds === []) {
                return null;
            }

            $counts = QueueJobRun::query()
                ->withoutTrashed()
                ->whereIn('queue_status_id', $targetIds)
                ->selectRaw('queue_status_id, COUNT(*) as total')
                ->groupBy('queue_status_id')
                ->pluck('total', 'queue_status_id');

            $failed = $failedId ? (int) ($counts[$failedId] ?? 0) : 0;
            if ($failed > 0) {
                return (string) $failed;
            }

            $active = 0;
            foreach ($activeIds as $id) {
                $active += (int) ($counts[$id] ?? 0);
            }

            return $active > 0 ? (string) $active : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        try {
            if (! self::queueTablesReady()) {
                return null;
            }
            $hasFailed = QueueJobRun::query()->withoutTrashed()->withStatusCode(QueueStatus::CODE_FAILED)->exists();

            return $hasFailed ? 'danger' : 'info';
        } catch (\Throwable) {
            return 'info';
        }
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('queues.nav_badge_tooltip');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->with(['channel', 'status', 'triggeredBy', 'systemErrorLog'])
            ->when(! static::canViewAny(), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    /**
     * Aggregate operational metrics rendered above the Queue Monitor table.
     *
     * @return array<string, mixed>
     */
    public static function summaryStats(?string $channelCode = null): array
    {
        $statusIds = QueueStatus::query()->pluck('id', 'code');
        $queuedId = $statusIds[QueueStatus::CODE_QUEUED] ?? null;
        $processingId = $statusIds[QueueStatus::CODE_PROCESSING] ?? null;
        $retryingId = $statusIds[QueueStatus::CODE_RETRYING] ?? null;
        $failedId = $statusIds[QueueStatus::CODE_FAILED] ?? null;
        $completedId = $statusIds[QueueStatus::CODE_COMPLETED] ?? null;

        $base = static::getEloquentQuery()
            ->withoutTrashed()
            ->when(filled($channelCode), fn (Builder $q) => $q->withChannelCode((string) $channelCode));

        $countsByStatus = (clone $base)
            ->reorder()
            ->selectRaw('queue_status_id, COUNT(*) as total')
            ->groupBy('queue_status_id')
            ->pluck('total', 'queue_status_id');

        $queued = $queuedId ? (int) ($countsByStatus[$queuedId] ?? 0) : 0;
        $processing = $processingId ? (int) ($countsByStatus[$processingId] ?? 0) : 0;
        $retrying = $retryingId ? (int) ($countsByStatus[$retryingId] ?? 0) : 0;
        $failed = $failedId ? (int) ($countsByStatus[$failedId] ?? 0) : 0;

        $avgProgress = $processing > 0 && $processingId
            ? (int) round((float) (clone $base)->where('queue_status_id', $processingId)->avg('progress_percent'))
            : 0;

        $retryableFailed = $failed > 0 && $failedId
            ? (clone $base)
                ->where('queue_status_id', $failedId)
                ->where(fn (Builder $q) => $q->whereNotNull('failed_job_uuid')->orWhereNotNull('retry_spec'))
                ->count()
            : 0;

        $since24h = now('UTC')->subDay();
        $recentIds = array_values(array_filter([$completedId, $failedId]));
        $recent24h = $recentIds !== []
            ? (clone $base)
                ->reorder()
                ->whereIn('queue_status_id', $recentIds)
                ->where('finished_at', '>=', $since24h)
                ->selectRaw('queue_status_id, COUNT(*) as total, AVG(duration_ms) as avg_duration')
                ->groupBy('queue_status_id')
                ->get()
                ->keyBy('queue_status_id')
            : collect();

        $completed24h = $completedId && isset($recent24h[$completedId]) ? (int) $recent24h[$completedId]->total : 0;
        $failed24h = $failedId && isset($recent24h[$failedId]) ? (int) $recent24h[$failedId]->total : 0;
        $total24h = $completed24h + $failed24h;
        $successRate = $total24h > 0 ? (int) round(($completed24h / $total24h) * 100) : null;
        $avgDurationMs = $completed24h > 0 && $completedId && $recent24h[$completedId]->avg_duration !== null
            ? (int) round((float) $recent24h[$completedId]->avg_duration)
            : null;

        $workflow = app(QueueWorkflowService::class);

        return [
            'active' => $queued + $processing + $retrying,
            'queued' => $queued,
            'processing' => $processing,
            'retrying' => $retrying,
            'avg_progress' => $avgProgress,
            'failed' => $failed,
            'retryable_failed' => $retryableFailed,
            'completed_24h' => $completed24h,
            'failed_24h' => $failed24h,
            'success_rate_24h' => $successRate,
            'avg_duration_ms_24h' => $avgDurationMs,
            'stale' => $workflow->staleCount(),
            'heartbeat' => $workflow->heartbeatStatus(),
        ];
    }

    /**
     * Live counts per active QueueChannel for the interactive channel filter strip (single GROUP BY query).
     *
     * @return list<array{code: string, label: string, icon: string, color: string, total: int, active: int, processing: int, failed: int}>
     */
    public static function channelSummaries(): array
    {
        if (! self::queueTablesReady()) {
            return [];
        }

        $channels = QueueChannel::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderByDesc('priority')
            ->get();

        if ($channels->isEmpty()) {
            return [];
        }

        $statusCodesById = QueueStatus::query()->pluck('code', 'id')->all();
        $activeCodes = [QueueStatus::CODE_QUEUED, QueueStatus::CODE_PROCESSING, QueueStatus::CODE_RETRYING];

        $grouped = QueueJobRun::query()
            ->withoutTrashed()
            ->whereIn('queue_channel_id', $channels->pluck('id')->all())
            ->selectRaw('queue_channel_id, queue_status_id, COUNT(*) as total')
            ->groupBy('queue_channel_id', 'queue_status_id')
            ->get();

        $byChannel = [];
        foreach ($grouped as $item) {
            $channelId = (string) $item->queue_channel_id;
            $statusCode = (string) ($statusCodesById[$item->queue_status_id] ?? '');
            $count = (int) $item->total;

            $byChannel[$channelId] ??= ['total' => 0, 'active' => 0, 'processing' => 0, 'failed' => 0];
            $byChannel[$channelId]['total'] += $count;
            if (in_array($statusCode, $activeCodes, true)) {
                $byChannel[$channelId]['active'] += $count;
            }
            if ($statusCode === QueueStatus::CODE_PROCESSING) {
                $byChannel[$channelId]['processing'] += $count;
            }
            if ($statusCode === QueueStatus::CODE_FAILED) {
                $byChannel[$channelId]['failed'] += $count;
            }
        }

        $rows = [];
        foreach ($channels as $channel) {
            $stats = $byChannel[$channel->id] ?? ['total' => 0, 'active' => 0, 'processing' => 0, 'failed' => 0];
            $rows[] = [
                'code' => $channel->code,
                'label' => $channel->label,
                'icon' => $channel->icon ?: 'heroicon-o-queue-list',
                'color' => $channel->color ?: 'gray',
                'total' => $stats['total'],
                'active' => $stats['active'],
                'processing' => $stats['processing'],
                'failed' => $stats['failed'],
            ];
        }

        return $rows;
    }

    public static function table(Table $table): Table
    {
        $zone = ResourceTable::zone();
        $format = ResourceTable::dateTimeFormat();

        return $table
            ->heading(view('filament.table-heading', ['icon' => static::getNavigationIcon(), 'label' => static::getPluralModelLabel()]))
            ->poll(function (): ?string {
                try {
                    if (Schema::hasTable('queue_job_runs') && QueueJobRun::query()->withoutTrashed()->active()->exists()) {
                        return '5s';
                    }
                } catch (\Throwable) {
                    // Ignore polling checks during bootstrap.
                }

                return null;
            })
            ->columns([
                TextColumn::make('queued_at')
                    ->label(__('queues.fields.queued_at'))
                    ->dateTime($format.':s', $zone)
                    ->description(fn (QueueJobRun $record): string => $record->queued_at
                        ? $record->queued_at->copy()->timezone($zone)->diffForHumans()
                        : '—')
                    ->tooltip(function (QueueJobRun $record) use ($zone, $format): ?string {
                        if ($record->finished_at) {
                            return __('queues.finished_tooltip', [
                                'time' => $record->finished_at->copy()->timezone($zone)->translatedFormat($format.':s'),
                            ]);
                        }
                        if ($record->started_at) {
                            return __('queues.started_tooltip', [
                                'time' => $record->started_at->copy()->timezone($zone)->translatedFormat($format.':s'),
                            ]);
                        }

                        return null;
                    })
                    ->sortable()
                    ->color('gray'),

                BadgeColumn::make('channel.code')
                    ->label(__('queues.fields.channel'))
                    ->color(fn (QueueJobRun $record): string => $record->channel?->color ?? 'gray')
                    ->badgeIcon(fn (QueueJobRun $record): ?string => $record->channel?->icon)
                    ->badgeLabel(fn (QueueJobRun $record): string => $record->channel?->label ?? $record->queue_name),

                TextColumn::make('display_name')
                    ->label(__('queues.fields.job'))
                    ->weight(FontWeight::Medium)
                    ->limit(72)
                    ->wrap()
                    ->description(function (QueueJobRun $record): string {
                        $parts = [$record->reference_code];
                        if (filled($record->subject_label) && $record->subject_label !== $record->display_name) {
                            $parts[] = Str::limit($record->subject_label, 48);
                        } else {
                            $parts[] = class_basename($record->job_class);
                        }
                        if (filled($record->batch_id)) {
                            $parts[] = __('queues.batch_tag');
                        }

                        return implode(' · ', $parts);
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.trim($search).'%';

                        return $query->where(function (Builder $q) use ($like): void {
                            $q->where('reference_code', 'like', $like)
                                ->orWhere('display_name', 'like', $like)
                                ->orWhere('job_class', 'like', $like)
                                ->orWhere('subject_label', 'like', $like)
                                ->orWhere('current_step', 'like', $like)
                                ->orWhere('error_message', 'like', $like)
                                ->orWhere('batch_id', 'like', $like);
                        });
                    }),

                BadgeColumn::make('status.code')
                    ->label(__('queues.fields.status'))
                    ->color(fn (QueueJobRun $record): string => $record->status?->color ?? 'gray')
                    ->badgeIcon(fn (QueueJobRun $record): ?string => $record->status?->icon)
                    ->badgeLabel(fn (QueueJobRun $record): string => $record->status?->label ?? '—')
                    ->description(function (QueueJobRun $record): ?string {
                        if ($record->isStale()) {
                            return '⚠ '.__('queues.stale_badge');
                        }
                        if ($record->is_cancellation_requested && ! $record->isCancelled()) {
                            return '⏳ '.__('queues.cancelling_badge');
                        }

                        return null;
                    }),

                ViewColumn::make('progress_percent')
                    ->label(__('queues.fields.progress'))
                    ->view('filament.admin.queue-progress-cell')
                    ->sortable(),

                TextColumn::make('attempts')
                    ->label(__('queues.fields.attempts'))
                    ->formatStateUsing(fn (QueueJobRun $record): string => $record->attempts.'/'.$record->max_tries)
                    ->description(fn (QueueJobRun $record): string => $record->formattedDuration())
                    ->alignEnd()
                    ->color('gray'),

                TextColumn::make('triggered_by_name')
                    ->label(__('queues.fields.triggered_by'))
                    ->formatStateUsing(fn (QueueJobRun $record): string => $record->triggeredBy?->name ?? $record->triggered_by_name ?? __('admin.system'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('queued_at', 'desc')
            ->filters([
                SelectFilter::make('queue_channel_id')
                    ->label(__('queues.fields.channel'))
                    ->native(false)
                    ->options(fn (): array => QueueChannel::query()
                        ->where('is_active', true)
                        ->orderBy('sort_order')
                        ->get()
                        ->mapWithKeys(fn (QueueChannel $c) => [$c->id => $c->label])
                        ->all()),

                SelectFilter::make('queue_status_id')
                    ->label(__('queues.fields.status'))
                    ->native(false)
                    ->options(fn (): array => QueueStatus::query()
                        ->where('is_active', true)
                        ->orderBy('sort_order')
                        ->get()
                        ->mapWithKeys(fn (QueueStatus $s) => [$s->id => $s->label])
                        ->all()),

                TernaryFilter::make('has_batch')
                    ->label(__('queues.filters.batch_only'))
                    ->native(false)
                    ->queries(
                        true: fn (Builder $q): Builder => $q->whereNotNull('batch_id'),
                        false: fn (Builder $q): Builder => $q->whereNull('batch_id'),
                    ),

                TernaryFilter::make('stale_only')
                    ->label(__('queues.filters.stale_only'))
                    ->native(false)
                    ->queries(
                        true: fn (Builder $q): Builder => $q->stale(),
                        false: fn (Builder $q): Builder => $q->whereNotIn(
                            'queue_job_runs.id',
                            QueueJobRun::query()->stale()->select('queue_job_runs.id'),
                        ),
                    ),

                SelectFilter::make('triggered_by')
                    ->label(__('queues.fields.triggered_by'))
                    ->native(false)
                    ->searchable()
                    ->options(fn (): array => User::withTrashed()
                        ->whereIn('id', QueueJobRun::withTrashed()->whereNotNull('triggered_by')->distinct()->select('triggered_by'))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all()),

                ResourceTable::dateRange('period', __('queues.fields.queued_at'), 'queued_at'),

                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make()
                    ->iconButton()
                    ->color('info')
                    ->tooltip(__('queues.open_detail')),

                Action::make('retryJob')
                    ->label(__('queues.actions.retry'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->iconButton()
                    ->color('primary')
                    ->tooltip(__('queues.actions.retry'))
                    ->visible(fn (QueueJobRun $record): bool => $record->canBeRetried() && Gate::allows('retry', $record))
                    ->requiresConfirmation()
                    ->modalIcon(Heroicon::OutlinedArrowPath)
                    ->modalIconColor('primary')
                    ->modalHeading(fn (QueueJobRun $record): string => __('queues.modals.retry_heading', ['code' => $record->reference_code]))
                    ->modalDescription(__('queues.modals.retry_desc'))
                    ->modalSubmitAction(fn (Action $action) => $action->color('primary'))
                    ->modalSubmitActionLabel(__('queues.actions.retry'))
                    ->action(function (QueueJobRun $record): void {
                        /** @var User $actor */
                        $actor = auth()->user();
                        $newRun = app(QueueWorkflowService::class)->retry($record, $actor);
                        Notification::make()
                            ->success()
                            ->title(__('queues.notices.retried', ['code' => $newRun->reference_code]))
                            ->send();
                    }),

                ActionGroup::make([
                    Action::make('cancelJob')
                        ->label(__('queues.actions.cancel'))
                        ->icon(Heroicon::OutlinedNoSymbol)
                        ->color('warning')
                        ->visible(fn (QueueJobRun $record): bool => $record->canBeCancelled() && Gate::allows('cancel', $record))
                        ->modalWidth(Width::Medium)
                        ->modalIcon(Heroicon::OutlinedNoSymbol)
                        ->modalIconColor('warning')
                        ->modalHeading(fn (QueueJobRun $record): string => __('queues.modals.cancel_heading', ['code' => $record->reference_code]))
                        ->modalSubmitAction(fn (Action $action) => $action->color('primary'))
                        ->modalSubmitActionLabel(__('queues.actions.cancel'))
                        ->schema([
                            Textarea::make('cancellation_reason')
                                ->label(__('queues.fields.cancellation_reason'))
                                ->placeholder(__('queues.cancellation_reason_placeholder'))
                                ->rows(3)
                                ->maxLength(1000),
                        ])
                        ->action(function (QueueJobRun $record, array $data): void {
                            /** @var User $actor */
                            $actor = auth()->user();
                            $updated = app(QueueWorkflowService::class)->cancel($record, $actor, $data['cancellation_reason'] ?? null);
                            $notice = $updated->isCancelled() ? __('queues.notices.cancelled') : __('queues.notices.cancel_requested');
                            Notification::make()->success()->title($notice)->send();
                        }),

                    Action::make('openErrorLog')
                        ->label(__('queues.actions.open_error_log'))
                        ->icon(Heroicon::OutlinedBugAnt)
                        ->color('gray')
                        ->visible(fn (QueueJobRun $record): bool => filled($record->system_error_log_id) && (auth()->user()?->can('error_logs.view') ?? false))
                        ->url(fn (QueueJobRun $record): string => SystemErrorLogResource::getUrl('view', ['record' => $record->system_error_log_id])),

                    DeleteAction::make()
                        ->visible(fn (QueueJobRun $record): bool => ! $record->trashed() && Gate::allows('delete', $record)),

                    RestoreAction::make()
                        ->visible(fn (QueueJobRun $record): bool => $record->trashed() && Gate::allows('restore', $record)),

                    ForceDeleteAction::make()
                        ->visible(fn (QueueJobRun $record): bool => $record->trashed() && Gate::allows('forceDelete', $record)),
                ])->icon(Heroicon::OutlinedEllipsisHorizontal)->color('gray')->tooltip(__('ui.more_actions')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkRetry')
                        ->label(__('queues.actions.bulk_retry'))
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->color('primary')
                        ->visible(fn (): bool => auth()->user()?->can('queues.retry') ?? false)
                        ->requiresConfirmation()
                        ->modalSubmitAction(fn (Action $action) => $action->color('primary'))
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            /** @var User $actor */
                            $actor = auth()->user();
                            $workflow = app(QueueWorkflowService::class);
                            $count = 0;
                            foreach ($records as $record) {
                                if ($record instanceof QueueJobRun && $record->canBeRetried() && Gate::forUser($actor)->allows('retry', $record)) {
                                    $workflow->retry($record, $actor);
                                    $count++;
                                }
                            }
                            Notification::make()->success()->title(__('queues.notices.bulk_retried', ['count' => $count]))->send();
                        }),

                    BulkAction::make('bulkCancel')
                        ->label(__('queues.actions.bulk_cancel'))
                        ->icon(Heroicon::OutlinedNoSymbol)
                        ->color('gray')
                        ->visible(fn (): bool => auth()->user()?->can('queues.cancel') ?? false)
                        ->deselectRecordsAfterCompletion()
                        ->schema([
                            Textarea::make('cancellation_reason')
                                ->label(__('queues.fields.cancellation_reason'))
                                ->rows(3)
                                ->maxLength(1000),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            /** @var User $actor */
                            $actor = auth()->user();
                            $workflow = app(QueueWorkflowService::class);
                            $count = 0;
                            foreach ($records as $record) {
                                if ($record instanceof QueueJobRun && $record->canBeCancelled() && Gate::forUser($actor)->allows('cancel', $record)) {
                                    $workflow->cancel($record, $actor, $data['cancellation_reason'] ?? null);
                                    $count++;
                                }
                            }
                            Notification::make()->success()->title(__('queues.notices.bulk_cancelled', ['count' => $count]))->send();
                        }),

                    DeleteBulkAction::make()
                        ->visible(fn (): bool => auth()->user()?->can('queues.delete') ?? false),
                ]),
            ])
            ->recordUrl(fn (QueueJobRun $record): string => static::getUrl('view', ['record' => $record]));
    }

    public static function getPages(): array
    {
        return [
            'index' => QueueJobRunHandlers\ListRecords::route('/'),
            'view' => QueueJobRunHandlers\ViewRecord::route('/{record}'),
        ];
    }
}
