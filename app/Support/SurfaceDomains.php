<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Resolves Gavreka's three surfaces (public website, admin panel, client portal)
 * across subdomain mode (.env domains configured) and local path mode (null domains).
 */
final class SurfaceDomains
{
    public static function publicDomain(): ?string
    {
        return self::normalize(config('gavreka.domains.public'));
    }

    public static function adminDomain(): ?string
    {
        return self::normalize(config('gavreka.domains.admin'));
    }

    public static function clientDomain(): ?string
    {
        return self::normalize(config('gavreka.domains.client'));
    }

    public static function isPublicHost(Request $request): bool
    {
        return self::matchesHost($request, self::publicDomain());
    }

    public static function isAdminHost(Request $request): bool
    {
        return self::matchesHost($request, self::adminDomain());
    }

    public static function isClientHost(Request $request): bool
    {
        return self::matchesHost($request, self::clientDomain());
    }

    public static function isAdminRequest(Request $request): bool
    {
        $adminDomain = self::adminDomain();
        if ($adminDomain !== null) {
            return self::matchesHost($request, $adminDomain);
        }

        return $request->is('admin', 'admin/*');
    }

    public static function isClientRequest(Request $request): bool
    {
        $clientDomain = self::clientDomain();
        if ($clientDomain !== null) {
            return self::matchesHost($request, $clientDomain);
        }

        return $request->is('client', 'client/*');
    }

    public static function isPrivateSurface(Request $request): bool
    {
        return self::isAdminRequest($request) || self::isClientRequest($request);
    }

    private static function matchesHost(Request $request, ?string $domain): bool
    {
        return $domain !== null && strcasecmp($request->getHost(), $domain) === 0;
    }

    private static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : strtolower($trimmed);
    }
}
