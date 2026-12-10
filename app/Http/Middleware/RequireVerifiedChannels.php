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
    private const BLOCKED_UNVERIFIED_LIVEWIRE_COMPONENTS = [
        'filament.livewire.global-search',
    ];

    private const ALLOWED_LIVEWIRE_COMPONENT_SUFFIXES = [
        'account-security',
        'multi-factor',
        'logout',
    ];

    public static function hasUnverifiedRequiredChannels(?User $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        $settings = app(SiteSettings::class);
        $needEmail = (bool) $settings->get('require_email_verification', false) && ! $user->hasVerifiedEmailAddress();
        $needPhone = (bool) $settings->get('require_phone_verification', false) && ! $user->hasVerifiedPhone();

        return $needEmail || $needPhone;
    }

    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        if (! $user instanceof User || ! self::hasUnverifiedRequiredChannels($user)) {
            return $next($request);
        }

        if ($this->targetsBlockedLivewireComponent()) {
            abort(403);
        }

        if ($request->routeIs('filament.admin.auth.profile', 'filament.admin.auth.logout', 'filament.admin.auth.multi-factor-authentication.*', 'admin.verify-email-link')) {
            return $next($request);
        }

        if (preg_match('#^livewire(?:-[a-zA-Z0-9]+)?/#', $request->path()) === 1 && $this->isAllowedDirectLivewirePayload()) {
            return $next($request);
        }

        Notification::make()
            ->warning()
            ->title(__('security.verification_required_notice'))
            ->send();

        return redirect()->to(Filament::getProfileUrl() ?? '/admin/profile');
    }

    private function targetsBlockedLivewireComponent(): bool
    {
        $livewireRequest = request();
        if (! $livewireRequest->hasHeader('X-Livewire')) {
            return false;
        }

        $components = $livewireRequest->input('components');
        if (! is_array($components)) {
            return false;
        }

        foreach ($components as $component) {
            if (! is_array($component) || ! is_string($component['snapshot'] ?? null)) {
                continue;
            }
            $snapshot = json_decode($component['snapshot'], true);
            $name = strtolower((string) ($snapshot['memo']['name'] ?? ''));
            if (in_array($name, self::BLOCKED_UNVERIFIED_LIVEWIRE_COMPONENTS, true)) {
                return true;
            }
        }

        return false;
    }

    private function isAllowedDirectLivewirePayload(): bool
    {
        $components = request()->input('components');
        if (! is_array($components) || $components === []) {
            return false;
        }

        foreach ($components as $component) {
            if (! is_array($component) || ! is_string($component['snapshot'] ?? null)) {
                return false;
            }
            $snapshot = json_decode($component['snapshot'], true);
            $name = strtolower((string) ($snapshot['memo']['name'] ?? ''));
            $path = trim((string) ($snapshot['memo']['path'] ?? ''), '/');

            if ($name === '' || in_array($name, self::BLOCKED_UNVERIFIED_LIVEWIRE_COMPONENTS, true)) {
                return false;
            }

            $allowedPath = in_array($path, ['admin/profile', 'profile'], true)
                || str_contains($path, 'multi-factor-authentication');
            $allowedName = collect(self::ALLOWED_LIVEWIRE_COMPONENT_SUFFIXES)
                ->contains(fn (string $suffix): bool => str_contains($name, $suffix));

            if (! $allowedPath && ! $allowedName) {
                return false;
            }
        }

        return true;
    }
}
