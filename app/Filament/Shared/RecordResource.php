<?php

namespace App\Filament\Shared;

use App\Policies\RecordPolicy;
use Filament\Resources\Pages\ListRecords;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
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
            'NavigationItem' => Heroicon::OutlinedBars3,
            'ContactMessage' => Heroicon::OutlinedEnvelope,
            'ContactStatus' => Heroicon::OutlinedInboxStack,
            'ClientProject' => Heroicon::OutlinedBriefcase,
            'BuyerProfile' => Heroicon::OutlinedBuildingOffice2,
            'ClientInvitation' => Heroicon::OutlinedEnvelopeOpen,
            'ClientProjectStatus' => Heroicon::OutlinedFlag,
            'ClientPaymentStatus' => Heroicon::OutlinedBanknotes,
            'ClientPaymentTerm' => Heroicon::OutlinedReceiptPercent,
            'ClientProjectReview' => Heroicon::OutlinedStar,
            'PaymentGateway' => Heroicon::OutlinedCreditCard,
            'PublicationStatusTransition','ClientProjectStatusTransition' => Heroicon::OutlinedArrowsRightLeft,
            default => Heroicon::OutlinedCheckBadge,
        };
    }

    public static function getGloballySearchableAttributes(): array
    {
        return match (class_basename(static::getModel())) {
            'Post','Project' => ['translations.title'],
            'PostTranslation','ProjectTranslation','PageTranslation' => ['title'],
            'Category','Tag' => ['slug'],
            'Page','PublicationStatus','ProjectStatus','ContactStatus','ClientProjectStatus','ClientPaymentStatus' => ['code'],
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
        // Messages arrive through the public contact form only.
        if (class_basename(static::getModel()) === 'ContactMessage') {
            return false;
        }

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
            'buyers','client_invitations','client_projects','client_payments','client_reviews' => 'admin.client_projects',
            'taxonomy' => 'ui.taxonomy',
            'statuses' => 'ui.publishing',
            default => 'admin.management',
        });
    }

    public static function getNavigationSort(): ?int
    {
        return array_search(class_basename(static::getModel()), ['Post', 'Project', 'Page', 'NavigationItem', 'Media', 'ClientProject', 'BuyerProfile', 'ClientInvitation', 'ClientPaymentTerm', 'ClientProjectReview', 'Category', 'Tag', 'PublicationStatus', 'PublicationStatusTransition', 'ProjectStatus', 'ContactStatus', 'ClientProjectStatus', 'ClientProjectStatusTransition', 'ClientPaymentStatus', 'ContactMessage', 'User', 'Role', 'PaymentGateway'], true) ?: 0;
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
            // Every image field (upload, library pick, alt text) lives together in the Gambar card.
            $imageFields = ['cover_image', 'cover_media_id', 'cover_alt.id', 'cover_alt.en', 'gallery', 'gallery_media_ids', 'gallery_alt'];
            $media = array_filter($fields, fn ($field) => in_array($field->getName(), $imageFields, true));
            $main = array_filter($fields, fn ($field) => ! in_array($field->getName(), $imageFields, true));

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
        $table = ResourceTable::configure($table, static::class);

        // Messages are read in a detail modal; taxonomy is edited in a modal. Row clicks follow the same action.
        return match (class_basename(static::getModel())) {
            'ContactMessage' => $table->recordUrl(null)->recordAction('view'),
            'Category', 'Tag' => $table->recordUrl(null)->recordAction('edit'),
            default => $table,
        };
    }
}
