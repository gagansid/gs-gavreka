<?php

namespace App\Services;

use App\Models\ContentRevision;
use App\Models\PostTranslation;
use App\Models\PublicationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContentHistory
{
    public const FIELDS = ['title', 'excerpt', 'body', 'seo_title', 'seo_description'];

    public static function type(Model $m): string
    {
        return $m instanceof PostTranslation ? 'post' : 'project';
    }

    public static function record(Model $m, ?array $snapshot = null): void
    {
        ContentRevision::create(['content_type' => self::type($m), 'translation_id' => $m->id, 'locale' => $m->locale,
            'snapshot' => $snapshot ?? $m->only(self::FIELDS), 'actor_id' => auth()->id(), 'created_at' => now()]);
    }

    public static function validateSlug(Model $m): void
    {
        if (DB::table('content_slug_aliases')->where('content_type', self::type($m))->where('locale', $m->locale)->where('slug', $m->slug)->where('translation_id', '!=', $m->id ?? '')->exists()) {
            throw ValidationException::withMessages(['slug' => __('editor.slug_reserved')]);
        }
    }

    public static function changed(Model $m): void
    {
        if ($m->wasChanged(['slug', 'locale']) && ! ($m->skipSlugAlias ?? false)) {
            DB::table('content_slug_aliases')->insertOrIgnore(['id' => (string) Str::uuid7(), 'content_type' => self::type($m), 'translation_id' => $m->id,
                'locale' => $m->getRawOriginal('locale'), 'slug' => $m->getRawOriginal('slug'), 'created_at' => now()]);
        }
        if ($m->wasChanged(self::FIELDS)) {
            if (! ContentRevision::where('content_type', self::type($m))->where('translation_id', $m->id)->exists()) {
                self::record($m, collect(self::FIELDS)->mapWithKeys(fn ($key) => [$key => $m->getRawOriginal($key)])->all());
            }
            self::record($m);
        }
        $m->skipSlugAlias = false;
    }

    public static function restore(Model $parent, string $revisionId): void
    {
        Gate::authorize('update', $parent);
        DB::transaction(function () use ($parent, $revisionId) {
            $parent = $parent->newQuery()->whereKey($parent->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('update', $parent);
            abort_unless(auth()->user()?->is_active && auth()->user()->can('dashboard.access'), 403);
            $revision = ContentRevision::findOrFail($revisionId);
            $translation = $parent->translations()->whereKey($revision->translation_id)->lockForUpdate()->firstOrFail();
            abort_unless($revision->content_type === self::type($translation), 404);
            Gate::authorize('update', $translation);
            $translation->fill(Arr::only($revision->snapshot, self::FIELDS));
            $translation->publication_status_id = PublicationStatus::where('code', 'draft')->value('id');
            $translation->save();
            activity('gavreka')->performedOn($translation)->causedBy(auth()->user())->event('revision_restored')->withProperties(['revision_id' => $revision->id])->log('Content revision restored to draft');
        });
    }
}
