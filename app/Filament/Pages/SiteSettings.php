<?php

namespace App\Filament\Pages;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\ResourceFields;
use App\Services\SiteSettings as Settings;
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
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SiteSettings extends Page implements HasForms
{
    use HasIconBreadcrumbs;
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected string $view = 'filament.pages.site-settings';

    public ?array $data = [];

    private const GROUPS = [
        'appearance' => ['primary_color', 'sidebar_color', 'accent_color', 'public_primary_color', 'logo', 'favicon', 'theme_mode'],
        'general' => ['site_name', 'tagline_id', 'tagline_en', 'hero_title_id', 'hero_title_en', 'hero_desc_id', 'hero_desc_en', 'contact_email', 'social_github', 'social_instagram', 'social_linkedin', 'timezone', 'posts_per_page', 'upload_max_kb', 'media_types', 'image_max_dimension', 'date_format', 'time_format', 'seo_description_id', 'seo_description_en', 'share_image', 'search_indexing', 'maintenance', 'maintenance_message_id', 'maintenance_message_en', 'trash_retention_days', 'audit_retention_days'],
        'security' => ['require_2fa'],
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
        return __('admin.management');
    }

    public function mount(): void
    {
        $this->form->fill(app(Settings::class)->all());
        $this->data['smtp_password'] = null;
    }

    public function form(Schema $schema): Schema
    {
        $input = fn ($key, $label) => TextInput::make($key)->label($label)->maxLength(255);
        $tab = fn ($g, $fields) => Tab::make(__('admin.'.$g))->visible(fn () => auth()->user()->can('settings.'.$g.'.update'))->schema($fields)->columns(2);

        return $schema->statePath('data')->components([Tabs::make('settings')->tabs([
            $tab('general', [
                $input('site_name', 'Nama brand / Brand name')->required(), $input('contact_email', 'Email kontak / Contact email')->email(),
                $input('tagline_id', 'Tagline (Indonesia)'), $input('tagline_en', 'Tagline (English)'), Textarea::make('hero_title_id')->label('Judul beranda (Indonesia)')->maxLength(200), Textarea::make('hero_title_en')->label('Home heading (English)')->maxLength(200), Textarea::make('hero_desc_id')->label('Deskripsi beranda (Indonesia)')->maxLength(1000), Textarea::make('hero_desc_en')->label('Home description (English)')->maxLength(1000),
                $input('social_github', 'GitHub')->url(), $input('social_instagram', 'Instagram')->url(), $input('social_linkedin', 'LinkedIn')->url(),
                Select::make('timezone')->label('Zona waktu / Timezone')->options(array_combine(\DateTimeZone::listIdentifiers(), \DateTimeZone::listIdentifiers()))->searchable()->required(),
                Select::make('date_format')->label('Format tanggal / Date format')->options(['d M Y' => '31 Oct 2026', 'd/m/Y' => '31/10/2026', 'Y-m-d' => '2026-10-31'])->default('d M Y'), Select::make('time_format')->label('Format jam / Time format')->options(['H:i' => '24-hour', 'h:i A' => '12-hour'])->default('H:i'),
                Select::make('media_types')->label('Tipe gambar / Image types')->options(['image/jpeg' => 'JPEG', 'image/png' => 'PNG', 'image/webp' => 'WebP'])->multiple()->minItems(1)->default(['image/jpeg', 'image/png', 'image/webp']), TextInput::make('image_max_dimension')->label('Dimensi gambar maksimal (px) / Image size limit')->numeric()->minValue(320)->maxValue(4096)->default(1920),
                TextInput::make('posts_per_page')->label('Konten per halaman / Items per page')->numeric()->minValue(1)->maxValue(50)->required(),
                TextInput::make('upload_max_kb')->label('Batas unggahan (KB) / Upload limit')->numeric()->minValue(100)->maxValue(10240)->required(),
                Textarea::make('seo_description_id')->label('Deskripsi SEO (Indonesia)')->maxLength(500), Textarea::make('seo_description_en')->label('SEO description (English)')->maxLength(500),
                ResourceFields::image('share_image'), Toggle::make('search_indexing')->label('Izinkan mesin pencari / Allow search indexing'),
                Toggle::make('maintenance')->label('Mode pemeliharaan / Maintenance mode'),
                Textarea::make('maintenance_message_id')->label('Pesan pemeliharaan (Indonesia)')->maxLength(500), Textarea::make('maintenance_message_en')->label('Maintenance message (English)')->maxLength(500),
                TextInput::make('trash_retention_days')->label('Retensi sampah (hari) / Trash retention days')->numeric()->minValue(0)->maxValue(3650)->helperText('0 = simpan sampai dihapus manual. Tidak ada penghapusan otomatis pada versi ini.'),
                TextInput::make('audit_retention_days')->label('Retensi log (hari) / Audit retention days')->numeric()->minValue(0)->maxValue(3650)->helperText('0 = simpan tanpa batas. Penghapusan log hanya melalui proses operasional terkontrol.'),
            ]),
            $tab('appearance', [
                Select::make('theme_preset')->label('Preset tema / Theme preset')->options(['navy' => 'Gavreka Navy', 'teal' => 'Forest Teal', 'violet' => 'Creative Violet'])->live()->afterStateUpdated(function ($state, Set $set) {
                    $palettes = ['navy' => ['#2d4282', '#2d4282', '#b8c0d4'], 'teal' => ['#0f766e', '#134e4a', '#99f6e4'], 'violet' => ['#6d28d9', '#2e1065', '#c4b5fd']];
                    if (isset($palettes[$state])) {
                        foreach (['primary_color', 'sidebar_color', 'accent_color'] as $i => $key) {
                            $set($key, $palettes[$state][$i]);
                        }
                    }
                }),

                ColorPicker::make('primary_color')->live()->label('Warna utama admin / Admin primary')->required()->regex('/^#[0-9a-fA-F]{6}$/'),
                ColorPicker::make('sidebar_color')->live()->label('Warna sidebar / Sidebar color')->required()->regex('/^#[0-9a-fA-F]{6}$/'),
                ColorPicker::make('accent_color')->label('Aksen sidebar / Sidebar accent')->required()->regex('/^#[0-9a-fA-F]{6}$/'),
                ColorPicker::make('public_primary_color')->label('Warna website publik / Public primary')->regex('/^#[0-9a-fA-F]{6}$/'),
                ResourceFields::image('logo'), ResourceFields::image('favicon'),
                Select::make('theme_mode')->label('Mode bawaan / Default mode')->options(['light' => 'Light', 'dark' => 'Dark', 'system' => 'System'])->default('light'),
            ]),
            $tab('security', [Toggle::make('require_2fa')->label('Wajibkan autentikasi dua faktor / Require 2FA')->helperText('Pengguna akan diminta menyiapkan aplikasi autentikator saat masuk. Pendaftaran publik selalu ditutup.')]),
            $tab('email', [
                $input('mail_from_name', 'Nama pengirim / Sender name'), $input('mail_from_address', 'Email pengirim / Sender email')->email(),
                $input('smtp_host', 'SMTP host'), TextInput::make('smtp_port')->numeric()->minValue(1)->maxValue(65535),
                $input('smtp_username', 'SMTP username'), $input('smtp_password', 'SMTP password')->password()->revealable()->helperText('Kosongkan untuk mempertahankan password tersimpan.'),
                Toggle::make('notify_in_review')->label('Notifikasi pengajuan review / Review notifications')->default(true), Toggle::make('notify_needs_revision')->label('Notifikasi revisi / Revision notifications')->default(true), Toggle::make('notify_scheduled')->label('Notifikasi jadwal / Schedule notifications')->default(true), Toggle::make('notify_published')->label('Notifikasi terbit / Published notifications')->default(true),
                Select::make('smtp_scheme')->options(['smtp' => 'SMTP / STARTTLS', 'smtps' => 'SMTPS'])->default('smtp'),
            ]),
        ])->columnSpanFull()]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        DB::transaction(function () use ($data) {
            foreach (self::GROUPS as $group => $keys) {
                if (! auth()->user()->can('settings.'.$group.'.update')) {
                    continue;
                }foreach ($keys as $key) {
                    if (array_key_exists($key, $data)) {
                        if ($key === 'smtp_password' && blank($data[$key])) {
                            continue;
                        }app(Settings::class)->put($key, $data[$key], $group, $key === 'smtp_password');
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
            Action::make('reset')->label(__('admin.reset'))->visible(fn () => auth()->user()->can('settings.appearance.update'))->requiresConfirmation()->action(function () {
                foreach (['primary_color' => '#2d4282', 'sidebar_color' => '#2d4282', 'accent_color' => '#b8c0d4', 'public_primary_color' => '#2d4282'] as $k => $v) {
                    app(Settings::class)->put($k, $v, 'appearance');
                }$this->redirect(static::getUrl());
            }),
            Action::make('test_email')->label('Tes email / Test email')->visible(fn () => auth()->user()->can('settings.email.update'))->requiresConfirmation()->action(function () {
                try {
                    Mail::raw('Gavreka: konfigurasi email berhasil digunakan.', fn ($m) => $m->to(auth()->user()->email)->subject('Gavreka — email test'));
                    Notification::make()->title('Email dikirim / Email sent')->success()->send();
                } catch (\Throwable $e) {
                    report($e);
                    Notification::make()->title('Pengiriman gagal. Periksa konfigurasi SMTP.')->danger()->send();
                }
            }),
        ];
    }
}
