<?php

namespace App\Filament\Pages\Auth;

use App\Services\AccountRecoveryCodes;
use App\Services\Turnstile;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\Rules\Password;

class RecoverAccount extends SimplePage
{
    protected static string $layout = 'filament.auth-layout';

    public ?array $data = [];

    public ?string $turnstileToken = null;

    public function mount(): void
    {
        if (Filament::auth()->check()) {
            redirect()->intended(Filament::getUrl());

            return;
        }

        $this->form->fill();
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('email')
                ->label(__('admin.email_address'))
                ->email()
                ->required()
                ->autocomplete('email')
                ->autofocus()
                ->prefixIcon(Heroicon::OutlinedEnvelope)
                ->placeholder('nama@email.com'),
            TextInput::make('recovery_code')
                ->label(__('security.recovery_code_label'))
                ->required()
                ->maxLength(32)
                ->autocomplete('one-time-code')
                ->prefixIcon(Heroicon::OutlinedKey)
                ->placeholder('XXXX-XXXX-XXXX')
                ->helperText(__('security.recovery_code_help')),
            TextInput::make('password')
                ->label(__('fields.new_password'))
                ->password()
                ->revealable()
                ->required()
                ->minLength(12)
                ->rule(Password::default())
                ->same('passwordConfirmation')
                ->autocomplete('new-password')
                ->prefixIcon(Heroicon::OutlinedLockClosed)
                ->helperText(__('fields.password_rule')),
            TextInput::make('passwordConfirmation')
                ->label(__('fields.confirm_password'))
                ->password()
                ->revealable()
                ->required()
                ->autocomplete('new-password')
                ->prefixIcon(Heroicon::OutlinedLockClosed)
                ->dehydrated(false),
            View::make('filament.auth-turnstile')
                ->visible(fn (): bool => app(Turnstile::class)->enabled('login')),
        ]);
    }

    #[Exposed]
    public function recover(): void
    {
        try {
            app(Turnstile::class)->verify('login', $this->turnstileToken, 'turnstileToken');

            $data = $this->form->getState();

            app(AccountRecoveryCodes::class)->recoverPassword(
                (string) $data['email'],
                (string) $data['recovery_code'],
                (string) $data['password'],
                (string) request()->ip(),
            );
        } finally {
            $this->turnstileToken = null;
            $this->dispatch('turnstile-reset');
        }

        Notification::make()
            ->success()
            ->title(__('security.recovery_reset_success'))
            ->body(__('security.recovery_reset_success_body'))
            ->send();

        $this->redirect(filament()->getLoginUrl(), navigate: false);
    }

    public function getTitle(): string|Htmlable
    {
        return __('security.recovery_page_title');
    }

    public function getHeading(): string|Htmlable|null
    {
        return __('security.recovery_page_heading');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return Action::make('login')
            ->link()
            ->label(__('security.recovery_back_to_login'))
            ->icon(Heroicon::ArrowLeft)
            ->url(filament()->getLoginUrl());
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getFormContentComponent(),
        ]);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->extraAttributes(['novalidate' => true])
            ->livewireSubmitHandler('recover')
            ->footer([
                Actions::make([
                    Action::make('recover')
                        ->label(__('security.recovery_submit'))
                        ->icon(Heroicon::OutlinedKey)
                        ->submit('recover'),
                ])
                    ->fullWidth()
                    ->key('form-actions'),
            ]);
    }
}
