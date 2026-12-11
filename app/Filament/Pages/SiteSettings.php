<?php

namespace App\Filament\Pages;

use App\Filament\Resources\MailSenderAccountResource;
use App\Filament\Shared\Concerns\HasAdminNavigation;
use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\ResourceFields;
use App\Filament\Shared\ResourceTable;
use App\Jobs\Email\SendQueuedMailJob;
use App\Jobs\WhatsApp\SendWhatsAppMessageJob;
use App\Models\MailSenderAccount;
use App\Models\QueueJobRun;
use App\Models\User;
use App\Services\AuthSessionConfig;
use App\Services\MailRuntimeConfig;
use App\Services\MailSenderResolver;
use App\Services\Queue\QueueTracker;
use App\Services\SiteSettings as Settings;
use App\Services\Turnstile;
use App\Services\WhatsAppChannel;
use App\Support\Brand;
use App\Support\Color;
use App\Support\Money;
use App\Support\Seo;
use App\Support\UploadLimits;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentView;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Schema as DbSchema;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;

class SiteSettings extends Page implements HasForms
{
    use HasAdminNavigation;
    use HasIconBreadcrumbs;
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected string $view = 'filament.pages.site-settings';

    public ?array $data = [];

    private const SECRET_FIELDS = ['smtp_password', 'turnstile_secret_key', 'whatsapp_token'];

    private const GROUPS = [
        'appearance' => ['primary_color', 'sidebar_color', 'accent_color', 'public_primary_color', 'logo', 'favicon', 'theme_mode'],
        'general' => [
            'site_name', 'tagline_id', 'tagline_en', 'hero_title_id', 'hero_title_en', 'hero_desc_id', 'hero_desc_en',
            'contact_email', 'social_github', 'social_instagram', 'social_linkedin', 'timezone', 'posts_per_page',
            'upload_max_kb', 'media_types', 'image_max_dimension', 'date_format', 'time_format',
            'seo_description_id', 'seo_description_en', 'share_image', 'search_indexing',
            'maintenance', 'client_portal_maintenance', 'maintenance_message_id', 'maintenance_message_en',
            'announcement_enabled', 'announcement_tone', 'announcement_surfaces', 'announcement_dismissible',
            'announcement_starts_at', 'announcement_ends_at',
            'announcement_title_id', 'announcement_title_en', 'announcement_body_id', 'announcement_body_en',
            'announcement_link_label_id', 'announcement_link_label_en', 'announcement_link_url',
            'trash_retention_days', 'audit_retention_days', 'analytics_retention_days', 'error_log_retention_days', 'queue_retention_days', 'technical_log_retention_days',
            'error_log_capture_404', 'error_log_email_alert',
            'client_project_code_prefix', 'client_invoice_prefix', 'client_receipt_prefix',
            'client_default_currency', 'client_default_tax_mode', 'client_default_tax_percent', 'client_invitation_ttl_days',
            'client_billing_company_name', 'client_billing_address', 'client_billing_phone', 'client_billing_tax_id',
            'client_billing_footer_note_id', 'client_billing_footer_note_en',
            'client_payment_reminder_enabled', 'client_payment_reminder_days_before',
            'client_notify_email_invitations', 'client_notify_email_estimation',
            'client_notify_email_progress', 'client_notify_email_payments', 'client_notify_email_reviews',
        ],
        'security' => ['require_2fa', 'require_email_verification', 'require_phone_verification', 'remember_me_days', 'turnstile_login_enabled', 'turnstile_contact_enabled', 'turnstile_site_key', 'turnstile_secret_key', 'turnstile_hostnames'],
        'email' => [
            'mail_from_name', 'mail_from_address', 'smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_scheme', 'queue_async_mail',
            'mail_sender_strict', 'mail_sender_general', 'mail_sender_contact_reply', 'mail_sender_invitation', 'mail_sender_client_project', 'mail_sender_billing', 'mail_sender_verification', 'mail_sender_error_alert',
            'whatsapp_provider', 'whatsapp_meta_phone_id', 'whatsapp_meta_version', 'whatsapp_meta_template', 'whatsapp_gateway_preset', 'whatsapp_gateway_url', 'whatsapp_waha_session', 'whatsapp_token',
            'notify_in_review', 'notify_needs_revision', 'notify_scheduled', 'notify_published',
        ],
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

    public function mount(): void
    {
        $defaults = [
            'media_types' => ['image/jpeg', 'image/png', 'image/webp'],
            'analytics_retention_days' => 90,
            'error_log_retention_days' => 90,
            'queue_retention_days' => 30,
            'technical_log_retention_days' => 90,
            'client_portal_maintenance' => false,
            'announcement_enabled' => false,
            'announcement_tone' => 'info',
            'announcement_surfaces' => ['admin', 'client'],
            'announcement_dismissible' => true,
            'queue_async_mail' => true,
            'mail_sender_strict' => false,
            'mail_sender_general' => 'default',
            'mail_sender_contact_reply' => 'default',
            'mail_sender_invitation' => 'default',
            'mail_sender_client_project' => 'default',
            'mail_sender_billing' => 'default',
            'mail_sender_verification' => 'default',
            'mail_sender_error_alert' => 'default',
            'error_log_capture_404' => false,
            'error_log_email_alert' => false,
            'remember_me_days' => AuthSessionConfig::DEFAULT_REMEMBER_DAYS,
            'whatsapp_provider' => 'none',
            'whatsapp_meta_version' => 'v21.0',
            'whatsapp_gateway_preset' => 'fonnte',
            'whatsapp_waha_session' => 'default',
            'client_project_code_prefix' => Brand::codePrefix(),
            'client_invoice_prefix' => 'INV/'.Brand::codePrefix(),
            'client_receipt_prefix' => 'KW/'.Brand::codePrefix(),
            'client_default_currency' => 'IDR',
            'client_default_tax_mode' => Money::TAX_MODE_EXCLUDE,
            'client_default_tax_percent' => 0,
            'client_invitation_ttl_days' => 7,
            'client_payment_reminder_enabled' => true,
            'client_payment_reminder_days_before' => 3,
            'client_notify_email_invitations' => true,
            'client_notify_email_estimation' => true,
            'client_notify_email_progress' => true,
            'client_notify_email_payments' => true,
            'client_notify_email_reviews' => true,
        ];
        $stored = app(Settings::class)->all();
        foreach (MailSenderAccount::PURPOSES as $purpose) {
            $routingKey = MailSenderResolver::settingKeyForPurpose($purpose);
            if (! array_key_exists($routingKey, $stored) || blank($stored[$routingKey])) {
                $stored[$routingKey] = 'default';
            }
        }
        $this->form->fill(array_replace($defaults, $stored));
        foreach (self::SECRET_FIELDS as $secret) {
            $this->data[$secret] = null;
        }
    }

    public function form(Schema $schema): Schema
    {
        $hex = '/^#[0-9a-fA-F]{6}$/';
        $input = fn (string $key) => TextInput::make($key)->label(__('fields.'.$key))->maxLength(255);
        $text = fn (string $key, int $max, int $rows = 2) => Textarea::make($key)->label(__('fields.'.$key))->maxLength($max)->rows($rows);
        $section = fn (string $key, array $fields, ?string $icon = null) => Section::make(__('fields.sections.'.$key))
            ->description(Lang::has('fields.sections.'.$key.'_desc') ? __('fields.sections.'.$key.'_desc') : null)
            ->icon($icon)->schema($fields)->columns(2)->columnSpanFull();
        $tab = fn (string $group, string $icon, array $sections) => Tab::make(__('admin.'.$group))->key($group, isInheritable: false)->icon($icon)
            ->visible(fn () => auth()->user()->can('settings.'.$group.'.update'))->schema($sections);

        return $schema->statePath('data')->components([Tabs::make('settings')->tabs([
            $tab('general', 'heroicon-o-globe-alt', [
                $section('identity', [
                    $input('site_name')->required(), $input('contact_email')->email()->prefixIcon('heroicon-o-envelope'),
                    $input('tagline_id'), $input('tagline_en'),
                    $input('social_github')->label('GitHub')->url()->rules(['url:http,https'])->prefixIcon('heroicon-o-link'),
                    $input('social_linkedin')->label('LinkedIn')->url()->rules(['url:http,https'])->prefixIcon('heroicon-o-link'),
                    $input('social_instagram')->label('Instagram')->url()->rules(['url:http,https'])->prefixIcon('heroicon-o-link'),
                ], 'heroicon-o-building-office-2'),
                $section('home', [$text('hero_title_id', 200), $text('hero_title_en', 200), $text('hero_desc_id', 1000, 3), $text('hero_desc_en', 1000, 3)], 'heroicon-o-home'),
                $section('regional', [
                    Select::make('timezone')->label(__('fields.timezone'))->options(array_combine(\DateTimeZone::listIdentifiers(), \DateTimeZone::listIdentifiers()))->searchable()->required(),
                    TextInput::make('posts_per_page')->label(__('fields.items_per_page'))->numeric()->minValue(1)->maxValue(50)->required(),
                    Select::make('date_format')->label(__('fields.date_format'))->options(['d M Y' => '31 Oct 2026', 'd/m/Y' => '31/10/2026', 'Y-m-d' => '2026-10-31'])->default('d M Y'),
                    Select::make('time_format')->label(__('fields.time_format'))->options(['H:i' => __('fields.time_24').' (14:30)', 'h:i A' => __('fields.time_12').' (02:30 PM)'])->default('H:i'),
                ], 'heroicon-o-clock'),
                $section('media', [
                    Select::make('media_types')->label(__('fields.image_types'))->options(['image/jpeg' => 'JPEG', 'image/png' => 'PNG', 'image/webp' => 'WebP'])->multiple()->minItems(1)->default(['image/jpeg', 'image/png', 'image/webp']),
                    TextInput::make('image_max_dimension')->label(__('fields.image_size_limit'))->numeric()->minValue(320)->maxValue(4096)->default(1920),
                    TextInput::make('upload_max_kb')->label(__('fields.upload_limit'))->numeric()->minValue(100)->maxValue(10240)->required()
                        ->helperText(fn () => __('fields.upload_limit_server', ['size' => Number::fileSize(min(UploadLimits::serverKb(), 1048576) * 1024)])),
                ], 'heroicon-o-photo'),
                $section('seo', [
                    $text('seo_description_id', 500), $text('seo_description_en', 500),
                    ResourceFields::image('share_image')->columnSpanFull(),
                    Toggle::make('search_indexing')->label(__('fields.allow_search_indexing')),
                    Toggle::make('maintenance')->label(__('fields.maintenance_mode')),
                    Toggle::make('client_portal_maintenance')->label(__('fields.client_portal_maintenance_mode'))->helperText(__('fields.client_portal_maintenance_help'))->default(false)->columnSpanFull(),
                    $text('maintenance_message_id', 500), $text('maintenance_message_en', 500),
                ], 'heroicon-o-magnifying-glass'),
                $section('announcement', [
                    Toggle::make('announcement_enabled')->label(__('fields.announcement_enabled'))->default(false),
                    Toggle::make('announcement_dismissible')->label(__('fields.announcement_dismissible'))->default(true),
                    Select::make('announcement_tone')
                        ->label(__('fields.announcement_tone'))
                        ->options([
                            'info' => __('fields.tones.info'),
                            'warning' => __('fields.tones.warning'),
                            'success' => __('fields.tones.success'),
                        ])
                        ->default('info'),
                    Select::make('announcement_surfaces')
                        ->label(__('fields.announcement_surfaces'))
                        ->options([
                            'admin' => __('fields.announcement_surface_admin'),
                            'client' => __('fields.announcement_surface_client'),
                        ])
                        ->multiple()
                        ->minItems(1)
                        ->default(['admin', 'client']),
                    DateTimePicker::make('announcement_starts_at')
                        ->label(__('fields.announcement_starts_at'))
                        ->timezone(fn (): string => ResourceTable::zone())
                        ->seconds(false),
                    DateTimePicker::make('announcement_ends_at')
                        ->label(__('fields.announcement_ends_at'))
                        ->timezone(fn (): string => ResourceTable::zone())
                        ->seconds(false)
                        ->afterOrEqual('announcement_starts_at'),
                    $input('announcement_title_id')->maxLength(140),
                    $input('announcement_title_en')->maxLength(140),
                    $text('announcement_body_id', 600, 2),
                    $text('announcement_body_en', 600, 2),
                    $input('announcement_link_label_id')->maxLength(60),
                    $input('announcement_link_label_en')->maxLength(60),
                    $input('announcement_link_url')
                        ->url()
                        ->rules(['nullable', 'url:http,https'])
                        ->prefixIcon('heroicon-o-link')
                        ->columnSpanFull(),
                ], 'heroicon-o-megaphone'),
                $section('retention', [
                    TextInput::make('analytics_retention_days')->label(__('analytics.retention'))->numeric()->required()->minValue(1)->maxValue(3650)->default(90)->helperText(__('analytics.retention_help')),
                    TextInput::make('trash_retention_days')->label(__('fields.trash_retention_days'))->numeric()->minValue(0)->maxValue(3650)->helperText(__('fields.trash_retention_help')),
                    TextInput::make('audit_retention_days')->label(__('fields.audit_retention_days'))->numeric()->minValue(0)->maxValue(3650)->helperText(__('fields.audit_retention_help')),
                    TextInput::make('error_log_retention_days')->label(__('fields.error_log_retention_days'))->numeric()->minValue(0)->maxValue(3650)->default(90)->helperText(__('fields.error_log_retention_help')),
                    TextInput::make('queue_retention_days')->label(__('fields.queue_retention_days'))->numeric()->minValue(0)->maxValue(3650)->default(30)->helperText(__('fields.queue_retention_help')),
                    TextInput::make('technical_log_retention_days')->label(__('fields.technical_log_retention_days'))->numeric()->minValue(0)->maxValue(3650)->default(90)->helperText(__('fields.technical_log_retention_help')),
                ], 'heroicon-o-archive-box'),
                $section('error_tracking', [
                    Toggle::make('error_log_capture_404')->label(__('fields.error_log_capture_404'))->helperText(__('fields.error_log_capture_404_help'))->default(false),
                    Toggle::make('error_log_email_alert')->label(__('fields.error_log_email_alert'))->helperText(__('fields.error_log_email_alert_help'))->default(false),
                ], 'heroicon-o-bug-ant'),
            ]),
            $tab('appearance', 'heroicon-o-swatch', [
                $section('admin_theme', [
                    Select::make('theme_preset')->label(__('fields.theme_preset'))->options(fn (): array => ['navy' => Brand::name().' Navy', 'teal' => 'Forest Teal', 'violet' => 'Creative Violet'])->live()->afterStateUpdated(function ($state, Set $set) {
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
                $section('mfa', [
                    Toggle::make('require_2fa')->label(__('fields.require_2fa'))->helperText(__('fields.require_2fa_help'))->columnSpanFull(),
                    Toggle::make('require_email_verification')->label(__('fields.require_email_verification'))->helperText(__('fields.require_email_verification_help'))->columnSpanFull(),
                    Toggle::make('require_phone_verification')->label(__('fields.require_phone_verification'))->helperText(__('fields.require_phone_verification_help'))->columnSpanFull(),
                    TextInput::make('remember_me_days')
                        ->label(__('fields.remember_me_days'))
                        ->integer()
                        ->required()
                        ->minValue(AuthSessionConfig::MIN_REMEMBER_DAYS)
                        ->maxValue(AuthSessionConfig::MAX_REMEMBER_DAYS)
                        ->default(AuthSessionConfig::DEFAULT_REMEMBER_DAYS)
                        ->suffix(__('fields.days_unit'))
                        ->helperText(__('fields.remember_me_days_help'))
                        ->extraInputAttributes(['class' => 'gv-num-input']),
                ], 'heroicon-o-lock-closed'),
                Section::make(__('turnstile.title'))->description(__('turnstile.description'))
                    ->icon('heroicon-o-shield-check')->columns(2)->columnSpanFull()->schema([
                        Toggle::make('turnstile_login_enabled')->label(__('turnstile.login'))->default(false),
                        Toggle::make('turnstile_contact_enabled')->label(__('turnstile.contact'))->default(false),
                        TextInput::make('turnstile_site_key')->label('Site Key')->maxLength(255)->regex('/^[a-zA-Z0-9_-]+$/')->helperText(__('turnstile.site_help')),
                        TextInput::make('turnstile_secret_key')->label('Secret Key')->password()->revealable()->autocomplete('new-password')->maxLength(255)->regex('/^[a-zA-Z0-9_-]+$/')->helperText(__('turnstile.secret_help'))
                            ->extraInputAttributes(['readonly' => true, 'x-on:focus' => '$el.removeAttribute(\'readonly\')', 'x-on:pointerdown' => '$el.removeAttribute(\'readonly\')', 'data-lpignore' => 'true', 'data-1p-ignore' => 'true']),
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
                Grid::make(['default' => 1, 'lg' => 2])
                    ->extraAttributes(['class' => 'gv-settings-split'])
                    ->columnSpanFull()
                    ->schema([
                        Group::make([
                            Section::make(__('fields.sections.sender'))
                                ->key('sender_primary', isInheritable: false)
                                ->description(__('fields.sections.sender_desc'))
                                ->icon('heroicon-o-at-symbol')
                                ->headerActions([
                                    Action::make('addMailSender')
                                        ->label(__('mail_senders.actions.add_sender'))
                                        ->icon(Heroicon::OutlinedPlus)
                                        ->color('gray')
                                        ->visible(fn (): bool => MailSenderAccountResource::canCreate() && DbSchema::hasTable('mail_sender_accounts'))
                                        ->modalWidth(Width::ThreeExtraLarge)
                                        ->modalIcon(Heroicon::OutlinedAtSymbol)
                                        ->modalHeading(__('mail_senders.modals.create_heading'))
                                        ->modalDescription(__('mail_senders.modals.create_desc'))
                                        ->modalSubmitActionLabel(__('admin.save'))
                                        ->schema([
                                            Grid::make(['default' => 1, 'md' => 2])->schema([
                                                TextInput::make('name')
                                                    ->label(__('mail_senders.fields.name'))
                                                    ->required()
                                                    ->maxLength(120)
                                                    ->placeholder(__('mail_senders.placeholders.name')),
                                                Select::make('user_id')
                                                    ->label(__('mail_senders.fields.user'))
                                                    ->options(fn (): array => MailSenderAccountResource::staffOptions())
                                                    ->searchable()
                                                    ->preload()
                                                    ->live()
                                                    ->afterStateUpdated(function (?string $state, Set $set, Get $get): void {
                                                        if (blank($state)) {
                                                            return;
                                                        }
                                                        $staff = User::query()->find($state);
                                                        if (! $staff) {
                                                            return;
                                                        }
                                                        if (blank($get('name'))) {
                                                            $set('name', $staff->name);
                                                        }
                                                        if (blank($get('from_name'))) {
                                                            $set('from_name', $staff->name);
                                                        }
                                                        if (blank($get('from_address')) && filled($staff->email)) {
                                                            $set('from_address', $staff->email);
                                                        }
                                                        if (blank($get('reply_to_address')) && filled($staff->email)) {
                                                            $set('reply_to_address', $staff->email);
                                                        }
                                                    }),
                                                TextInput::make('from_name')
                                                    ->label(__('mail_senders.fields.from_name'))
                                                    ->required()
                                                    ->maxLength(120),
                                                TextInput::make('from_address')
                                                    ->label(__('mail_senders.fields.from_address'))
                                                    ->email()
                                                    ->required()
                                                    ->maxLength(254),
                                                TextInput::make('reply_to_address')
                                                    ->label(__('mail_senders.fields.reply_to_address'))
                                                    ->email()
                                                    ->maxLength(254)
                                                    ->columnSpanFull(),
                                                Toggle::make('use_custom_smtp')
                                                    ->label(__('mail_senders.fields.use_custom_smtp'))
                                                    ->default(false)
                                                    ->live()
                                                    ->columnSpanFull(),
                                                TextInput::make('smtp_host')
                                                    ->label(__('fields.smtp_host'))
                                                    ->maxLength(255)
                                                    ->placeholder('smtp.gmail.com')
                                                    ->required(fn (Get $get): bool => (bool) $get('use_custom_smtp'))
                                                    ->visible(fn (Get $get): bool => (bool) $get('use_custom_smtp')),
                                                TextInput::make('smtp_port')
                                                    ->label(__('fields.smtp_port'))
                                                    ->numeric()
                                                    ->minValue(1)
                                                    ->maxValue(65535)
                                                    ->placeholder('587')
                                                    ->visible(fn (Get $get): bool => (bool) $get('use_custom_smtp')),
                                                TextInput::make('smtp_username')
                                                    ->label(__('fields.smtp_username'))
                                                    ->maxLength(255)
                                                    ->visible(fn (Get $get): bool => (bool) $get('use_custom_smtp')),
                                                TextInput::make('smtp_password')
                                                    ->label(__('fields.smtp_password'))
                                                    ->password()
                                                    ->revealable()
                                                    ->autocomplete('new-password')
                                                    ->maxLength(512)
                                                    ->visible(fn (Get $get): bool => (bool) $get('use_custom_smtp')),
                                                Select::make('smtp_scheme')
                                                    ->label(__('fields.smtp_scheme'))
                                                    ->options(['smtp' => 'SMTP / STARTTLS', 'smtps' => 'SMTPS'])
                                                    ->default('smtp')
                                                    ->selectablePlaceholder(false)
                                                    ->visible(fn (Get $get): bool => (bool) $get('use_custom_smtp'))
                                                    ->columnSpanFull(),
                                            ]),
                                        ])
                                        ->action(function (array $data): void {
                                            abort_unless(MailSenderAccountResource::canCreate(), 403);
                                            $useCustom = (bool) ($data['use_custom_smtp'] ?? false);
                                            MailSenderAccount::create([
                                                'name' => trim((string) $data['name']),
                                                'user_id' => filled($data['user_id'] ?? null) ? (string) $data['user_id'] : null,
                                                'from_name' => trim((string) $data['from_name']),
                                                'from_address' => trim((string) $data['from_address']),
                                                'reply_to_address' => filled($data['reply_to_address'] ?? null) ? trim((string) $data['reply_to_address']) : null,
                                                'use_custom_smtp' => $useCustom,
                                                'smtp_host' => $useCustom && filled($data['smtp_host'] ?? null) ? trim((string) $data['smtp_host']) : null,
                                                'smtp_port' => $useCustom && is_numeric($data['smtp_port'] ?? null) ? (int) $data['smtp_port'] : null,
                                                'smtp_scheme' => $useCustom ? (string) ($data['smtp_scheme'] ?? 'smtp') : 'smtp',
                                                'smtp_username' => $useCustom && filled($data['smtp_username'] ?? null) ? trim((string) $data['smtp_username']) : null,
                                                'smtp_password' => $useCustom && filled($data['smtp_password'] ?? null) ? (string) $data['smtp_password'] : null,
                                                'is_active' => true,
                                            ]);

                                            Notification::make()
                                                ->success()
                                                ->title(__('mail_senders.notices.sender_added'))
                                                ->send();
                                        }),
                                ])
                                ->schema([$input('mail_from_name'), $input('mail_from_address')->email()])
                                ->columns(2)
                                ->columnSpanFull(),
                            $section('smtp', [
                                $input('smtp_host')->placeholder('smtp.gmail.com')
                                    ->rule(fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                                        if (filled($value) && ! MailRuntimeConfig::isValidSmtpEndpoint((string) $value, $get('smtp_port'))) {
                                            $fail(__('security.smtp_endpoint_forbidden'));
                                        }
                                    }),
                                TextInput::make('smtp_port')->label(__('fields.smtp_port'))->numeric()->minValue(1)->maxValue(65535)->placeholder('587')
                                    ->rule(fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                                        if (filled($value) && filled($get('smtp_host')) && ! MailRuntimeConfig::isValidSmtpEndpoint((string) $get('smtp_host'), $value)) {
                                            $fail(__('security.smtp_endpoint_forbidden'));
                                        }
                                    }),
                                $input('smtp_username'), $input('smtp_password')->password()->revealable()->autocomplete('new-password')->helperText(__('fields.smtp_password_help'))
                                    ->extraInputAttributes(['readonly' => true, 'x-on:focus' => '$el.removeAttribute(\'readonly\')', 'x-on:pointerdown' => '$el.removeAttribute(\'readonly\')', 'data-lpignore' => 'true', 'data-1p-ignore' => 'true']),
                                Select::make('smtp_scheme')->label(__('fields.smtp_scheme'))->options(['smtp' => 'SMTP / STARTTLS', 'smtps' => 'SMTPS'])->default('smtp')->selectablePlaceholder(false)->helperText(__('fields.smtp_scheme_help'))->columnSpanFull(),
                                Toggle::make('queue_async_mail')->label(__('fields.queue_async_mail'))->helperText(__('fields.queue_async_mail_help'))->default(true)->columnSpanFull(),
                            ], 'heroicon-o-server-stack'),
                        ])->columnSpan(1),
                        Group::make([
                            Section::make(__('fields.sections.mail_routing'))
                                ->description(__('fields.sections.mail_routing_desc'))
                                ->icon('heroicon-o-arrows-right-left')
                                ->headerActions([
                                    Action::make('manageMailSenders')
                                        ->label(fn (): string => __('mail_senders.actions.manage_senders_count', [
                                            'count' => DbSchema::hasTable('mail_sender_accounts')
                                                ? MailSenderAccount::query()->where('is_active', true)->count()
                                                : 0,
                                        ]))
                                        ->icon(Heroicon::OutlinedAtSymbol)
                                        ->color('gray')
                                        ->url(fn (): string => MailSenderAccountResource::getUrl('index'))
                                        ->visible(fn (): bool => MailSenderAccountResource::canViewAny()),
                                ])
                                ->schema(array_merge(
                                    array_map(
                                        fn (string $purpose): Select => Select::make(MailSenderResolver::settingKeyForPurpose($purpose))
                                            ->label(__('mail_senders.purposes.'.$purpose))
                                            ->options(fn (): array => app(MailSenderResolver::class)->routingOptions())
                                            ->default('default')
                                            ->searchable()
                                            ->selectablePlaceholder(false),
                                        MailSenderAccount::PURPOSES,
                                    ),
                                    [
                                        Toggle::make('mail_sender_strict')
                                            ->label(__('fields.mail_sender_strict'))
                                            ->helperText(__('fields.mail_sender_strict_help'))
                                            ->default(false),
                                    ],
                                ))
                                ->columns(1)
                                ->columnSpanFull(),
                        ])->columnSpan(1),
                    ]),
                Grid::make(['default' => 1, 'lg' => 2])
                    ->extraAttributes(['class' => 'gv-settings-split'])
                    ->columnSpanFull()
                    ->schema([
                        Group::make([
                            Section::make(__('fields.sections.whatsapp'))
                                ->description(__('fields.sections.whatsapp_desc'))
                                ->icon('heroicon-o-chat-bubble-left-right')
                                ->schema([
                                    Select::make('whatsapp_provider')
                                        ->label(__('fields.whatsapp_provider'))
                                        ->options([
                                            'none' => __('security.whatsapp_provider_none'),
                                            'meta' => __('security.whatsapp_provider_meta'),
                                            'http' => __('security.whatsapp_provider_http'),
                                        ])
                                        ->default('none')
                                        ->selectablePlaceholder(false)
                                        ->live()
                                        ->columnSpanFull(),
                                    TextInput::make('whatsapp_meta_phone_id')
                                        ->label(__('fields.whatsapp_meta_phone_id'))
                                        ->maxLength(64)
                                        ->regex('/^[0-9]+$/')
                                        ->helperText(__('fields.whatsapp_meta_phone_id_help'))
                                        ->visible(fn (Get $get): bool => $get('whatsapp_provider') === 'meta'),
                                    TextInput::make('whatsapp_meta_version')
                                        ->label(__('fields.whatsapp_meta_version'))
                                        ->maxLength(16)
                                        ->default('v21.0')
                                        ->placeholder('v21.0')
                                        ->visible(fn (Get $get): bool => $get('whatsapp_provider') === 'meta'),
                                    TextInput::make('whatsapp_meta_template')
                                        ->label(__('fields.whatsapp_meta_template'))
                                        ->maxLength(128)
                                        ->helperText(__('fields.whatsapp_meta_template_help'))
                                        ->visible(fn (Get $get): bool => $get('whatsapp_provider') === 'meta')
                                        ->columnSpanFull(),
                                    Select::make('whatsapp_gateway_preset')
                                        ->label(__('fields.whatsapp_gateway_preset'))
                                        ->options([
                                            'fonnte' => 'Fonnte',
                                            'wablas' => 'Wablas',
                                            'waha' => 'WAHA (Self-hosted)',
                                            'generic' => __('security.whatsapp_preset_generic'),
                                        ])
                                        ->default('fonnte')
                                        ->live()
                                        ->visible(fn (Get $get): bool => $get('whatsapp_provider') === 'http'),
                                    TextInput::make('whatsapp_gateway_url')
                                        ->label(__('fields.whatsapp_gateway_url'))
                                        ->url()
                                        ->rules(['url:http,https'])
                                        ->maxLength(255)
                                        ->placeholder('https://api.fonnte.com/send')
                                        ->helperText(__('fields.whatsapp_gateway_url_help'))
                                        ->visible(fn (Get $get): bool => $get('whatsapp_provider') === 'http'),
                                    TextInput::make('whatsapp_waha_session')
                                        ->label(__('fields.whatsapp_waha_session'))
                                        ->maxLength(80)
                                        ->default('default')
                                        ->visible(fn (Get $get): bool => $get('whatsapp_provider') === 'http' && $get('whatsapp_gateway_preset') === 'waha'),
                                    TextInput::make('whatsapp_token')
                                        ->label(__('fields.whatsapp_token'))
                                        ->password()
                                        ->revealable()
                                        ->autocomplete('new-password')
                                        ->maxLength(512)
                                        ->helperText(__('fields.whatsapp_token_help'))
                                        ->extraInputAttributes(['readonly' => true, 'x-on:focus' => '$el.removeAttribute(\'readonly\')', 'x-on:pointerdown' => '$el.removeAttribute(\'readonly\')', 'data-lpignore' => 'true', 'data-1p-ignore' => 'true'])
                                        ->visible(fn (Get $get): bool => in_array($get('whatsapp_provider'), ['meta', 'http'], true))
                                        ->columnSpanFull(),
                                ])
                                ->columns(2)
                                ->columnSpanFull(),
                        ])->columnSpan(1),
                        Group::make([
                            Section::make(__('fields.sections.notifications'))
                                ->description(__('fields.sections.notifications_desc'))
                                ->icon('heroicon-o-bell')
                                ->schema([
                                    Toggle::make('notify_in_review')->label(__('fields.review_notifications'))->default(true),
                                    Toggle::make('notify_needs_revision')->label(__('fields.revision_notifications'))->default(true),
                                    Toggle::make('notify_scheduled')->label(__('fields.schedule_notifications'))->default(true),
                                    Toggle::make('notify_published')->label(__('fields.published_notifications'))->default(true),
                                ])
                                ->columns(1)
                                ->columnSpanFull(),
                        ])->columnSpan(1),
                    ]),
            ]),
            Tab::make(__('admin.client_billing'))->key('client_billing', isInheritable: false)->icon('heroicon-o-briefcase')
                ->visible(fn () => auth()->user()->can('settings.general.update'))->schema([
                    $section('client_billing', [
                        TextInput::make('client_project_code_prefix')->label(__('fields.client_project_code_prefix'))->required()->maxLength(16)->regex('/^[A-Z0-9][A-Z0-9\/_-]*$/i')->default('GVR')->helperText(__('fields.client_project_code_prefix_help')),
                        TextInput::make('client_invoice_prefix')->label(__('fields.client_invoice_prefix'))->required()->maxLength(24)->regex('/^[A-Z0-9][A-Z0-9\/_-]*$/i')->default('INV/GVR')->helperText(__('fields.client_invoice_prefix_help')),
                        TextInput::make('client_receipt_prefix')->label(__('fields.client_receipt_prefix'))->required()->maxLength(24)->regex('/^[A-Z0-9][A-Z0-9\/_-]*$/i')->default('KW/GVR')->helperText(__('fields.client_receipt_prefix_help')),
                        Select::make('client_default_currency')->label(__('fields.client_default_currency'))->options(['IDR' => 'IDR (Rupiah)', 'USD' => 'USD (US Dollar)'])->required()->default('IDR'),
                        Select::make('client_default_tax_mode')
                            ->label(__('fields.client_default_tax_mode'))
                            ->options([
                                Money::TAX_MODE_EXCLUDE => __('client.tax_mode_exclude'),
                                Money::TAX_MODE_INCLUDE => __('client.tax_mode_include'),
                            ])
                            ->required()
                            ->selectablePlaceholder(false)
                            ->default(Money::TAX_MODE_EXCLUDE)
                            ->helperText(__('fields.client_default_tax_mode_help')),
                        TextInput::make('client_default_tax_percent')
                            ->label(__('fields.client_default_tax_percent'))
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->step('0.01')
                            ->required()
                            ->default(0)
                            ->suffix('%')
                            ->extraInputAttributes(['class' => 'gv-num-input'])
                            ->helperText(__('fields.client_default_tax_percent_help')),
                        TextInput::make('client_invitation_ttl_days')->label(__('fields.client_invitation_ttl_days'))->integer()->minValue(1)->maxValue(30)->required()->default(7)->helperText(__('fields.client_invitation_ttl_days_help')),
                    ], 'heroicon-o-document-currency-dollar'),
                    $section('client_billing_identity', [
                        TextInput::make('client_billing_company_name')->label(__('fields.client_billing_company_name'))->maxLength(180)->helperText(__('fields.client_billing_company_name_help')),
                        TextInput::make('client_billing_tax_id')->label(__('fields.client_billing_tax_id'))->maxLength(64),
                        TextInput::make('client_billing_phone')->label(__('fields.client_billing_phone'))->maxLength(40),
                        Textarea::make('client_billing_address')->label(__('fields.client_billing_address'))->rows(2)->maxLength(500)->columnSpanFull(),
                        Textarea::make('client_billing_footer_note_id')->label(__('fields.client_billing_footer_note_id'))->rows(2)->maxLength(600),
                        Textarea::make('client_billing_footer_note_en')->label(__('fields.client_billing_footer_note_en'))->rows(2)->maxLength(600),
                    ], 'heroicon-o-building-office'),
                    $section('client_reminders', [
                        Toggle::make('client_payment_reminder_enabled')->label(__('fields.client_payment_reminder_enabled'))->default(true)->columnSpanFull(),
                        TextInput::make('client_payment_reminder_days_before')->label(__('fields.client_payment_reminder_days_before'))->integer()->minValue(1)->maxValue(14)->required()->default(3)->helperText(__('fields.client_payment_reminder_days_before_help')),
                    ], 'heroicon-o-bell-alert'),
                    $section('client_notifications', [
                        Toggle::make('client_notify_email_invitations')->label(__('fields.client_notify_email_invitations'))->default(true),
                        Toggle::make('client_notify_email_estimation')->label(__('fields.client_notify_email_estimation'))->default(true),
                        Toggle::make('client_notify_email_progress')->label(__('fields.client_notify_email_progress'))->default(true),
                        Toggle::make('client_notify_email_payments')->label(__('fields.client_notify_email_payments'))->default(true),
                        Toggle::make('client_notify_email_reviews')->label(__('fields.client_notify_email_reviews'))->default(true),
                    ], 'heroicon-o-envelope'),
                ]),
        ])->columnSpanFull()]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        $settings = app(Settings::class);
        $user = auth()->user();
        $errors = [];

        if ($user->can('settings.security.update') && (($data['turnstile_login_enabled'] ?? false) || ($data['turnstile_contact_enabled'] ?? false))) {
            foreach (['turnstile_site_key', 'turnstile_hostnames', 'turnstile_secret_key'] as $key) {
                $value = $data[$key] ?? null;
                if ($key === 'turnstile_secret_key' && blank($value)) {
                    $value = $settings->get($key);
                }
                if (blank($value)) {
                    $errors['data.'.$key] = __('turnstile.configuration_required');
                }
            }
        }

        if ($user->can('settings.email.update')) {
            $waProvider = (string) ($data['whatsapp_provider'] ?? 'none');
            $waToken = filled($data['whatsapp_token'] ?? null) ? (string) $data['whatsapp_token'] : (string) $settings->get('whatsapp_token', '');

            if ($waProvider === 'meta') {
                if (blank($data['whatsapp_meta_phone_id'] ?? null)) {
                    $errors['data.whatsapp_meta_phone_id'] = __('security.whatsapp_config_required');
                }
                if ($waToken === '') {
                    $errors['data.whatsapp_token'] = __('security.whatsapp_config_required');
                }
            } elseif ($waProvider === 'http') {
                $url = trim((string) ($data['whatsapp_gateway_url'] ?? ''));
                if ($url === '' || ! app(WhatsAppChannel::class)->isValidEndpoint($url)) {
                    $errors['data.whatsapp_gateway_url'] = __('security.whatsapp_config_required');
                }
                if ($waToken === '') {
                    $errors['data.whatsapp_token'] = __('security.whatsapp_config_required');
                }
            }
        }

        if ($user->can('settings.security.update')) {
            if ((bool) ($data['require_email_verification'] ?? false)) {
                $effectiveSmtp = $user->can('settings.email.update')
                    ? ($data['smtp_host'] ?? null)
                    : $settings->get('smtp_host');
                $verificationSender = $user->can('settings.email.update')
                    ? ($data['mail_sender_verification'] ?? null)
                    : $settings->get('mail_sender_verification');

                $resolvedVerification = app(MailSenderResolver::class)->resolve(is_string($verificationSender) ? $verificationSender : null, 'verification');
                $hasCustomVerificationSmtp = ($resolvedVerification['smtp_source'] ?? 'global') === 'custom' && (bool) ($resolvedVerification['smtp_available'] ?? false);

                if (blank($effectiveSmtp) && ! $hasCustomVerificationSmtp) {
                    $errors['data.require_email_verification'] = __('security.policy_email_requires_smtp');
                } elseif (! $user instanceof User || ! $user->hasVerifiedEmailAddress()) {
                    $errors['data.require_email_verification'] = __('security.policy_email_requires_self_verified');
                }
            }

            if ((bool) ($data['require_phone_verification'] ?? false)) {
                if (! $this->effectiveWhatsAppReady($data, $settings, $user)) {
                    $errors['data.require_phone_verification'] = __('security.policy_phone_requires_whatsapp');
                } elseif (! $user instanceof User || ! $user->hasVerifiedPhone()) {
                    $errors['data.require_phone_verification'] = __('security.policy_phone_requires_self_verified');
                }
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $themeKeys = ['primary_color', 'sidebar_color', 'accent_color', 'theme_mode'];
        $beforeTheme = array_map(fn (string $key) => $settings->get($key), $themeKeys);
        DB::transaction(function () use ($data, $settings, $user) {
            foreach (self::GROUPS as $group => $keys) {
                if (! $user->can('settings.'.$group.'.update')) {
                    continue;
                }
                foreach ($keys as $key) {
                    if (array_key_exists($key, $data)) {
                        $isSecret = in_array($key, self::SECRET_FIELDS, true);
                        if ($isSecret && blank($data[$key])) {
                            continue;
                        }
                        $settings->put($key, $data[$key], $group, $isSecret);
                    }
                }
            }
        });
        $afterTheme = array_map(fn (string $key) => $settings->get($key), $themeKeys);
        Notification::make()->title(__('admin.saved'))->success()->send();
        $url = static::getUrl();
        $this->redirect($url, navigate: $beforeTheme === $afterTheme && FilamentView::hasSpaMode($url));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reset')->label(__('admin.reset'))->icon(Heroicon::OutlinedArrowPath)->color('gray')->visible(fn () => auth()->user()->can('settings.appearance.update'))->requiresConfirmation()
                ->modalSubmitAction(fn (Action $action) => $action->icon(Heroicon::OutlinedArrowPath))->action(function () {
                    $themeKeys = ['primary_color', 'sidebar_color', 'accent_color'];
                    $beforeTheme = array_map(fn (string $key) => app(Settings::class)->get($key), $themeKeys);
                    foreach (['primary_color' => '#2d4282', 'sidebar_color' => '#2d4282', 'accent_color' => '#b8c0d4', 'public_primary_color' => '#2d4282'] as $k => $v) {
                        app(Settings::class)->put($k, $v, 'appearance');
                    }
                    $afterTheme = array_map(fn (string $key) => app(Settings::class)->get($key), $themeKeys);
                    $url = static::getUrl();
                    $this->redirect($url, navigate: $beforeTheme === $afterTheme && FilamentView::hasSpaMode($url));
                }),
            Action::make('test_email')
                ->label(__('fields.test_email'))
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('gray')
                ->visible(fn () => auth()->user()->can('settings.email.update'))
                ->modalWidth(Width::Medium)
                ->modalIcon(Heroicon::OutlinedPaperAirplane)
                ->modalHeading(__('fields.test_email'))
                ->modalSubmitAction(fn (Action $action) => $action->icon(Heroicon::OutlinedPaperAirplane))
                ->schema([
                    Select::make('mail_sender')
                        ->label(__('fields.mail_sender'))
                        ->options(fn (): array => app(MailSenderResolver::class)->selectOptions('general'))
                        ->default('default')
                        ->searchable()
                        ->selectablePlaceholder(false)
                        ->disabled(fn (): bool => app(MailSenderResolver::class)->isLockedFor('general'))
                        ->helperText(fn (): string => app(MailSenderResolver::class)->isLockedFor('general')
                            ? __('mail_senders.helpers.locked_by_routing')
                            : __('mail_senders.helpers.select_sender')),
                    TextInput::make('recipient_email')
                        ->label(__('mail_senders.fields.recipient_email'))
                        ->email()
                        ->maxLength(254)
                        ->default(fn (): ?string => auth()->user()?->email),
                ])
                ->action(function (array $data): void {
                    $senderKey = is_string($data['mail_sender'] ?? null) && trim($data['mail_sender']) !== ''
                        ? trim($data['mail_sender'])
                        : null;

                    if (! app(MailSenderResolver::class)->isAvailable($senderKey, 'general')) {
                        Notification::make()
                            ->title(__('fields.test_email_smtp_required'))
                            ->body(__('fields.test_email_smtp_required_body'))
                            ->warning()
                            ->send();

                        return;
                    }

                    try {
                        /** @var User $user */
                        $user = auth()->user();
                        $recipient = trim((string) ($data['recipient_email'] ?? '')) ?: (string) $user->email;
                        $job = new SendQueuedMailJob(
                            kind: SendQueuedMailJob::KIND_TEST_EMAIL,
                            recipientEmail: $recipient,
                            subjectLabel: __('security.mail_test_subject', ['brand' => Seo::siteName()], $user->locale ?: config('app.locale', 'id')),
                            mailData: [
                                'user_id' => $user->id,
                                'recipient_name' => $user->name,
                                'locale' => $user->locale ?: config('app.locale', 'id'),
                            ],
                            senderKey: $senderKey,
                            purpose: 'general',
                        );
                        $job->triggeredById = (string) $user->getKey();
                        $job->triggeredByName = $user->name;
                        QueueTracker::rememberManagedJob($job);

                        dispatch($job);

                        $run = QueueJobRun::withTrashed()->with('status')->find($job->queueRunId());
                        if ($run?->isCompleted()) {
                            Notification::make()->title(__('fields.test_email_sent'))->success()->send();
                        } else {
                            Notification::make()
                                ->title(__('fields.test_email_queued'))
                                ->body(__('mail_senders.notices.test_queued_body', ['code' => $run?->reference_code ?? '—']))
                                ->info()
                                ->send();
                        }
                    } catch (\Throwable $e) {
                        report($e);
                        Notification::make()
                            ->title(__('fields.test_email_failed'))
                            ->body(MailRuntimeConfig::diagnoseFailure($e))
                            ->danger()
                            ->send();
                    }
                }),
            Action::make('test_whatsapp')
                ->label(__('fields.test_whatsapp'))
                ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->color('gray')
                ->visible(fn () => auth()->user()->can('settings.email.update'))
                ->modalWidth(Width::Medium)
                ->modalIcon(Heroicon::OutlinedChatBubbleLeftRight)
                ->modalHeading(__('fields.test_whatsapp'))
                ->modalDescription(__('security.whatsapp_test_modal_desc'))
                ->modalSubmitAction(fn (Action $action) => $action->icon(Heroicon::OutlinedPaperAirplane))
                ->schema([
                    TextInput::make('phone')
                        ->label(__('admin.fields.phone'))
                        ->tel()
                        ->required()
                        ->maxLength(32)
                        ->default(fn (): ?string => auth()->user()?->phone)
                        ->placeholder('+62 812 3456 7890')
                        ->prefixIcon(Heroicon::OutlinedDevicePhoneMobile)
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                            if (User::normalizePhone((string) $value) === null) {
                                $fail(__('security.phone_invalid'));
                            }
                        }),
                ])
                ->action(function (array $data): void {
                    if (! app(WhatsAppChannel::class)->available()) {
                        Notification::make()->title(__('fields.test_whatsapp_failed'))->danger()->send();

                        return;
                    }

                    try {
                        /** @var User $user */
                        $user = auth()->user();
                        $job = new SendWhatsAppMessageJob(
                            phone: (string) $data['phone'],
                            message: '',
                            purpose: SendWhatsAppMessageJob::PURPOSE_TEST,
                            locale: $user->locale ?: config('app.locale', 'id'),
                        );
                        $job->triggeredById = (string) $user->getKey();
                        $job->triggeredByName = $user->name;
                        QueueTracker::rememberManagedJob($job);

                        dispatch($job);

                        $run = QueueJobRun::withTrashed()->with('status')->find($job->queueRunId());
                        if ($run?->isCompleted()) {
                            Notification::make()->title(__('fields.test_whatsapp_sent'))->success()->send();
                        } else {
                            Notification::make()
                                ->title(__('fields.test_whatsapp_queued'))
                                ->body(__('mail_senders.notices.test_queued_body', ['code' => $run?->reference_code ?? '—']))
                                ->info()
                                ->send();
                        }
                    } catch (\Throwable) {
                        Notification::make()->title(__('fields.test_whatsapp_failed'))->danger()->send();
                    }
                }),
        ];
    }

    private function effectiveWhatsAppReady(array $data, Settings $settings, User $user): bool
    {
        if (! $user->can('settings.email.update')) {
            return app(WhatsAppChannel::class)->available();
        }

        $provider = (string) ($data['whatsapp_provider'] ?? $settings->get('whatsapp_provider', 'none'));
        $token = filled($data['whatsapp_token'] ?? null) ? (string) $data['whatsapp_token'] : (string) $settings->get('whatsapp_token', '');
        if ($token === '') {
            return false;
        }

        if ($provider === 'meta') {
            return filled($data['whatsapp_meta_phone_id'] ?? $settings->get('whatsapp_meta_phone_id'));
        }

        if ($provider === 'http') {
            $url = trim((string) ($data['whatsapp_gateway_url'] ?? $settings->get('whatsapp_gateway_url', '')));

            return $url !== '' && app(WhatsAppChannel::class)->isValidEndpoint($url);
        }

        return false;
    }
}
