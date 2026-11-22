<?php

namespace App\Services;

use App\Filament\Resources\MediaResource;
use App\Models\Media;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Lets articles/projects reuse files from the Media library instead of uploading again. Only media the
 * user may view (media.view + ownership, or media.view_all) can be picked; the check is repeated on save.
 */
class MediaLibrary
{
    public const GALLERY_MAX = 8;

    /** @return array<string, string> */
    public static function options(): array
    {
        return MediaResource::canViewAny()
            ? MediaResource::getEloquentQuery()->withoutTrashed()->orderBy('name')->pluck('name', 'id')->all()
            : [];
    }

    /** Applies picked media to form data before persistence and removes the helper fields. */
    public static function apply(array $data): array
    {
        if ($id = $data['cover_media_id'] ?? null) {
            $data['cover_image'] = self::authorized($id)->path;
        }
        if ($ids = array_filter((array) ($data['gallery_media_ids'] ?? []))) {
            $gallery = array_values(array_unique(array_merge(array_values((array) ($data['gallery'] ?? [])), array_map(fn ($id) => self::authorized($id)->path, $ids))));
            if (count($gallery) > self::GALLERY_MAX) {
                throw ValidationException::withMessages(['data.gallery_media_ids' => __('validation.max.array', ['attribute' => __('fields.gallery'), 'max' => self::GALLERY_MAX])]);
            }
            $data['gallery'] = $gallery;
        }
        unset($data['cover_media_id'], $data['gallery_media_ids']);

        return $data;
    }

    private static function authorized(string $id): Media
    {
        $media = Media::findOrFail($id);
        Gate::authorize('view', $media);

        return $media;
    }
}
