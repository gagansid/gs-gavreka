<?php

namespace App\Http\Responses;

use App\Support\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PublicError
{
    public function __invoke(Response $response, Request $request): Response
    {
        $status = $response->getStatusCode();
        if ($status < 400 || $response instanceof JsonResponse || $request->expectsJson() || $request->is('livewire*') || $request->hasHeader('X-Livewire')) {
            return $response;
        }
        if ($request->is('webhooks/*')) {
            return response()->json([
                'status' => 'error',
                'http_status' => $status,
            ], $status)
                ->header('X-Content-Type-Options', 'nosniff')
                ->header('Cache-Control', 'no-store, private');
        }
        $locale = Locales::supports($request->segment(1)) ? $request->segment(1) : Locales::default();
        app()->setLocale($locale);
        $key = in_array($status, [401, 403, 404, 405, 410, 419, 422, 429, 500, 503], true) ? $status : ($status >= 500 ? 500 : 404);
        // No settings/database/asset manifest dependency: still renders during an outage.
        $message = $status === 503 ? $request->attributes->get('maintenance_message') : null;
        $response->setContent(view('errors.public', compact('status', 'key', 'locale', 'message'))->render());
        $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $response->headers->set('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'self'");
        $response->headers->remove('Content-Length');

        return $response;
    }
}
