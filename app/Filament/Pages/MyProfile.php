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
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class MyProfile extends Page implements HasForms
{
    use HasIconBreadcrumbs;
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-circle';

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
        return __('admin.management');
    }

    public function mount(): void
    {
        $this->form->fill(auth()->user()->only(['name', 'locale', 'bio', 'avatar', 'website', 'github', 'linkedin']));
    }

    public function form(Schema $s): Schema
    {
        return $s->statePath('data')->components([
            TextInput::make('name')->label(__('admin.name'))->required()->maxLength(150), Select::make('locale')->label(__('admin.language'))->options(config('gavreka.locales'))->required(),
            Textarea::make('bio')->maxLength(1000)->columnSpanFull(), ResourceFields::image('avatar'), TextInput::make('website')->url()->maxLength(255), TextInput::make('github')->url()->maxLength(255), TextInput::make('linkedin')->url()->maxLength(255),
            TextInput::make('current_password')->password()->label('Password saat ini / Current password')->requiredWith('password'), TextInput::make('password')->password()->label('Password baru / New password')->minLength(12)->confirmed(), TextInput::make('password_confirmation')->password()->label('Konfirmasi password / Confirm password'),
        ]);
    }

    public function save(): void
    {
        $d = $this->form->getState();
        if (filled($d['password'] ?? null) && ! Hash::check($d['current_password'] ?? '', auth()->user()->password)) {
            throw ValidationException::withMessages(['data.current_password' => 'Password salah / Incorrect password']);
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
