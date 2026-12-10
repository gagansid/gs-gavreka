<?php

namespace App\Filament\Resources;

use App\Filament\Shared\Concerns\HasAdminNavigation;
use App\Filament\Shared\ResourceTable;
use App\Models\WebsiteVisit;
use App\Services\Analytics\VisitRecorder;
use App\Support\PlatformFeatures;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class WebsiteVisitResource extends Resource
{
    use HasAdminNavigation;

    protected static ?string $model = WebsiteVisit::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    public static function getModelLabel(): string
    {
        return __('analytics.history');
    }

    public static function getPluralModelLabel(): string
    {
        return __('analytics.history');
    }

    public static function canViewAny(): bool
    {
        if (! PlatformFeatures::isAdminItemEnabled(static::class)) {
            return false;
        }

        return parent::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->when(! static::canViewAny(), fn ($q) => $q->whereRaw('1=0'));
    }

    public static function table(Table $table): Table
    {
        return $table->heading(view('filament.table-heading', ['icon' => static::getNavigationIcon(), 'label' => static::getPluralModelLabel()]))
            ->columns([
                TextColumn::make('visited_at')->label(__('analytics.time'))->dateTime(ResourceTable::dateTimeFormat().':s', ResourceTable::zone())->sortable(),
                TextColumn::make('path')->label(__('analytics.page'))->description(fn (WebsiteVisit $record) => $record->title)->limit(55)->wrap()->searchable(['path', 'title']),
                TextColumn::make('ip_address')->label('IP')->searchable(query: fn (Builder $query, string $search) => $query->where('ip_hash', VisitRecorder::hash(trim($search)))),
                TextColumn::make('country')->label(__('analytics.country'))->placeholder(__('analytics.unavailable'))->description(fn (WebsiteVisit $record) => $record->is_local ? __('analytics.local') : $record->city)->searchable(),
                TextColumn::make('browser')->label(__('analytics.browser'))->description(fn (WebsiteVisit $record) => $record->os)->searchable(),
                TextColumn::make('device')->label(__('analytics.device'))->formatStateUsing(fn ($state) => __('analytics.devices.'.$state)),
                TextColumn::make('is_counted')->label(__('analytics.counted'))->formatStateUsing(fn ($state) => $state ? __('admin.yes') : __('admin.no'))->toggleable(),
                TextColumn::make('referrer_host')->label(__('analytics.referrer'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('visited_at', 'desc')
            ->filters([
                ResourceTable::dateRange('period', __('analytics.period'), 'visited_at'),
                SelectFilter::make('content_type')->label(__('analytics.type'))->options(['post' => __('modules.posts'), 'project' => __('modules.projects')]),
                SelectFilter::make('content_id')->label(__('analytics.content'))->searchable()
                    ->getSearchResultsUsing(fn (string $search) => WebsiteVisit::whereNotNull('content_id')->where('title', 'like', '%'.$search.'%')->limit(50)->pluck('title', 'content_id')->all())
                    ->getOptionLabelUsing(fn ($value) => WebsiteVisit::where('content_id', $value)->value('title')),
                SelectFilter::make('locale')->label(__('admin.language'))->options(config('gavreka.locales')),
                SelectFilter::make('country_code')->label(__('analytics.country'))->options(fn () => WebsiteVisit::whereNotNull('country_code')->distinct()->pluck('country', 'country_code')->all())->searchable(),
                SelectFilter::make('device')->label(__('analytics.device'))->options(fn () => __('analytics.devices')),
                TernaryFilter::make('is_bot')->label(__('analytics.bot')),
                TernaryFilter::make('is_counted')->label(__('analytics.counted')),
            ])
            ->recordActions([
                Action::make('details')->label(__('analytics.details'))->icon('heroicon-o-eye')->iconButton()
                    ->authorize(fn (WebsiteVisit $record) => auth()->user()->can('view', $record))
                    ->modalHeading(__('analytics.details'))->modalWidth('3xl')
                    ->modalContent(fn (WebsiteVisit $record) => view('filament.visit-details', compact('record')))
                    ->modalSubmitAction(false)->modalCancelActionLabel(__('admin.close')),
            ])->recordAction('details')->recordUrl(null);
    }

    public static function getPages(): array
    {
        return ['index' => WebsiteVisitHandlers\ListRecords::route('/')];
    }
}
