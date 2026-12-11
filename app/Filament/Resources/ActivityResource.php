<?php

namespace App\Filament\Resources;

use App\Filament\Shared\BadgeColumn;
use App\Filament\Shared\Concerns\HasAdminNavigation;
use App\Filament\Shared\ResourceTable;
use App\Models\Activity;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ActivityResource extends Resource
{
    use HasAdminNavigation;

    protected static ?string $model = Activity::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    public const EVENTS = [
        'created',
        'updated',
        'deleted',
        'restored',
        'force_deleted',
        'relations_updated',
        'revision_restored',
        'slug_alias_released',
        'slug_renamed_on_restore',
        'visits_pruned',
        'audit_pruned',
        'trash_pruned',
        'email_verified',
        'phone_verified',
        'recovery_codes_generated',
        'recovery_code_used',
        'account_recovered',
        'error_reopened_on_recurrence',
        'error_logs_pruned',
        'queue_job_dispatched',
        'queue_job_retried',
        'queue_job_cancelled',
        'queues_pruned',
        'technical_logs_pruned',
        'payment_reminder_sent',
        'finance_report_exported',
        'auth_login',
        'auth_logout',
        'auth_failed',
        'auth_lockout',
        'session_revoked',
        'sessions_revoked_others',
        'user_sessions_revoked',
        'workflow_transitioned',
        'csv_exported',
        'csv_import_queued',
        'csv_import_completed',
    ];

    public static function getModelLabel(): string
    {
        return __('admin.audit');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.audit');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('audit.view') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function moduleLabel(?string $type): string
    {
        $key = 'admin.models.'.class_basename((string) $type);

        return __($key) === $key ? Str::headline(class_basename((string) $type)) : __($key);
    }

    public static function eventTone(?string $event): string
    {
        return match ($event) {
            'created', 'restored', 'email_verified', 'phone_verified', 'auth_login', 'csv_import_completed' => 'success',
            'deleted', 'force_deleted', 'auth_failed', 'auth_lockout', 'user_sessions_revoked' => 'danger',
            'recovery_code_used', 'account_recovered', 'session_revoked', 'sessions_revoked_others' => 'warning',
            'relations_updated', 'recovery_codes_generated', 'workflow_transitioned' => 'primary',
            default => 'info',
        };
    }

    public static function table(Table $table): Table
    {
        $zone = ResourceTable::zone();
        $format = ResourceTable::dateTimeFormat();

        return $table
            ->heading(view('filament.table-heading', ['icon' => static::getNavigationIcon(), 'label' => static::getPluralModelLabel()]))
            ->columns([
                TextColumn::make('created_at')->label(__('admin.time'))->dateTime($format.':s', $zone)->sortable()->color('gray'),
                TextColumn::make('properties.actor_name')->label(__('admin.actor'))->placeholder(__('admin.system'))->weight(FontWeight::Medium)
                    ->searchable(query: function (Builder $query, string $search) {
                        $like = '%'.$search.'%';

                        return $query->where(fn ($q) => $q->where('properties->actor_name', 'like', $like)
                            ->orWhere('description', 'like', $like)->orWhere('subject_id', 'like', $like));
                    }),
                BadgeColumn::make('event')->label(__('admin.event'))->color(fn ($state) => static::eventTone($state))
                    ->badgeLabel(function ($state): string {
                        $key = 'admin.events.'.$state;

                        return __($key) === $key ? Str::headline((string) $state) : __($key);
                    }),
                TextColumn::make('subject_type')->label(__('admin.module'))->formatStateUsing(fn ($state) => static::moduleLabel($state))
                    ->tooltip(fn (Activity $record) => $record->subject_id ? 'ID '.$record->subject_id : null),
                BadgeColumn::make('properties.locale')->label(__('admin.language'))->color('primary')->placeholder('—')
                    ->badgeLabel(fn ($state) => strtoupper((string) $state)),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('event')->label(__('admin.event'))->native(false)
                    ->options(collect(self::EVENTS)->mapWithKeys(fn ($event) => [$event => __('admin.events.'.$event)])),
                SelectFilter::make('subject_type')->label(__('admin.module'))->native(false)
                    ->options(fn () => Activity::query()->whereNotNull('subject_type')->distinct()->pluck('subject_type')
                        ->mapWithKeys(fn ($type) => [$type => static::moduleLabel($type)])->sort()->all()),
                SelectFilter::make('causer_id')->label(__('admin.actor'))->native(false)->searchable()
                    ->options(fn () => User::withTrashed()->whereIn('id', Activity::query()->whereNotNull('causer_id')->distinct()->select('causer_id'))->orderBy('name')->pluck('name', 'id')),
                SelectFilter::make('locale')->label(__('admin.language'))->native(false)->options(config('gavreka.locales'))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $locale) => $q->where('properties->locale', $locale))),
                ResourceTable::dateRange('date', __('admin.activity_range'), 'created_at'),
            ])
            ->recordActions([
                Action::make('changes')->label(__('admin.changes'))->icon(Heroicon::OutlinedEye)->iconButton()->color('gray')->tooltip(__('admin.changes'))
                    ->modalHeading(__('admin.changes'))->modalWidth(Width::FourExtraLarge)
                    ->modalContent(fn (Activity $record) => view('filament.audit-diff', ['record' => $record]))
                    ->modalSubmitAction(false)->modalCancelActionLabel(__('admin.close')),
            ])
            ->recordAction('changes');
    }

    public static function getPages(): array
    {
        return ['index' => ActivityHandlers\ListRecords::route('/')];
    }
}
