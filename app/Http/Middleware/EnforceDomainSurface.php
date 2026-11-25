<?php

namespace App\Http\Middleware;

use App\Support\SurfaceDomains;
use Closure;
use Illuminate\Http\Request;

/**
 * Enforces surface boundaries and noindex headers across public, admin, and client hosts.
 */
class EnforceDomainSurface
{
    public function handle(Request $request, Closure $next)
    {
        $isPrivateHost = SurfaceDomains::isAdminHost($request) || SurfaceDomains::isClientHost($request);

        if ($isPrivateHost && ($request->routeIs('site.*', 'site.sitemap') || $request->path() === 'sitemap.xml')) {
            abort(404);
        }

        if (SurfaceDomains::isPublicHost($request) && SurfaceDomains::adminDomain() !== null && $request->is('admin', 'admin/*')) {
            abort(404);
        }

        if (SurfaceDomains::isPublicHost($request) && SurfaceDomains::clientDomain() !== null && $request->is('client', 'client/*')) {
            abort(404);
        }

        $response = $next($request);

        if (SurfaceDomains::isPrivateSurface($request) && ! $response->headers->has('X-Robots-Tag')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
