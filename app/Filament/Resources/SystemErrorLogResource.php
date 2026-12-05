<?php

namespace App\Filament\Resources;

use App\Filament\Shared\BadgeColumn;
use App\Filament\Shared\Concerns\HasAdminNavigation;
use App\Filament\Shared\ResourceTable;
use App\Models\ErrorSeverity;
use App\Models\ErrorStatus;
use App\Models\SystemErrorLog;
use App\Models\User;
use App\Services\ErrorTracking\ErrorSanitizer;
use App\Services\ErrorTracking\ErrorWorkflowService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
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

class SystemErrorLogResource extends Resource
{
    use HasAdminNavigation;

    protected static ?string $model = SystemErrorLog::class;

    protected static ?string $slug = 'error-logs';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBugAnt;

    public static function getModelLabel(): string
    {
        return __('error_logs.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('error_logs.nav_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('error_logs.nav_label');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('viewAny', SystemErrorLog::class) ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    private static bool $tablesVerified = false;

    private static function errorTablesReady(): bool
    {
        if (self::$tablesVerified) {
            return true;
        }

        if (Schema::hasTable('system_error_logs') && Schema::hasTable('error_statuses')) {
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
            if (! self::errorTablesReady()) {
                return null;
            }
            $count = SystemErrorLog::query()->withoutTrashed()->unresolved()->count();

            return $count > 0 ? (string) $count : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        try {
            if (! self::errorTablesReady()) {
                return null;
            }
            $hasSevere = SystemErrorLog::query()
                ->withoutTrashed()
                ->unresolved()
                ->where('severity_weight', '>=', 300)
                ->exists();

            return $hasSevere ? 'danger' : 'warning';
        } catch (\Throwable) {
            return 'warning';
        }
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('error_logs.nav_badge_tooltip');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->with(['severity', 'status', 'assignee', 'resolver', 'user'])
            ->when(! static::canViewAny(), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    /**
     * Aggregate operational metrics rendered above the Error Logs table.
     *
     * @return array{unresolved: int, high_impact_open: int, last_24h: int, resolved_30d: int, regressed_open: int}
     */
    public static function summaryStats(): array
    {
        $base = static::getEloquentQuery()->withoutTrashed();

        return [
            'unresolved' => (clone $base)->unresolved()->count(),
            'high_impact_open' => (clone $base)->unresolved()->highImpact()->count(),
            'last_24h' => (clone $base)->where('last_occurred_at', '>=', now('UTC')->subDay())->count(),
            'resolved_30d' => (clone $base)
                ->whereHas('status', fn (Builder $q) => $q->where('code', ErrorStatus::CODE_RESOLVED))
                ->where('resolved_at', '>=', now('UTC')->subDays(30))
                ->count(),
            'regressed_open' => (clone $base)->unresolved()->where('is_regressed', true)->count(),
        ];
    }

    public static function sourceTone(?string $source): string
    {
        return match ($source) {
            'admin', 'client' => 'primary',
            'payment', 'webhook' => 'warning',
            'public' => 'info',
            'mail' => 'danger',
            default => 'gray',
        };
    }

    /**
     * Eligible active admin users who can be assigned to investigate/resolve errors.
     *
     * @return array<string, string>
     */
    public static function assigneeOptions(): array
    {
        return User::query()
            ->where('is_active', true)
            ->where(function (Builder $query): void {
                $query->whereHas('roles.permissions', fn (Builder $q) => $q->where('name', 'dashboard.access'))
                    ->orWhereHas('permissions', fn (Builder $p) => $p->where('name', 'dashboard.access'));
            })
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public static function table(Table $table): Table
    {
        $zone = ResourceTable::zone();
        $format = ResourceTable::dateTimeFormat();

        return $table
            ->heading(view('filament.table-heading', ['icon' => static::getNavigationIcon(), 'label' => static::getPluralModelLabel()]))
            ->columns([
                TextColumn::make('last_occurred_at')
                    ->label(__('error_logs.fields.last_occurred_at'))
                    ->dateTime($format.':s', $zone)
                    ->description(fn (SystemErrorLog $record): string => $record->last_occurred_at
                        ? $record->last_occurred_at->copy()->timezone($zone)->diffForHumans()
                        : '—')
                    ->tooltip(fn (SystemErrorLog $record): ?string => $record->first_occurred_at
                        ? __('error_logs.first_seen_tooltip', ['time' => $record->first_occurred_at->copy()->timezone($zone)->translatedFormat($format.':s')])
                        : null)
                    ->sortable()
                    ->color('gray'),

                BadgeColumn::make('severity_weight')
                    ->label(__('error_logs.fields.severity'))
                    ->color(fn (SystemErrorLog $record): string => $record->severity?->color ?? 'gray')
                    ->badgeIcon(fn (SystemErrorLog $record): ?string => $record->severity?->icon)
                    ->badgeLabel(fn (SystemErrorLog $record): string => $record->severity?->label ?? '—')
                    ->sortable(),

                BadgeColumn::make('status.code')
                    ->label(__('error_logs.fields.status'))
                    ->color(fn (SystemErrorLog $record): string => $record->status?->color ?? 'gray')
                    ->badgeIcon(fn (SystemErrorLog $record): ?string => $record->status?->icon)
                    ->badgeLabel(fn (SystemErrorLog $record): string => $record->status?->label ?? '—')
                    ->description(fn (SystemErrorLog $record): ?string => $record->is_regressed ? '↺ '.__('error_logs.regressed_badge') : null),

                TextColumn::make('title')
                    ->label(__('error_logs.fields.error'))
                    ->weight(FontWeight::Medium)
                    ->limit(85)
                    ->wrap()
                    ->description(function (SystemErrorLog $record): string {
                        $parts = [$record->reference_code];
                        if ($loc = $record->fileLocation()) {
                            $parts[] = Str::limit($loc, 60);
                        } elseif (filled($record->exception_class)) {
                            $parts[] = class_basename($record->exception_class);
                        }

                        return implode(' · ', $parts);
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $trimmed = trim($search);
                        $like = '%'.$trimmed.'%';
                        $ipHash = ErrorSanitizer::hashIp($trimmed);

                        return $query->where(function (Builder $q) use ($like, $ipHash): void {
                            $q->where('reference_code', 'like', $like)
                                ->orWhere('title', 'like', $like)
                                ->orWhere('message', 'like', $like)
                                ->orWhere('exception_class', 'like', $like)
                                ->orWhere('file_path', 'like', $like)
                                ->orWhere('request_url', 'like', $like)
                                ->orWhere('route_name', 'like', $like);
                            if ($ipHash !== null) {
                                $q->orWhere('ip_hash', $ipHash);
                            }
                        });
                    }),

                BadgeColumn::make('source')
                    ->label(__('error_logs.fields.source'))
                    ->color(fn (SystemErrorLog $record): string => static::sourceTone($record->source))
                    ->badgeLabel(fn (SystemErrorLog $record): string => __('error_logs.sources.'.($record->source ?: 'system'))
                        .($record->http_status ? ' · '.$record->http_status : '')),

                BadgeColumn::make('occurrence_count')
                    ->label(__('error_logs.fields.occurrence_count'))
                    ->color(fn (int $state): string => match (true) {
                        $state >= 10 => 'danger',
                        $state >= 3 => 'warning',
                        default => 'gray',
                    })
                    ->badgeLabel(fn (int $state): string => '×'.number_format($state))
                    ->sortable(),

                TextColumn::make('assignee.name')
                    ->label(__('error_logs.fields.assigned_to'))
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('resolved_at')
                    ->label(__('error_logs.fields.resolved_at'))
                    ->dateTime($format, $zone)
                    ->description(fn (SystemErrorLog $record): ?string => $record->resolver?->name)
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('last_occurred_at', 'desc')
            ->filters([
                SelectFilter::make('error_severity_id')
                    ->label(__('error_logs.fields.severity'))
                    ->native(false)
                    ->options(fn (): array => ErrorSeverity::query()
                        ->where('is_active', true)
                        ->orderByDesc('weight')
                        ->get()
                        ->mapWithKeys(fn (ErrorSeverity $s) => [$s->id => $s->label])
                        ->all()),

                SelectFilter::make('error_status_id')
                    ->label(__('error_logs.fields.status'))
                    ->native(false)
                    ->options(fn (): array => ErrorStatus::query()
                        ->where('is_active', true)
                        ->orderBy('sort_order')
                        ->get()
                        ->mapWithKeys(fn (ErrorStatus $s) => [$s->id => $s->label])
                        ->all()),

                SelectFilter::make('source')
                    ->label(__('error_logs.fields.source'))
                    ->native(false)
                    ->options(fn (): array => collect(SystemErrorLog::SOURCES)
                        ->mapWithKeys(fn (string $source) => [$source => __('error_logs.sources.'.$source)])
                        ->all()),

                SelectFilter::make('category')
                    ->label(__('error_logs.fields.category'))
                    ->native(false)
                    ->options(fn (): array => collect(SystemErrorLog::CATEGORIES)
                        ->mapWithKeys(fn (string $cat) => [$cat => __('error_logs.categories.'.$cat)])
                        ->all()),

                SelectFilter::make('http_group')
                    ->label(__('error_logs.fields.http_status'))
                    ->native(false)
                    ->options([
                        '5xx' => __('error_logs.http_groups.5xx'),
                        '4xx' => __('error_logs.http_groups.4xx'),
                        'none' => __('error_logs.http_groups.none'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        '5xx' => $query->whereBetween('http_status', [500, 599]),
                        '4xx' => $query->whereBetween('http_status', [400, 499]),
                        'none' => $query->whereNull('http_status'),
                        default => $query,
                    }),

                SelectFilter::make('assigned_to')
                    ->label(__('error_logs.fields.assigned_to'))
                    ->native(false)
                    ->searchable()
                    ->options(fn (): array => ['__unassigned__' => __('error_logs.unassigned')] + static::assigneeOptions())
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        '__unassigned__' => $query->whereNull('assigned_to'),
                        null, '' => $query,
                        default => $query->where('assigned_to', $data['value']),
                    }),

                TernaryFilter::make('is_regressed')
                    ->label(__('error_logs.regressed_filter'))
                    ->native(false),

                ResourceTable::dateRange('period', __('error_logs.fields.last_occurred_at'), 'last_occurred_at'),

                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make()
                    ->iconButton()
                    ->color('info')
                    ->tooltip(__('error_logs.open_detail')),

                Action::make('resolveError')
                    ->label(__('error_logs.actions.resolve'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->iconButton()
                    ->color('success')
                    ->tooltip(__('error_logs.actions.resolve'))
                    ->visible(fn (SystemErrorLog $record): bool => ! $record->trashed() && ! $record->isResolved() && Gate::allows('resolve', $record))
                    ->modalWidth(Width::Large)
                    ->modalIcon(Heroicon::OutlinedCheckCircle)
                    ->modalIconColor('success')
                    ->modalHeading(fn (SystemErrorLog $record): string => __('error_logs.modals.resolve_heading', ['code' => $record->reference_code]))
                    ->modalSubmitAction(fn (Action $action) => $action->color('primary'))
                    ->modalSubmitActionLabel(__('error_logs.actions.resolve'))
                    ->fillForm(fn (SystemErrorLog $record): array => ['resolution_notes' => $record->resolution_notes ?? ''])
                    ->schema([
                        Textarea::make('resolution_notes')
                            ->label(__('error_logs.fields.resolution_notes'))
                            ->placeholder(__('error_logs.resolution_notes_placeholder'))
                            ->rows(4)
                            ->maxLength(4000),
                    ])
                    ->action(function (SystemErrorLog $record, array $data): void {
                        /** @var User $actor */
                        $actor = auth()->user();
                        app(ErrorWorkflowService::class)->resolve($record, $actor, $data['resolution_notes'] ?? null);
                        Notification::make()->success()->title(__('error_logs.notices.resolved'))->send();
                    }),

                ActionGroup::make([
                    Action::make('investigateError')
                        ->label(__('error_logs.actions.investigate'))
                        ->icon(Heroicon::OutlinedMagnifyingGlass)
                        ->color('gray')
                        ->visible(fn (SystemErrorLog $record): bool => ! $record->trashed() && ! $record->isInvestigating() && Gate::allows('update', $record))
                        ->modalWidth(Width::Large)
                        ->modalHeading(fn (SystemErrorLog $record): string => __('error_logs.modals.investigate_heading', ['code' => $record->reference_code]))
                        ->modalSubmitAction(fn (Action $action) => $action->color('primary'))
                        ->fillForm(fn (SystemErrorLog $record): array => [
                            'assigned_to' => $record->assigned_to ?? auth()->id(),
                            'resolution_notes' => $record->resolution_notes ?? '',
                        ])
                        ->schema([
                            Select::make('assigned_to')
                                ->label(__('error_logs.fields.assigned_to'))
                                ->options(fn (): array => static::assigneeOptions())
                                ->searchable()
                                ->placeholder(__('error_logs.unassigned')),
                            Textarea::make('resolution_notes')
                                ->label(__('error_logs.fields.resolution_notes'))
                                ->rows(3)
                                ->maxLength(4000),
                        ])
                        ->action(function (SystemErrorLog $record, array $data): void {
                            /** @var User $actor */
                            $actor = auth()->user();
                            app(ErrorWorkflowService::class)->investigate($record, $actor, $data['assigned_to'] ?? null, $data['resolution_notes'] ?? null);
                            Notification::make()->success()->title(__('error_logs.notices.investigating'))->send();
                        }),

                    Action::make('assignPic')
                        ->label(__('error_logs.actions.assign'))
                        ->icon(Heroicon::OutlinedUserPlus)
                        ->color('primary')
                        ->visible(fn (SystemErrorLog $record): bool => ! $record->trashed() && Gate::allows('update', $record))
                        ->modalWidth(Width::Medium)
                        ->modalHeading(fn (SystemErrorLog $record): string => __('error_logs.modals.assign_heading', ['code' => $record->reference_code]))
                        ->fillForm(fn (SystemErrorLog $record): array => ['assigned_to' => $record->assigned_to])
                        ->schema([
                            Select::make('assigned_to')
                                ->label(__('error_logs.fields.assigned_to'))
                                ->options(fn (): array => static::assigneeOptions())
                                ->searchable()
                                ->placeholder(__('error_logs.unassigned')),
                        ])
                        ->action(function (SystemErrorLog $record, array $data): void {
                            /** @var User $actor */
                            $actor = auth()->user();
                            app(ErrorWorkflowService::class)->assign($record, $actor, $data['assigned_to'] ?? null);
                            Notification::make()->success()->title(__('error_logs.notices.assigned'))->send();
                        }),

                    Action::make('ignoreError')
                        ->label(__('error_logs.actions.ignore'))
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->color('gray')
                        ->visible(fn (SystemErrorLog $record): bool => ! $record->trashed() && ! $record->isIgnored() && Gate::allows('update', $record))
                        ->modalWidth(Width::Medium)
                        ->modalHeading(fn (SystemErrorLog $record): string => __('error_logs.modals.ignore_heading', ['code' => $record->reference_code]))
                        ->fillForm(fn (SystemErrorLog $record): array => ['resolution_notes' => $record->resolution_notes ?? ''])
                        ->schema([
                            Textarea::make('resolution_notes')
                                ->label(__('error_logs.fields.resolution_notes'))
                                ->rows(3)
                                ->maxLength(4000),
                        ])
                        ->action(function (SystemErrorLog $record, array $data): void {
                            /** @var User $actor */
                            $actor = auth()->user();
                            app(ErrorWorkflowService::class)->ignore($record, $actor, $data['resolution_notes'] ?? null);
                            Notification::make()->success()->title(__('error_logs.notices.ignored'))->send();
                        }),

                    Action::make('reopenError')
                        ->label(__('error_logs.actions.reopen'))
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->color('gray')
                        ->visible(fn (SystemErrorLog $record): bool => ! $record->trashed() && $record->isClosed() && Gate::allows('resolve', $record))
                        ->modalWidth(Width::Medium)
                        ->modalHeading(fn (SystemErrorLog $record): string => __('error_logs.modals.reopen_heading', ['code' => $record->reference_code]))
                        ->modalSubmitAction(fn (Action $action) => $action->color('primary'))
                        ->schema([
                            Textarea::make('resolution_notes')
                                ->label(__('error_logs.fields.resolution_notes'))
                                ->rows(3)
                                ->maxLength(4000),
                        ])
                        ->action(function (SystemErrorLog $record, array $data): void {
                            /** @var User $actor */
                            $actor = auth()->user();
                            app(ErrorWorkflowService::class)->reopen($record, $actor, $data['resolution_notes'] ?? null);
                            Notification::make()->success()->title(__('error_logs.notices.reopened'))->send();
                        }),

                    DeleteAction::make()
                        ->visible(fn (SystemErrorLog $record): bool => ! $record->trashed() && Gate::allows('delete', $record)),

                    RestoreAction::make()
                        ->visible(fn (SystemErrorLog $record): bool => $record->trashed() && Gate::allows('restore', $record)),

                    ForceDeleteAction::make()
                        ->visible(fn (SystemErrorLog $record): bool => $record->trashed() && Gate::allows('forceDelete', $record)),
                ])->icon(Heroicon::OutlinedEllipsisHorizontal)->color('gray')->tooltip(__('ui.more_actions')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkResolve')
                        ->label(__('error_logs.actions.bulk_resolve'))
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('primary')
                        ->visible(fn (): bool => auth()->user()?->can('error_logs.resolve') ?? false)
                        ->modalSubmitAction(fn (Action $action) => $action->color('primary'))
                        ->deselectRecordsAfterCompletion()
                        ->schema([
                            Textarea::make('resolution_notes')
                                ->label(__('error_logs.fields.resolution_notes'))
                                ->rows(3)
                                ->maxLength(4000),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            /** @var User $actor */
                            $actor = auth()->user();
                            $service = app(ErrorWorkflowService::class);
                            $count = 0;
                            foreach ($records as $record) {
                                if ($record instanceof SystemErrorLog && ! $record->trashed() && Gate::forUser($actor)->allows('resolve', $record)) {
                                    $service->resolve($record, $actor, $data['resolution_notes'] ?? null);
                                    $count++;
                                }
                            }
                            Notification::make()->success()->title(__('error_logs.notices.bulk_resolved', ['count' => $count]))->send();
                        }),

                    BulkAction::make('bulkAssign')
                        ->label(__('error_logs.actions.bulk_assign'))
                        ->icon(Heroicon::OutlinedUserPlus)
                        ->color('primary')
                        ->visible(fn (): bool => auth()->user()?->can('error_logs.update') ?? false)
                        ->deselectRecordsAfterCompletion()
                        ->schema([
                            Select::make('assigned_to')
                                ->label(__('error_logs.fields.assigned_to'))
                                ->options(fn (): array => static::assigneeOptions())
                                ->searchable()
                                ->placeholder(__('error_logs.unassigned')),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            /** @var User $actor */
                            $actor = auth()->user();
                            $service = app(ErrorWorkflowService::class);
                            $count = 0;
                            foreach ($records as $record) {
                                if ($record instanceof SystemErrorLog && ! $record->trashed() && Gate::forUser($actor)->allows('update', $record)) {
                                    $service->assign($record, $actor, $data['assigned_to'] ?? null);
                                    $count++;
                                }
                            }
                            Notification::make()->success()->title(__('error_logs.notices.bulk_assigned', ['count' => $count]))->send();
                        }),

                    BulkAction::make('bulkIgnore')
                        ->label(__('error_logs.actions.bulk_ignore'))
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->color('gray')
                        ->visible(fn (): bool => auth()->user()?->can('error_logs.update') ?? false)
                        ->deselectRecordsAfterCompletion()
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            /** @var User $actor */
                            $actor = auth()->user();
                            $service = app(ErrorWorkflowService::class);
                            $count = 0;
                            foreach ($records as $record) {
                                if ($record instanceof SystemErrorLog && ! $record->trashed() && Gate::forUser($actor)->allows('update', $record)) {
                                    $service->ignore($record, $actor);
                                    $count++;
                                }
                            }
                            Notification::make()->success()->title(__('error_logs.notices.bulk_ignored', ['count' => $count]))->send();
                        }),

                    DeleteBulkAction::make()
                        ->visible(fn (): bool => auth()->user()?->can('error_logs.delete') ?? false),
                ]),
            ])
            ->recordUrl(fn (SystemErrorLog $record): string => static::getUrl('view', ['record' => $record]));
    }

    public static function getPages(): array
    {
        return [
            'index' => SystemErrorLogHandlers\ListRecords::route('/'),
            'view' => SystemErrorLogHandlers\ViewRecord::route('/{record}'),
        ];
    }
}
