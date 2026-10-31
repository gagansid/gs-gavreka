<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

class AuditPresentation
{
    public static function images(string $key, mixed $value, array $snapshot): array
    {
        $field = $key === 'value' ? ($snapshot['key'] ?? '') : $key;
        if (! in_array($field, ['cover_image', 'gallery', 'path', 'avatar', 'logo', 'favicon', 'share_image'], true)) {
            return [];
        }
        if (is_string($value) && str_starts_with($value, '[')) {
            $value = json_decode($value, true);
        }
        $paths = is_array($value) ? $value : [$value];

        return array_values(array_filter($paths, fn ($path) => is_string($path) && ! str_contains($path, '..') && preg_match('#^(images|attachments)/[a-zA-Z0-9/_-]+\.(png|jpe?g|webp)$#i', $path) && Storage::disk('public')->exists($path)));
    }
}
