<?php

namespace App\Filament\Shared;

use App\Models\Category;
use App\Models\ClientProjectStatus;
use App\Models\ClientProjectStatusTransition;
use App\Models\ContactStatus;
use App\Models\NavigationItem;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Permission;
use App\Models\Post;
use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\PublicationStatusTransition;
use App\Models\User;
use App\Services\MediaLibrary;
use App\Services\SiteSettings;
use App\Support\Locales;
use App\Support\Money;
use App\Support\PublicImageSanitizer;
use App\Support\UploadLimits;
use App\Support\VideoEmbed;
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
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

use function Filament\Support\generate_icon_html;

class ResourceFields
{
    /** Upload variants share one visual language; only the panel proportion changes. */
    public const UPLOAD_VARIANTS = [
        'avatar' => ['ratio' => '1:1', 'layout' => 'compact circle'],
        'logo' => ['ratio' => '3:1', 'layout' => 'compact'],
        'favicon' => ['ratio' => '1:1', 'layout' => 'compact'],
        'cover' => ['ratio' => '16:9', 'layout' => 'compact'],
        'gallery' => ['ratio' => null, 'layout' => 'grid'],
    ];

    private const UPLOAD_LABELS = ['gallery' => 'fields.gallery', 'logo' => 'fields.logo', 'favicon' => 'fields.favicon', 'avatar' => 'ui.profile_photo', 'share_image' => 'fields.share_image', 'path' => 'admin.file', 'cover_image' => 'fields.cover_image'];

    public static function image(string $key = 'cover_image', ?string $variant = null): FileUpload
    {
        $settings = app(SiteSettings::class);
        $types = $settings->get('media_types', ['image/jpeg', 'image/png', 'image/webp']);
        $maxKb = UploadLimits::effectiveKb();
        $variant ??= match ($key) {
            'avatar' => 'avatar', 'logo' => 'logo', 'favicon' => 'favicon', 'gallery' => 'gallery', default => 'cover',
        };
        $config = self::UPLOAD_VARIANTS[$variant];

        $maxDimension = max(320, min(4096, (int) $settings->get('image_max_dimension', 1920)));
        $upload = FileUpload::make($key)
            ->label(__(self::UPLOAD_LABELS[$key] ?? 'admin.image'))
            ->image()->disk('public')->directory('images')->visibility('public')
            ->acceptedFileTypes($types)->maxSize($maxKb)
            ->imageResizeMode('contain')
            ->imageResizeTargetWidth((string) $maxDimension)
            ->imageResizeTargetHeight((string) $maxDimension)
            ->imageResizeUpscale(false)
            ->saveUploadedFileUsing(static fn ($file): string => PublicImageSanitizer::store($file, 'images', 'public', $maxDimension))
            ->panelLayout($config['layout'])->panelAspectRatio($config['ratio'])
            ->placeholder(self::uploadPlaceholder($types, $maxKb, $variant))
            ->getUploadedFileUsing(static function (FileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                $uploaded = $component->getUploadedFile($file, $storedFileNames);

                if ($uploaded !== null && $component->getDiskName() === 'public') {
                    $uploaded['url'] = asset('storage/'.str_replace(' ', '%20', ltrim($file, '/')));
                }

                return $uploaded;
            })
            ->extraAttributes(['class' => 'gv-upload gv-upload-'.$variant]);

        if ($variant === 'avatar') {
            return $upload
                ->avatar()
                ->acceptedFileTypes(array_values(array_unique([...$types, 'image/png'])))
                ->imageEditor()
                ->circleCropper()
                ->imageEditorMode(2)
                ->imageEditorAspectRatioOptions(['1:1'])
                ->imageEditorViewportWidth(500)
                ->imageEditorViewportHeight(500)
                ->automaticallyOpenImageEditorForAspectRatio();
        }

        // Gallery: uniform 4:3 tiles and a live "n / max" counter next to the label.
        return $variant === 'gallery'
            ? $upload->itemPanelAspectRatio(0.625)->hintIcon(Heroicon::OutlinedPhoto)
                ->hint(fn (FileUpload $component) => __('fields.gallery_count', ['count' => count(array_filter((array) $component->getState())), 'max' => $component->getMaxFiles() ?? MediaLibrary::GALLERY_MAX]))
            : $upload;
    }

    /** FilePond renders this as its idle label; the action span is FilePond's own "browse" trigger. */
    public static function uploadPlaceholder(array $types, int $maxKb, string $variant = 'cover'): string
    {
        if ($variant === 'avatar') {
            $icon = generate_icon_html(Heroicon::OutlinedCamera)?->toHtml();
            $hint = '1:1 · '.Number::fileSize($maxKb * 1024);

            return (new HtmlString('<span class="gs-upload-idle gs-upload-idle-avatar">'.$icon.'<span class="filepond--label-action">'.e(__('ui.avatar_choose')).'</span><small>'.e($hint).'</small></span>'))->toHtml();
        }

        $names = collect($types)->map(fn ($type) => strtoupper(str_replace(['image/', 'jpeg'], ['', 'jpg'], $type)))->join(', ');
        $hint = __('admin.upload_hint', ['types' => $names, 'size' => Number::fileSize($maxKb * 1024)]);
        $icon = generate_icon_html(Heroicon::OutlinedArrowUpTray)?->toHtml();

        return (new HtmlString('<span class="gs-upload-idle">'.$icon.'<span>'.e(__('admin.upload_idle')).' <span class="filepond--label-action">'.e(__('admin.upload_action')).'</span></span><small>'.e($hint).'</small></span>'))->toHtml();
    }

    public static function money(TextInput $input, bool $allowNegative = false, bool $nullable = false): TextInput
    {
        $mask = $allowNegative
            ? RawJs::make("\$money(\$input, ',', '.', 0)")
            : RawJs::make("\$money(\$input.replaceAll('-', ''), ',', '.', 0)");

        return $input
            ->integer()
            ->mask($mask)
            ->stripCharacters(['.', ','])
            ->formatStateUsing(static fn (mixed $state): ?string => Money::formatInput($state, $allowNegative))
            ->dehydrateStateUsing(static function (mixed $state) use ($allowNegative, $nullable): ?int {
                if ($state === null || (is_string($state) && trim($state) === '')) {
                    return $nullable ? null : 0;
                }

                return Money::parseInput($state, $allowNegative);
            })
            ->extraInputAttributes(['class' => 'gv-money-input']);
    }

    public static function labelFields(): array
    {
        return [
            TextInput::make('name.id')->label(__('fields.name_id'))->required()->maxLength(150),
            TextInput::make('name.en')->label(__('fields.name_en'))->required()->maxLength(150),
        ];
    }

    private static function slug(?callable $uniqueScope = null): TextInput
    {
        $field = TextInput::make('slug')->label(__('admin.fields.slug'))->required()->maxLength(180)
            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->helperText(__('fields.slug_help'));

        return $uniqueScope ? $field->unique(ignoreRecord: true, modifyRuleUsing: $uniqueScope) : $field->unique(ignoreRecord: true);
    }

    public static function for(string $class): array
    {
        $name = class_basename($class);
        $zone = app(SiteSettings::class)->get('timezone', 'Asia/Jakarta');
        $title = fn () => TextInput::make('title')->label(__('admin.fields.title'))->required()->maxLength(255);
        $locale = fn () => Select::make('locale')->label(__('admin.language'))->options(config('gavreka.locales'))->default(Locales::default())->required()->live();
        $body = fn () => MarkdownEditor::make('body')->label(__('admin.body'))->columnSpanFull()
            ->fileAttachmentsDisk('public')->fileAttachmentsDirectory('attachments')
            ->fileAttachmentsAcceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->fileAttachmentsMaxSize(UploadLimits::effectiveKb())
            ->saveUploadedFileAttachmentUsing(static fn ($file): string => PublicImageSanitizer::store(
                $file,
                'attachments',
                'public',
                max(320, min(4096, (int) app(SiteSettings::class)->get('image_max_dimension', 1920))),
            ));
        $statusLabel = fn () => PublicationStatus::orderBy('sort_order')->get()->pluck('label', 'id');

        if (in_array($name, ['Post', 'Project'], true)) {
            $fields = [
                Select::make('author_id')->label(__('admin.author'))->options(fn () => User::query()->internalStaff()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->default(fn () => auth()->id())->required()->searchable()
                    ->disabled(fn () => ! auth()->user()->can('users.update'))->dehydrated(),
                Select::make('category_id')->label(__('admin.category'))->options(fn () => Category::where('type', strtolower($name))->get()->pluck('label', 'id')),
                self::image(),
                Select::make('cover_media_id')->label(__('fields.cover_from_library'))->options(fn () => MediaLibrary::options())->searchable()
                    ->helperText(__('fields.cover_from_library_help'))->visible(fn () => auth()->user()->can('media.view')),
                TextInput::make('cover_alt.id')->label(__('fields.cover_alt_id'))->maxLength(255)->helperText(__('fields.alt_help')),
                TextInput::make('cover_alt.en')->label(__('fields.cover_alt_en'))->maxLength(255),
                Select::make('featured_order')->label(__('fields.featured_order'))->placeholder(__('fields.not_featured'))
                    ->options(array_combine(range(1, Post::FEATURED_MAX), range(1, Post::FEATURED_MAX)))->helperText(__('fields.featured_help'))
                    ->disabled(fn () => ! auth()->user()->can('publication.publish'))->dehydrated(fn () => auth()->user()->can('publication.publish')),
                Select::make('tags')->label(__('admin.tags'))->relationship('tags', 'slug')
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->label)->multiple()->preload()->searchable(),
            ];
            if ($name === 'Project') {
                $fields = array_merge($fields, [
                    Select::make('project_status_id')->label(__('admin.project_status'))
                        ->options(fn () => ProjectStatus::where('is_active', true)->orderBy('sort_order')->get()->pluck('label', 'id'))
                        ->default(fn () => ProjectStatus::where('code', 'in_development')->value('id'))->required(),
                    TextInput::make('demo_url')->label(__('admin.demo_url'))->url()->rules(['url:http,https'])->maxLength(255)->prefixIcon(Heroicon::OutlinedGlobeAlt),
                    TextInput::make('repository_url')->label(__('admin.repository_url'))->url()->rules(['url:http,https'])->maxLength(255)->prefixIcon(Heroicon::OutlinedCodeBracket),
                    TextInput::make('video_url')->label(__('admin.video_url'))->helperText(__('admin.video_url_help'))->url()->maxLength(255)->prefixIcon(Heroicon::OutlinedPlayCircle)
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                            if (filled($value) && ! VideoEmbed::valid((string) $value)) {
                                $fail(__('admin.video_url_invalid'));
                            }
                        }),
                    self::image('gallery')->multiple()->maxFiles(MediaLibrary::GALLERY_MAX)->reorderable(),
                    Select::make('gallery_media_ids')->label(__('fields.gallery_from_library'))->options(fn () => MediaLibrary::options())->multiple()->searchable()
                        ->visible(fn () => auth()->user()->can('media.view')),
                    Repeater::make('gallery_alt')->label(__('fields.gallery_alt'))->helperText(__('fields.gallery_alt_help'))
                        ->schema([TextInput::make('id')->label(__('fields.alt_id'))->maxLength(255), TextInput::make('en')->label(__('fields.alt_en'))->maxLength(255)])
                        ->columns(1)->maxItems(MediaLibrary::GALLERY_MAX)->defaultItems(0)->reorderable(false)->addActionLabel(__('fields.add_gallery_alt'))
                        ->itemLabel(fn (array $state, $component) => __('fields.image_number', ['number' => array_search($state, array_values($component->getState() ?? []), true) + 1]))->columnSpanFull(),
                    TagsInput::make('technologies')->label(__('admin.technologies')),
                    Select::make('members')->label(__('admin.members'))
                        ->relationship('members', 'name', modifyQueryUsing: fn ($query) => $query->internalStaff()->where('is_active', true))
                        ->multiple()->preload()->searchable()
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                            $ids = array_values(array_filter(array_map('strval', (array) $value)));
                            if ($ids === []) {
                                return;
                            }
                            $hasBuyer = User::withTrashed()->whereIn('id', $ids)->get()->contains(fn (User $u): bool => $u->isBuyerAccount());
                            if ($hasBuyer) {
                                $fail(__('workflow.buyer_content_forbidden'));
                            }
                        })
                        ->saveRelationshipsUsing(function (Model $record, ?array $state): void {
                            $ids = array_values(array_filter(array_map('strval', $state ?? [])));
                            $safeIds = $ids === []
                                ? []
                                : User::withTrashed()->notBuyer()->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (string) $id)->all();
                            if (count($safeIds) !== count(array_unique($ids))) {
                                throw ValidationException::withMessages(['data.members' => __('workflow.buyer_content_forbidden')]);
                            }
                            $record->members()->sync($safeIds);
                        }),
                ]);
            }
            $translation = self::for($class.'Translation');
            array_shift($translation);
            foreach ($translation as $field) {
                if ($field->getName() === 'locale') {
                    $field->distinct()->disableOptionsWhenSelectedInSiblingRepeaterItems();
                }
            }
            $fields[] = Repeater::make('translations')->label(__('admin.translations'))->relationship()->schema($translation)
                ->columns(2)->defaultItems(1)->minItems(1)->maxItems(2)->addActionLabel(__('admin.add_translation'))
                ->itemLabel(fn (array $state) => config('gavreka.locales')[$state['locale'] ?? ''] ?? null)->columnSpanFull();

            return $fields;
        }
        if (in_array($name, ['PostTranslation', 'ProjectTranslation'], true)) {
            $type = $name === 'PostTranslation' ? 'Post' : 'Project';
            $resource = 'App\\Filament\\Resources\\'.$type.'Resource';
            $scheduled = fn (Get $get) => $get('publication_status_id') === PublicationStatus::where('code', 'scheduled')->value('id');

            return [
                Select::make(strtolower($type).'_id')->label(__('admin.parent'))
                    ->options(fn () => $resource::getEloquentQuery()->withoutTrashed()->with('translations')->get()->mapWithKeys(fn ($r) => [$r->id => ResourceTable::contentTitle($r)]))
                    ->required()->searchable()->disabledOn('edit')->dehydrated(fn ($operation) => $operation === 'create'),
                $locale(), $title(),
                // Trash and trashed parents release slugs (TrashedSlugs); only active translations conflict.
                self::slug(fn ($rule, Get $get) => $rule->where('locale', $get('locale'))->where('trashed_key', '')),
                Textarea::make('excerpt')->label(__('admin.excerpt'))->maxLength(1000)->rows(3)->columnSpanFull(),
                $body(),
                Select::make('publication_status_id')->label(__('admin.status'))
                    ->options(fn () => PublicationStatus::where('is_active', true)->orderBy('sort_order')->get()->pluck('label', 'id'))
                    ->default(fn () => PublicationStatus::where('code', 'draft')->value('id'))->required()->live(),
                DateTimePicker::make('scheduled_at')->label(__('admin.schedule'))->timezone($zone)->seconds(false)
                    ->displayFormat(ResourceTable::dateTimeFormat())->helperText(__('fields.timezone_hint', ['zone' => $zone]))
                    ->visible($scheduled)->required($scheduled),
                Textarea::make('review_notes')->label(__('admin.review_notes'))->rows(3)
                    ->disabled(fn () => ! auth()->user()->can('publication.review'))->dehydrated(fn () => auth()->user()->can('publication.review'))->columnSpanFull(),
                TextInput::make('seo_title')->label(__('admin.seo_title'))->maxLength(255),
                Textarea::make('seo_description')->label(__('admin.seo_description'))->rows(2)->maxLength(500),
            ];
        }
        if ($name === 'Category') {
            return array_merge(self::labelFields(), [
                Select::make('type')->label(__('admin.category_type'))->options(['post' => __('admin.type_post'), 'project' => __('admin.type_project')])->required()->live(),
                self::slug(fn ($rule, Get $get) => $rule->where('type', $get('type'))),
            ]);
        }
        if ($name === 'Tag') {
            return array_merge(self::labelFields(), [self::slug()->columnSpanFull()]);
        }
        if (in_array($name, ['PublicationStatus', 'ProjectStatus', 'ContactStatus'], true)) {
            return array_merge(self::labelFields(), [
                TextInput::make('code')->label(__('admin.code'))->required()->maxLength(80)->regex('/^[a-z][a-z0-9_]*$/')->unique(ignoreRecord: true)
                    ->disabled(fn ($record) => $record?->is_system)->helperText(__('fields.code_help')),
                Select::make('color')->label(__('admin.color'))->options(collect(['gray', 'primary', 'success', 'warning', 'danger', 'info'])->mapWithKeys(fn ($tone) => [$tone => __('fields.tones.'.$tone)]))->default('gray')->required(),
                Textarea::make('description')->label(__('admin.description'))->maxLength(1000)->rows(3)->columnSpanFull(),
                TextInput::make('sort_order')->label(__('admin.sort_order'))->numeric()->minValue(0)->default(0)->required(),
                Toggle::make('is_active')->label(__('admin.active'))->default(true)->disabled(fn ($record) => $record?->is_system),
            ]);
        }
        if ($name === 'ClientProjectStatus') {
            return array_merge(self::labelFields(), [
                TextInput::make('code')->label(__('admin.code'))->required()->maxLength(80)->regex('/^[a-z][a-z0-9_]*$/')->unique(ignoreRecord: true)
                    ->disabled(fn ($record) => $record?->is_system)->helperText(__('fields.code_help')),
                Select::make('color')->label(__('admin.color'))->options(collect(['gray', 'primary', 'success', 'warning', 'danger', 'info'])->mapWithKeys(fn ($tone) => [$tone => __('fields.tones.'.$tone)]))->default('gray')->required(),
                Textarea::make('description.id')->label(__('fields.description_id'))->maxLength(1000)->rows(3),
                Textarea::make('description.en')->label(__('fields.description_en'))->maxLength(1000)->rows(3),
                TextInput::make('sort_order')->label(__('admin.sort_order'))->numeric()->minValue(0)->default(0)->required(),
                Toggle::make('is_visible_to_buyer')->label(__('fields.is_visible_to_buyer'))->default(true)
                    ->disabled(fn ($record) => $record?->code === 'draft')->helperText(__('fields.is_visible_to_buyer_help')),
                Toggle::make('is_active')->label(__('admin.active'))->default(true)->disabled(fn ($record) => $record?->is_system),
            ]);
        }
        if ($name === 'ClientPaymentStatus') {
            return array_merge(self::labelFields(), [
                TextInput::make('code')->label(__('admin.code'))->required()->maxLength(80)->regex('/^[a-z][a-z0-9_]*$/')->unique(ignoreRecord: true)
                    ->disabled(fn ($record) => $record?->is_system)->helperText(__('fields.code_help')),
                Select::make('color')->label(__('admin.color'))->options(collect(['gray', 'primary', 'success', 'warning', 'danger', 'info'])->mapWithKeys(fn ($tone) => [$tone => __('fields.tones.'.$tone)]))->default('gray')->required(),
                TextInput::make('sort_order')->label(__('admin.sort_order'))->numeric()->minValue(0)->default(0)->required(),
                Toggle::make('is_active')->label(__('admin.active'))->default(true)->disabled(fn ($record) => $record?->is_system),
            ]);
        }
        if ($name === 'ClientProjectStatusTransition') {
            $clientStatusLabel = fn () => ClientProjectStatus::orderBy('sort_order')->get()->pluck('label', 'id');

            return [
                Select::make('from_status_id')->label(__('admin.from_status'))->options($clientStatusLabel)->required(),
                Select::make('to_status_id')->label(__('admin.to_status'))->options($clientStatusLabel)->required()->different('from_status_id')
                    ->rule(fn (Get $get, ?Model $record) => function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                        $duplicate = ClientProjectStatusTransition::withTrashed()
                            ->where('from_status_id', $get('from_status_id'))
                            ->where('to_status_id', $value)
                            ->when($record instanceof ClientProjectStatusTransition, fn ($q) => $q->whereKeyNot($record->getKey()))
                            ->exists();
                        if ($duplicate) {
                            $fail(__('workflow.transition_duplicate'));
                        }
                    }),
                Select::make('permission')->label(__('admin.permission'))
                    ->options(fn () => Permission::where('name', 'like', 'client_projects.%')->orWhere('name', 'client_portal.access')->orderBy('name')->pluck('name', 'name')->map(fn ($p) => __('permissions.'.PermissionCatalog::action($p)).' ('.$p.')'))
                    ->default('client_projects.transition')->required(),
                Select::make('allowed_actor')->label(__('fields.allowed_actor'))
                    ->options(collect(ClientProjectStatusTransition::ACTORS)->mapWithKeys(fn ($actor) => [$actor => __('fields.actors.'.$actor)]))
                    ->default('internal')->required(),
            ];
        }
        if ($name === 'PublicationStatusTransition') {
            return [
                Select::make('from_status_id')->label(__('admin.from_status'))->options($statusLabel)->required(),
                Select::make('to_status_id')->label(__('admin.to_status'))->options($statusLabel)->required()->different('from_status_id')
                    ->rule(fn (Get $get, ?Model $record) => function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                        $from = $get('from_status_id');
                        if (! $from || ! $value) {
                            return;
                        }
                        $query = PublicationStatusTransition::withTrashed()
                            ->where('from_status_id', $from)
                            ->where('to_status_id', $value);
                        if ($record instanceof PublicationStatusTransition) {
                            $query->whereKeyNot($record->getKey());
                        }
                        if ($query->exists()) {
                            $fail(__('validation.unique', ['attribute' => __('admin.to_status')]));
                        }
                    }),
                Select::make('permission')->label(__('admin.permission'))
                    ->options(fn () => Permission::where('name', 'like', 'publication.%')->pluck('name', 'name')->map(fn ($p) => __('permissions.'.substr($p, 12)).' ('.$p.')'))->required()
                    ->rule(fn (Get $get) => function (string $attribute, $value, \Closure $fail) use ($get) {
                        if (! PublicationStatusTransition::permissionAllowed($get('to_status_id'), $value)) {
                            $fail(__('workflow.publish_permission_required'));
                        }
                    }),
            ];
        }
        if ($name === 'NavigationItem') {
            $type = fn (string $value) => fn (Get $get) => $get('link_type') === $value;

            return [
                Select::make('location')->label(__('navigation.location'))->options(collect(NavigationItem::LOCATIONS)->mapWithKeys(fn ($l) => [$l => __('navigation.locations.'.$l)]))->required()->default('header'),
                Select::make('link_type')->label(__('navigation.link_type'))->options(collect(NavigationItem::TYPES)->mapWithKeys(fn ($t) => [$t => __('navigation.types.'.$t)]))->required()->default('route')->live(),
                Select::make('route_name')->label(__('navigation.route_name'))->options(collect(NavigationItem::ROUTES)->mapWithKeys(fn ($r) => [$r => NavigationItem::routeLabel($r)]))
                    ->visible($type('route'))->required($type('route'))->in(NavigationItem::ROUTES),
                Select::make('page_id')->label(__('admin.models.Page'))->options(fn () => Page::with('translations')->orderBy('code')->get()->mapWithKeys(fn ($p) => [$p->id => ($p->translations->firstWhere('locale', app()->getLocale())?->title ?? $p->code).' ('.$p->code.')']))
                    ->visible($type('page'))->required($type('page'))->searchable()->helperText(__('navigation.page_help')),
                TextInput::make('url')->label('URL')->url()->rules(['url:http,https'])->maxLength(255)->prefixIcon(Heroicon::OutlinedGlobeAlt)->visible($type('url'))->required($type('url')),
                TextInput::make('label.id')->label(__('navigation.label_id'))->maxLength(80)->helperText(__('navigation.label_help')),
                TextInput::make('label.en')->label(__('navigation.label_en'))->maxLength(80),
                TextInput::make('sort_order')->label(__('admin.sort_order'))->numeric()->minValue(0)->default(10)->required(),
                Toggle::make('is_active')->label(__('admin.active'))->default(true),
                Toggle::make('new_tab')->label(__('navigation.new_tab')),
            ];
        }
        if (in_array($name, ['Page', 'PageTranslation'], true)) {
            $scheduled = fn (Get $get) => $get('publication_status_id') === PublicationStatus::where('code', 'scheduled')->value('id');
            $translation = [
                $locale(), $title(),
                TextInput::make('slug')->label(__('admin.fields.slug'))->required()->maxLength(180)
                    ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->helperText(__('fields.page_slug_help'))
                    ->notIn(PageTranslation::RESERVED_SLUGS)
                    // Unique among active page translations of the same locale (Trash releases slugs).
                    ->rule(fn (Get $get, ?Model $record) => function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                        $query = PageTranslation::where('locale', $get('locale'))->where('slug', $value)->where('trashed_key', '');
                        if ($record instanceof PageTranslation) {
                            $query->whereKeyNot($record->getKey());
                        }
                        if ($query->exists()) {
                            $fail(__('validation.unique', ['attribute' => __('admin.fields.slug')]));
                        }
                    }),
                $body(),
                Select::make('publication_status_id')->label(__('admin.status'))
                    ->options(fn () => PublicationStatus::where('is_active', true)->orderBy('sort_order')->get()->pluck('label', 'id'))
                    ->default(fn () => PublicationStatus::where('code', 'draft')->value('id'))->required()->live(),
                DateTimePicker::make('scheduled_at')->label(__('admin.schedule'))->timezone($zone)->seconds(false)
                    ->displayFormat(ResourceTable::dateTimeFormat())->helperText(__('fields.timezone_hint', ['zone' => $zone]))
                    ->visible($scheduled)->required($scheduled),
                TextInput::make('seo_title')->label(__('admin.seo_title'))->maxLength(255),
                Textarea::make('seo_description')->label(__('admin.seo_description'))->rows(2)->maxLength(500),
            ];
            if ($name === 'PageTranslation') {
                return array_merge([Select::make('page_id')->label(__('admin.models.Page'))->relationship('page', 'code')->required()->disabledOn('edit')], $translation);
            }

            $repeaterTranslation = $translation;
            $repeaterTranslation[0] = $locale()->distinct()->disableOptionsWhenSelectedInSiblingRepeaterItems();

            return [
                TextInput::make('code')->label(__('admin.code'))->required()->maxLength(80)->unique(ignoreRecord: true)->regex('/^[a-z][a-z0-9_]*$/')->helperText(__('fields.code_help'))
                    ->disabled(fn ($record) => $record?->is_system),
                self::image('share_image'),
                Repeater::make('translations')->label(__('admin.translations'))->relationship()->schema($repeaterTranslation)->columns(2)
                    ->defaultItems(1)->minItems(1)->maxItems(count(Locales::codes()))->addActionLabel(__('admin.add_translation'))
                    ->itemLabel(fn (array $state) => config('gavreka.locales')[$state['locale'] ?? ''] ?? null)->columnSpanFull(),
            ];
        }
        if ($name === 'User') {
            $canManageTarget = fn (?Model $record): bool => ! ($record instanceof User)
                || (auth()->user() instanceof User && RoleAssignments::canManageUser(auth()->user(), $record));

            return [
                TextInput::make('name')->label(__('admin.name'))->required()->maxLength(150)
                    ->disabled(fn (?Model $record): bool => ! $canManageTarget($record))
                    ->dehydrated(fn (?Model $record): bool => $canManageTarget($record)),
                TextInput::make('email')->label(__('admin.email_address'))->email()->required()->unique(ignoreRecord: true)->maxLength(254)->prefixIcon(Heroicon::OutlinedEnvelope)
                    ->disabled(fn (?Model $record): bool => ! $canManageTarget($record))
                    ->dehydrated(fn (?Model $record): bool => $canManageTarget($record)),
                TextInput::make('phone')->label(__('admin.fields.phone'))->tel()->maxLength(32)->placeholder('+62 812 3456 7890')->prefixIcon(Heroicon::OutlinedDevicePhoneMobile)
                    ->disabled(fn (?Model $record): bool => ! $canManageTarget($record))
                    ->dehydrated(fn (?Model $record): bool => $canManageTarget($record))
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                        if (filled($value) && User::normalizePhone((string) $value) === null) {
                            $fail(__('security.phone_invalid'));
                        }
                    }),
                TextInput::make('password')->label(__('admin.password'))->password()->revealable()->autocomplete('new-password')->minLength(12)
                    ->rule(Password::default())
                    ->disabled(fn (?Model $record): bool => ! $canManageTarget($record))
                    ->required(fn ($operation) => $operation === 'create')
                    ->dehydrated(fn ($state, ?Model $record): bool => filled($state) && $canManageTarget($record))
                    ->extraInputAttributes(['readonly' => true, 'x-on:focus' => '$el.removeAttribute(\'readonly\')', 'x-on:pointerdown' => '$el.removeAttribute(\'readonly\')', 'data-lpignore' => 'true', 'data-1p-ignore' => 'true'])
                    ->helperText(fn ($operation) => $operation === 'edit' ? __('fields.password_keep') : __('fields.password_rule')),
                $locale(),
                Select::make('roles')->label(__('admin.roles'))->relationship('roles', 'name')->multiple()->preload()->required()
                    ->disabled(fn () => ! auth()->user()->can('access.update'))->dehydrated(fn () => auth()->user()->can('access.update'))
                    ->rule(fn ($record) => function (string $attribute, $value, \Closure $fail) use ($record) {
                        if (RoleAssignments::hasMixedPortalAndInternalRoles((array) $value)) {
                            $fail(__('client.role_mix_forbidden'));

                            return;
                        }
                        if ($locked = RoleAssignments::lockedChanges($record, (array) $value)) {
                            $fail(__('workflow.role_assign_denied', ['roles' => implode(', ', $locked)]));
                        }
                    })
                    ->saveRelationshipsUsing(fn ($record, ?array $state) => RoleAssignments::sync($record, $state ?? [])),
                Toggle::make('is_active')->label(__('admin.active'))->default(true)
                    ->disabled(fn (?Model $record): bool => $record?->id === auth()->id() || ! $canManageTarget($record))
                    ->dehydrated(fn (?Model $record): bool => $canManageTarget($record)),
            ];
        }
        if ($name === 'Role') {
            return [
                TextInput::make('name')->label(__('admin.name'))->required()->maxLength(100)->unique(ignoreRecord: true)->disabled(fn ($record) => $record?->name === 'Owner'),
                CheckboxList::make('permissions')->label(__('admin.permissions'))->relationship('permissions', 'name')
                    ->view('filament.permission-picker')->columnSpanFull()
                    ->disabled(fn ($record) => $record?->name === 'Owner')
                    ->disableOptionWhen(fn (string $value, string $label) => ! PermissionGrants::canGrant($label))
                    // Locked grants may already be on the role; PermissionGrants::sync() keeps them unchanged.
                    ->in(fn (CheckboxList $component) => array_keys($component->getOptions()))
                    ->saveRelationshipsUsing(fn ($record, ?array $state) => PermissionGrants::sync($record, $state ?? [])),
            ];
        }
        if ($name === 'Media') {
            return [
                TextInput::make('name')->label(__('admin.name'))->required()->maxLength(150),
                TextInput::make('alt')->label(__('admin.alt'))->maxLength(255)->helperText(__('fields.alt_help')),
                self::image('path')->required()->columnSpanFull(),
            ];
        }
        if ($name === 'ContactMessage') {
            return [
                TextInput::make('name')->label(__('admin.sender'))->disabled(),
                TextInput::make('email')->label(__('admin.email_address'))->disabled(),
                TextInput::make('subject')->label(__('admin.subject'))->disabled()->columnSpanFull(),
                Textarea::make('message')->label(__('admin.message'))->disabled()->rows(6)->columnSpanFull(),
                Select::make('contact_status_id')->label(__('editor.contact_status'))
                    ->options(fn ($record) => ContactStatus::where(fn ($q) => $q->where('is_active', true)->when($record?->contact_status_id, fn ($q, $id) => $q->orWhere('id', $id)))->orderBy('sort_order')->get()->pluck('label', 'id'))->required(),
                Select::make('assigned_to')->label(__('editor.assignee'))->options(fn () => User::permission(['messages.update', 'messages.view', 'dashboard.access'])->where('is_active', true)->get()->filter(fn ($u) => $u->can('messages.update') && $u->can('messages.view') && $u->can('dashboard.access'))->pluck('name', 'id'))->searchable(),
                Textarea::make('internal_notes')->label(__('editor.internal_notes'))->maxLength(10000)->rows(4)->columnSpanFull(),
                DateTimePicker::make('read_at')->label(__('admin.read_at'))->timezone($zone)->seconds(false)->displayFormat(ResourceTable::dateTimeFormat()),
                View::make('filament.contact-replies')->columnSpanFull()->visible(fn ($record) => $record?->replies()->exists()),
            ];
        }

        return [];
    }
}
