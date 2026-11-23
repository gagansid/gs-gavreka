<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteSettings as SettingsPage;
use App\Filament\Resources\ProjectHandlers\EditRecord as EditProject;
use App\Models\Category;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\User;
use App\Services\ContentRenderer;
use App\Services\SiteSettings;
use App\Support\Color;
use App\Support\VideoEmbed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Public UI redesign: forms, layout contracts, media, and content features (docs/prompts/PUBLIC-UI-ENTERPRISE-2026-11-22.md). */
class PublicUiTest extends TestCase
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
    }

    private function statusId(string $code): string
    {
        return PublicationStatus::where('code', $code)->value('id');
    }

    private function article(string $slug, string $code = 'published', string $locale = 'id', array $extra = [], ?Post $post = null): PostTranslation
    {
        $this->actingAs($this->owner);
        $post ??= Post::create(['author_id' => $this->owner->id]);
        $translation = PostTranslation::create(array_merge(['post_id' => $post->id, 'locale' => $locale, 'title' => 'Judul '.$slug, 'slug' => $slug, 'excerpt' => 'Ringkasan '.$slug,
            'body' => 'Isi '.$slug, 'publication_status_id' => $this->statusId($code), 'scheduled_at' => $code === 'scheduled' ? now()->addDay() : null], $extra));
        auth()->logout();

        return $translation;
    }

    public function test_public_forms_never_rely_on_native_browser_validation(): void
    {
        $this->article('artikel-form');
        foreach (['/id/contact', '/en/contact', '/id/search', '/id/search?q=a', '/id/blog'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            preg_match_all('#<form\b[^>]*>#', $html, $forms);
            $this->assertNotEmpty($forms[0], $url);
            foreach ($forms[0] as $form) {
                $this->assertStringContainsString('novalidate', $form, $url);
            }
            $this->assertDoesNotMatchRegularExpression('#<(input|textarea|select)\b[^>]*\s(required|minlength|pattern)(\s|=|/|>)#', $html, $url);
        }
        $this->get('/id/contact')->assertSee('aria-required="true"', false)->assertSee('data-rules="required|email"', false);
    }

    public function test_contact_errors_are_localized_and_listed_in_an_error_summary(): void
    {
        foreach (['id' => 'Kolom Nama wajib diisi.', 'en' => 'The Name field is required.'] as $locale => $message) {
            $html = $this->get("/$locale/contact")->getContent();
            $this->assertStringContainsString('data-msg-required="'.$message.'"', $html, 'client message uses the server translation');
            preg_match('/name="form_token" value="([^"]+)"/', $html, $token);
            $this->post("/$locale/contact", ['form_token' => html_entity_decode($token[1]), 'website' => ''])->assertSessionHasErrors(['name' => $message]);
            $this->get("/$locale/contact")->assertSee('data-error-summary', false)->assertSee('<a href="#name">'.$message.'</a>', false)
                ->assertSee('aria-invalid="true"', false)->assertDontSee('role="alert" hidden', false);
        }
    }

    public function test_search_validation_uses_the_field_label(): void
    {
        $this->get('/id/search?q='.str_repeat('x', 151))->assertSessionHasErrors(['q' => __('validation.max.string', ['attribute' => 'Kata kunci', 'max' => 150], 'id')]);
        $this->get('/id/search?q=a')->assertOk()->assertSee(__('site.search_too_short', [], 'id'));
    }

    private function project(string $slug, array $attributes = [], string $locale = 'id'): Project
    {
        $this->actingAs($this->owner);
        $project = Project::create(array_merge(['author_id' => $this->owner->id, 'project_status_id' => ProjectStatus::where('code', 'active')->value('id')], $attributes));
        $project->translations()->create(['locale' => $locale, 'title' => 'Proyek '.$slug, 'slug' => $slug, 'body' => 'Isi', 'publication_status_id' => $this->statusId('published')]);
        auth()->logout();

        return $project;
    }

    public function test_video_links_are_whitelisted_and_rebuilt_from_the_id(): void
    {
        $youtube = VideoEmbed::parse('https://www.youtube.com/watch?v=aqz-KE-bpKQ&t=30');
        $this->assertSame('https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ?autoplay=1&rel=0&modestbranding=1&playsinline=1', $youtube['embed']);
        $this->assertSame('aqz-KE-bpKQ', VideoEmbed::parse('https://youtu.be/aqz-KE-bpKQ')['id']);
        $this->assertSame('aqz-KE-bpKQ', VideoEmbed::parse('https://www.youtube.com/shorts/aqz-KE-bpKQ')['id']);
        $this->assertSame('https://player.vimeo.com/video/76979871?autoplay=1&dnt=1', VideoEmbed::parse('https://vimeo.com/76979871')['embed']);
        foreach (['javascript:alert(1)', 'https://evil.test/watch?v=aqz-KE-bpKQ', 'https://www.youtube.com/watch?v=short', 'https://www.youtube.com.evil.test/watch?v=aqz-KE-bpKQ',
            'https://user:pass@www.youtube.com/watch?v=aqz-KE-bpKQ', 'https://vimeo.com/channels/staff', 'ftp://youtu.be/aqz-KE-bpKQ', ''] as $bad) {
            $this->assertNull(VideoEmbed::parse($bad), $bad);
        }
    }

    public function test_project_video_url_is_validated_in_model_and_form(): void
    {
        $project = $this->project('video', ['video_url' => 'https://youtu.be/aqz-KE-bpKQ']);
        $this->get('/id/projects/video')->assertOk()->assertSee('data-media-type="video"', false)
            ->assertSee('data-media-src="https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ?autoplay=1&amp;rel=0&amp;modestbranding=1&amp;playsinline=1"', false)
            ->assertDontSee('<iframe', false);

        try {
            $project->update(['video_url' => 'https://evil.test/video.mp4']);
            $this->fail('Invalid video URL saved');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('video_url', $e->errors());
        }

        $this->actingAs($this->owner);
        Livewire::test(EditProject::class, ['record' => $project->id])->fillForm(['video_url' => 'https://www.youtube.com/watch?v=bad'])->call('save')->assertHasFormErrors(['video_url']);
        Livewire::test(EditProject::class, ['record' => $project->id])->fillForm(['video_url' => 'https://vimeo.com/76979871'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('https://vimeo.com/76979871', $project->fresh()->video_url);
    }

    public function test_markdown_video_lines_become_privacy_cards_and_raw_iframes_stay_stripped(): void
    {
        $doc = ContentRenderer::document("Intro\n\nhttps://www.youtube.com/watch?v=aqz-KE-bpKQ\n\nSee https://www.youtube.com/watch?v=aqz-KE-bpKQ inline.\n\n<iframe src=\"https://evil.test\"></iframe>\n\nhttps://evil.test/watch?v=aqz-KE-bpKQ");
        $this->assertSame(1, substr_count($doc['html'], 'class="video-card"'), 'only a paragraph holding just the link becomes a card');
        $this->assertStringContainsString('data-media-src="https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ', $doc['html']);
        $this->assertStringNotContainsString('<iframe', $doc['html']);
        $this->assertStringContainsString('href="https://evil.test/watch?v=aqz-KE-bpKQ"', $doc['html'], 'other links stay plain links');
    }

    public function test_privacy_page_explains_embedded_video(): void
    {
        $this->get('/id/privacy')->assertOk()->assertSee(__('site.video_privacy_title', [], 'id'));
        $this->get('/en/privacy')->assertOk()->assertSee(__('site.video_privacy_title', [], 'en'));
    }

    public function test_gallery_triggers_follow_the_viewer_order_and_open_original_files_without_javascript(): void
    {
        $this->project('galeri', ['cover_image' => 'images/cover.png', 'gallery' => ['images/a.png', 'images/b.png'], 'video_url' => 'https://youtu.be/aqz-KE-bpKQ']);
        $html = $this->get('/id/projects/galeri')->assertOk()->getContent();
        preg_match_all('#<a href="([^"]+)"[^>]*data-media-trigger[^>]*data-media-type="(image|video)"#', $html, $triggers);
        $this->assertSame(['image', 'video', 'image', 'image'], $triggers[2]);
        $this->assertStringEndsWith('storage/images/cover.png', $triggers[1][0]);
        $this->assertSame('https://www.youtube.com/watch?v=aqz-KE-bpKQ', $triggers[1][1]);
        $this->assertStringContainsString('alt="Proyek galeri — Gambar 3"', $html, 'fallback numbering counts the cover and the video, like the viewer counter');
        $this->assertStringContainsString('data-media-viewer', $html);
    }

    public function test_home_fills_featured_slots_with_latest_items_and_hides_empty_articles(): void
    {
        foreach (['satu' => 4, 'dua' => 3, 'tiga' => 2, 'empat' => 1] as $slug => $days) {
            $project = $this->project($slug);
            DB::table('project_translations')->where('project_id', $project->id)->update(['first_published_at' => now()->subDays($days)]);
        }
        Project::whereHas('translations', fn ($q) => $q->where('slug', 'satu'))->first()->update(['featured_order' => 1]);
        $draft = Project::create(['author_id' => $this->owner->id, 'project_status_id' => ProjectStatus::where('code', 'active')->value('id'), 'featured_order' => 2]);
        $draft->translations()->create(['locale' => 'id', 'title' => 'Draft unggulan', 'slug' => 'draft-unggulan', 'body' => 'Isi', 'publication_status_id' => $this->statusId('draft')]);

        $this->get('/id')->assertViewHas('projects', fn ($items) => $items->pluck('slug')->all() === ['satu', 'empat', 'tiga'])
            ->assertDontSee('Draft unggulan')->assertDontSee(__('site.latest_posts', [], 'id'));
        $this->article('artikel-beranda');
        $this->get('/id')->assertSee(__('site.latest_posts', [], 'id'));
    }

    public function test_search_type_filter_counts_and_highlight_stay_safe(): void
    {
        $this->article('rencana-artikel', 'published', 'id', ['title' => 'Rencana <script>alert(1)</script> rilis']);
        $this->article('rencana-draft', 'draft', 'id', ['title' => 'Rencana rahasia']);
        $this->project('rencana-proyek');
        DB::table('project_translations')->where('slug', 'rencana-proyek')->update(['title' => 'Rencana proyek']);

        $html = $this->get('/id/search?q=rencana')->assertOk()->assertViewHas('counts', ['blog' => 1, 'projects' => 1, 'all' => 2])->getContent();
        $this->assertStringContainsString('<mark>Rencana</mark> &lt;script&gt;alert(1)&lt;/script&gt; rilis', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('Rencana rahasia', $html);
        $this->get('/id/search?q=rencana&type=projects')->assertViewHas('results', fn ($results) => $results->total() === 1 && $results->first()->slug === 'rencana-proyek')
            ->assertSee('aria-current="page"', false);
        $this->get('/id/search?q=rencana&type=unknown')->assertOk()->assertViewHas('type', null)->assertViewHas('results', fn ($results) => $results->total() === 2);
    }

    public function test_related_articles_prefer_the_category_and_never_leak(): void
    {
        $guides = Category::create(['type' => 'post', 'slug' => 'panduan', 'name' => ['id' => 'Panduan', 'en' => 'Guides']]);
        $notes = Category::create(['type' => 'post', 'slug' => 'catatan', 'name' => ['id' => 'Catatan', 'en' => 'Notes']]);
        $make = function (string $slug, ?Category $category, string $code = 'published', string $locale = 'id') {
            $this->actingAs($this->owner);
            $post = Post::create(['author_id' => $this->owner->id, 'category_id' => $category?->id]);
            auth()->logout();

            return $this->article($slug, $code, $locale, [], $post);
        };
        $current = $make('utama', $guides);
        $make('sekategori', $guides);
        $make('lain', $notes);
        $make('draft-terkait', $guides, 'draft');
        $make('english-related', $guides, 'published', 'en');
        $make('terhapus', $guides)->content->delete();

        $this->get('/id/blog/utama')->assertOk()->assertViewHas('relatedPosts', fn ($items) => $items->pluck('slug')->all() === ['sekategori', 'lain'])
            ->assertSee(__('site.related_articles', [], 'id'));
        $this->assertNotNull($current);
    }

    public function test_pages_have_one_h1_and_breadcrumbs_matching_structured_data(): void
    {
        $this->project('remah');
        $html = $this->get('/id/projects/remah')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertMatchesRegularExpression('#<nav class="breadcrumbs" aria-label="Jejak navigasi">.*Gavreka.*Proyek.*<span aria-current="page">Proyek remah</span>#s', $html);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
        foreach (['/id', '/id/projects', '/id/contact', '/id/search', '/id/about', '/id/privacy'] as $url) {
            $this->assertSame(1, substr_count($this->get($url)->getContent(), '<h1'), $url);
        }
    }

    public function test_public_color_must_keep_white_text_readable(): void
    {
        $this->assertSame('#2d4282', Color::publicBrand(null));
        $this->assertSame('#2d4282', Color::publicBrand('#ffee00'), 'unreadable colours fall back to the brand');
        $this->assertSame('#1b2a55', Color::publicBrand('#1B2A55'));

        $this->actingAs($this->owner);
        Livewire::test(SettingsPage::class)->fillForm(['public_primary_color' => '#ffee00'])->call('save')->assertHasErrors('data.public_primary_color');
        Livewire::test(SettingsPage::class)->fillForm(['public_primary_color' => '#1b2a55'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('#1b2a55', app(SiteSettings::class)->get('public_primary_color'));
        $this->get('/id')->assertSee('--brand:#1b2a55', false);
    }

    public function test_error_pages_use_the_navy_design_without_the_database(): void
    {
        $html = $this->get('/id/halaman-tidak-ada')->assertNotFound()->getContent();
        foreach (['Halaman ini belum ditemukan', 'href="/id/projects"', 'class="btn btn-primary"', '#1c2951', 'noindex, nofollow'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringNotContainsString('@vite', $html);
        $this->assertStringNotContainsString('/build/', $html, 'error pages render without the asset manifest');
    }

    public function test_successful_contact_shows_a_confirmation_panel_once(): void
    {
        preg_match('/name="form_token" value="([^"]+)"/', $this->get('/id/contact')->getContent(), $token);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->travel(5)->seconds();
        $this->post('/id/contact', ['form_token' => html_entity_decode($token[1]), 'website' => '', 'name' => 'Pengunjung', 'email' => 'pengunjung@example.test',
            'subject' => 'Pertanyaan proyek', 'message' => 'Pertanyaan yang cukup panjang untuk dikirim.'])->assertSessionHasNoErrors()->assertRedirect();
        $this->get('/id/contact')->assertSee(__('site.sent_title', [], 'id'))->assertSee(__('site.send_another', [], 'id'))->assertDontSee('name="form_token"', false);
        $this->get('/id/contact')->assertSee('name="form_token"', false)->assertDontSee(__('site.sent_title', [], 'id'));
    }

    public function test_editor_preview_uses_the_public_design_with_a_banner(): void
    {
        $draft = $this->article('pratinjau-draft', 'draft');
        $this->actingAs($this->owner);
        $this->get('/id/preview/blog/'.$draft->id)->assertOk()->assertSee('class="preview-banner"', false)->assertSee(__('editor.preview_notice', [], 'id'))
            ->assertSee('Judul pratinjau-draft')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        auth()->logout();
        $this->get('/id/blog/pratinjau-draft')->assertNotFound();
    }
}
