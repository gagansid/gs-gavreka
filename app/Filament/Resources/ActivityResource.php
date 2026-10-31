<?php

namespace App\Filament\Resources;

use App\Filament\Shared\BadgeColumn;
use App\Models\Activity;
use App\Services\SiteSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    public static function getModelLabel(): string
    {
        return __('admin.audit');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.audit');
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('ui.system');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('audit.view') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label(__('admin.time'))->dateTime('d M Y H:i:s', app(SiteSettings::class)->get('timezone', 'Asia/Jakarta'))->sortable(),
            TextColumn::make('properties.actor_name')->label(__('admin.actor'))->placeholder(__('admin.system'))->searchable(),
            BadgeColumn::make('event')->label(__('admin.event'))->color(fn ($state) => match ($state) {
                'created','restored' => 'success', 'deleted','force_deleted' => 'danger', default => 'info'
            }), TextColumn::make('description')->label(__('admin.description'))->searchable(),
            TextColumn::make('subject_id')->label('ID')->searchable()->limit(12), TextColumn::make('properties.locale')->label(__('admin.language')),
        ])->defaultSort('created_at', 'desc')->filters([
            SelectFilter::make('event')->native(false)->options(['created' => 'Created', 'updated' => 'Updated', 'deleted' => 'Deleted', 'restored' => 'Restored', 'force_deleted' => 'Permanently deleted', 'relations_updated' => 'Relations updated']),
            SelectFilter::make('subject_type')->native(false)->label(__('admin.module'))->options(fn () => Activity::distinct()->pluck('subject_type', 'subject_type')->filter()->all()),
            Filter::make('date')->schema([DatePicker::make('from')->label(__('admin.from')), DatePicker::make('until')->label(__('admin.until'))])->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
        ])->recordActions([Action::make('changes')->label(__('admin.changes'))->icon('heroicon-o-eye')->iconButton()->color('gray')->tooltip(__('admin.changes'))->modalHeading(__('admin.changes'))->modalContent(fn (Activity $record) => view('filament.audit-diff', ['record' => $record]))->modalSubmitAction(false)->modalCancelActionLabel(__('admin.close'))]);
    }

    public static function getPages(): array
    {
        return ['index' => ActivityHandlers\ListRecords::route('/')];
    }
}
