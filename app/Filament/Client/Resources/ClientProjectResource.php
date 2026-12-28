<?php

namespace App\Filament\Client\Resources;

use App\Filament\Client\Resources\ClientProjectResource\Pages\ListClientProjects;
use App\Filament\Client\Resources\ClientProjectResource\Pages\ViewClientProject;
use App\Filament\Shared\BadgeColumn;
use App\Models\ClientProject;
use App\Models\ClientProjectStatus;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Money;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class ClientProjectResource extends Resource
{
    protected static ?string $model = ClientProject::class;

    protected static ?string $slug = 'projects';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static ?int $navigationSort = 10;

    public static function getNavigationLabel(): string
    {
        return __('client.my_projects');
    }

    public static function getModelLabel(): string
    {
        return __('client.my_projects');
    }

    public static function getPluralModelLabel(): string
    {
        return __('client.my_projects');
    }

    public static function canViewAny(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User
            && $user->is_active
            && ! $user->trashed()
            && $user->can('client_portal.access')
            && ! $user->can('dashboard.access');
    }

    /** Buyers are authorized by `accessAsBuyer`, not the staff `view` ability. Filament also derives `canView()` from this. */
    public static function getViewAuthorizationResponse(Model $record): Response
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $record instanceof ClientProject
            ? Gate::forUser($user)->inspect('accessAsBuyer', $record)
            : Response::deny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canForceDelete(Model $record): bool
    {
        return false;
    }

    public static function canRestore(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = Filament::auth()->user();

        return parent::getEloquentQuery()
            ->select(ClientProject::BUYER_SAFE_COLUMNS)
            ->visibleToBuyer($user)
            ->with([
                'status',
                'assignees' => fn ($q) => $q->select(['users.id', 'users.name', 'users.avatar']),
            ]);
    }

    public static function table(Table $table): Table
    {
        $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');

        return $table
            ->heading(view('filament.table-heading', ['icon' => static::getNavigationIcon(), 'label' => static::getPluralModelLabel()]))
            ->columns([
                TextColumn::make('code')
                    ->label(__('client.project_code'))
                    ->fontFamily('mono')
                    ->weight(FontWeight::Medium)
                    ->sortable()
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.$search.'%';

                        return $query->where(fn (Builder $q) => $q
                            ->where('code', 'like', $like)
                            ->orWhere('title', 'like', $like));
                    }),
                TextColumn::make('title')
                    ->label(__('client.project_title'))
                    ->weight(FontWeight::Medium)
                    ->wrap(),
                BadgeColumn::make('status.label')
                    ->label(__('admin.status'))
                    ->color(fn (ClientProject $record): string => $record->status?->color ?? 'gray'),
                TextColumn::make('active_total_amount')
                    ->label(__('client.project_value'))
                    ->state(fn (ClientProject $record): string => Money::format((int) $record->active_total_amount, $record->currency))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('estimated_end_date')
                    ->label(__('client.estimated_end_date'))
                    ->date($dateFormat)
                    ->placeholder('—')
                    ->sortable()
                    ->color('gray'),
                BadgeColumn::make('assignees_display')
                    ->label(__('client.your_project_team'))
                    ->color('primary')
                    ->placeholder('—')
                    ->state(fn (ClientProject $record): array => $record->assignees
                        ->sortByDesc(fn (User $member): int => (int) ($member->pivot?->is_primary ?? false))
                        ->map(fn (User $member): string => $member->pivot?->is_primary
                            ? $member->name.' · '.__('client.lead_badge')
                            : $member->name)
                        ->values()
                        ->all()),
            ])
            ->filters([
                SelectFilter::make('client_project_status_id')
                    ->label(__('admin.status'))
                    ->options(fn (): array => ClientProjectStatus::query()
                        ->where('is_active', true)
                        ->where('is_visible_to_buyer', true)
                        ->orderBy('sort_order')
                        ->get()
                        ->pluck('label', 'id')
                        ->all())
                    ->native(false),
            ])
            ->recordUrl(fn (ClientProject $record): string => static::getUrl('view', ['record' => $record], panel: 'client'))
            ->recordActions([
                ViewAction::make()
                    ->color('info')
                    ->iconButton()
                    ->tooltip(__('client.open_project_workspace'))
                    ->url(fn (ClientProject $record): string => static::getUrl('view', ['record' => $record], panel: 'client')),
            ])
            ->defaultSort('updated_at', 'desc')
            ->emptyStateIcon(static::getNavigationIcon())
            ->emptyStateHeading(__('client.dashboard_empty_title'))
            ->emptyStateDescription(__('client.dashboard_empty_body'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClientProjects::route('/'),
            'view' => ViewClientProject::route('/{record}'),
        ];
    }
}
