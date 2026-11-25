<?php

namespace App\Filament\Resources;

use App\Filament\Shared\BadgeColumn;
use App\Filament\Shared\RecordResource;
use App\Filament\Shared\ResourceTable;
use App\Models\BuyerProfile;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class BuyerProfileResource extends RecordResource
{
    protected static ?string $model = BuyerProfile::class;

    protected static ?string $slug = 'buyers';

    public static function getGloballySearchableAttributes(): array
    {
        return ['company_name', 'phone', 'user.name', 'user.email'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record instanceof BuyerProfile ? $record->display_name : parent::getGlobalSearchResultTitle($record);
    }

    /** @return array<string, string> */
    public static function internalStaffOptions(): array
    {
        return User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u): bool => $u->can('dashboard.access') && ! $u->can('client_portal.access'))
            ->pluck('name', 'id')
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        $canAssignTeam = fn (): bool => (bool) auth()->user()?->can('buyers.assign_team');

        return $schema->components([
            Section::make(__('client.buyer_info_section'))
                ->description(__('client.buyer_info_section_desc'))
                ->icon(Heroicon::OutlinedBuildingOffice2)
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    Select::make('user_id')
                        ->label(__('client.buyer_account'))
                        ->options(fn (): array => User::query()
                            ->role('Buyer')
                            ->where('is_active', true)
                            ->whereDoesntHave('buyerProfile')
                            ->orderBy('name')
                            ->get()
                            ->mapWithKeys(fn (User $u): array => [$u->id => $u->name.' ('.$u->email.')'])
                            ->all())
                        ->searchable()
                        ->required()
                        ->visibleOn('create')
                        ->helperText(__('client.buyer_account_create_help'))
                        ->columnSpanFull(),
                    TextInput::make('user_name')
                        ->label(__('client.buyer_name'))
                        ->required()
                        ->maxLength(150)
                        ->visibleOn('edit'),
                    TextInput::make('user_email')
                        ->label(__('admin.email_address'))
                        ->prefixIcon(Heroicon::OutlinedEnvelope)
                        ->disabled()
                        ->dehydrated(false)
                        ->visibleOn('edit'),
                    TextInput::make('company_name')
                        ->label(__('client.company_name'))
                        ->maxLength(180),
                    TextInput::make('job_title')
                        ->label(__('client.job_title'))
                        ->maxLength(120),
                    TextInput::make('phone')
                        ->label(__('client.phone'))
                        ->tel()
                        ->maxLength(32)
                        ->prefixIcon(Heroicon::OutlinedDevicePhoneMobile),
                    TextInput::make('tax_id')
                        ->label(__('client.tax_id'))
                        ->maxLength(64),
                    Textarea::make('billing_address')
                        ->label(__('client.billing_address'))
                        ->rows(3)
                        ->maxLength(1000)
                        ->columnSpanFull(),
                    Toggle::make('user_is_active')
                        ->label(__('admin.active'))
                        ->helperText(__('client.buyer_active_help'))
                        ->default(true)
                        ->visibleOn('edit')
                        ->columnSpanFull(),
                ]),
            Section::make(__('client.buyer_handlers_section'))
                ->description(__('client.buyer_handlers_section_desc'))
                ->icon(Heroicon::OutlinedUsers)
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    Select::make('handler_ids')
                        ->label(__('client.handlers'))
                        ->options(fn (): array => self::internalStaffOptions())
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->live()
                        ->default(fn (): array => array_values(array_filter([auth()->id()])))
                        ->disabled(fn (string $operation): bool => $operation === 'edit' && ! $canAssignTeam())
                        ->dehydrated(fn (string $operation): bool => $operation === 'create' || $canAssignTeam())
                        ->helperText(__('client.handlers_help')),
                    Select::make('primary_handler_id')
                        ->label(__('client.lead_pic'))
                        ->placeholder(__('client.lead_pic_optional'))
                        ->options(function (Get $get): array {
                            $selected = array_values(array_filter((array) $get('handler_ids')));
                            if ($selected === []) {
                                return [];
                            }

                            return User::query()
                                ->whereIn('id', $selected)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all();
                        })
                        ->disabled(fn (string $operation): bool => $operation === 'edit' && ! $canAssignTeam())
                        ->dehydrated(fn (string $operation): bool => $operation === 'create' || $canAssignTeam())
                        ->helperText(__('client.lead_pic_help')),
                ]),
            Section::make(__('client.internal_notes_section'))
                ->description(__('client.internal_notes_section_desc'))
                ->icon(Heroicon::OutlinedLockClosed)
                ->columnSpanFull()
                ->schema([
                    Textarea::make('internal_notes')
                        ->label(__('editor.internal_notes'))
                        ->rows(4)
                        ->maxLength(10000)
                        ->helperText(__('client.internal_notes_help'))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->with(['user', 'handlers'])
            ->withCount(['projectBuyers as projects_count' => fn (Builder $q) => $q->whereNotNull('accepted_at')->whereNull('revoked_at')]);

        $user = auth()->user();
        if (! $user || ! static::canViewAny()) {
            return $query->whereRaw('1 = 0');
        }

        if (! $user->can('buyers.view_all')) {
            $query->whereHas('handlers', fn (Builder $h) => $h->whereKey($user->id));
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        $zone = ResourceTable::zone();
        $format = ResourceTable::dateTimeFormat();
        $canViewAll = fn (): bool => (bool) auth()->user()?->can('buyers.view_all');
        $icon = fn (Action $action) => $action->iconButton()->tooltip($action->getLabel());

        return $table
            ->heading(view('filament.table-heading', ['icon' => static::getNavigationIcon(), 'label' => static::getPluralModelLabel()]))
            ->columns([
                TextColumn::make('user.name')
                    ->label(__('client.buyer_name'))
                    ->weight(FontWeight::Medium)
                    ->wrap()
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.$search.'%';

                        return $query->where(fn (Builder $q) => $q
                            ->where('company_name', 'like', $like)
                            ->orWhere('phone', 'like', $like)
                            ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)));
                    }),
                TextColumn::make('company_name')
                    ->label(__('client.company_name'))
                    ->color('gray')
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('user.email')
                    ->label(__('admin.email_address'))
                    ->color('gray')
                    ->placeholder('—'),
                BadgeColumn::make('handlers_display')
                    ->label(__('client.handlers'))
                    ->color('primary')
                    ->placeholder('—')
                    ->state(fn (BuyerProfile $record): array => $record->handlers
                        ->sortByDesc(fn (User $h): int => (int) ($h->pivot?->is_primary ?? false))
                        ->map(fn (User $h): string => $h->pivot?->is_primary ? $h->name.' · '.__('client.lead_badge') : $h->name)
                        ->values()
                        ->all()),
                TextColumn::make('projects_count')
                    ->label(__('client.projects_count'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                BadgeColumn::make('user.is_active')
                    ->label(__('admin.active'))
                    ->color(fn ($state) => $state ? 'success' : 'gray')
                    ->badgeLabel(fn ($state) => $state ? __('admin.yes') : __('admin.no')),
                TextColumn::make('created_at')
                    ->label(__('admin.fields.created_at'))
                    ->dateTime($format, $zone)
                    ->sortable()
                    ->color('gray'),
            ])
            ->filters([
                SelectFilter::make('handlers')
                    ->label(__('client.handlers'))
                    ->options(fn (): array => self::internalStaffOptions())
                    ->searchable()
                    ->native(false)
                    ->visible($canViewAll)
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, string $userId) => $q->whereHas('handlers', fn (Builder $h) => $h->whereKey($userId)),
                    )),
                TernaryFilter::make('is_active')
                    ->label(__('admin.active'))
                    ->placeholder(__('admin.all'))
                    ->trueLabel(__('admin.yes'))
                    ->falseLabel(__('admin.no'))
                    ->native(false)
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('user', fn (Builder $u) => $u->where('is_active', true)),
                        false: fn (Builder $query) => $query->whereHas('user', fn (Builder $u) => $u->where('is_active', false)),
                    ),
                ResourceTable::dateRange('date', __('admin.date_range'), 'created_at'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                $icon(EditAction::make()->color('primary'))
                    ->hidden(fn (BuyerProfile $record): bool => $record->trashed() || ! static::canEdit($record)),
                $icon(DeleteAction::make()->color('danger')),
                $icon(RestoreAction::make()->color('success')),
                ActionGroup::make([ForceDeleteAction::make()])
                    ->icon(Heroicon::OutlinedEllipsisHorizontal)
                    ->iconButton()
                    ->color('gray')
                    ->label(__('ui.more_actions'))
                    ->tooltip(__('ui.more_actions')),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateIcon(static::getNavigationIcon());
    }

    public static function getPages(): array
    {
        return [
            'index' => BuyerProfileHandlers\ListRecords::route('/'),
            'create' => BuyerProfileHandlers\CreateRecord::route('/create'),
            'edit' => BuyerProfileHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
