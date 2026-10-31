<?php

namespace App\Filament\Shared;

use App\Models\Category;
use App\Models\Permission;
use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\User;
use App\Services\SiteSettings;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;

class ResourceFields
{
    public static function image(string $key = 'cover_image')
    {
        return FileUpload::make($key)->label(match ($key) {
            'gallery' => 'Galeri / Gallery','logo' => 'Logo','favicon' => 'Favicon','avatar' => 'Avatar','share_image' => 'Gambar berbagi / Social image',default => __('admin.image')
        })->image()->disk('public')->directory('images')->visibility('public')->acceptedFileTypes(app(SiteSettings::class)->get('media_types', ['image/jpeg', 'image/png', 'image/webp']))->imageResizeMode('contain')->imageResizeTargetWidth((string) app(SiteSettings::class)->get('image_max_dimension', 1920))->imageResizeTargetHeight((string) app(SiteSettings::class)->get('image_max_dimension', 1920))->imageResizeUpscale(false)->maxSize((int) app(SiteSettings::class)->get('upload_max_kb', 5120));
    }

    public static function labelFields(): array
    {
        return [TextInput::make('name.id')->label('Nama (Indonesia)')->required()->maxLength(150), TextInput::make('name.en')->label('Name (English)')->required()->maxLength(150)];
    }

    public static function for(string $class): array
    {
        $name = class_basename($class);
        $title = fn ($key = 'title') => TextInput::make($key)->label(__('admin.title'))->required()->maxLength(255);
        $slug = fn () => TextInput::make('slug')->required()->maxLength(180)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule, Get $get) => $rule->where(in_array($name, ['PostTranslation', 'ProjectTranslation']) ? 'locale' : 'type', $get(in_array($name, ['PostTranslation', 'ProjectTranslation']) ? 'locale' : 'type')));
        $locale = fn () => Select::make('locale')->label(__('admin.language'))->options(config('gavreka.locales'))->default('id')->required()->live();
        $body = fn () => MarkdownEditor::make('body')->label(__('admin.body'))->columnSpanFull()->fileAttachmentsDisk('public')->fileAttachmentsDirectory('attachments')->fileAttachmentsAcceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->fileAttachmentsMaxSize((int) app(SiteSettings::class)->get('upload_max_kb', 5120));
        $owner = fn () => Select::make('author_id')->label(__('admin.author'))->options(fn () => User::where('is_active', true)->pluck('name', 'id'))->default(fn () => auth()->id())->required()->searchable()->disabled(fn () => ! auth()->user()->can('users.update'))->dehydrated();
        $category = fn ($type) => Select::make('category_id')->label(__('admin.category'))->options(fn () => Category::where('type', $type)->get()->pluck('label', 'id'))->searchable();
        if (in_array($name, ['Post', 'Project'])) {
            $fields = [$owner(), $category(strtolower($name)), self::image(), Select::make('tags')->label(__('admin.tags'))->relationship('tags', 'slug')->getOptionLabelFromRecordUsing(fn ($record) => $record->label)->multiple()->preload()->searchable()];
            if ($name === 'Project') {
                $fields = array_merge($fields, [Select::make('project_status_id')->label(__('admin.project_status'))->options(fn () => ProjectStatus::where('is_active', true)->get()->pluck('label', 'id'))->default(fn () => ProjectStatus::where('code', 'in_development')->value('id'))->required(), TextInput::make('demo_url')->url()->rules(['url:http,https'])->maxLength(255), TextInput::make('repository_url')->url()->rules(['url:http,https'])->maxLength(255), self::image('gallery')->multiple()->maxFiles(8), TagsInput::make('technologies')->label(__('admin.technologies')), Select::make('members')->label(__('admin.members'))->relationship('members', 'name')->multiple()->preload()->searchable()]);
            }
            $translation = self::for($class.'Translation');
            array_shift($translation);
            foreach ($translation as $field) {
                if ($field->getName() === 'locale') {
                    $field->distinct()->disableOptionsWhenSelectedInSiblingRepeaterItems();
                }
            }
            $fields[] = Repeater::make('translations')->label(__('admin.translations'))->relationship()->schema($translation)->columns(2)->defaultItems(1)->minItems(1)->maxItems(2)->addActionLabel(__('admin.add_translation'))->columnSpanFull();

            return $fields;
        }
        if (in_array($name, ['PostTranslation', 'ProjectTranslation'])) {
            $type = $name === 'PostTranslation' ? 'Post' : 'Project';
            $resource = 'App\\Filament\\Resources\\'.$type.'Resource';

            return [Select::make(strtolower($type).'_id')->label(__('admin.parent'))->options(fn () => $resource::getEloquentQuery()->withoutTrashed()->get()->mapWithKeys(fn ($r) => [$r->id => ($r->translations->first()?->title ?? $r->id)]))->required()->searchable()->disabledOn('edit')->dehydrated(fn ($operation) => $operation === 'create'), $locale(), $title(), $slug(), Textarea::make('excerpt')->label(__('admin.excerpt'))->maxLength(1000)->columnSpanFull(), $body(), Select::make('publication_status_id')->label(__('admin.status'))->options(fn () => PublicationStatus::where('is_active', true)->orderBy('sort_order')->get()->pluck('label', 'id'))->default(fn () => PublicationStatus::where('code', 'draft')->value('id'))->required()->live(), DateTimePicker::make('scheduled_at')->label(__('admin.schedule'))->timezone(app(SiteSettings::class)->get('timezone', 'Asia/Jakarta'))->seconds(false)->helperText(app(SiteSettings::class)->get('timezone', 'Asia/Jakarta'))->visible(fn (Get $get) => $get('publication_status_id') === PublicationStatus::where('code', 'scheduled')->value('id'))->required(fn (Get $get) => $get('publication_status_id') === PublicationStatus::where('code', 'scheduled')->value('id')), Textarea::make('review_notes')->label(__('admin.review_notes'))->disabled(fn () => ! auth()->user()->can('publication.review'))->dehydrated(fn () => auth()->user()->can('publication.review'))->columnSpanFull(), TextInput::make('seo_title')->maxLength(255), Textarea::make('seo_description')->maxLength(500)];
        }
        if (in_array($name, ['Category', 'Tag'])) {
            return array_merge(self::labelFields(), $name === 'Category' ? [Select::make('type')->options(['post' => 'Blog', 'project' => 'Project'])->required()->live()] : [], [in_array($name, ['Category']) ? $slug() : TextInput::make('slug')->required()->maxLength(180)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true)]);
        }
        if (in_array($name, ['PublicationStatus', 'ProjectStatus'])) {
            return array_merge(self::labelFields(), [TextInput::make('code')->required()->maxLength(80)->regex('/^[a-z][a-z0-9_]*$/')->unique(ignoreRecord: true)->disabled(fn ($record) => $record?->is_system), Textarea::make('description')->maxLength(1000), Select::make('color')->options(['gray' => 'Gray', 'primary' => 'Primary', 'success' => 'Success', 'warning' => 'Warning', 'danger' => 'Danger', 'info' => 'Info'])->default('gray')->required(), TextInput::make('sort_order')->numeric()->minValue(0)->default(0)->required(), Toggle::make('is_active')->label(__('admin.active'))->default(true)->disabled(fn ($record) => $record?->is_system)]);
        }
        if ($name === 'PublicationStatusTransition') {
            return [Select::make('from_status_id')->label(__('admin.from_status'))->options(fn () => PublicationStatus::get()->pluck('label', 'id'))->required(), Select::make('to_status_id')->label(__('admin.to_status'))->options(fn () => PublicationStatus::get()->pluck('label', 'id'))->required()->different('from_status_id'), Select::make('permission')->options(fn () => Permission::where('name', 'like', 'publication.%')->pluck('name', 'name'))->required()];
        }
        if ($name === 'Page') {
            return [TextInput::make('code')->required()->maxLength(80)->unique(ignoreRecord: true)->regex('/^[a-z][a-z0-9_]*$/'), Repeater::make('translations')->label(__('admin.translations'))->relationship()->schema([$locale(), $title(), $body()])->defaultItems(1)->minItems(1)->maxItems(2)->columnSpanFull()];
        }
        if ($name === 'PageTranslation') {
            return [Select::make('page_id')->relationship('page', 'code')->required(), $locale(), $title(), $body()];
        }
        if ($name === 'User') {
            return [TextInput::make('name')->label(__('admin.name'))->required()->maxLength(150), TextInput::make('email')->email()->required()->unique(ignoreRecord: true)->maxLength(254), TextInput::make('password')->password()->minLength(12)->required(fn ($operation) => $operation === 'create')->dehydrated(fn ($state) => filled($state)), $locale(), Toggle::make('is_active')->label(__('admin.active'))->default(true)->disabled(fn ($record) => $record?->id === auth()->id()), Select::make('roles')->label(__('admin.roles'))->relationship('roles', 'name')->multiple()->preload()->required()->disabled(fn () => ! auth()->user()->can('access.update'))->dehydrated(fn () => auth()->user()->can('access.update'))];
        }
        if ($name === 'Role') {
            return [TextInput::make('name')->label(__('admin.name'))->required()->maxLength(100)->unique(ignoreRecord: true)->disabled(fn ($record) => $record?->name === 'Owner'), CheckboxList::make('permissions')->relationship('permissions', 'name')->view('filament.permission-picker')->columns(3)->columnSpanFull()->searchable()->disabled(fn ($record) => $record?->name === 'Owner')];
        }
        if ($name === 'Media') {
            return [TextInput::make('name')->label(__('admin.name'))->required()->maxLength(150), self::image('path')->required(), TextInput::make('alt')->maxLength(255)];
        }
        if ($name === 'ContactMessage') {
            return [TextInput::make('name')->disabled(), TextInput::make('email')->disabled(), TextInput::make('subject')->disabled(), Textarea::make('message')->disabled()->columnSpanFull(), DateTimePicker::make('read_at')->label(__('admin.read_at'))->timezone(app(SiteSettings::class)->get('timezone', 'Asia/Jakarta'))];
        }

        return [];
    }
}
