<?php

namespace App\Filament\Pages;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\ResourceFields;
use App\Services\SiteSettings as Settings;
use App\Services\Turnstile;
use App\Support\Color;
use App\Support\UploadLimits;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;

class SiteSettings extends Page implements HasForms
{
    use HasIconBreadcrumbs;
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.site-settings';

    public ?array $data = [];

    private const GROUPS = [
        'appearance' => ['primary_color', 'sidebar_color', 'accent_color', 'public_primary_color', 'logo', 'favicon', 'theme_mode'],
        'general' => ['site_name', 'tagline_id', 'tagline_en', 'hero_title_id', 'hero_title_en', 'hero_desc_id', 'hero_desc_en', 'contact_email', 'social_github', 'social_instagram', 'social_linkedin', 'timezone', 'posts_per_page', 'upload_max_kb', 'media_types', 'image_max_dimension', 'date_format', 'time_format', 'seo_description_id', 'seo_description_en', 'share_image', 'search_indexing', 'maintenance', 'maintenance_message_id', 'maintenance_message_en', 'trash_retention_days', 'audit_retention_days', 'analytics_retention_days'],
        'security' => ['require_2fa', 'turnstile_login_enabled', 'turnstile_contact_enabled', 'turnstile_site_key', 'turnstile_secret_key', 'turnstile_hostnames'],
        'email' => ['mail_from_name', 'mail_from_address', 'smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_scheme', 'notify_in_review', 'notify_needs_revision', 'notify_scheduled', 'notify_published'],
    ];

    public static function canAccess(): bool
    {
        return collect(array_keys(self::GROUPS))->contains(fn ($g) => auth()->user()?->can('settings.'.$g.'.update'));
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings');
    }

    public function getTitle(): string
    {
        return __('admin.settings');
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('ui.system');
    }

    public function mount(): void
    {
        $this->form->fill(array_replace(['media_types' => ['image/jpeg', 'image/png', 'image/webp']], app(Settings::class)->all()));
        $this->data['smtp_password'] = null;
        $this->data['turnstile_secret_key'] = null;
        $this->data['analytics_retention_days'] ??= 90;
    }

    public function form(Schema $schema): Schema
    {
        $hex = '/^#[0-9a-fA-F]{6}$/';
        $input = fn (string $key) => TextInput::make($key)->label(__('fields.'.$key))->maxLength(255);
        $text = fn (string $key, int $max, int $rows = 2) => Textarea::make($key)->label(__('fields.'.$key))->maxLength($max)->rows($rows);
        $section = fn (string $key, array $fields, ?string $icon = null) => Section::make(__('fields.sections.'.$key))
            ->description(Lang::has('fields.sections.'.$key.'_desc') ? __('fields.sections.'.$key.'_desc') : null)
            ->icon($icon)->schema($fields)->columns(2)->columnSpanFull();
        $tab = fn (string $group, string $icon, array $sections) => Tab::make(__('admin.'.$group))->icon($icon)
            ->visible(fn () => auth()->user()->can('settings.'.$group.'.update'))->schema($sections);

        return $schema->statePath('data')->components([Tabs::make('settings')->tabs([
            $tab('general', 'heroicon-o-globe-alt', [
                $section('identity', [
                    $input('site_name')->required(), $input('contact_email')->email()->prefixIcon('heroicon-o-envelope'),
                    $input('tagline_id'), $input('tagline_en'),
                    $input('social_github')->label('GitHub')->url()->prefixIcon('heroicon-o-link'),
                    $input('social_linkedin')->label('LinkedIn')->url()->prefixIcon('heroicon-o-link'),
                    $input('social_instagram')->label('Instagram')->url()->prefixIcon('heroicon-o-link'),
                ]),
                $section('home', [$text('hero_title_id', 200), $text('hero_title_en', 200), $text('hero_desc_id', 1000, 3), $text('hero_desc_en', 1000, 3)]),
                $section('regional', [
                    Select::make('timezone')->label(__('fields.timezone'))->options(array_combine(\DateTimeZone::listIdentifiers(), \DateTimeZone::listIdentifiers()))->searchable()->required(),
                    TextInput::make('posts_per_page')->label(__('fields.items_per_page'))->numeric()->minValue(1)->maxValue(50)->required(),
                    Select::make('date_format')->label(__('fields.date_format'))->options(['d M Y' => '31 Oct 2026', 'd/m/Y' => '31/10/2026', 'Y-m-d' => '2026-10-31'])->default('d M Y'),
                    Select::make('time_format')->label(__('fields.time_format'))->options(['H:i' => __('fields.time_24').' (14:30)', 'h:i A' => __('fields.time_12').' (02:30 PM)'])->default('H:i'),
                ]),
                $section('media', [
                    Select::make('media_types')->label(__('fields.image_types'))->options(['image/jpeg' => 'JPEG', 'image/png' => 'PNG', 'image/webp' => 'WebP'])->multiple()->minItems(1)->default(['image/jpeg', 'image/png', 'image/webp']),
                    TextInput::make('image_max_dimension')->label(__('fields.image_size_limit'))->numeric()->minValue(320)->maxValue(4096)->default(1920),
                    TextInput::make('upload_max_kb')->label(__('fields.upload_limit'))->numeric()->minValue(100)->maxValue(10240)->required()
                        ->helperText(fn () => __('fields.upload_limit_server', ['size' => Number::fileSize(min(UploadLimits::serverKb(), 1048576) * 1024)])),
                ]),
                $section('seo', [
                    $text('seo_description_id', 500), $text('seo_description_en', 500),
                    ResourceFields::image('share_image')->columnSpanFull(),
                    Toggle::make('search_indexing')->label(__('fields.allow_search_indexing')),
                    Toggle::make('maintenance')->label(__('fields.maintenance_mode')),
                    $text('maintenance_message_id', 500), $text('maintenance_message_en', 500),
                ]),
                $section('retention', [
                    TextInput::make('analytics_retention_days')->label(__('analytics.retention'))->numeric()->required()->minValue(1)->maxValue(3650)->default(90)->helperText(__('analytics.retention_help')),
                    TextInput::make('trash_retention_days')->label(__('fields.trash_retention_days'))->numeric()->minValue(0)->maxValue(3650)->helperText(__('fields.trash_retention_help')),
                    TextInput::make('audit_retention_days')->label(__('fields.audit_retention_days'))->numeric()->minValue(0)->maxValue(3650)->helperText(__('fields.audit_retention_help')),
                ]),
            ]),
            $tab('appearance', 'heroicon-o-swatch', [
                $section('admin_theme', [
                    Select::make('theme_preset')->label(__('fields.theme_preset'))->options(['navy' => 'Gavreka Navy', 'teal' => 'Forest Teal', 'violet' => 'Creative Violet'])->live()->afterStateUpdated(function ($state, Set $set) {
                        $palettes = ['navy' => ['#2d4282', '#2d4282', '#b8c0d4'], 'teal' => ['#0f766e', '#134e4a', '#99f6e4'], 'violet' => ['#6d28d9', '#2e1065', '#c4b5fd']];
                        if (isset($palettes[$state])) {
                            foreach (['primary_color', 'sidebar_color', 'accent_color'] as $i => $key) {
                                $set($key, $palettes[$state][$i]);
                            }
                        }
                    }),
                    Select::make('theme_mode')->label(__('fields.default_mode'))->options(['light' => __('fields.mode_light'), 'dark' => __('fields.mode_dark'), 'system' => __('fields.mode_system')])->default('light'),
                    ColorPicker::make('primary_color')->live()->label(__('fields.admin_primary'))->required()->regex($hex),
                    ColorPicker::make('sidebar_color')->live()->label(__('fields.sidebar_color'))->required()->regex($hex),
                    ColorPicker::make('accent_color')->live()->label(__('fields.sidebar_accent'))->required()->regex($hex),
                    View::make('filament.theme-preview')->columnSpanFull(),
                ], 'heroicon-o-paint-brush'),
                $section('public_theme', [
                    ColorPicker::make('public_primary_color')->label(__('fields.public_primary'))->helperText(__('fields.public_primary_help'))->regex($hex)->columnSpanFull()
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                            // White text sits on the derived navy scale; keep it readable (WCAG AA 4.5:1).
                            if (Color::isHex($value) && ! Color::readableWithWhite($value)) {
                                $fail(__('fields.public_primary_contrast', ['ratio' => number_format(Color::contrast('#ffffff', $value), 1)]));
                            }
                        }),
                    ResourceFields::image('logo'), ResourceFields::image('favicon'),
                ], 'heroicon-o-photo'),
            ]),
            $tab('security', 'heroicon-o-shield-check', [
                $section('mfa', [Toggle::make('require_2fa')->label(__('fields.require_2fa'))->helperText(__('fields.require_2fa_help'))->columnSpanFull()]),
                Section::make(__('turnstile.title'))->description(__('turnstile.description'))
                    ->icon('heroicon-o-shield-check')->columns(2)->columnSpanFull()->schema([
                        Toggle::make('turnstile_login_enabled')->label(__('turnstile.login'))->default(false),
                        Toggle::make('turnstile_contact_enabled')->label(__('turnstile.contact'))->default(false),
                        TextInput::make('turnstile_site_key')->label('Site Key')->maxLength(255)->regex('/^[a-zA-Z0-9_-]+$/')->helperText(__('turnstile.site_help')),
                        TextInput::make('turnstile_secret_key')->label('Secret Key')->password()->revealable()->maxLength(255)->regex('/^[a-zA-Z0-9_-]+$/')->helperText(__('turnstile.secret_help')),
                        Textarea::make('turnstile_hostnames')->label(__('turnstile.hostnames'))->rows(2)->maxLength(2000)->columnSpanFull()->helperText(__('turnstile.hostnames_help'))
                            ->rules([fn () => function ($attribute, $value, $fail) {
                                foreach (Turnstile::hostnames((string) $value) as $host) {
                                    if (! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                                        $fail(__('turnstile.invalid_hostname'));
                                        break;
                                    }
                                }
                            }]),
                    ]),
            ]),
            $tab('email', 'heroicon-o-envelope', [
                $section('sender', [$input('mail_from_name'), $input('mail_from_address')->email()]),
                $section('smtp', [
                    $input('smtp_host'), TextInput::make('smtp_port')->label(__('fields.smtp_port'))->numeric()->minValue(1)->maxValue(65535),
                    $input('smtp_username'), $input('smtp_password')->password()->revealable()->helperText(__('fields.smtp_password_help')),
                    Select::make('smtp_scheme')->label(__('fields.smtp_scheme'))->options(['smtp' => 'SMTP / STARTTLS', 'smtps' => 'SMTPS'])->default('smtp'),
                ]),
                $section('notifications', [
                    Toggle::make('notify_in_review')->label(__('fields.review_notifications'))->default(true), Toggle::make('notify_needs_revision')->label(__('fields.revision_notifications'))->default(true),
                    Toggle::make('notify_scheduled')->label(__('fields.schedule_notifications'))->default(true), Toggle::make('notify_published')->label(__('fields.published_notifications'))->default(true),
                ]),
            ]),
        ])->columnSpanFull()]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        if (auth()->user()->can('settings.security.update') && (($data['turnstile_login_enabled'] ?? false) || ($data['turnstile_contact_enabled'] ?? false))) {
            $errors = [];
            foreach (['turnstile_site_key', 'turnstile_hostnames', 'turnstile_secret_key'] as $key) {
                $value = $data[$key] ?? null;
                if ($key === 'turnstile_secret_key' && blank($value)) {
                    $value = app(Settings::class)->get($key);
                }
                if (blank($value)) {
                    $errors['data.'.$key] = __('turnstile.configuration_required');
                }
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
        }
        DB::transaction(function () use ($data) {
            foreach (self::GROUPS as $group => $keys) {
                if (! auth()->user()->can('settings.'.$group.'.update')) {
                    continue;
                }foreach ($keys as $key) {
                    if (array_key_exists($key, $data)) {
                        if (in_array($key, ['smtp_password', 'turnstile_secret_key'], true) && blank($data[$key])) {
                            continue;
                        }app(Settings::class)->put($key, $data[$key], $group, in_array($key, ['smtp_password', 'turnstile_secret_key'], true));
                    }
                }
            }
        });
        Notification::make()->title(__('admin.saved'))->success()->send();
        $this->redirect(static::getUrl());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reset')->label(__('admin.reset'))->icon('heroicon-o-arrow-path')->color('gray')->visible(fn () => auth()->user()->can('settings.appearance.update'))->requiresConfirmation()->action(function () {
                foreach (['primary_color' => '#2d4282', 'sidebar_color' => '#2d4282', 'accent_color' => '#b8c0d4', 'public_primary_color' => '#2d4282'] as $k => $v) {
                    app(Settings::class)->put($k, $v, 'appearance');
                }$this->redirect(static::getUrl());
            }),
            Action::make('test_email')->label(__('fields.test_email'))->icon('heroicon-o-paper-airplane')->color('gray')->visible(fn () => auth()->user()->can('settings.email.update'))->requiresConfirmation()->action(function () {
                try {
                    Mail::raw('Gavreka: konfigurasi email berhasil digunakan.', fn ($m) => $m->to(auth()->user()->email)->subject('Gavreka — email test'));
                    Notification::make()->title(__('fields.test_email_sent'))->success()->send();
                } catch (\Throwable $e) {
                    report($e);
                    Notification::make()->title(__('fields.test_email_failed'))->danger()->send();
                }
            }),
        ];
    }
}
