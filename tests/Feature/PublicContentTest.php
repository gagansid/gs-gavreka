<?php

namespace Tests\Feature;

use App\Filament\Resources\PostTranslationHandlers\CreateRecord;
use App\Http\Controllers\Website\SiteController;
use App\Models\Activity;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ProjectTranslation;
use App\Models\PublicationStatus;
use App\Models\Tag;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PublicContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
    }

    private function user(string $role = 'Owner'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function statusId(string $code): string
    {
        return PublicationStatus::where('code', $code)->value('id');
    }

    private function article(User $author, string $slug, string $code = 'published', string $locale = 'id', array $extra = []): PostTranslation
    {
        $post = Post::create(['author_id' => $author->id]);

        return PostTranslation::create(array_merge(['post_id' => $post->id, 'locale' => $locale, 'title' => 'Judul '.$slug, 'slug' => $slug, 'excerpt' => 'Ringkasan '.$slug, 'body' => 'Isi '.$slug, 'publication_status_id' => $this->statusId($code)], $extra));
    }

    private function project(User $author, string $slug, string $code = 'published', string $locale = 'id'): ProjectTranslation
    {
        $project = Project::create(['author_id' => $author->id, 'project_status_id' => ProjectStatus::where('code', 'in_development')->value('id')]);

        return $project->translations()->create(['locale' => $locale, 'title' => 'Proyek '.$slug, 'slug' => $slug, 'body' => 'Isi', 'publication_status_id' => $this->statusId($code)]);
    }

    // Point 6
    public function test_republishing_after_archive_keeps_first_publication_date(): void
    {
        $this->travelTo(now()->subDays(10));
        $this->actingAs($this->user());
        $translation = $this->article(auth()->user(), 'arsip');
        $first = $translation->fresh()->first_published_at;
        $this->assertNotNull($first);
        $this->travelBack();

        $translation->update(['publication_status_id' => $this->statusId('archived')]);
        $this->assertNull($translation->fresh()->published_at);
        $this->assertEquals($first, $translation->fresh()->first_published_at);
        $translation->update(['publication_status_id' => $this->statusId('published')]);
        $fresh = $translation->fresh();
        $this->assertTrue($fresh->published_at->isAfter($first));
        $this->assertEquals($first, $fresh->first_published_at);
        $this->assertEquals($first, $fresh->publicDate());
        $this->get('/id/blog/arsip')->assertOk()->assertSee($first->toAtomString(), false);
    }

    public function test_scheduler_uses_scheduled_time_within_tolerance(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $due = now()->toImmutable()->addMinutes(5)->startOfMinute();
        $onTime = $this->article($owner, 'tepat', 'scheduled', 'id', ['scheduled_at' => $due]);
        $late = $this->article($owner, 'telat', 'scheduled', 'id', ['scheduled_at' => now()->addMinutes(5)]);
        DB::table('post_translations')->where('id', $late->id)->update(['scheduled_at' => now()->subHours(5)]);
        auth()->logout();

        $this->travelTo($due->addMinutes(2));
        $this->artisan('gavreka:publish-scheduled')->assertSuccessful();
        $this->assertEquals($due, $onTime->fresh()->published_at);
        $this->assertEquals($due, $onTime->fresh()->first_published_at);
        $this->assertTrue($late->fresh()->published_at->greaterThanOrEqualTo(now()->subSecond()));
        $this->assertSame('published', $late->fresh()->publicationStatus->code);
    }

    // Point 7
    public function test_author_profile_requires_active_account_with_published_content_in_locale(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $writer = $this->user('Creator');
        $member = $this->user('Creator');
        $silent = $this->user('Creator');
        $this->article($writer, 'tulisan-id');
        $this->article($silent, 'konsep', 'draft');
        $project = $this->project($owner, 'proyek-tim');
        $project->content->members()->attach($member->id);

        $this->get("/id/authors/{$writer->id}")->assertOk()->assertSee('Judul tulisan-id')->assertDontSee($writer->email);
        $this->get("/en/authors/{$writer->id}")->assertNotFound();
        $this->get("/id/authors/{$member->id}")->assertOk()->assertSee('Proyek proyek-tim');
        $this->get("/id/authors/{$silent->id}")->assertNotFound();
        $this->get('/id/authors/'.Str::uuid7())->assertNotFound();
        $writer->update(['is_active' => false]);
        $this->get("/id/authors/{$writer->id}")->assertNotFound();
    }

    public function test_detail_pages_link_only_available_profiles(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $inactive = $this->user('Creator');
        $this->article($inactive, 'nonaktif');
        $inactive->update(['is_active' => false]);
        $noContent = $this->user('Creator');
        $project = $this->project($owner, 'tim');
        $project->content->members()->attach([$noContent->id]);
        $noContent->update(['is_active' => false]); // member listed, but no public profile

        $this->get('/id/blog/nonaktif')->assertOk()->assertSee($inactive->name)->assertDontSee(route('site.author', ['id', $inactive->id]), false);
        $page = $this->get('/id/projects/tim')->assertOk();
        $page->assertSee(route('site.author', ['id', $owner->id]), false);
        $page->assertSee($noContent->name)->assertDontSee(route('site.author', ['id', $noContent->id]), false);
    }

    // Point 8
    public function test_favicon_type_matches_uploaded_file(): void
    {
        $this->get('/id')->assertSee('type="image/svg+xml"', false);
        app(SiteSettings::class)->put('favicon', 'images/icon.png', 'appearance');
        $this->get('/id')->assertSee('storage/images/icon.png" type="image/png"', false)->assertDontSee('type="image/svg+xml"', false);
        app(SiteSettings::class)->put('favicon', 'images/icon.webp', 'appearance');
        $this->get('/id')->assertSee('type="image/webp"', false);
        $this->actingAs($this->user());
        $this->get('/admin')->assertSee('storage/images/icon.webp', false);
    }

    // Point 9
    public function test_trashed_slug_is_reusable_and_restore_renames_conflict(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $old = $this->article($owner, 'judul-sama');
        $old->delete();
        $new = $this->article($owner, 'judul-sama');
        $this->assertSame('judul-sama', $new->slug);

        PostTranslation::withTrashed()->find($old->id)->restore();
        $restored = $old->fresh();
        $this->assertSame('judul-sama-2', $restored->slug);
        $this->assertSame('draft', $restored->publicationStatus->code);
        $this->assertSame('', $restored->trashed_key);
        $this->assertTrue(Activity::where('event', 'slug_renamed_on_restore')->where('subject_id', $old->id)->exists());
        $this->assertFalse(DB::table('content_slug_aliases')->where('slug', 'judul-sama')->exists(), 'The rename must not reserve the slug now owned by other content.');
        $new->fresh()->update(['title' => 'Masih bisa disimpan']);
        $this->get('/id/blog/judul-sama')->assertOk()->assertSee('Masih bisa disimpan');
    }

    public function test_trashed_parent_releases_slug_and_alias_of_other_content_stays_reserved(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $first = $this->article($owner, 'induk');
        $first->content->delete();
        $second = $this->article($owner, 'induk');
        $first->content->restore();
        $this->assertSame('induk-2', $first->fresh()->slug);
        $this->assertSame('induk', $second->fresh()->slug);

        $moved = $this->article($owner, 'lama');
        $moved->update(['slug' => 'baru']);
        $this->expectException(ValidationException::class);
        $this->article($owner, 'lama');
    }

    public function test_filament_slug_rule_ignores_trashed_translations(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $this->article($owner, 'dihapus')->delete();
        $parent = Post::create(['author_id' => $owner->id]);
        Livewire::test(CreateRecord::class)
            ->fillForm(['post_id' => $parent->id, 'locale' => 'id', 'title' => 'Baru', 'slug' => 'dihapus', 'body' => 'Isi', 'publication_status_id' => $this->statusId('draft')])
            ->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateRecord::class)
            ->fillForm(['post_id' => Post::create(['author_id' => $owner->id])->id, 'locale' => 'id', 'title' => 'Lagi', 'slug' => 'dihapus', 'body' => 'Isi', 'publication_status_id' => $this->statusId('draft')])
            ->call('create')->assertHasFormErrors(['slug']);
    }

    // Point 10
    public function test_routes_and_switcher_follow_configured_locales(): void
    {
        $this->assertSame(['id', 'en'], Locales::codes());
        $this->assertSame('/en/blog/x', Locales::switchPath('/id/blog/x', 'en'));
        $this->assertSame('id|en', Route::getRoutes()->getByName('site.home')->wheres['locale']);
        $this->get('/fr')->assertNotFound();
        $this->get('/en/about')->assertOk()->assertSee('hreflang="id" href="'.url('/id/about').'"', false);
    }

    // Point 11
    public function test_author_and_tag_pages_paginate_with_posts_per_page(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        app(SiteSettings::class)->put('posts_per_page', 2);
        $tag = Tag::create(['name' => ['id' => 'Topik', 'en' => 'Topic'], 'slug' => 'topik']);
        foreach (range(1, 3) as $i) {
            $this->article($owner, 'item-'.$i)->content->tags()->attach($tag->id);
        }
        $this->get("/id/authors/{$owner->id}")->assertOk()->assertViewHas('posts', fn ($posts) => $posts->count() === 2 && $posts->total() === 3)->assertSee('posts_page=2', false);
        $this->get("/id/authors/{$owner->id}?posts_page=2")->assertOk()->assertViewHas('posts', fn ($posts) => $posts->count() === 1);
        $this->get('/id/tags/topik')->assertOk()->assertViewHas('posts', fn ($posts) => $posts->count() === 2)->assertSee('posts_page=2', false);
        $this->get('/id')->assertViewHas('posts', fn ($posts) => $posts->count() === min(3, SiteController::HOME_ITEMS));
    }

    // Point 12
    public function test_public_listing_query_count_does_not_grow_with_items(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $tag = Tag::create(['name' => ['id' => 'T', 'en' => 'T'], 'slug' => 't']);
        $count = function (string $url) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };
        foreach (range(0, 3) as $i) { // related projects (max 3) are already present in the baseline
            $this->project($owner, 'p'.$i)->content->members()->attach($owner->id);
            $this->article($owner, 'b'.$i)->content->tags()->attach($tag->id);
        }
        $baseline = [$count('/id/projects'), $count('/id/blog'), $count('/id/projects/p0')];
        foreach (range(4, 8) as $i) {
            $this->project($owner, 'p'.$i)->content->members()->attach($owner->id);
            $this->article($owner, 'b'.$i)->content->tags()->attach($tag->id);
        }
        $this->assertSame($baseline, [$count('/id/projects'), $count('/id/blog'), $count('/id/projects/p0')]);
    }

    public function test_search_escapes_like_wildcards(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $this->article($owner, 'persen', 'published', 'id', ['title' => 'Diskon 50% hari ini']);
        $this->article($owner, 'lima-nol', 'published', 'id', ['title' => 'Diskon 500 hari ini']);
        $this->article($owner, 'garis', 'published', 'id', ['title' => 'nama_file contoh']);
        $this->article($owner, 'tanpa-garis', 'published', 'id', ['title' => 'namaXfile contoh']);
        $this->get('/id/blog?q='.urlencode('50%'))->assertViewHas('items', fn ($items) => $items->pluck('slug')->all() === ['persen']);
        $this->get('/id/blog?q='.urlencode('nama_file'))->assertViewHas('items', fn ($items) => $items->pluck('slug')->all() === ['garis']);
        $this->get('/id/blog?q='.urlencode('!'))->assertOk();
    }

    public function test_public_query_indexes_exist(): void
    {
        foreach (['post_translations', 'project_translations'] as $table) {
            $indexes = collect(Schema::getIndexes($table))->keyBy('name');
            $this->assertSame(['locale', 'publication_status_id', 'published_at'], $indexes[$table.'_public_index']['columns']);
            $this->assertSame(['locale', 'slug', 'trashed_key'], $indexes[$table.'_locale_slug_trashed_key_unique']['columns']);
            $this->assertFalse($indexes->has($table.'_locale_slug_unique'));
        }
    }
}
