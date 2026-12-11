<?php

namespace App\Http\Middleware;

use App\Services\AuthSessionConfig;
use App\Services\SiteSettings;
use App\Support\PlatformFeatures;
use App\Support\SurfaceDomains;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;

class WebsiteContext
{
    public function handle(Request $request, Closure $next)
    {
        $settings = app(SiteSettings::class);
        if (! PlatformFeatures::cmsWebsite() && $request->routeIs('site.*')) {
            abort(404);
        }
        if (! PlatformFeatures::paymentEngine() && ($request->routeIs('payments.*', 'admin.client-payments.*', 'client.payments.*') || $request->is('webhooks/payments/*', 'payments/return/*'))) {
            abort(404);
        }
        if (! PlatformFeatures::clientProjects() && (SurfaceDomains::isClientRequest($request) || $request->routeIs('client.*', 'filament.client.*'))) {
            abort(404);
        }
        $locale = $request->route('locale') ?? $request->user()?->locale ?? config('app.locale');
        abort_unless(array_key_exists($locale, config('gavreka.locales')), 404);
        app()->setLocale($locale);
        if ($request->user() && (! $request->user()->is_active || $request->user()->trashed())) {
            auth()->logout();
            $request->session()->invalidate();
            abort(403);
        }
        $isLivewireEndpoint = (bool) preg_match('#^livewire(?:-[a-zA-Z0-9]+)?/#', $request->path());
        $isPaymentWebhook = $request->is('webhooks/payments/*');
        $isPaymentReturn = $request->routeIs('payments.return') || $request->is('payments/return/*');
        $isDocumentVerify = $request->routeIs('documents.verify') || $request->is('verify/document');
        $isClientSurface = SurfaceDomains::isClientRequest($request);
        $surfaceInMaintenance = $isClientSurface
            ? (bool) $settings->get('client_portal_maintenance', false)
            : (bool) $settings->get('maintenance', false);

        if ($surfaceInMaintenance && ! SurfaceDomains::isAdminRequest($request) && ! ($request->user()?->can('settings.general.update')) && ! $isLivewireEndpoint && ! $isPaymentWebhook && ! $isPaymentReturn && ! $isDocumentVerify) {
            $message = (string) ($settings->get('maintenance_message_'.app()->getLocale()) ?: __('site.maintenance'));
            $request->attributes->set('maintenance_message', $message); // read by PublicError without touching the database
            abort(503, $message);
        }
        View::share('site', $settings);
        AuthSessionConfig::apply($settings);
        $response = $next($request);
        if ((! $settings->get('search_indexing', false) || SurfaceDomains::isPrivateSurface($request)) && ! $response->headers->has('X-Robots-Tag')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        if (! $response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'self'");
        }
        if (app()->isProduction() && $request->isSecure() && ! $response->headers->has('Strict-Transport-Security')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
