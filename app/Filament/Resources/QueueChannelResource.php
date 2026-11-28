<?php

namespace App\Filament\Resources;

use App\Filament\Shared\BadgeColumn;
use App\Filament\Shared\Concerns\HasAdminNavigation;
use App\Filament\Shared\ResourceFields;
use App\Filament\Shared\ResourceTable;
use App\Models\QueueChannel;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Gate;

class QueueChannelResource extends Resource
{
    use HasAdminNavigation;

    protected static ?string $model = QueueChannel::class;

    protected static ?string $slug = 'queue-channels';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedSquaresPlus;

    public static function getModelLabel(): string
    {
        return __('queues.channel_singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('queues.channel_nav_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('queues.channel_nav_label');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('viewAny', QueueChannel::class) ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('create', QueueChannel::class) ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->when(! static::canViewAny(), fn (Builder $q) => $q->whereRaw('1 = 0'));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('ui.information'))
                ->icon(static::getNavigationIcon())
                ->columns(2)
                ->columnSpanFull()
                ->schema(array_merge(ResourceFields::labelFields(), [
                    TextInput::make('code')
                        ->label(__('admin.code'))
                        ->required()
                        ->maxLength(32)
                        ->regex('/^[a-z][a-z0-9_]*$/')
                        ->unique(ignoreRecord: true)
                        ->disabled(fn (?QueueChannel $record): bool => (bool) $record?->is_system)
                        ->helperText(__('fields.code_help')),
                    TextInput::make('queue_name')
                        ->label(__('queues.fields.queue_name'))
                        ->required()
                        ->maxLength(48)
                        ->regex('/^[a-z][a-z0-9_-]*$/')
                        ->helperText(__('queues.queue_name_help')),
                    Select::make('color')
                        ->label(__('admin.color'))
                        ->options(collect(['gray', 'primary', 'success', 'warning', 'danger', 'info'])->mapWithKeys(fn ($tone) => [$tone => __('fields.tones.'.$tone)]))
                        ->default('primary')
                        ->required(),
                    TextInput::make('icon')
                        ->label(__('queues.fields.icon'))
                        ->default(QueueChannel::DEFAULT_ICON)
                        ->maxLength(80)
                        ->required()
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                            if (! QueueChannel::isValidIcon(is_string($value) ? $value : null)) {
                                $fail(__('queues.invalid_icon'));
                            }
                        }),
                    Textarea::make('description.id')->label(__('fields.description_id'))->maxLength(1000)->rows(2),
                    Textarea::make('description.en')->label(__('fields.description_en'))->maxLength(1000)->rows(2),
                    TextInput::make('priority')
                        ->label(__('queues.fields.priority'))
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(1000)
                        ->default(50)
                        ->required()
                        ->helperText(__('queues.priority_help')),
                    TextInput::make('sort_order')
                        ->label(__('admin.sort_order'))
                        ->numeric()
                        ->minValue(0)
                        ->default(60)
                        ->required(),
                    TextInput::make('default_max_tries')
                        ->label(__('queues.fields.default_max_tries'))
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(20)
                        ->default(3)
                        ->required(),
                    TextInput::make('default_timeout_seconds')
                        ->label(__('queues.fields.default_timeout_seconds'))
                        ->numeric()
                        ->minValue(15)
                        ->maxValue(3600)
                        ->default(120)
                        ->required(),
                    TagsInput::make('backoff_seconds')
                        ->label(__('queues.fields.backoff_seconds'))
                        ->placeholder('10, 60, 300')
                        ->helperText(__('queues.backoff_help'))
                        ->columnSpanFull(),
                    Toggle::make('is_active')
                        ->label(__('admin.active'))
                        ->default(true)
                        ->disabled(fn (?QueueChannel $record): bool => (bool) $record?->is_system),
                ])),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->heading(view('filament.table-heading', ['icon' => static::getNavigationIcon(), 'label' => static::getPluralModelLabel()]))
            ->columns([
                BadgeColumn::make('name')
                    ->label(__('queues.fields.channel'))
                    ->color(fn (QueueChannel $record): string => $record->color ?: 'gray')
                    ->badgeIcon(fn (QueueChannel $record): string => $record->safeIcon())
                    ->badgeLabel(fn (QueueChannel $record): string => $record->label)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.trim($search).'%';

                        return $query->where(fn (Builder $q) => $q
                            ->where('code', 'like', $like)
                            ->orWhere('queue_name', 'like', $like)
                            ->orWhere('name->id', 'like', $like)
                            ->orWhere('name->en', 'like', $like));
                    }),
                TextColumn::make('code')
                    ->label(__('admin.code'))
                    ->weight(FontWeight::Medium)
                    ->color('gray'),
                TextColumn::make('queue_name')
                    ->label(__('queues.fields.queue_name'))
                    ->color('gray'),
                TextColumn::make('priority')
                    ->label(__('queues.fields.priority'))
                    ->numeric()
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('default_max_tries')
                    ->label(__('queues.fields.default_max_tries'))
                    ->formatStateUsing(fn (QueueChannel $record): string => $record->default_max_tries.'× · '.$record->default_timeout_seconds.'s')
                    ->color('gray'),
                IconColumn::make('is_active')
                    ->label(__('admin.active'))
                    ->boolean(),
                TextColumn::make('updated_at')
                    ->label(__('admin.updated'))
                    ->dateTime(ResourceTable::dateTimeFormat(), ResourceTable::zone())
                    ->sortable()
                    ->color('gray'),
            ])
            ->defaultSort('sort_order')
            ->filters([
                TernaryFilter::make('is_active')->label(__('admin.active'))->native(false),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->color('primary')
                    ->visible(fn (QueueChannel $record): bool => ! $record->trashed() && Gate::allows('update', $record)),
                ActionGroup::make([
                    DeleteAction::make()->visible(fn (QueueChannel $record): bool => ! $record->trashed() && Gate::allows('delete', $record)),
                    RestoreAction::make()->visible(fn (QueueChannel $record): bool => $record->trashed() && Gate::allows('restore', $record)),
                    ForceDeleteAction::make()->visible(fn (QueueChannel $record): bool => $record->trashed() && Gate::allows('forceDelete', $record)),
                ])->icon(Heroicon::OutlinedEllipsisHorizontal)->color('gray')->tooltip(__('ui.more_actions')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => QueueChannelHandlers\ListRecords::route('/'),
            'create' => QueueChannelHandlers\CreateRecord::route('/create'),
            'edit' => QueueChannelHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
