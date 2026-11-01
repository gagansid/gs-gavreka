<?php

namespace App\Filament\Pages;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\ResourceFields;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class MyProfile extends Page implements HasForms
{
    use HasIconBreadcrumbs;
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-circle';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.my-profile';

    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('admin.profile');
    }

    public function getTitle(): string
    {
        return __('admin.profile');
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('ui.system');
    }

    public function mount(): void
    {
        $this->form->fill(auth()->user()->only(['name', 'locale', 'bio', 'avatar', 'website', 'github', 'linkedin']));
    }

    public function form(Schema $s): Schema
    {
        return $s->statePath('data')->columns(['default' => 1, 'xl' => 3])->components([
            Section::make(__('admin.profile'))->icon('heroicon-o-user-circle')->columns(2)->columnSpan(['default' => 1, 'xl' => 2])->schema([
                TextInput::make('name')->label(__('admin.name'))->required()->maxLength(150),
                Select::make('locale')->label(__('admin.language'))->options(config('gavreka.locales'))->required(),
                Textarea::make('bio')->label(__('ui.bio'))->maxLength(1000)->rows(4)->columnSpanFull(),
                TextInput::make('website')->label(__('admin.fields.website'))->url()->maxLength(255)->prefixIcon('heroicon-o-globe-alt'),
                TextInput::make('github')->label('GitHub')->url()->maxLength(255)->prefixIcon('heroicon-o-link'),
                TextInput::make('linkedin')->label('LinkedIn')->url()->maxLength(255)->prefixIcon('heroicon-o-link'),
            ]),
            Section::make(__('ui.profile_photo'))->icon('heroicon-o-photo')->schema([ResourceFields::image('avatar')])->columnSpan(1),
            Section::make(__('ui.account_security'))->icon('heroicon-o-lock-closed')->columns(3)->columnSpanFull()->schema([
                TextInput::make('current_password')->password()->revealable()->label(__('fields.current_password'))->requiredWith('password'),
                TextInput::make('password')->password()->revealable()->label(__('fields.new_password'))->minLength(12)->confirmed()->helperText(__('fields.password_rule')),
                TextInput::make('password_confirmation')->password()->revealable()->label(__('fields.confirm_password')),
            ]),
        ]);
    }

    public function save(): void
    {
        $d = $this->form->getState();
        if (filled($d['password'] ?? null) && ! Hash::check($d['current_password'] ?? '', auth()->user()->password)) {
            throw ValidationException::withMessages(['data.current_password' => __('auth.password')]);
        }
        unset($d['current_password'],$d['password_confirmation']);
        if (blank($d['password'] ?? null)) {
            unset($d['password']);
        }
        DB::transaction(fn () => auth()->user()->update($d));
        Notification::make()->title(__('admin.saved'))->success()->send();
        $this->redirect(static::getUrl());
    }
}
