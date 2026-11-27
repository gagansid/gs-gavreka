<?php

namespace App\Services;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

/**
 * Applies admin-configured authentication session settings (such as Remember Me duration)
 * consistently across web, Admin Panel, and Buyer Portal login guards.
 */
final class AuthSessionConfig
{
    public const DEFAULT_REMEMBER_DAYS = 30;

    public const MIN_REMEMBER_DAYS = 1;

    public const MAX_REMEMBER_DAYS = 365;

    public static function rememberDays(?SiteSettings $settings = null): int
    {
        $raw = null;

        if ($settings !== null) {
            $raw = $settings->get('remember_me_days');
        } elseif (Schema::hasTable('settings')) {
            $raw = app(SiteSettings::class)->get('remember_me_days');
        }

        if ($raw === null || ! is_numeric($raw)) {
            return self::DEFAULT_REMEMBER_DAYS;
        }

        return max(self::MIN_REMEMBER_DAYS, min(self::MAX_REMEMBER_DAYS, (int) $raw));
    }

    public static function rememberMinutes(?SiteSettings $settings = null): int
    {
        return self::rememberDays($settings) * 1440;
    }

    public static function apply(?SiteSettings $settings = null): int
    {
        $minutes = self::rememberMinutes($settings);

        Config::set('auth.guards.web.remember', $minutes);

        $webGuard = Auth::guard('web');
        if (method_exists($webGuard, 'setRememberDuration')) {
            $webGuard->setRememberDuration($minutes);
        }

        if (Filament::getCurrentPanel() !== null) {
            $filamentGuard = Filament::auth();
            if ($filamentGuard !== $webGuard && method_exists($filamentGuard, 'setRememberDuration')) {
                $filamentGuard->setRememberDuration($minutes);
            }
        }

        return $minutes;
    }
}
