<?php

namespace Tests\Feature;

use App\Filament\Resources\PageHandlers\CreateRecord as CreatePage;
use App\Filament\Resources\PostHandlers\EditRecord as EditPost;
use App\Models\Activity;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\PublicationStatus;
use App\Models\User;
use App\Services\ContentHistory;
use App\Services\SiteSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Backlog points 4 (custom pages), 7 (page SEO) and 3 (slug aliases). */
class BacklogPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        $this->owner = User::factory()->create();
        $this->owner->assignRole('Owner');
        $this->actingAs($this->owner);
    }

    private function statusId(string $code): string
    {
        return PublicationStatus::where('code', $code)->value('id');
    }

    private function page(string $code, array $translations): Page
    {
        $page = Page::create(['code' => $code]);
        foreach ($translations as $locale => $attributes) {
            $page->translations()->create(array_merge(['locale' => $locale, 'title' => 'Judul '.$locale, 'body' => 'Isi halaman', 'publication_status_id' => $this->statusId('draft')], $attributes));
        }

        return $page;
    }

    public function test_custom_page_is_public_only_after_publishing(): void
    {
        $page = $this->page('services', ['id' => ['slug' => 'layanan', 'title' => 'Layanan Kami'], 'en' => ['slug' => 'services', 'title' => 'Our Services']]);
        auth()->logout();
        $this->get('/id/layanan')->assertNotFound();

        $this->actingAs($this->owner);
        foreach ($page->translations as $translation) {
            $translation->update(['publication_status_id' => $this->statusId('published')]);
        }
        auth()->logout();
        $this->get('/id/layanan')->assertOk()->assertSee('Layanan Kami')
            ->assertSee('hreflang="en" href="'.url('/en/services').'"', false)
            ->assertSee('<meta property="og:type" content="website">', false)->assertSee('"@type":"WebPage"', false);
        $this->get('/en/services')->assertOk()->assertSee('Our Services');
        // Language switcher path and old code links resolve to the current slug.
        $this->get('/en/layanan')->assertRedirect('/en/services');
        $this->get('/id/services')->assertRedirect('/id/layanan');

        app(SiteSettings::class)->put('search_indexing', true);
        $this->get('/sitemap.xml')->assertSee(url('/id/layanan'))->assertSee(url('/en/services'));
    }

    public function test_draft_page_stays_out_of_sitemap_and_preview_is_private(): void
    {
        $page = $this->page('draft_page', ['id' => ['slug' => 'rahasia']]);
        app(SiteSettings::class)->put('search_indexing', true);
        $this->get('/sitemap.xml')->assertDontSee('rahasia');
        $this->get('/id/preview/pages/'.$page->translations->first()->id)->assertOk()->assertSee('Judul id')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        auth()->logout();
        $this->get('/id/preview/pages/'.$page->translations->first()->id)->assertForbidden();
    }

    public function test_reserved_and_duplicate_slugs_are_rejected(): void
    {
        $this->expectException(ValidationException::class);
        try {
            $this->page('blogish', ['id' => ['slug' => 'blog']]);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('slug', $e->errors());
            $this->page('dup', ['id' => ['slug' => 'about']]);
        }
    }

    public function test_system_pages_keep_working_and_are_protected(): void
    {
        auth()->logout();
        foreach (['/id/about', '/en/about', '/id/privacy', '/en/privacy'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->actingAs($this->owner);
        $about = Page::where('code', 'about')->first();
        $this->assertTrue($about->is_system);
        $this->assertFalse(Gate::allows('delete', $about));
        $this->expectException(ValidationException::class);
        $about->update(['code' => 'tentang']);
    }

    public function test_page_form_creates_draft_and_rejects_reserved_slug(): void
    {
        Livewire::test(CreatePage::class)->fillForm(['code' => 'team', 'translations' => [['locale' => 'id', 'title' => 'Tim', 'slug' => 'search', 'body' => 'Isi', 'publication_status_id' => $this->statusId('draft')]]])
            ->call('create')->assertHasFormErrors();
        Livewire::test(CreatePage::class)->fillForm(['code' => 'team', 'translations' => [['locale' => 'id', 'title' => 'Tim', 'slug' => 'tim', 'body' => 'Isi', 'publication_status_id' => $this->statusId('draft')]]])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame('draft', PageTranslation::where('slug', 'tim')->first()->publicationStatus->code);
    }

    public function test_page_seo_fields_and_share_image_are_used_with_fallback(): void
    {
        $page = $this->page('seo_page', ['id' => ['slug' => 'seo-halaman', 'seo_title' => 'Judul SEO Khusus', 'seo_description' => 'Deskripsi SEO khusus', 'publication_status_id' => $this->statusId('published')]]);
        $page->update(['share_image' => 'images/share.png']);
        $this->get('/id/seo-halaman')->assertSee('<title>Judul SEO Khusus — Gavreka</title>', false)
            ->assertSee('<meta name="description" content="Deskripsi SEO khusus">', false)->assertSee('storage/images/share.png', false);
        $this->get('/id/privacy')->assertSee('brand/social-card.png', false)->assertDontSee('Deskripsi SEO khusus');
    }

    public function test_slug_aliases_can_be_released_by_publishers_only(): void
    {
        $writer = User::factory()->create();
        $writer->assignRole('Creator');
        $post = Post::create(['author_id' => $writer->id]);
        $translation = PostTranslation::create(['post_id' => $post->id, 'locale' => 'id', 'title' => 'Judul', 'slug' => 'lama', 'body' => 'Isi', 'publication_status_id' => $this->statusId('published')]);
        $translation->update(['slug' => 'baru']);
        $alias = ContentHistory::aliases($post)->first();
        $this->assertSame('lama', $alias->slug);
        $this->get('/id/blog/lama')->assertRedirect('/id/blog/baru');

        $this->actingAs($writer);
        try {
            ContentHistory::releaseAliases($post, [$alias->id]);
            $this->fail('Writers without publish rights must not release aliases.');
        } catch (HttpException|AuthorizationException) {
            $this->assertSame(1, DB::table('content_slug_aliases')->count());
        }

        $this->actingAs($this->owner);
        Livewire::test(EditPost::class, ['record' => $post->id])->callAction('slugAliases', ['aliases' => [$alias->id]])->assertHasNoActionErrors();
        $this->assertSame(0, DB::table('content_slug_aliases')->count());
        $this->assertTrue(Activity::where('event', 'slug_alias_released')->where('subject_id', $translation->id)->exists());
        $this->get('/id/blog/lama')->assertNotFound();
        $other = PostTranslation::create(['post_id' => Post::create(['author_id' => $this->owner->id])->id, 'locale' => 'id', 'title' => 'Lain', 'slug' => 'lama', 'body' => 'Isi', 'publication_status_id' => $this->statusId('draft')]);
        $this->assertSame('lama', $other->slug);
    }
}
