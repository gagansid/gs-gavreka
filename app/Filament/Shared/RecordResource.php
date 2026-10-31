<?php

namespace App\Filament\Shared;

use App\Models\Category;
use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\User;
use App\Policies\RecordPolicy;
use App\Services\SiteSettings;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Pages\ListRecords;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class RecordResource extends Resource
{
    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return match (class_basename(static::getModel())) {
            'Post','PostTranslation' => Heroicon::OutlinedDocumentText,
            'Project','ProjectTranslation' => Heroicon::OutlinedCube,
            'Category' => Heroicon::OutlinedTag,
            'Tag' => Heroicon::OutlinedHashtag,
            'User' => Heroicon::OutlinedUsers,
            'Role' => Heroicon::OutlinedShieldCheck,
            'Media' => Heroicon::OutlinedPhoto,
            'Page','PageTranslation' => Heroicon::OutlinedRectangleStack,
            'ContactMessage' => Heroicon::OutlinedEnvelope,
            'PublicationStatusTransition' => Heroicon::OutlinedArrowsRightLeft,
            default => Heroicon::OutlinedCheckBadge,
        };
    }

    public static function getGloballySearchableAttributes(): array
    {
        return match (class_basename(static::getModel())) {
            'Post','Project' => ['translations.title'],
            'PostTranslation','ProjectTranslation','PageTranslation' => ['title'],
            'Category','Tag' => ['slug'],
            'Page','PublicationStatus','ProjectStatus' => ['code'],
            'User' => ['name', 'email'],
            'Role' => ['name'],
            default => [],
        };
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return static::getEloquentQuery()->withoutTrashed();
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return (string) ($record->title ?? $record->label ?? (in_array(class_basename($record), ['Post', 'Project']) ? $record->translations->first()?->title : null) ?? $record->name ?? $record->code ?? $record->id);
    }

    public static function prefix(): string
    {
        return RecordPolicy::prefix(static::getModel());
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can(static::prefix().'.view') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can(static::prefix().'.create') ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->can('update', $record) ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->can('delete', $record) ?? false;
    }

    public static function canRestore(Model $record): bool
    {
        return auth()->user()?->can('restore', $record) ?? false;
    }

    public static function canForceDelete(Model $record): bool
    {
        return auth()->user()?->can('forceDelete', $record) ?? false;
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __(match (static::prefix()) {
            'posts','projects','pages','media' => 'admin.content',
            'taxonomy' => 'ui.taxonomy',
            'statuses' => 'ui.publishing',
            default => 'admin.management',
        });
    }

    public static function getNavigationSort(): ?int
    {
        return array_search(class_basename(static::getModel()), ['Post', 'Project', 'Page', 'Media', 'Category', 'Tag', 'PublicationStatus', 'PublicationStatusTransition', 'ProjectStatus', 'ContactMessage', 'User', 'Role'], true) ?: 0;
    }

    public static function getModelLabel(): string
    {
        return __('admin.models.'.class_basename(static::getModel()));
    }

    public static function getPluralModelLabel(): string
    {
        return static::getModelLabel();
    }

    public static function form(Schema $schema): Schema
    {
        $fields = ResourceFields::for(static::getModel());
        if (in_array(class_basename(static::getModel()), ['Tag', 'Category']) && $schema->getLivewire() instanceof ListRecords) {
            return $schema->columns(2)->components($fields);
        }
        if (in_array(class_basename(static::getModel()), ['Post', 'Project'])) {
            $media = array_filter($fields, fn ($field) => in_array($field->getName(), ['cover_image', 'gallery']));
            $main = array_filter($fields, fn ($field) => ! in_array($field->getName(), ['cover_image', 'gallery']));

            return $schema->columns(['default' => 1, 'xl' => 3])->components([
                Section::make(__('ui.information'))->icon(static::getNavigationIcon())->schema(array_values($main))->columns(2)->columnSpan(['default' => 1, 'xl' => 2]),
                Section::make(__('admin.image'))->icon('heroicon-o-photo')->schema(array_values($media))->columnSpan(1),
            ]);
        }

        return $schema->components([Section::make(__('ui.information'))->icon(static::getNavigationIcon())->schema($fields)->columns(2)->columnSpanFull()]);
    }

    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
        $user = auth()->user();
        $prefix = static::prefix();
        if (! $user || ! static::canViewAny()) {
            return $q->whereRaw('1=0');
        }
        if (! $user->can($prefix.'.view_all')) {
            $class = class_basename(static::getModel());
            if (in_array($class, ['Post', 'Project'])) {
                $q->where(fn ($x) => $x->where('author_id', $user->id)->when($class === 'Project', fn ($x) => $x->orWhereHas('members', fn ($m) => $m->whereKey($user->id))));
            } elseif (in_array($class, ['PostTranslation', 'ProjectTranslation'])) {
                $q->whereHas('content', fn ($x) => $x->where('author_id', $user->id)->when($class === 'ProjectTranslation', fn ($x) => $x->orWhereHas('members', fn ($m) => $m->whereKey($user->id))));
            } elseif ($class === 'Media') {
                $q->where('owner_id', $user->id);
            }
        }

        return $q;
    }

    public static function table(Table $table): Table
    {
        $name = class_basename(static::getModel());
        $field = match ($name) {
            'Post','Project' => 'translations.title','PostTranslation','ProjectTranslation','PageTranslation' => 'title','PublicationStatus','ProjectStatus' => 'name.'.app()->getLocale(),'Category','Tag' => 'name.'.app()->getLocale(),'Page' => 'code','PublicationStatusTransition' => 'fromStatus.code','ContactMessage' => 'subject',default => 'name'
        };
        $column = TextColumn::make($field)->label(__('admin.title'))->limit(65);
        // JSON label columns are displayed but searched using their stable codes/slugs.
        if (in_array($name, ['Post', 'Project'])) {
            $column->searchable();
        }
        if (! str_contains($field, '.')) {
            $column->searchable()->sortable();
        }
        if (in_array($name, ['Category', 'Tag', 'PublicationStatus', 'ProjectStatus'])) {
            $column->searchable(query: fn ($query, $search) => $query->where(fn ($q) => $q->where('name->id', 'like', "%{$search}%")->orWhere('name->en', 'like', "%{$search}%")->orWhere(in_array($name, ['Category', 'Tag']) ? 'slug' : 'code', 'like', "%{$search}%")));
        }
        $columns = [$column];
        if (in_array($name, ['PostTranslation', 'ProjectTranslation'])) {
            $columns[] = BadgeColumn::make('locale')->label(__('admin.language'))->color('primary');
            $columns[] = BadgeColumn::make('publicationStatus.label')->label(__('admin.status'))->color(fn ($record) => $record->publicationStatus?->color ?? 'gray');
            $columns[] = TextColumn::make('scheduled_at')->label(__('admin.schedule'))->dateTime('d M Y H:i', app(SiteSettings::class)->get('timezone', 'Asia/Jakarta'));
        }
        if ($name === 'PublicationStatusTransition') {
            $columns[] = TextColumn::make('toStatus.code')->label(__('admin.to_status'));
        }
        if (in_array($name, ['Post', 'Project'])) {
            $columns[] = TextColumn::make('author.name')->label(__('admin.author'));
        }
        $columns[] = TextColumn::make('updated_at')->label(__('admin.updated'))->since()->sortable();

        $filters = [TrashedFilter::make()->native(false)];
        $select = fn ($field, $label) => SelectFilter::make($field)->label($label)->native(false);
        if ($name === 'Category') {
            $filters[] = $select('type', __('admin.category'))->options(['post' => __('admin.models.Post'), 'project' => __('admin.models.Project')]);
        }
        if (in_array($name, ['User', 'PublicationStatus', 'ProjectStatus'])) {
            $filters[] = TernaryFilter::make('is_active')->label(__('admin.active'))->native(false);
        }
        if ($name === 'User') {
            $filters[] = $select('roles', __('admin.roles'))->relationship('roles', 'name');
        }
        if (in_array($name, ['PostTranslation', 'ProjectTranslation'])) {
            $filters[] = $select('locale', __('admin.language'))->options(config('gavreka.locales'));
            $filters[] = $select('publication_status_id', __('admin.status'))->options(fn () => PublicationStatus::get()->pluck('label', 'id'));
        }
        if (in_array($name, ['Post', 'Project'])) {
            $filters[] = $select('category_id', __('admin.category'))->options(fn () => Category::where('type', strtolower($name))->get()->pluck('label', 'id'));
            if (auth()->user()?->can(static::prefix().'.view_all')) {
                $filters[] = $select('author_id', __('admin.author'))->options(fn () => User::where('is_active', true)->pluck('name', 'id'))->searchable();
            }
            if ($name === 'Project') {
                $filters[] = $select('project_status_id', __('admin.project_status'))->options(fn () => ProjectStatus::get()->pluck('label', 'id'));
            }
        }
        if ($name === 'User') {
            $filters[] = $select('locale', __('admin.language'))->options(config('gavreka.locales'));
        }
        if ($name === 'ContactMessage') {
            $filters[] = TernaryFilter::make('read_at')->label(__('admin.read_at'))->nullable()->native(false);
        }
        if ($name === 'Project') {
            $filters[] = $select('members', __('admin.members'))->relationship('members', 'name')->searchable();
        }
        $filters[] = Filter::make('date')->columnSpanFull()->columns(2)->schema([
            DatePicker::make('from')->label(__('admin.from')),
            DatePicker::make('until')->label(__('admin.until'))->afterOrEqual('from'),
        ])->query(fn ($query, $data) => $query->when($data['from'] ?? null, fn ($q, $date) => $q->whereDate('updated_at', '>=', $date))->when($data['until'] ?? null, fn ($q, $date) => $q->whereDate('updated_at', '<=', $date)));

        return $table->heading(view('filament.table-heading', ['icon' => static::getNavigationIcon(), 'label' => static::getPluralModelLabel()]))->columns($columns)->defaultSort('updated_at', 'desc')->filters($filters)
            ->recordActions([Action::make('languages')->label(__('admin.translations'))->icon(Heroicon::OutlinedLanguage)->iconButton()->tooltip(__('admin.translations'))->color('gray')->visible(in_array($name, ['Post', 'Project']))->url(function ($record) use ($name) {
                $resource = 'App\\Filament\\Resources\\'.$name.'TranslationResource';

                return in_array($name, ['Post', 'Project']) ? $resource::getUrl('index') : null;
            }), EditAction::make()->iconButton()->color('gray')->tooltip(__('filament-actions::edit.single.label')), ActionGroup::make([DeleteAction::make(), RestoreAction::make(), ForceDeleteAction::make()->requiresConfirmation()])->icon(Heroicon::OutlinedEllipsisHorizontal)->iconButton()->tooltip(__('ui.more_actions'))])->paginated([5, 10, 25, 50, 100])->defaultPaginationPageOption(10);
    }
}
