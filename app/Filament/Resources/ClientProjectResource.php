<?php

namespace App\Filament\Resources;

use App\Filament\Shared\BadgeColumn;
use App\Filament\Shared\RecordResource;
use App\Filament\Shared\ResourceFields;
use App\Filament\Shared\ResourceTable;
use App\Models\BuyerProfile;
use App\Models\ClientProject;
use App\Models\ClientProjectStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ClientProjectResource extends RecordResource
{
    protected static ?string $model = ClientProject::class;

    protected static ?string $slug = 'client-projects';

    public static function getGloballySearchableAttributes(): array
    {
        return ['code', 'title', 'buyerProfile.company_name', 'buyerProfile.user.name'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record instanceof ClientProject
            ? $record->code.' — '.$record->title
            : parent::getGlobalSearchResultTitle($record);
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return static::getUrl('view', ['record' => $record]);
    }

    /** @return array<string, string> */
    public static function accessibleBuyerOptions(?string $includeId = null): array
    {
        $user = auth()->user();
        if (! $user) {
            return [];
        }

        $query = BuyerProfile::query()->with('user');
        if (! $user->can('buyers.view_all') && ! $user->can('client_projects.view_all')) {
            $query->where(function (Builder $q) use ($user, $includeId): void {
                $q->whereHas('handlers', fn (Builder $h) => $h->whereKey($user->id));
                if ($includeId !== null) {
                    $q->orWhere('buyer_profiles.id', $includeId);
                }
            });
        }

        return $query->get()
            ->sortBy(fn (BuyerProfile $b): string => mb_strtolower($b->display_name))
            ->mapWithKeys(fn (BuyerProfile $b): array => [$b->id => $b->display_name])
            ->all();
    }

    /** @return array<int, array{user_id: string, is_primary: bool, project_role_label: ?string}> */
    public static function prefillAssigneesForBuyer(?string $buyerProfileId, ?User $fallbackUser = null): array
    {
        if (filled($buyerProfileId)) {
            $buyer = BuyerProfile::query()->with('handlers')->find($buyerProfileId);
            if ($buyer && $buyer->handlers->isNotEmpty()) {
                $handlers = $buyer->handlers
                    ->filter(fn (User $u): bool => $u->is_active && ! $u->trashed() && $u->can('dashboard.access') && ! $u->can('client_portal.access'))
                    ->sortByDesc(fn (User $u): int => (int) ($u->pivot?->is_primary ?? false))
                    ->values();

                if ($handlers->isNotEmpty()) {
                    $hasPrimary = $handlers->contains(fn (User $u): bool => (bool) ($u->pivot?->is_primary ?? false));

                    return $handlers->values()->map(fn (User $u, int $index): array => [
                        'user_id' => $u->id,
                        'is_primary' => $hasPrimary ? (bool) ($u->pivot?->is_primary ?? false) : $index === 0,
                        'project_role_label' => null,
                    ])->all();
                }
            }
        }

        $actor = $fallbackUser ?? auth()->user();

        return $actor ? [[
            'user_id' => $actor->id,
            'is_primary' => true,
            'project_role_label' => null,
        ]] : [];
    }

    public static function form(Schema $schema): Schema
    {
        $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');
        $defaultCurrency = Money::normalizeCurrency((string) app(SiteSettings::class)->get('client_default_currency', 'IDR'));
        $defaultTaxMode = Money::normalizeTaxMode((string) app(SiteSettings::class)->get('client_default_tax_mode', Money::TAX_MODE_EXCLUDE));
        $defaultTaxPercent = max(0.0, min(100.0, (float) app(SiteSettings::class)->get('client_default_tax_percent', 0)));
        $canViewFinancials = fn (): bool => (bool) auth()->user()?->can('client_projects.view_financials');
        $canViewInternalNotes = fn (): bool => (bool) auth()->user()?->can('client_progress.internal_note');
        $canAssignTeam = fn (): bool => (bool) auth()->user()?->can('client_projects.assign_team');

        return $schema->components(array_values(array_filter([
            Section::make(__('client.project_info_section'))
                ->description(__('client.project_info_section_desc'))
                ->icon(Heroicon::OutlinedBriefcase)
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    Select::make('buyer_profile_id')
                        ->label(__('client.buyer_label'))
                        ->options(fn (?ClientProject $record): array => self::accessibleBuyerOptions($record?->buyer_profile_id))
                        ->searchable()
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set, string $operation): void {
                            if ($operation !== 'create') {
                                return;
                            }
                            $set('assignees_repeater', self::prefillAssigneesForBuyer($state));
                        })
                        ->helperText(__('client.project_buyer_help')),
                    TextInput::make('code')
                        ->label(__('client.project_code'))
                        ->disabled()
                        ->dehydrated(false)
                        ->placeholder(__('client.project_code_auto_placeholder'))
                        ->helperText(__('client.project_code_help')),
                    TextInput::make('title')
                        ->label(__('client.project_title'))
                        ->required()
                        ->maxLength(255)
                        ->columnSpanFull(),
                    Select::make('portfolio_project_id')
                        ->label(__('client.portfolio_reference'))
                        ->placeholder(__('client.optional_placeholder'))
                        ->searchable()
                        ->options(fn (): array => Project::query()
                            ->with('translations')
                            ->latest('updated_at')
                            ->get()
                            ->mapWithKeys(fn (Project $p): array => [$p->id => ResourceTable::contentTitle($p)])
                            ->all())
                        ->helperText(__('client.portfolio_reference_help')),
                    TextInput::make('revision_limit')
                        ->label(__('client.revision_limit'))
                        ->integer()
                        ->minValue(0)
                        ->maxValue(100)
                        ->placeholder(__('client.unlimited_placeholder'))
                        ->helperText(__('client.revision_limit_help')),
                    DatePicker::make('estimated_start_date')
                        ->label(__('client.estimated_start_date'))
                        ->displayFormat($dateFormat),
                    DatePicker::make('estimated_end_date')
                        ->label(__('client.estimated_end_date'))
                        ->displayFormat($dateFormat)
                        ->afterOrEqual('estimated_start_date'),
                    Textarea::make('summary')
                        ->label(__('client.project_summary'))
                        ->rows(3)
                        ->maxLength(2000)
                        ->columnSpanFull(),
                    MarkdownEditor::make('scope_markdown')
                        ->label(__('client.scope_markdown'))
                        ->fileAttachments(false)
                        ->disableToolbarButtons(['attachFiles'])
                        ->helperText(__('client.scope_markdown_help'))
                        ->columnSpanFull(),
                ]),

            Section::make(__('client.project_team_section'))
                ->description(__('client.project_team_section_desc'))
                ->icon(Heroicon::OutlinedUsers)
                ->columnSpanFull()
                ->schema([
                    Repeater::make('assignees_repeater')
                        ->label(__('client.project_assignees'))
                        ->hiddenLabel()
                        ->compact()
                        ->table([
                            TableColumn::make(__('client.team_member'))->markAsRequired(),
                            TableColumn::make(__('client.project_role_label'))->width('260px'),
                            TableColumn::make(__('client.lead_pic'))->width('96px')->alignment(Alignment::Center),
                        ])
                        ->schema([
                            Select::make('user_id')
                                ->label(__('client.team_member'))
                                ->options(fn (): array => BuyerProfileResource::internalStaffOptions())
                                ->searchable()
                                ->required()
                                ->distinct()
                                ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                            TextInput::make('project_role_label')
                                ->label(__('client.project_role_label'))
                                ->placeholder(__('client.role_label_placeholder'))
                                ->maxLength(60),
                            Toggle::make('is_primary')
                                ->label(__('client.lead_pic'))
                                ->default(false),
                        ])
                        ->default(fn (): array => self::prefillAssigneesForBuyer(null))
                        ->addActionLabel(__('client.add_team_member'))
                        ->addActionAlignment(Alignment::Start)
                        ->reorderable(false)
                        ->disabled(fn (string $operation): bool => ! $canAssignTeam() && $operation === 'edit')
                        ->dehydrated(fn (string $operation): bool => $operation === 'create' || $canAssignTeam())
                        ->columnSpanFull(),
                    View::make('filament.admin.partials.inline-hint')
                        ->viewData(['message' => __('client.project_team_help')])
                        ->columnSpanFull(),
                ]),

            $canViewFinancials() ? Section::make(__('client.project_estimation_section'))
                ->description(__('client.project_estimation_section_desc'))
                ->icon(Heroicon::OutlinedCalculator)
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    Select::make('currency')
                        ->label(__('client.currency'))
                        ->options([
                            'IDR' => 'IDR (Rupiah)',
                            'USD' => 'USD (US Dollar)',
                        ])
                        ->default($defaultCurrency)
                        ->required()
                        ->live(),
                    ResourceFields::money(
                        TextInput::make('initial_amount')
                            ->label(__('client.initial_amount_manual'))
                            ->minValue(0)
                            ->default(0)
                            ->prefix(fn (Get $get): string => Money::prefix((string) ($get('currency') ?: $defaultCurrency)))
                            ->live(onBlur: true)
                            ->disabled(fn (Get $get): bool => self::hasFormItems((array) ($get('items') ?? [])))
                            ->dehydrated()
                            ->helperText(__('client.initial_amount_manual_help')),
                    ),
                    Grid::make(['default' => 1, 'md' => 3])
                        ->columnSpanFull()
                        ->schema([
                            ResourceFields::money(
                                TextInput::make('discount_amount')
                                    ->label(__('client.discount_amount'))
                                    ->minValue(0)
                                    ->default(0)
                                    ->prefix(fn (Get $get): string => Money::prefix((string) ($get('currency') ?: $defaultCurrency)))
                                    ->live(onBlur: true),
                            ),
                            Select::make('tax_mode')
                                ->label(__('client.tax_mode'))
                                ->options([
                                    Money::TAX_MODE_EXCLUDE => __('client.tax_mode_exclude'),
                                    Money::TAX_MODE_INCLUDE => __('client.tax_mode_include'),
                                ])
                                ->default($defaultTaxMode)
                                ->required()
                                ->selectablePlaceholder(false)
                                ->live()
                                ->helperText(fn (Get $get): string => Money::normalizeTaxMode((string) ($get('tax_mode') ?: $defaultTaxMode)) === Money::TAX_MODE_INCLUDE
                                    ? __('client.tax_mode_include_help')
                                    : __('client.tax_mode_exclude_help')),
                            TextInput::make('tax_percent')
                                ->label(__('client.tax_percent'))
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(100)
                                ->step('0.01')
                                ->default($defaultTaxPercent)
                                ->suffix('%')
                                ->live(onBlur: true)
                                ->extraInputAttributes(['class' => 'gv-num-input']),
                        ]),
                    Repeater::make('items')
                        ->label(__('client.estimation_items'))
                        ->relationship('items')
                        ->orderColumn('sort_order')
                        ->defaultItems(0)
                        ->live()
                        ->compact()
                        ->table([
                            TableColumn::make(__('client.item_title'))->markAsRequired(),
                            TableColumn::make(__('admin.description'))->width('200px'),
                            TableColumn::make(__('client.item_qty'))->width('76px')->alignment(Alignment::End)->markAsRequired(),
                            TableColumn::make(__('client.item_unit'))->width('108px'),
                            TableColumn::make(__('client.item_unit_price'))->width('174px')->alignment(Alignment::End)->markAsRequired(),
                            TableColumn::make(__('client.item_subtotal'))->width('144px')->alignment(Alignment::End),
                        ])
                        ->addActionLabel(__('client.add_estimation_item'))
                        ->addActionAlignment(Alignment::Start)
                        ->schema([
                            TextInput::make('title')
                                ->label(__('client.item_title'))
                                ->placeholder(__('client.item_title'))
                                ->required()
                                ->maxLength(255),
                            TextInput::make('description')
                                ->label(__('admin.description'))
                                ->placeholder(__('client.optional_placeholder'))
                                ->maxLength(1000),
                            TextInput::make('quantity')
                                ->label(__('client.item_qty'))
                                ->numeric()
                                ->minValue(0.01)
                                ->default(1)
                                ->required()
                                ->live(onBlur: true)
                                ->extraInputAttributes(['class' => 'gv-num-input']),
                            TextInput::make('unit')
                                ->label(__('client.item_unit'))
                                ->maxLength(30)
                                ->placeholder(__('client.item_unit_placeholder')),
                            ResourceFields::money(
                                TextInput::make('unit_price')
                                    ->label(__('client.item_unit_price'))
                                    ->minValue(0)
                                    ->default(0)
                                    ->required()
                                    ->prefix(fn (Get $get): string => Money::prefix((string) ($get('../../currency') ?: $defaultCurrency)))
                                    ->live(onBlur: true),
                            ),
                            TextEntry::make('line_subtotal')
                                ->hiddenLabel()
                                ->alignEnd()
                                ->state(function (Get $get) use ($defaultCurrency): string {
                                    $currency = Money::normalizeCurrency((string) ($get('../../currency') ?: $defaultCurrency));
                                    $sub = Money::calculateSubtotal($get('quantity') ?? 1, Money::parseInput($get('unit_price') ?? 0));

                                    return Money::format($sub, $currency);
                                })
                                ->extraAttributes(['class' => 'gv-repeater-subtotal']),
                        ])
                        ->columnSpanFull(),
                    View::make('filament.admin.client-project-estimation-summary')
                        ->viewData(function (Get $get, ?ClientProject $record) use ($defaultCurrency, $defaultTaxMode): array {
                            $currency = Money::normalizeCurrency((string) ($get('currency') ?: $defaultCurrency));
                            $items = array_values(array_filter(
                                (array) ($get('items') ?? []),
                                fn (mixed $item): bool => is_array($item),
                            ));
                            $breakdown = Money::estimateBreakdown(
                                $items,
                                Money::parseInput($get('initial_amount') ?? 0),
                                Money::parseInput($get('discount_amount') ?? 0),
                                (float) ($get('tax_percent') ?? 0),
                                (string) ($get('tax_mode') ?: $defaultTaxMode),
                            );
                            $approvedAddendums = $record ? $record->approvedAddendumsTotal() : 0;

                            return [
                                'currency' => $currency,
                                'hasItems' => $items !== [],
                                'breakdown' => $breakdown,
                                'approvedAddendums' => $approvedAddendums,
                                'activeTotal' => max(0, $breakdown['initial_amount'] + $approvedAddendums),
                            ];
                        })
                        ->columnSpanFull(),
                ]) : null,

            $canViewInternalNotes() ? Section::make(__('client.internal_notes_section'))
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
                ]) : null,
        ])));
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->with(['buyerProfile.user', 'status', 'assignees']);

        return $query->forInternalUser(auth()->user());
    }

    public static function table(Table $table): Table
    {
        $zone = ResourceTable::zone();
        $dateTimeFormat = ResourceTable::dateTimeFormat();
        $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');
        $canViewAll = fn (): bool => (bool) auth()->user()?->can('client_projects.view_all');
        $canViewFinancials = fn (): bool => (bool) auth()->user()?->can('client_projects.view_financials');
        $icon = fn (Action $action) => $action->iconButton()->tooltip($action->getLabel());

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
                            ->orWhere('title', 'like', $like)
                            ->orWhereHas('buyerProfile', fn (Builder $b) => $b
                                ->where('company_name', 'like', $like)
                                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like))));
                    }),
                TextColumn::make('title')
                    ->label(__('client.project_title'))
                    ->weight(FontWeight::Medium)
                    ->wrap(),
                TextColumn::make('buyer_display')
                    ->label(__('client.buyer_label'))
                    ->state(fn (ClientProject $record): string => $record->buyerProfile?->display_name ?? '—')
                    ->color('gray')
                    ->wrap(),
                BadgeColumn::make('status.label')
                    ->label(__('admin.status'))
                    ->color(fn (ClientProject $record): string => $record->status?->color ?? 'gray'),
                TextColumn::make('active_total_amount')
                    ->label(__('client.project_value'))
                    ->state(fn (ClientProject $record): string => Money::format((int) $record->active_total_amount, $record->currency))
                    ->alignEnd()
                    ->sortable()
                    ->visible($canViewFinancials),
                BadgeColumn::make('assignees_display')
                    ->label(__('client.project_assignees'))
                    ->color('primary')
                    ->placeholder('—')
                    ->state(fn (ClientProject $record): array => $record->assignees
                        ->sortByDesc(fn (User $member): int => (int) ($member->pivot?->is_primary ?? false))
                        ->map(fn (User $member): string => $member->pivot?->is_primary
                            ? $member->name.' · '.__('client.lead_badge')
                            : $member->name)
                        ->values()
                        ->all()),
                TextColumn::make('estimated_end_date')
                    ->label(__('client.estimated_end_date'))
                    ->date($dateFormat)
                    ->placeholder('—')
                    ->sortable()
                    ->color('gray'),
                TextColumn::make('created_at')
                    ->label(__('admin.fields.created_at'))
                    ->dateTime($dateTimeFormat, $zone)
                    ->sortable()
                    ->color('gray'),
            ])
            ->filters([
                SelectFilter::make('client_project_status_id')
                    ->label(__('admin.status'))
                    ->options(fn (): array => ClientProjectStatus::query()->orderBy('sort_order')->get()->pluck('label', 'id')->all())
                    ->native(false),
                SelectFilter::make('buyer_profile_id')
                    ->label(__('client.buyer_label'))
                    ->options(fn (): array => self::accessibleBuyerOptions())
                    ->searchable()
                    ->native(false),
                SelectFilter::make('assignees')
                    ->label(__('client.pic_developer'))
                    ->options(fn (): array => BuyerProfileResource::internalStaffOptions())
                    ->searchable()
                    ->native(false)
                    ->visible($canViewAll)
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, string $userId) => $q->whereHas('assignees', fn (Builder $a) => $a->whereKey($userId)),
                    )),
                ResourceTable::dateRange('date', __('admin.date_range'), 'created_at'),
                TrashedFilter::make(),
            ])
            ->recordUrl(fn (ClientProject $record): ?string => $record->trashed() ? null : static::getUrl('view', ['record' => $record]))
            ->recordActions([
                $icon(ViewAction::make()->color('info'))
                    ->url(fn (ClientProject $record): string => static::getUrl('view', ['record' => $record]))
                    ->hidden(fn (ClientProject $record): bool => $record->trashed()),
                $icon(EditAction::make()->color('primary'))
                    ->hidden(fn (ClientProject $record): bool => $record->trashed() || ! static::canEdit($record)),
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
            'index' => ClientProjectHandlers\ListRecords::route('/'),
            'create' => ClientProjectHandlers\CreateRecord::route('/create'),
            'view' => ClientProjectHandlers\ViewRecord::route('/{record}'),
            'edit' => ClientProjectHandlers\EditRecord::route('/{record}/edit'),
        ];
    }

    /** @param  array<mixed>  $items */
    private static function hasFormItems(array $items): bool
    {
        foreach ($items as $item) {
            if (is_array($item)) {
                return true;
            }
        }

        return false;
    }
}
