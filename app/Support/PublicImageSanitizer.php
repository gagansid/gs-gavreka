<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Server-side sanitizer for public CMS image uploads (`images/` and `attachments/`).
 * Validates real finfo MIME + bitmap signature, applies EXIF orientation if present,
 * downscales oversized dimensions, and re-encodes a clean bitmap via GD to strip all
 * EXIF GPS/camera metadata and trailing polyglot payloads.
 */
final class PublicImageSanitizer
{
    public const MAX_PIXELS = 36_000_000;

    /** @var array<string, int> */
    private const ALLOWED_TYPES = [
        'image/jpeg' => IMAGETYPE_JPEG,
        'image/png' => IMAGETYPE_PNG,
        'image/webp' => IMAGETYPE_WEBP,
    ];

    public static function store(
        UploadedFile $file,
        string $directory = 'images',
        string $disk = 'public',
        ?int $maxDimension = null,
    ): string {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath) || ! is_readable($realPath)) {
            throw ValidationException::withMessages(['file' => __('validation.image', ['attribute' => 'file'])]);
        }

        $sizeBytes = (int) filesize($realPath);
        $maxBytes = UploadLimits::effectiveKb() * 1024;
        if ($sizeBytes <= 0 || $sizeBytes > $maxBytes) {
            throw ValidationException::withMessages(['file' => __('validation.max.file', ['attribute' => 'file', 'max' => UploadLimits::effectiveKb()])]);
        }

        $head = (string) file_get_contents($realPath, false, null, 0, 512);
        if (preg_match('/<svg\b|<!doctype\s+svg|<\?(?:php|=)/i', $head) === 1) {
            throw ValidationException::withMessages(['file' => __('validation.image', ['attribute' => 'file'])]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = strtolower(trim((string) ($finfo->file($realPath) ?: '')));
        if (! isset(self::ALLOWED_TYPES[$detectedMime])) {
            throw ValidationException::withMessages(['file' => __('validation.image', ['attribute' => 'file'])]);
        }

        $info = @getimagesize($realPath);
        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);
        $imageType = (int) ($info[2] ?? 0);

        if (
            $info === false
            || $width <= 0
            || $height <= 0
            || ($width * $height) > self::MAX_PIXELS
            || $imageType !== self::ALLOWED_TYPES[$detectedMime]
        ) {
            throw ValidationException::withMessages(['file' => __('validation.image', ['attribute' => 'file'])]);
        }

        $ext = match ($detectedMime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        };

        $cleanDir = trim($directory, '/');
        $targetPath = ($cleanDir !== '' ? $cleanDir.'/' : '').Str::uuid7()->toString().'.'.$ext;

        $bytes = self::reencodeCleanBitmap($realPath, $detectedMime, $width, $height, $maxDimension);

        if (! Storage::disk($disk)->put($targetPath, $bytes, ['visibility' => 'public'])) {
            throw ValidationException::withMessages(['file' => __('validation.uploaded', ['attribute' => 'file'])]);
        }

        return $targetPath;
    }

    private static function reencodeCleanBitmap(
        string $realPath,
        string $mime,
        int $width,
        int $height,
        ?int $maxDimension,
    ): string {
        $source = match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($realPath) : false,
            'image/png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($realPath) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($realPath) : false,
            default => false,
        };

        if (! $source instanceof \GdImage) {
            throw ValidationException::withMessages(['file' => __('validation.image', ['attribute' => 'file'])]);
        }

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($realPath);
            $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
            $rotated = match ($orientation) {
                3 => @imagerotate($source, 180, 0),
                6 => @imagerotate($source, -90, 0),
                8 => @imagerotate($source, 90, 0),
                default => false,
            };
            if ($rotated instanceof \GdImage) {
                imagedestroy($source);
                $source = $rotated;
                $width = imagesx($source);
                $height = imagesy($source);
            }
        }

        $targetW = $width;
        $targetH = $height;
        if ($maxDimension !== null && $maxDimension >= 64 && ($width > $maxDimension || $height > $maxDimension)) {
            $ratio = min($maxDimension / $width, $maxDimension / $height);
            $targetW = max(1, (int) round($width * $ratio));
            $targetH = max(1, (int) round($height * $ratio));
        }

        $canvas = imagecreatetruecolor($targetW, $targetH);
        if (! $canvas instanceof \GdImage) {
            imagedestroy($source);
            throw ValidationException::withMessages(['file' => __('validation.image', ['attribute' => 'file'])]);
        }

        if (in_array($mime, ['image/png', 'image/webp'], true)) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $targetW, $targetH, $transparent);
        }

        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetW, $targetH, $width, $height);
        imagedestroy($source);

        ob_start();
        $encoded = match ($mime) {
            'image/jpeg' => imagejpeg($canvas, null, 88),
            'image/png' => imagepng($canvas, null, 6),
            'image/webp' => function_exists('imagewebp') && imagewebp($canvas, null, 86),
            default => false,
        };
        $buffer = (string) ob_get_clean();
        imagedestroy($canvas);

        if (! $encoded || $buffer === '') {
            throw ValidationException::withMessages(['file' => __('validation.image', ['attribute' => 'file'])]);
        }

        return $buffer;
    }
}
