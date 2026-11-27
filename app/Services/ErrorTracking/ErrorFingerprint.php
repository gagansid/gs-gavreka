<?php

namespace App\Services\ErrorTracking;

/**
 * Produces stable SHA-256 fingerprints so repeated occurrences of the same error
 * collapse into one deduplicated SystemErrorLog issue even when IDs/timestamps vary.
 */
final class ErrorFingerprint
{
    public static function normalizeMessage(string $message): string
    {
        $normalized = trim($message);

        // Replace UUIDs.
        $normalized = preg_replace('/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/i', '{uuid}', $normalized) ?? $normalized;

        // Replace ISO timestamps and date-times.
        $normalized = preg_replace('/\b\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?\b/', '{timestamp}', $normalized) ?? $normalized;

        // Replace IPv4 addresses.
        $normalized = preg_replace('/\b\d{1,3}(?:\.\d{1,3}){3}\b/', '{ip}', $normalized) ?? $normalized;

        // Replace emails.
        $normalized = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '{email}', $normalized) ?? $normalized;

        // Replace long hex hashes / tokens.
        $normalized = preg_replace('/\b[0-9a-f]{16,}\b/i', '{hex}', $normalized) ?? $normalized;

        // Replace standalone numbers (IDs, ports, timestamps) while keeping HTTP/SQL codes intact when prefixed.
        $normalized = preg_replace('/(?<![A-Za-z_])\d{2,}(?![A-Za-z_])/', '{n}', $normalized) ?? $normalized;

        // Collapse whitespace and cap length.
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? $normalized;

        return mb_substr($normalized, 0, 400);
    }

    public static function compute(
        string $identifier,
        ?string $filePath,
        ?int $fileLine,
        string $source,
        string $message,
        ?int $httpStatus = null,
    ): string {
        $parts = [
            strtolower(trim($identifier)),
            strtolower(trim((string) $filePath)),
            (string) ($fileLine ?? 0),
            strtolower(trim($source)),
            (string) ($httpStatus ?? 0),
            self::normalizeMessage($message),
        ];

        return hash('sha256', implode('|', $parts));
    }
}
