<?php

namespace App\Filament\Client\Pages\Auth;

use App\Services\Analytics\VisitRecorder;
use App\Services\AuthSessionConfig;
use App\Services\Turnstile;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\RateLimiter;

class ClientLogin extends Login
{
    public ?string $turnstileToken = null;

    protected static string $layout = 'filament.client-auth-layout';

    public function getSubheading(): string
    {
        return __('client.portal_login_subheading');
    }

    public function getFormContentComponent(): Component
    {
        return parent::getFormContentComponent()->extraAttributes(['novalidate' => true]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            RenderHook::make(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE),
            $this->getFormContentComponent(),
            $this->getMultiFactorChallengeFormContentComponent(),
            RenderHook::make(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER),
        ]);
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
        $throttleKey = 'client-login:'.VisitRecorder::hash((string) request()->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            Notification::make()
                ->title(__('filament-panels::auth/pages/login.notifications.throttled.title', [
                    'seconds' => $seconds,
                    'minutes' => (int) ceil($seconds / 60),
                ]))
                ->body(__('filament-panels::auth/pages/login.notifications.throttled.body', [
                    'seconds' => $seconds,
                    'minutes' => (int) ceil($seconds / 60),
                ]))
                ->danger()
                ->send();

            return null;
        }

        RateLimiter::hit($throttleKey, 60);
        AuthSessionConfig::apply();

        try {
            $response = parent::authenticate();
            if ($response !== null) {
                RateLimiter::clear($throttleKey);
                $this->clearRateLimiter('authenticate');
            }

            return $response;
        } finally {
            $this->turnstileToken = null;
            $this->dispatch('turnstile-reset');
        }
    }

    protected function getCredentialsFromFormData(#[\SensitiveParameter] array $data): array
    {
        $mfaUser = $this->getUserUndertakingMultiFactorAuthentication();
        if (! $mfaUser || $mfaUser->email !== $data['email']) {
            app(Turnstile::class)->verify('login', $this->turnstileToken, 'turnstileToken');
        }

        return parent::getCredentialsFromFormData($data);
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()
            ->prefixIcon(Heroicon::OutlinedEnvelope)
            ->placeholder('nama@email.com');
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()
            ->hint(null)
            ->prefixIcon(Heroicon::OutlinedLockClosed)
            ->placeholder(__('ui.password'))
            ->revealable();
    }

    protected function getRememberFormComponent(): Component
    {
        return parent::getRememberFormComponent()
            ->label(__('ui.remember_me_days', ['days' => AuthSessionConfig::rememberDays()]));
    }
}
