<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SiteSettings;
use Closure;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;

class RequireVerifiedChannels
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        $settings = app(SiteSettings::class);
        $needEmail = (bool) $settings->get('require_email_verification', false) && ! $user->hasVerifiedEmailAddress();
        $needPhone = (bool) $settings->get('require_phone_verification', false) && ! $user->hasVerifiedPhone();

        if (! $needEmail && ! $needPhone) {
            return $next($request);
        }

        if (
            $request->routeIs('filament.admin.auth.profile', 'filament.admin.auth.logout', 'filament.admin.auth.multi-factor-authentication.*', 'admin.verify-email-link')
            || $request->is('livewire/*')
            || str_contains((string) $request->path(), 'livewire-')
        ) {
            return $next($request);
        }

        Notification::make()
            ->warning()
            ->title(__('security.verification_required_notice'))
            ->send();

        return redirect()->to(Filament::getProfileUrl() ?? '/admin/profile');
    }
}
