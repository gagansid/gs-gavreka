<?php

namespace App\Http\Middleware;

use App\Services\Analytics\VisitRecorder;
use App\Support\PlatformFeatures;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RecordWebsiteVisit
{
    private static bool $tableReady = false;

    public function handle(Request $request, Closure $next)
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (PlatformFeatures::visitorAnalytics() && $request->isMethod('GET') && $request->routeIs('site.*')
            && ! $request->user() && ! $request->expectsJson() && $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && ! str_contains(strtolower($request->header('Purpose', '').$request->header('Sec-Purpose', '')), 'prefetch')) {
            try {
                if (! self::$tableReady) {
                    if (! Schema::hasTable('website_visits')) {
                        return;
                    }
                    self::$tableReady = true;
                }
                app(VisitRecorder::class)->record($request);
            } catch (Throwable) {
                // Do not report SQL bindings: they can contain visitor information.
                Log::warning('Website analytics could not record a visit.');
            }
        }
    }
}
