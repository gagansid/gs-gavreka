<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\Tag;
use App\Models\User;
use App\Services\OperationalHealth;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class DiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        $this->owner = User::factory()->create(['name' => 'Penulis Utama']);
        $this->owner->assignRole('Owner');
        $this->actingAs($this->owner);
    }

    private function statusId(string $code): string
    {
        return PublicationStatus::where('code', $code)->value('id');
    }

    private function article(string $slug, string $code = 'published', string $locale = 'id', array $extra = [], ?Post $post = null): PostTranslation
    {
        $post ??= Post::create(['author_id' => $this->owner->id]);

        return PostTranslation::create(array_merge(['post_id' => $post->id, 'locale' => $locale, 'title' => 'Judul '.$slug, 'slug' => $slug, 'excerpt' => 'Ringkasan '.$slug, 'body' => 'Isi '.$slug, 'publication_status_id' => $this->statusId($code),
            'scheduled_at' => $code === 'scheduled' ? now()->addDay() : null], $extra));
    }

    // Point 15
    public function test_article_detail_exposes_open_graph_twitter_and_json_ld(): void
    {
        app(SiteSettings::class)->put('site_name', 'Situs Uji');
        $id = $this->article('artikel-seo', 'published', 'id', ['body' => 'Isi </script><script>alert(1)</script>']);
        $id->content->update(['cover_image' => 'images/cover.png']);
        $id->content->tags()->attach(Tag::create(['name' => ['id' => 'Laravel', 'en' => 'Laravel'], 'slug' => 'laravel'])->id);
        $this->article('seo-article', 'published', 'en', [], $id->content);

        $html = $this->get('/id/blog/artikel-seo')->assertOk()->getContent();
        foreach (['<meta property="og:type" content="article">', '<meta property="og:site_name" content="Situs Uji">', 'storage/images/cover.png', '<meta property="og:locale" content="id_ID">',
            '<meta property="og:locale:alternate" content="en_US">', 'article:published_time', 'article:modified_time', '<meta name="twitter:card" content="summary_large_image">',
            'hreflang="x-default" href="'.url('/id/blog/artikel-seo').'"', 'hreflang="en" href="'.url('/en/blog/seo-article').'"', '"@type":"BlogPosting"', '"@type":"BreadcrumbList"', '"@type":"Organization"',
            '<title>Judul artikel-seo — Situs Uji</title>'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringNotContainsString('</script><script>alert(1)', $html);
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $blocks);
        foreach ($blocks[1] as $json) {
            $this->assertIsArray(json_decode($json, true, flags: JSON_THROW_ON_ERROR));
        }

        $this->get('/id')->assertSee('<meta property="og:title" content="Situs Uji">', false)->assertSee('<meta property="og:type" content="website">', false);
    }

    public function test_alternates_only_list_published_translations_and_project_uses_creative_work(): void
    {
        $id = $this->article('hanya-id');
        $this->article('only-en-draft', 'draft', 'en', [], $id->content);
        $html = $this->get('/id/blog/hanya-id')->getContent();
        $this->assertStringNotContainsString('only-en-draft', $html);
        $this->assertStringNotContainsString('og:locale:alternate', $html);

        $project = Project::create(['author_id' => $this->owner->id, 'project_status_id' => ProjectStatus::where('code', 'active')->value('id')]);
        $project->translations()->create(['locale' => 'id', 'title' => 'Proyek SEO', 'slug' => 'proyek-seo', 'body' => 'Isi', 'publication_status_id' => $this->statusId('published')]);
        $this->get('/id/projects/proyek-seo')->assertSee('"@type":"CreativeWork"', false)->assertSee('<meta property="og:type" content="website">', false);
    }

    public function test_sitemap_lists_published_content_with_lastmod_hreflang_tags_and_authors_only(): void
    {
        $tag = Tag::create(['name' => ['id' => 'Topik', 'en' => 'Topic'], 'slug' => 'topik']);
        $published = $this->article('terbit');
        $published->content->tags()->attach($tag->id);
        $this->article('published-en', 'published', 'en', [], $published->content);
        $this->article('rahasia', 'draft');
        $this->article('nanti', 'scheduled');
        $trashed = $this->article('dibuang');
        $trashed->content->delete();
        $silent = User::factory()->create();
        Tag::create(['name' => ['id' => 'Kosong', 'en' => 'Empty'], 'slug' => 'kosong']);

        $this->get('/sitemap.xml')->assertOk()->assertDontSee('terbit');
        app(SiteSettings::class)->put('search_indexing', true);
        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml')->getContent();
        $this->assertStringContainsString('<loc>'.url('/id/blog/terbit').'</loc><lastmod>', $xml);
        $this->assertStringContainsString('<xhtml:link rel="alternate" hreflang="en" href="'.url('/en/blog/published-en').'"/>', $xml);
        $this->assertStringContainsString(url('/id/tags/topik'), $xml);
        $this->assertStringNotContainsString('tags/kosong', $xml);
        $this->assertStringContainsString(url('/id/authors/'.$this->owner->id), $xml);
        foreach (['rahasia', 'nanti', 'dibuang', $silent->id] as $hidden) {
            $this->assertStringNotContainsString($hidden, $xml);
        }
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    // Point 16
    public function test_feed_lists_only_published_articles_per_locale(): void
    {
        $this->article('feed-satu', 'published', 'id', ['body' => '**Tebal** <script>alert(1)</script>']);
        $this->article('feed-draft', 'draft');
        $this->article('feed-nanti', 'scheduled');
        $this->article('feed-en', 'published', 'en');

        $xml = $this->get('/id/feed.xml')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8')->getContent();
        $feed = simplexml_load_string($xml);
        $this->assertNotFalse($feed);
        $this->assertSame(['Judul feed-satu'], array_map(fn ($item) => (string) $item->title, iterator_to_array($feed->channel->item, false)));
        $this->assertStringContainsString('&lt;strong&gt;Tebal&lt;/strong&gt;', $xml);
        $this->assertStringNotContainsString('<script>', $xml);
        $this->get('/en/feed.xml')->assertSee('Judul feed-en')->assertDontSee('feed-satu');
        $this->get('/id')->assertSee('type="application/rss+xml"', false)->assertSee(url('/id/feed.xml'), false);

        app(SiteSettings::class)->put('maintenance', true);
        auth()->logout();
        $this->get('/id/feed.xml')->assertStatus(503);
    }

    // Point 17
    public function test_global_search_covers_body_and_hides_unpublished(): void
    {
        $this->article('cari-judul', 'published', 'id', ['title' => 'Panduan Kopi']);
        $this->article('cari-isi', 'published', 'id', ['body' => 'Rahasia seduh kopi manual']);
        $this->article('cari-draft', 'draft', 'id', ['title' => 'Kopi draft']);
        $this->article('cari-en', 'published', 'en', ['title' => 'Coffee kopi guide']);
        $project = Project::create(['author_id' => $this->owner->id, 'project_status_id' => ProjectStatus::where('code', 'active')->value('id')]);
        $project->translations()->create(['locale' => 'id', 'title' => 'Mesin kopi', 'slug' => 'mesin-kopi', 'body' => 'Isi', 'publication_status_id' => $this->statusId('published')]);

        $response = $this->get('/id/search?q=kopi')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')->assertSee('<meta name="robots" content="noindex, follow">', false);
        $response->assertViewHas('results', fn ($results) => $results->total() === 3 && $results->pluck('slug')->sort()->values()->all() === ['cari-isi', 'cari-judul', 'mesin-kopi']);
        $response->assertSee(url('/id/projects/mesin-kopi'), false)->assertSee(url('/id/blog/cari-isi'), false)->assertDontSee('cari-draft');

        $this->get('/id/search?q=zzzz')->assertOk()->assertSee('Tidak ada artikel atau proyek yang cocok.');
        $this->get('/en/search?q=zzzz')->assertSee('No matching articles or projects.');
        $this->get('/id/search?q=k')->assertOk()->assertSee('Masukkan minimal 2 karakter');
        $this->get('/id/search?q='.str_repeat('a', 151))->assertRedirect();

        app(SiteSettings::class)->put('posts_per_page', 1);
        $this->get('/id/search?q=kopi&page=2')->assertViewHas('results', fn ($results) => $results->count() === 1 && $results->currentPage() === 2);
    }

    public function test_search_is_throttled(): void
    {
        foreach (range(1, 30) as $i) {
            $this->get('/id/search?q=ab')->assertOk();
        }
        $this->get('/id/search?q=ab')->assertStatus(429);
    }

    // Point 18
    public function test_prune_trash_is_dry_run_by_default_and_keeps_protected_records(): void
    {
        app(SiteSettings::class)->put('trash_retention_days', 30);
        $old = $this->article('lama');
        $old->content->delete();
        $usedTag = Tag::create(['name' => ['id' => 'Pakai', 'en' => 'Used'], 'slug' => 'pakai']);
        $kept = Post::create(['author_id' => $this->owner->id]);
        $kept->tags()->attach($usedTag->id);
        DB::table('taggables')->where('tag_id', $usedTag->id)->exists();
        DB::table('tags')->where('id', $usedTag->id)->update(['deleted_at' => now()->subDays(60)]);
        $author = User::factory()->create();
        Post::create(['author_id' => $author->id]);
        DB::table('users')->where('id', $author->id)->update(['deleted_at' => now()->subDays(60)]);
        $recent = Post::create(['author_id' => $this->owner->id]);
        $recent->delete();
        DB::table('posts')->where('id', $old->content->id)->update(['deleted_at' => now()->subDays(45)]);

        $this->artisan('gavreka:prune-trash')->expectsOutputToContain('1 record Sampah')->assertSuccessful();
        $this->assertNotNull(Post::withTrashed()->find($old->content->id));

        Log::shouldReceive('channel')->with('operations')->andReturnSelf();
        Log::shouldReceive('warning')->once()->with('Trash retention applied', \Mockery::type('array'));
        $this->artisan('gavreka:prune-trash', ['--force' => true])->assertSuccessful();
        $this->assertNull(Post::withTrashed()->find($old->content->id));
        $this->assertSame(0, PostTranslation::withTrashed()->where('id', $old->id)->count());
        $this->assertNotNull(Tag::withTrashed()->find($usedTag->id), 'Used master stays.');
        $this->assertNotNull(User::withTrashed()->find($author->id), 'Referenced user stays.');
        $this->assertNotNull(Post::withTrashed()->find($recent->id), 'Recent Trash stays.');
        $this->assertTrue(Activity::where('event', 'trash_pruned')->exists());

        app(SiteSettings::class)->put('trash_retention_days', 0);
        $this->artisan('gavreka:prune-trash', ['--force' => true])->expectsOutputToContain('tidak aktif')->assertSuccessful();
        $this->assertNotNull(Post::withTrashed()->find($recent->id));
    }

    public function test_prune_audit_and_health_report_retention_information(): void
    {
        app(SiteSettings::class)->put('audit_retention_days', 10);
        $old = activity('gavreka')->log('old entry');
        DB::table('activity_log')->where('id', $old->id)->update(['created_at' => now()->subDays(20)]);
        $count = Activity::count();

        $check = app(OperationalHealth::class)->report()['checks']['retention'];
        $this->assertSame(1, $check['details']['audit_candidates']);
        $this->assertSame(10, $check['details']['audit_retention_days']);

        $this->artisan('gavreka:prune-audit')->assertSuccessful();
        $this->assertSame($count, Activity::count());
        Log::shouldReceive('channel')->with('operations')->andReturnSelf();
        Log::shouldReceive('warning')->once();
        $this->artisan('gavreka:prune-audit', ['--force' => true])->assertSuccessful();
        $this->assertNull(Activity::find($old->id));
        $this->assertTrue(Activity::where('event', 'audit_pruned')->exists());
        $this->assertStringNotContainsString('prune-trash', file_get_contents(base_path('routes/console.php')));
        $this->assertStringNotContainsString('prune-audit', file_get_contents(base_path('routes/console.php')));
    }
}
