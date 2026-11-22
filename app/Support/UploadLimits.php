<?php

namespace App\Support;

use App\Services\SiteSettings;

/**
 * The upload limit shown and enforced by the form is never higher than what PHP accepts, so files are
 * rejected in the browser with a clear size message instead of failing on the server ("gagal diunggah").
 */
final class UploadLimits
{
    public static function bytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3, 'm' => $number * 1024 ** 2, 'k' => $number * 1024, default => $number,
        };
    }

    /** PHP's effective per-file limit in KB (smallest of upload_max_filesize and post_max_size; 0 = unlimited). */
    public static function serverKb(): int
    {
        $limits = array_filter([self::bytes((string) ini_get('upload_max_filesize')), self::bytes((string) ini_get('post_max_size'))]);

        return $limits ? intdiv(min($limits), 1024) : PHP_INT_MAX;
    }

    public static function settingKb(): int
    {
        return max(1, (int) app(SiteSettings::class)->get('upload_max_kb', 5120));
    }

    public static function effectiveKb(): int
    {
        return min(self::settingKb(), self::serverKb());
    }
}
