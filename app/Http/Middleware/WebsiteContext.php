<?php

namespace App\Http\Middleware;

use App\Services\SiteSettings;
use App\Support\SurfaceDomains;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\View;

class WebsiteContext
{
    public function handle(Request $request, Closure $next)
    {
        $settings = app(SiteSettings::class);
        $locale = $request->route('locale') ?? $request->user()?->locale ?? config('app.locale');
        abort_unless(array_key_exists($locale, config('gavreka.locales')), 404);
        app()->setLocale($locale);
        if ($request->user() && (! $request->user()->is_active || $request->user()->trashed())) {
            auth()->logout();
            $request->session()->invalidate();
            abort(403);
        }
        if ($settings->get('maintenance', false) && ! SurfaceDomains::isAdminRequest($request) && ! ($request->user()?->can('settings.general.update')) && ! $request->is('livewire/*')) {
            $message = (string) ($settings->get('maintenance_message_'.app()->getLocale()) ?: __('site.maintenance'));
            $request->attributes->set('maintenance_message', $message); // read by PublicError without touching the database
            abort(503, $message);
        }
        View::share('site', $settings);
        Config::set('mail.from.name', $settings->get('mail_from_name', config('mail.from.name')));
        Config::set('mail.from.address', $settings->get('mail_from_address', config('mail.from.address')));
        if ($settings->get('smtp_host')) {
            Config::set('mail.default', 'smtp');
            foreach (['host', 'port', 'username', 'password'] as $key) {
                Config::set('mail.mailers.smtp.'.$key, $settings->get('smtp_'.$key));
            }
            Config::set('mail.mailers.smtp.scheme', $settings->get('smtp_scheme', 'smtp'));
        }
        $response = $next($request);
        if ((! $settings->get('search_indexing', false) || SurfaceDomains::isPrivateSurface($request)) && ! $response->headers->has('X-Robots-Tag')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        return $response;
    }
}
