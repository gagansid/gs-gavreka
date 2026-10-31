<?php

namespace App\Http\Middleware;

use App\Services\SiteSettings;
use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Illuminate\Http\Request;

class RequireConfiguredMfa extends EnsureMultiFactorAuthenticationIsEnabled
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! app(SiteSettings::class)->get('require_2fa', false)) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
