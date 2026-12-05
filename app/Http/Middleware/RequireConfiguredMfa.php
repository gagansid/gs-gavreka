<?php

namespace App\Http\Middleware;

use App\Services\SiteSettings;
use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

class RequireConfiguredMfa extends EnsureMultiFactorAuthenticationIsEnabled
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! app(SiteSettings::class)->get('require_2fa', false)) {
            return $next($request);
        }

        if (! $request->user()) {
            return $next($request);
        }

        if (Filament::getCurrentPanel() === null) {
            Filament::setCurrentPanel(Filament::getPanel('admin'));
        }

        return parent::handle($request, $next);
    }
}
