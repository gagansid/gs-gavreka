<?php

namespace App\Filament\Pages\Auth;

use App\Services\Turnstile;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;

class Login extends \Filament\Auth\Pages\Login
{
    public ?string $turnstileToken = null;

    protected static string $layout = 'filament.auth-layout';

    public function getSubheading(): string
    {
        return __('ui.login_subheading');
    }

    public function getFormContentComponent(): Component
    {
        return parent::getFormContentComponent()->extraAttributes(['novalidate' => true]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            Grid::make(['default' => 2])->schema([
                $this->getRememberFormComponent(),
                View::make('filament.auth-password-help')->visible(fn () => filament()->hasPasswordReset()),
            ])->extraAttributes(['class' => 'gv-login-options']),
            View::make('filament.auth-turnstile')->visible(fn () => app(Turnstile::class)->enabled('login')),
        ]);
    }

    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        try {
            return parent::authenticate();
        } finally {
            $this->turnstileToken = null;
            $this->dispatch('turnstile-reset');
        }
    }

    protected function getCredentialsFromFormData(#[\SensitiveParameter] array $data): array
    {
        // Filament's encrypted MFA state is issued only after CAPTCHA and password validation.
        // A changed account must complete a new CAPTCHA; MFA itself keeps its own rate limit.
        $mfaUser = $this->getUserUndertakingMultiFactorAuthentication();
        if (! $mfaUser || $mfaUser->email !== $data['email']) {
            app(Turnstile::class)->verify('login', $this->turnstileToken, 'turnstileToken');
        }

        return parent::getCredentialsFromFormData($data);
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->prefixIcon(Heroicon::OutlinedEnvelope)->placeholder('nama@email.com');
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->hint(null)->prefixIcon(Heroicon::OutlinedLockClosed)->placeholder(__('ui.password'))->revealable();
    }
}
