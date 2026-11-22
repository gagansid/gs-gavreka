<?php

namespace App\Services;

use App\Models\ContentRevision;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\PublicationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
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

    /** Redirect aliases of a content's translations, newest first. */
    public static function aliases(Model $parent): Collection
    {
        $translations = $parent->translations()->get(['id', 'locale', 'slug'])->keyBy('id');

        return DB::table('content_slug_aliases')->where('content_type', $parent instanceof Post ? 'post' : 'project')
            ->whereIn('translation_id', $translations->keys())->orderByDesc('created_at')->get()
            ->map(fn ($alias) => (object) ['id' => $alias->id, 'locale' => $alias->locale, 'slug' => $alias->slug, 'target' => $translations[$alias->translation_id]->slug ?? null, 'translation_id' => $alias->translation_id, 'created_at' => $alias->created_at]);
    }

    /**
     * Releases redirect aliases so their slugs can be used again. Requires update rights on the content and
     * publication.publish (a released slug stops redirecting public links). Each release is audited.
     *
     * @param  array<int, string>  $ids
     */
    public static function releaseAliases(Model $parent, array $ids): int
    {
        Gate::authorize('update', $parent);
        abort_unless(auth()->user()?->is_active && auth()->user()->can('dashboard.access') && auth()->user()->can('publication.publish'), 403);

        return DB::transaction(function () use ($parent, $ids) {
            $released = 0;
            foreach (self::aliases($parent)->whereIn('id', $ids) as $alias) {
                DB::table('content_slug_aliases')->where('id', $alias->id)->delete();
                $translation = $parent->translations()->find($alias->translation_id);
                activity('gavreka')->performedOn($translation)->causedBy(auth()->user())->event('slug_alias_released')
                    ->withProperties(['old' => ['slug_alias' => $alias->slug], 'attributes' => ['slug_alias' => null], 'changed_fields' => ['slug_alias'], 'locale' => $alias->locale])
                    ->log('Slug alias released');
                $released++;
            }

            return $released;
        });
    }
}
