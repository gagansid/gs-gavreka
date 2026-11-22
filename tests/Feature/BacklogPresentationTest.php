<?php

namespace Tests\Feature;

use App\Filament\Resources\NavigationItemHandlers\CreateRecord as CreateNavigation;
use App\Filament\Resources\ProjectHandlers\EditRecord as EditProject;
use App\Models\Activity;
use App\Models\Media;
use App\Models\NavigationItem;
use App\Models\Page;
use App\Models\Post;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\User;
use App\Services\MediaLibrary;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Backlog points 5 (navigation), 6 (featured), 11 (alt text) and 12 (media library). */
class BacklogPresentationTest extends TestCase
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

    private function project(string $slug, string $locale = 'id', array $attributes = []): Project
    {
        $project = Project::create(array_merge(['author_id' => $this->owner->id, 'project_status_id' => ProjectStatus::where('code', 'active')->value('id')], $attributes));
        $project->translations()->create(['locale' => $locale, 'title' => 'Proyek '.$slug, 'slug' => $slug, 'body' => 'Isi', 'publication_status_id' => $this->statusId('published')]);

        return $project;
    }

    public function test_default_navigation_matches_previous_template_links(): void
    {
        $header = $this->get('/id')->assertOk()->getContent();
        $nav = substr($header, strpos($header, 'class="nav-links"'), 1200);
        $this->assertMatchesRegularExpression('#Beranda.*Tentang.*Proyek.*Artikel#s', $nav);
        $this->assertStringContainsString('aria-current="page"', $nav);
        $footer = substr($header, strpos($header, 'footer-label'), 1500);
        $this->assertMatchesRegularExpression('#Tentang.*Proyek.*Artikel.*Pencarian.*RSS#s', $footer);
        $this->get('/en')->assertSee('>About</a>', false)->assertSee('>Articles</a>', false);
    }

    public function test_navigation_items_follow_order_activity_locale_and_page_visibility(): void
    {
        $page = Page::create(['code' => 'team']);
        $page->translations()->create(['locale' => 'id', 'title' => 'Tim Kami', 'slug' => 'tim', 'body' => 'Isi', 'publication_status_id' => $this->statusId('published')]);
        $page->translations()->create(['locale' => 'en', 'title' => 'Our Team', 'slug' => 'team', 'body' => 'Isi', 'publication_status_id' => $this->statusId('draft')]);
        NavigationItem::create(['location' => 'header', 'link_type' => 'page', 'page_id' => $page->id, 'sort_order' => 5]);
        NavigationItem::create(['location' => 'header', 'link_type' => 'url', 'url' => 'https://example.test/docs', 'label' => ['id' => 'Dokumentasi', 'en' => 'Docs'], 'sort_order' => 99, 'new_tab' => true]);
        NavigationItem::create(['location' => 'header', 'link_type' => 'route', 'route_name' => 'contact', 'sort_order' => 98, 'is_active' => false]);

        $id = $this->get('/id')->getContent();
        $this->assertMatchesRegularExpression('#Tim Kami.*Beranda#s', $id);
        $this->assertMatchesRegularExpression('#<a href="https://example\.test/docs"[^>]*target="_blank"[^>]*rel="noopener noreferrer"[^>]*>Dokumentasi</a>#', $id);
        $this->assertStringNotContainsString('nav-link" href="'.url('/id/contact'), $id);
        $this->get('/en')->assertDontSee('Our Team')->assertSee('Docs');

        $this->expectException(ValidationException::class);
        NavigationItem::create(['location' => 'header', 'link_type' => 'url', 'url' => 'javascript:alert(1)']);
    }

    public function test_navigation_form_and_permissions(): void
    {
        Livewire::test(CreateNavigation::class)->fillForm(['location' => 'footer', 'link_type' => 'route', 'route_name' => 'contact', 'sort_order' => 60])->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateNavigation::class)->fillForm(['location' => 'footer', 'link_type' => 'url', 'url' => 'ftp://example.test', 'sort_order' => 70])->call('create')->assertHasFormErrors(['url']);
        $this->get('/id')->assertSee(url('/id/contact'), false);

        $this->actingAs(tap(User::factory()->create())->assignRole('Creator'));
        $this->get('/admin/navigation-items')->assertForbidden();
    }

    public function test_navigation_query_count_does_not_grow_with_items(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/id/contact')->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };
        $count(); // warm settings cache
        $before = $count();
        foreach (range(1, 5) as $i) {
            $page = Page::create(['code' => 'page_'.$i]);
            $page->translations()->create(['locale' => 'id', 'title' => 'Halaman '.$i, 'slug' => 'halaman-'.$i, 'body' => 'Isi', 'publication_status_id' => $this->statusId('published')]);
            NavigationItem::create(['location' => 'footer', 'link_type' => 'page', 'page_id' => $page->id, 'sort_order' => 100 + $i]);
        }
        $this->assertSame($before, $count());
    }

    public function test_featured_content_is_limited_permissioned_and_drives_home(): void
    {
        $latest = $this->project('terbaru');
        $chosen = $this->project('unggulan');
        DB::table('project_translations')->where('project_id', $chosen->id)->update(['first_published_at' => now()->subYear(), 'published_at' => now()->subYear()]);
        $draftFeatured = Project::create(['author_id' => $this->owner->id, 'project_status_id' => ProjectStatus::where('code', 'active')->value('id'), 'featured_order' => 1]);
        $draftFeatured->translations()->create(['locale' => 'id', 'title' => 'Draft unggulan', 'slug' => 'draft-unggulan', 'body' => 'Isi', 'publication_status_id' => $this->statusId('draft')]);

        $this->get('/id')->assertViewHas('projects', fn ($items) => $items->first()->slug === 'terbaru');
        $chosen->update(['featured_order' => 2]);
        $this->get('/id')->assertViewHas('projects', fn ($items) => $items->pluck('slug')->all() === ['unggulan', 'terbaru'])->assertDontSee('Draft unggulan');
        $this->get('/en')->assertOk();

        try {
            $latest->update(['featured_order' => 2]);
            $this->fail('A featured position can only be used once.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('featured_order', $e->errors());
        }
        $this->expectException(ValidationException::class);
        try {
            $latest->update(['featured_order' => 4]);
        } finally {
            $writer = User::factory()->create();
            $writer->assignRole('Creator');
            $this->actingAs($writer);
            $own = Post::create(['author_id' => $writer->id]);
            try {
                $own->update(['featured_order' => 3]);
                $this->fail('Featuring requires publish permission.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_alt_text_is_rendered_per_locale_with_fallback(): void
    {
        $project = $this->project('galeri', 'id', ['cover_image' => 'images/cover.png', 'gallery' => ['images/a.png', 'images/b.png'],
            'cover_alt' => ['id' => 'Tampilan dasbor', 'en' => 'Dashboard view'], 'gallery_alt' => [['id' => 'Layar kasir', 'en' => 'Cashier screen'], ['id' => '', 'en' => '']]]);
        $project->translations()->create(['locale' => 'en', 'title' => 'Gallery project', 'slug' => 'gallery', 'body' => 'Body', 'publication_status_id' => $this->statusId('published')]);

        $this->get('/id/projects/galeri')->assertSee('alt="Tampilan dasbor"', false)->assertSee('alt="Layar kasir"', false)->assertSee('alt="Proyek galeri — Gambar 3"', false)
            ->assertSee('"caption":"Tampilan dasbor"', false);
        $this->get('/en/projects/gallery')->assertSee('alt="Dashboard view"', false)->assertSee('alt="Cashier screen"', false);
        $project->update(['cover_alt' => null]);
        $this->get('/id/projects/galeri')->assertSee('alt="Proyek galeri"', false);
        $this->assertTrue(Activity::where('subject_id', $project->id)->where('event', 'updated')->exists());
    }

    public function test_media_library_reuse_respects_ownership_and_protects_used_media(): void
    {
        $writer = User::factory()->create();
        $writer->assignRole('Creator');
        $mine = Media::create(['owner_id' => $writer->id, 'name' => 'Milik penulis', 'path' => 'images/mine.png']);
        $other = Media::create(['owner_id' => $this->owner->id, 'name' => 'Milik owner', 'path' => 'images/other.png']);
        $project = Project::create(['author_id' => $writer->id, 'project_status_id' => ProjectStatus::where('code', 'active')->value('id')]);
        $project->translations()->create(['locale' => 'id', 'title' => 'Proyek media', 'slug' => 'proyek-media', 'body' => 'Isi', 'publication_status_id' => $this->statusId('draft')]);

        $this->actingAs($writer);
        $this->assertSame([$mine->id => 'Milik penulis'], MediaLibrary::options());
        Livewire::test(EditProject::class, ['record' => $project->id])->fillForm(['cover_media_id' => $mine->id, 'gallery_media_ids' => [$mine->id]])->call('save')->assertHasNoFormErrors();
        $this->assertSame('images/mine.png', $project->fresh()->cover_image);
        $this->assertSame(['images/mine.png'], $project->fresh()->gallery);
        $this->expectException(AuthorizationException::class);
        try {
            MediaLibrary::apply(['cover_media_id' => $other->id]);
        } finally {
            $this->actingAs($this->owner);
            foreach ([fn () => $mine->delete(), fn () => $mine->forceDelete()] as $attempt) {
                try {
                    $attempt();
                    $this->fail('Used media must be protected.');
                } catch (ValidationException) {
                    $this->assertNull($mine->fresh()->deleted_at);
                }
            }
            $other->delete();
            $this->assertNotNull($other->fresh()->deleted_at);
        }
    }
}
