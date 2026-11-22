<?php

namespace App\Services;

use App\Models\PageTranslation;
use App\Models\PostTranslation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Slugs are unique among active translations only (unique locale + slug + trashed_key). A translation in
 * Trash, or whose parent is in Trash, carries its own id as trashed_key so its slug can be reused. On
 * restore, a slug taken in the meantime gets a numeric suffix; the rename is audited explicitly and is not
 * recorded as a redirect alias, because the old slug now belongs to other content.
 */
class TrashedSlugs
{
    public static function release(Model $translation): void
    {
        DB::table($translation->getTable())->where('id', $translation->getKey())->update(['trashed_key' => $translation->getKey()]);
        $translation->trashed_key = $translation->getKey();
        $translation->syncOriginalAttribute('trashed_key');
    }

    public static function releaseFor(Model $parent): void
    {
        foreach ($parent->translations as $translation) {
            self::release($translation);
        }
    }

    /** Called while restoring: reclaims the slug, renaming it when another active translation took it. */
    public static function reclaim(Model $translation): void
    {
        if ($translation->content()->withTrashed()->first()?->trashed()) {
            return; // stays released until the parent leaves Trash
        }
        self::reclaimForParentRestore($translation);
    }

    /** Parent restore: the parent is still flagged trashed during its restoring event, so skip that check. */
    public static function reclaimForParentRestore(Model $translation): void
    {
        $original = $translation->slug;
        $slug = self::available($translation, $original);
        $translation->trashed_key = '';
        if ($slug !== $original) {
            $translation->slug = $slug;
            $translation->skipSlugAlias = true;
            $translation->slugRenamedOnRestore = $original;
        }
    }

    public static function audit(Model $translation): void
    {
        if ($from = $translation->slugRenamedOnRestore) {
            activity('gavreka')->performedOn($translation)->causedBy(auth()->user())->event('slug_renamed_on_restore')
                ->withProperties(['old' => ['slug' => $from], 'attributes' => ['slug' => $translation->slug], 'changed_fields' => ['slug']])
                ->log(class_basename($translation).': slug renamed on restore');
            $translation->slugRenamedOnRestore = null;
        }
    }

    public static function taken(Model $translation, string $slug): bool
    {
        $type = match (true) {
            $translation instanceof PostTranslation => 'post',
            $translation instanceof PageTranslation => 'page',
            default => 'project',
        };

        return DB::table($translation->getTable())->where('locale', $translation->locale)->where('slug', $slug)->where('trashed_key', '')->where('id', '!=', (string) $translation->getKey())->exists()
            || DB::table('content_slug_aliases')->where('content_type', $type)->where('locale', $translation->locale)->where('slug', $slug)->where('translation_id', '!=', $translation->getKey())->exists();
    }

    private static function available(Model $translation, string $slug): string
    {
        if (! self::taken($translation, $slug)) {
            return $slug;
        }
        for ($i = 2; ; $i++) {
            $candidate = Str::limit($slug, 170, '').'-'.$i;
            if (! self::taken($translation, $candidate)) {
                return $candidate;
            }
        }
    }
}
