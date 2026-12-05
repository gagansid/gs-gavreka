<?php

namespace App\Filament\Pages\Auth;

use App\Services\MailRuntimeConfig;
use App\Services\Turnstile;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Facades\Password;
use LogicException;
use SensitiveParameter;

/**
 * Hardened password reset request page with Turnstile verification (when login Turnstile is enabled)
 * and anti-enumeration handling (never reveals whether an email exists in the system).
 */
class RequestPasswordReset extends BaseRequestPasswordReset
{
    public ?string $turnstileToken = null;

    protected static string $layout = 'filament.auth-layout';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            View::make('filament.auth-turnstile')
                ->visible(fn (): bool => app(Turnstile::class)->enabled('login')),
        ]);
    }

    #[Exposed]
    public function request(): void
    {
        try {
            $this->rateLimit(2);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return;
        }

        try {
            app(Turnstile::class)->verify('login', $this->turnstileToken, 'turnstileToken');

            $data = $this->form->getState();

            MailRuntimeConfig::apply();

            $status = Password::broker(Filament::getAuthPasswordBroker())->sendResetLink(
                $this->getCredentialsFromFormData($data),
                function (CanResetPassword $user, #[SensitiveParameter] string $token): void {
                    if (
                        ($user instanceof FilamentUser) &&
                        (! $user->canAccessPanel(Filament::getCurrentOrDefaultPanel()))
                    ) {
                        return;
                    }

                    if (! method_exists($user, 'notify')) {
                        $userClass = $user::class;

                        throw new LogicException("Model [{$userClass}] does not have a [notify()] method.");
                    }

                    $notification = app(ResetPasswordNotification::class, ['token' => $token]);
                    $notification->url = Filament::getResetPasswordUrl($token, $user);

                    $user->notify($notification);

                    if (class_exists(PasswordResetLinkSent::class)) {
                        event(new PasswordResetLinkSent($user));
                    }
                },
            );
        } finally {
            $this->turnstileToken = null;
            $this->dispatch('turnstile-reset');
        }

        if ($status === Password::RESET_THROTTLED) {
            $this->getFailureNotification($status)?->send();

            return;
        }

        // Anti-enumeration: return the exact same confirmation for both existing and unknown emails.
        $this->getSentNotification(Password::RESET_LINK_SENT)?->send();
        $this->form->fill();
    }
}
