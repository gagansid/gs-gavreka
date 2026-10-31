<?php

namespace App\Filament\Shared;

use App\Policies\RecordPolicy;
use App\Services\SiteSettings;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class RecordResource extends Resource
{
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
        return __(in_array(static::prefix(), ['posts', 'projects', 'media', 'pages']) ? 'admin.content' : (in_array(static::prefix(), ['taxonomy', 'statuses']) ? 'admin.master' : 'admin.management'));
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
        return $schema->components(ResourceFields::for(static::getModel()));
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
        if (! str_contains($field, '.')) {
            $column->searchable()->sortable();
        }
        $columns = [$column];
        if (in_array($name, ['PostTranslation', 'ProjectTranslation'])) {
            $columns[] = TextColumn::make('locale')->label(__('admin.language'))->badge();
            $columns[] = TextColumn::make('publicationStatus.label')->label(__('admin.status'))->badge()->color(fn ($record) => $record->publicationStatus?->color ?? 'gray');
            $columns[] = TextColumn::make('scheduled_at')->label(__('admin.schedule'))->dateTime('d M Y H:i', app(SiteSettings::class)->get('timezone', 'Asia/Jakarta'));
        }
        if ($name === 'PublicationStatusTransition') {
            $columns[] = TextColumn::make('toStatus.code')->label(__('admin.to_status'));
        }
        if (in_array($name, ['Post', 'Project'])) {
            $columns[] = TextColumn::make('author.name')->label(__('admin.author'));
        }
        $columns[] = TextColumn::make('updated_at')->label(__('admin.updated'))->since()->sortable();

        return $table->columns($columns)->defaultSort('updated_at', 'desc')->filters([TrashedFilter::make()])
            ->recordActions([Action::make('languages')->label(__('admin.translations'))->visible(in_array($name, ['Post', 'Project']))->url(function ($record) use ($name) {
                $resource = 'App\\Filament\\Resources\\'.$name.'TranslationResource';

                return in_array($name, ['Post', 'Project']) ? $resource::getUrl('index') : null;
            }), EditAction::make(), DeleteAction::make(), RestoreAction::make(), ForceDeleteAction::make()->requiresConfirmation()])->paginated([10, 25, 50])->defaultPaginationPageOption(10);
    }
}
