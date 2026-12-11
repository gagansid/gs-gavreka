<?php

namespace App\Filament\Shared;

use App\Models\Category;
use App\Models\ClientProjectStatus;
use App\Models\ClientProjectStatusTransition;
use App\Models\ContactMessage;
use App\Models\ContactStatus;
use App\Models\NavigationItem;
use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\User;
use App\Services\ActiveSessionManager;
use App\Services\SiteSettings;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Table definition per module: columns, search, filters, and row actions. Shared behaviour
 * (pagination, filter panel, labels) comes from AdminDefaults; see docs/ADMIN-UI-STANDARD.md.
 */
class ResourceTable
{
    /** @param class-string<RecordResource> $resource */
    public static function configure(Table $table, string $resource): Table
    {
        $name = class_basename($resource::getModel());

        return $table
            ->heading(view('filament.table-heading', ['icon' => $resource::getNavigationIcon(), 'label' => $resource::getPluralModelLabel()]))
            ->modifyQueryUsing(function (Builder $query) use ($name) {
                $query->with(self::eagerLoads($name));
                if (in_array($name, ['Post', 'Project'])) {
                    $query->withCount(['visits as unique_visitors' => fn ($q) => $q->select(DB::raw('count(distinct visitor_hash)'))->where('is_bot', false)]);
                }
            })
            ->columns(self::columns($name, $resource))
            ->filters(self::filters($name, $resource))
            ->recordActions(self::actions($name, $resource))
            ->defaultSort('updated_at', 'desc')
            ->emptyStateIcon($resource::getNavigationIcon());
    }

    public static function zone(): string
    {
        return app(SiteSettings::class)->get('timezone', 'Asia/Jakarta');
    }

    public static function dateTimeFormat(): string
    {
        $settings = app(SiteSettings::class);

        return $settings->get('date_format', 'd M Y').' '.$settings->get('time_format', 'H:i');
    }

    private static function eagerLoads(string $name): array
    {
        return match ($name) {
            'Post' => ['translations.publicationStatus', 'category', 'author'],
            'Project' => ['translations.publicationStatus', 'category', 'author', 'status'],
            'PostTranslation', 'ProjectTranslation' => ['publicationStatus', 'content.author'],
            'Page' => ['translations'],
            'PageTranslation' => ['page', 'publicationStatus'],
            'PublicationStatusTransition', 'ClientProjectStatusTransition' => ['fromStatus', 'toStatus'],
            'User' => ['roles'],
            'Media' => ['owner'],
            'Role' => [],
            default => [],
        };
    }

    /** Title shown for parent content: UI language first, then any available version. */
    public static function contentTitle(Model $record): string
    {
        $translations = $record->translations;

        return (string) ($translations->firstWhere('locale', app()->getLocale())?->title ?? $translations->first()?->title ?? '—');
    }

    /** One search box per table; each module searches the columns people actually look for. */
    private static function search(string $name): \Closure
    {
        return function (Builder $query, string $search) use ($name): Builder {
            $like = '%'.$search.'%';
            $label = fn (Builder $q) => $q->where('name->id', 'like', $like)->orWhere('name->en', 'like', $like);

            return $query->where(fn (Builder $q) => match ($name) {
                'Post', 'Project' => $q->whereHas('translations', fn (Builder $t) => $t->where('title', 'like', $like)->orWhere('slug', 'like', $like)),
                'PostTranslation', 'ProjectTranslation' => $q->where('title', 'like', $like)->orWhere('slug', 'like', $like)->orWhere('excerpt', 'like', $like),
                'Page' => $q->where('code', 'like', $like)->orWhereHas('translations', fn (Builder $t) => $t->where('title', 'like', $like)),
                'PageTranslation' => $q->where('title', 'like', $like)->orWhereHas('page', fn (Builder $p) => $p->where('code', 'like', $like)),
                'NavigationItem' => $q->where('label->id', 'like', $like)
                    ->orWhere('label->en', 'like', $like)
                    ->orWhere('route_name', 'like', $like)
                    ->orWhere('url', 'like', $like)
                    ->orWhere('location', 'like', $like)
                    ->orWhereHas('page', fn (Builder $p) => $p->where('code', 'like', $like)),
                'Category', 'Tag' => $label($q)->orWhere('slug', 'like', $like),
                'PublicationStatus', 'ProjectStatus', 'ContactStatus' => $label($q)->orWhere('code', 'like', $like)->orWhere('description', 'like', $like),
                'ClientProjectStatus' => $label($q)->orWhere('code', 'like', $like)->orWhere('description->id', 'like', $like)->orWhere('description->en', 'like', $like),
                'ClientPaymentStatus' => $label($q)->orWhere('code', 'like', $like),
                'PublicationStatusTransition' => $q->where('permission', 'like', $like)
                    ->orWhereHas('fromStatus', fn (Builder $s) => $label($s)->orWhere('code', 'like', $like))
                    ->orWhereHas('toStatus', fn (Builder $s) => $label($s)->orWhere('code', 'like', $like)),
                'ClientProjectStatusTransition' => $q->where('permission', 'like', $like)
                    ->orWhere('allowed_actor', 'like', $like)
                    ->orWhereHas('fromStatus', fn (Builder $s) => $label($s)->orWhere('code', 'like', $like))
                    ->orWhereHas('toStatus', fn (Builder $s) => $label($s)->orWhere('code', 'like', $like)),
                'User' => $q->where('name', 'like', $like)->orWhere('email', 'like', $like),
                'Role' => $q->where('name', 'like', $like),
                'Media' => $q->where('name', 'like', $like)->orWhere('alt', 'like', $like),
                'ContactMessage' => $q->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('subject', 'like', $like),
                default => $q->whereRaw('1 = 0'),
            });
        };
    }

    private static function columns(string $name, string $resource): array
    {
        $zone = self::zone();
        $format = self::dateTimeFormat();
        $primary = fn (string $field) => TextColumn::make($field)->label(__('admin.title'))->weight(FontWeight::Medium)->wrap()->searchable(query: self::search($name));
        // JSON {id,en} labels: show the UI-language label; search covers both languages.
        $label = fn () => $primary('label')->state(fn (Model $record) => $record->label);
        $status = fn (string $relation, string $heading) => BadgeColumn::make($relation.'.label')->label($heading)->color(fn (Model $record) => $record->{$relation}?->color ?? 'gray');
        $muted = fn (string $field, string $heading) => TextColumn::make($field)->label($heading)->color('gray')->placeholder('—');
        $locale = fn (string $field = 'locale') => BadgeColumn::make($field)->label(__('admin.language'))->color('primary')->badgeLabel(fn ($state) => strtoupper((string) $state));

        $columns = match ($name) {
            'Post', 'Project' => array_filter([
                $primary('title')->state(fn (Model $record) => self::contentTitle($record)),
                TextColumn::make('view_count')->label(__('analytics.total_views'))->numeric()->sortable()->tooltip(__('analytics.total_help')),
                TextColumn::make('unique_visitors')->label(__('analytics.unique'))->numeric()->sortable()->tooltip(__('analytics.unique_help'))->toggleable(isToggledHiddenByDefault: true),
                $muted('category_label', __('admin.category'))->state(fn (Model $record) => $record->category?->label),
                BadgeColumn::make('locales')->label(__('admin.language'))->color('primary')
                    ->state(fn (Model $record) => $record->translations->pluck('locale')->map(fn ($l) => strtoupper($l))->all()),
                BadgeColumn::make('publication')->label(__('admin.status'))
                    ->state(fn (Model $record) => $record->translations->map(fn ($t) => $t->publicationStatus?->label)->filter()->unique()->values()->all())
                    ->color(fn (Model $record, $state) => $record->translations->first(fn ($t) => $t->publicationStatus?->label === $state)?->publicationStatus?->color ?? 'gray'),
                $name === 'Project' ? $status('status', __('admin.project_status')) : null,
                $muted('author.name', __('admin.author')),
            ]),
            'PostTranslation', 'ProjectTranslation' => [
                $primary('title'),
                $muted('slug', __('admin.fields.slug'))->fontFamily('mono'),
                $locale(),
                $status('publicationStatus', __('admin.status')),
                TextColumn::make('scheduled_at')->label(__('admin.schedule'))->dateTime($format, $zone)->placeholder('—')->sortable(),
            ],
            'Page' => [
                $primary('code')->fontFamily('mono'),
                $muted('titles', __('admin.title'))->state(fn (Model $record) => $record->translations->pluck('title')->join(' · ')),
                BadgeColumn::make('locales')->label(__('admin.language'))->color('primary')
                    ->state(fn (Model $record) => $record->translations->pluck('locale')->map(fn ($l) => strtoupper($l))->all()),
            ],
            'PageTranslation' => [
                $primary('title'),
                $muted('slug', __('admin.fields.slug'))->fontFamily('mono'),
                $muted('page.code', __('admin.models.Page'))->fontFamily('mono'),
                $locale(),
                $status('publicationStatus', __('admin.status')),
            ],
            'NavigationItem' => [
                $primary('label_text')->label(__('navigation.label')),
                BadgeColumn::make('location')->label(__('navigation.location'))->color('primary')->badgeLabel(fn ($state) => __('navigation.locations.'.$state)),
                $muted('target', __('navigation.target'))->state(fn (Model $record) => match ($record->link_type) {
                    'route' => NavigationItem::routeLabel($record->route_name), 'page' => $record->page?->code ?? '—', default => $record->url,
                }),
                BadgeColumn::make('is_active')->label(__('admin.active'))->color(fn ($state) => $state ? 'success' : 'gray')->badgeLabel(fn ($state) => $state ? __('admin.yes') : __('admin.no')),
                TextColumn::make('sort_order')->label(__('admin.sort_order'))->numeric()->alignEnd()->sortable(),
            ],
            'Category' => [
                $label(),
                $muted('slug', __('admin.fields.slug'))->fontFamily('mono'),
                BadgeColumn::make('type')->label(__('admin.category_type'))->color('gray')->badgeLabel(fn ($state) => __('admin.type_'.$state)),
            ],
            'Tag' => [$label(), $muted('slug', __('admin.fields.slug'))->fontFamily('mono')],
            'PublicationStatus', 'ProjectStatus', 'ContactStatus', 'ClientPaymentStatus' => [
                $label(),
                TextColumn::make('code')->label(__('admin.code'))->fontFamily('mono')->color('gray')->sortable(),
                BadgeColumn::make('color')->label(__('admin.color'))->color(fn ($state) => $state)->badgeLabel(fn ($state, Model $record) => $record->label),
                BadgeColumn::make('is_active')->label(__('admin.active'))->color(fn ($state) => $state ? 'success' : 'gray')->badgeLabel(fn ($state) => $state ? __('admin.yes') : __('admin.no')),
                TextColumn::make('sort_order')->label(__('admin.sort_order'))->numeric()->alignEnd()->sortable(),
            ],
            'ClientProjectStatus' => [
                $label(),
                TextColumn::make('code')->label(__('admin.code'))->fontFamily('mono')->color('gray')->sortable(),
                BadgeColumn::make('color')->label(__('admin.color'))->color(fn ($state) => $state)->badgeLabel(fn ($state, Model $record) => $record->label),
                BadgeColumn::make('is_visible_to_buyer')->label(__('fields.is_visible_to_buyer'))->color(fn ($state) => $state ? 'info' : 'gray')->badgeLabel(fn ($state) => $state ? __('admin.yes') : __('admin.no')),
                BadgeColumn::make('is_active')->label(__('admin.active'))->color(fn ($state) => $state ? 'success' : 'gray')->badgeLabel(fn ($state) => $state ? __('admin.yes') : __('admin.no')),
                TextColumn::make('sort_order')->label(__('admin.sort_order'))->numeric()->alignEnd()->sortable(),
            ],
            'PublicationStatusTransition' => [
                $primary('from')->label(__('admin.from_status'))->state(fn (Model $record) => $record->fromStatus?->label),
                TextColumn::make('to')->label(__('admin.to_status'))->state(fn (Model $record) => $record->toStatus?->label),
                TextColumn::make('permission')->label(__('admin.permission'))->fontFamily('mono')->color('gray'),
            ],
            'ClientProjectStatusTransition' => [
                $primary('from')->label(__('admin.from_status'))->state(fn (Model $record) => $record->fromStatus?->label),
                TextColumn::make('to')->label(__('admin.to_status'))->state(fn (Model $record) => $record->toStatus?->label),
                BadgeColumn::make('allowed_actor')->label(__('fields.allowed_actor'))
                    ->color(fn ($state) => match ($state) {
                        'buyer' => 'info', 'both' => 'success', default => 'primary',
                    })
                    ->badgeLabel(fn ($state) => __('fields.actors.'.$state)),
                TextColumn::make('permission')->label(__('admin.permission'))->fontFamily('mono')->color('gray'),
            ],
            'User' => [
                $primary('name'),
                $muted('email', __('admin.email_address')),
                BadgeColumn::make('roles.name')->label(__('admin.roles'))->color('primary'),
                $locale(),
                BadgeColumn::make('is_active')->label(__('admin.active'))->color(fn ($state) => $state ? 'success' : 'gray')->badgeLabel(fn ($state) => $state ? __('admin.yes') : __('admin.no')),
            ],
            'Role' => [
                $primary('name'),
                TextColumn::make('permissions_count')->label(__('admin.permissions'))->counts('permissions')->numeric()->alignEnd(),
                TextColumn::make('users_count')->label(__('admin.models.User'))->counts('users')->numeric()->alignEnd(),
            ],
            'Media' => [
                ImageColumn::make('path')->label('')->disk('public')->imageSize(32)->square()->extraImgAttributes(['alt' => '', 'loading' => 'lazy']),
                $primary('name'),
                $muted('alt', __('admin.alt'))->limit(60),
                TextColumn::make('owner.name')->label(__('fields.owner'))->color('gray'),
            ],
            'ContactMessage' => [
                BadgeColumn::make('status.label')->label(__('editor.contact_status'))->color(fn (Model $record) => $record->status?->color ?? 'gray'),
                TextColumn::make('assignee.name')->label(__('editor.assignee'))->placeholder('—'),
                $primary('subject'),
                $muted('name', __('admin.sender'))->state(fn (Model $record) => $record->name.' · '.$record->email),
                BadgeColumn::make('read_state')->label(__('admin.read_state'))->state(fn (Model $record) => $record->read_at ? 'read' : 'unread')
                    ->color(fn ($state) => $state === 'read' ? 'gray' : 'info')->badgeLabel(fn ($state) => __('admin.'.$state)),
                TextColumn::make('created_at')->label(__('admin.received'))->dateTime($format, $zone)->sortable(),
            ],
            default => [$primary('id')],
        };

        $columns[] = TextColumn::make('updated_at')->label(__('admin.updated'))->since($zone)
            ->dateTimeTooltip($format, $zone)->sortable()->color('gray');

        return array_values($columns);
    }

    private static function filters(string $name, string $resource): array
    {
        $prefix = $resource::prefix();
        $canViewAll = fn () => (bool) auth()->user()?->can($prefix.'.view_all');
        $select = fn (string $field, string $label) => SelectFilter::make($field)->label($label)->native(false);
        $statuses = fn () => PublicationStatus::orderBy('sort_order')->get()->pluck('label', 'id');
        $locales = config('gavreka.locales');
        $filters = [];

        if (in_array($name, ['Post', 'Project'], true)) {
            $filters[] = $select('publication_status', __('admin.status'))->options($statuses)
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $id) => $q->whereHas('translations', fn ($t) => $t->where('publication_status_id', $id))));
            $filters[] = $select('locale', __('admin.language'))->options($locales)
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $locale) => $q->whereHas('translations', fn ($t) => $t->where('locale', $locale))));
            $filters[] = $select('category_id', __('admin.category'))
                ->options(fn () => Category::where('type', strtolower($name))->get()->pluck('label', 'id'));
            if ($name === 'Project') {
                $filters[] = $select('project_status_id', __('admin.project_status'))->options(fn () => ProjectStatus::orderBy('sort_order')->get()->pluck('label', 'id'));
            }
            // Author/member filters only narrow data the user may already see in full (restricted strictly to internal staff).
            $filters[] = $select('author_id', __('admin.author'))->options(fn () => User::query()->internalStaff()->orderBy('name')->pluck('name', 'id'))->searchable()->visible($canViewAll);
            if ($name === 'Project') {
                $filters[] = $select('members', __('admin.members'))->relationship('members', 'name', modifyQueryUsing: fn (Builder $q) => $q->internalStaff())->searchable()->visible($canViewAll);
            }
        }
        if (in_array($name, ['PostTranslation', 'ProjectTranslation'], true)) {
            $filters[] = $select('publication_status_id', __('admin.status'))->options($statuses);
            $filters[] = $select('locale', __('admin.language'))->options($locales);
            $filters[] = $select('author', __('admin.author'))->options(fn () => User::query()->internalStaff()->orderBy('name')->pluck('name', 'id'))->searchable()->visible($canViewAll)
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $id) => $q->whereHas('content', fn ($c) => $c->where('author_id', $id))));
        }
        if ($name === 'PageTranslation') {
            $filters[] = $select('publication_status_id', __('admin.status'))->options($statuses);
            $filters[] = $select('locale', __('admin.language'))->options($locales);
        }
        if ($name === 'NavigationItem') {
            $filters[] = $select('location', __('navigation.location'))->options(collect(NavigationItem::LOCATIONS)->mapWithKeys(fn ($l) => [$l => __('navigation.locations.'.$l)]));
        }
        if ($name === 'Category') {
            $filters[] = $select('type', __('admin.category_type'))->options(['post' => __('admin.type_post'), 'project' => __('admin.type_project')]);
        }
        if (in_array($name, ['PublicationStatus', 'ProjectStatus', 'ContactStatus', 'ClientProjectStatus', 'ClientPaymentStatus', 'User'], true)) {
            $filters[] = TernaryFilter::make('is_active')->label(__('admin.active'))->placeholder(__('admin.all'))->trueLabel(__('admin.yes'))->falseLabel(__('admin.no'))->native(false);
        }
        if ($name === 'ClientProjectStatus') {
            $filters[] = TernaryFilter::make('is_visible_to_buyer')->label(__('fields.is_visible_to_buyer'))->placeholder(__('admin.all'))->trueLabel(__('admin.yes'))->falseLabel(__('admin.no'))->native(false);
        }
        if ($name === 'PublicationStatusTransition') {
            $filters[] = $select('from_status_id', __('admin.from_status'))->options($statuses);
            $filters[] = $select('to_status_id', __('admin.to_status'))->options($statuses);
        }
        if ($name === 'ClientProjectStatusTransition') {
            $clientStatuses = fn () => ClientProjectStatus::orderBy('sort_order')->get()->pluck('label', 'id');
            $filters[] = $select('from_status_id', __('admin.from_status'))->options($clientStatuses);
            $filters[] = $select('to_status_id', __('admin.to_status'))->options($clientStatuses);
            $filters[] = $select('allowed_actor', __('fields.allowed_actor'))->options(collect(ClientProjectStatusTransition::ACTORS)->mapWithKeys(fn ($a) => [$a => __('fields.actors.'.$a)]));
        }
        if ($name === 'User') {
            $filters[] = $select('account_type', __('client.account_type'))
                ->options([
                    'internal' => __('client.account_type_internal'),
                    'buyer' => __('client.account_type_buyer'),
                ])
                ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                    'buyer' => $query->whereHas('roles', fn (Builder $r) => $r->where('name', 'Buyer')),
                    'internal' => $query->whereDoesntHave('roles', fn (Builder $r) => $r->where('name', 'Buyer')),
                    default => $query,
                });
            $filters[] = $select('roles', __('admin.roles'))->relationship('roles', 'name')->preload();
            $filters[] = $select('locale', __('admin.language'))->options($locales);
        }
        if ($name === 'Media') {
            $filters[] = $select('owner_id', __('fields.owner'))->options(fn () => User::query()->internalStaff()->orderBy('name')->pluck('name', 'id'))->searchable()->visible($canViewAll);
        }
        if ($name === 'ContactMessage') {
            $filters[] = SelectFilter::make('contact_status_id')->label(__('editor.contact_status'))->options(fn () => ContactStatus::orderBy('sort_order')->get()->pluck('label', 'id'));
            $filters[] = TernaryFilter::make('read_at')->label(__('admin.read_state'))->nullable()->placeholder(__('admin.all'))
                ->trueLabel(__('admin.read'))->falseLabel(__('admin.unread'))->native(false);
        }

        $filters[] = self::dateRange('date', __('admin.date_range'), $name === 'ContactMessage' ? 'created_at' : 'updated_at');
        $filters[] = TrashedFilter::make();

        return $filters;
    }

    /** Date range filter with removable chips; dates are entered in the site timezone and compared in UTC. */
    public static function dateRange(string $name, string $label, string $column): BaseFilter
    {
        $zone = self::zone();
        $display = app(SiteSettings::class)->get('date_format', 'd M Y');

        return Filter::make($name)->columnSpan(['default' => 1, 'md' => 2])->columns(['default' => 1, 'sm' => 2])
            ->schema([
                DatePicker::make('from')->label($label.' — '.mb_strtolower(__('admin.from')))->displayFormat($display),
                DatePicker::make('until')->label($label.' — '.mb_strtolower(__('admin.until')))->displayFormat($display)->afterOrEqual('from'),
            ])
            ->query(fn (Builder $query, array $data) => $query
                ->when($data['from'] ?? null, fn ($q, $date) => $q->where($column, '>=', Carbon::parse($date, $zone)->startOfDay()->utc()))
                ->when($data['until'] ?? null, fn ($q, $date) => $q->where($column, '<=', Carbon::parse($date, $zone)->endOfDay()->utc())))
            ->indicateUsing(function (array $data) use ($label, $display): array {
                $chips = [];
                foreach (['from', 'until'] as $key) {
                    if ($data[$key] ?? null) {
                        $chips[] = Indicator::make($label.' '.mb_strtolower(__('admin.'.$key)).' '.Carbon::parse($data[$key])->translatedFormat($display))->removeField($key);
                    }
                }

                return $chips;
            });
    }

    private static function actions(string $name, string $resource): array
    {
        $icon = fn (Action $action) => $action->iconButton()->tooltip($action->getLabel());

        if ($name === 'ContactMessage') {
            $actions = [
                $icon(EditAction::make('followUp')->label(__('editor.follow_up'))->color('primary'))->url(fn ($record) => $resource::getUrl('edit', ['record' => $record]))->visible(fn ($record) => $resource::canEdit($record)),
                $icon(ViewAction::make()->color('info'))
                    ->modalHeading(fn (ContactMessage $record) => $record->subject)
                    ->schema([Grid::make(2)->schema([
                        TextEntry::make('name')->label(__('admin.sender'))->state(fn (ContactMessage $record) => $record->name.' <'.$record->email.'>'),
                        TextEntry::make('created_at')->label(__('admin.received'))->dateTime(self::dateTimeFormat(), self::zone()),
                        TextEntry::make('message')->label(__('admin.message'))->columnSpanFull(),
                    ])])
                    // Detail modal: "Tutup" on the end edge. Filament's end alignment reverses DOM order,
                    // so the list is written end-first: [Tutup, Tandai dibaca] renders as "Tandai dibaca · Tutup".
                    ->modalFooterActions(fn (ViewAction $action, ContactMessage $record) => array_values(array_filter([
                        $action->getModalCancelAction(),
                        $record->read_at === null && $resource::canEdit($record)
                            ? Action::make('markRead')->label(__('admin.mark_read'))->icon(Heroicon::OutlinedCheck)->color('gray')
                                ->action(fn () => $record->update(['read_at' => now()]))->cancelParentActions()
                            : null,
                    ]))),
            ];
        } else {
            // Trashed rows offer Pulihkan / Hapus permanen only; editing happens after restore.
            $actions = [$icon(EditAction::make()->color('primary'))->hidden(fn (Model $record) => method_exists($record, 'trashed') && $record->trashed())];
        }

        $moreActions = [ForceDeleteAction::make()];
        if ($name === 'User') {
            array_unshift($moreActions, self::revokeUserSessionsAction());
        }

        return array_merge($actions, [
            $icon(DeleteAction::make()->color('danger')),
            $icon(RestoreAction::make()->color('success')),
            ActionGroup::make($moreActions)
                ->icon(Heroicon::OutlinedEllipsisHorizontal)->iconButton()->color('gray')
                ->label(__('ui.more_actions'))->tooltip(__('ui.more_actions')),
        ]);
    }

    private static function revokeUserSessionsAction(): Action
    {
        $canRevoke = static function (Model $record): bool {
            $actor = auth()->user();

            return $actor instanceof User
                && $record instanceof User
                && ! $record->trashed()
                && ! $actor->is($record)
                && $actor->can('users.update')
                && RoleAssignments::canManageUser($actor, $record);
        };

        return Action::make('revokeUserSessions')
            ->label(__('security.admin_revoke_sessions'))
            ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
            ->color('danger')
            ->visible($canRevoke)
            ->authorize($canRevoke)
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => __('security.admin_revoke_sessions_heading', ['name' => $record->name]))
            ->modalDescription(__('security.admin_revoke_sessions_desc'))
            ->modalSubmitActionLabel(__('security.admin_revoke_sessions'))
            ->action(function (User $record): void {
                /** @var User $actor */
                $actor = auth()->user();
                $count = app(ActiveSessionManager::class)->revokeAllForUserByAdmin($actor, $record);

                Notification::make()
                    ->success()
                    ->title(__('security.admin_sessions_revoked_notice', ['count' => $count]))
                    ->send();
            });
    }
}
