<?php

namespace App\Services\Queue;

use App\Services\ErrorTracking\ErrorSanitizer;

/**
 * Redacts secrets, credentials, tokens, and PII excerpts before any queue job metadata,
 * payload summary, step context, or stack trace is written to queue_job_runs or queue_job_events.
 */
final class QueuePayloadSanitizer
{
    public static function sanitizeString(?string $value, int $maxLength = 2000): string
    {
        return ErrorSanitizer::sanitizeString($value, $maxLength);
    }

    /**
     * @param  array<mixed, mixed>  $data
     * @return array<mixed, mixed>
     */
    public static function sanitizeArray(array $data): array
    {
        return ErrorSanitizer::sanitizeArray($data);
    }

    /**
     * @return array<int, array{index: int, file: string, line: ?int, call: string, is_app: bool}>
     */
    public static function formatTrace(\Throwable $e): array
    {
        return ErrorSanitizer::formatTrace($e);
    }

    public static function maskEmail(?string $email): ?string
    {
        $trimmed = trim((string) $email);
        if ($trimmed === '' || ! str_contains($trimmed, '@')) {
            return null;
        }

        [$local, $domain] = explode('@', $trimmed, 2);
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $visible.'***@'.$domain;
    }

    public static function maskPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\s+/', '', trim((string) $phone));
        if ($digits === null || $digits === '') {
            return null;
        }

        $len = strlen($digits);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        return substr($digits, 0, 4).str_repeat('*', max(3, $len - 7)).substr($digits, -3);
    }
}
