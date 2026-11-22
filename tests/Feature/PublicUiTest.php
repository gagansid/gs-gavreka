<?php

namespace Tests\Feature;

use App\Filament\Resources\ProjectHandlers\EditRecord as EditProject;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\User;
use App\Services\ContentRenderer;
use App\Support\VideoEmbed;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
