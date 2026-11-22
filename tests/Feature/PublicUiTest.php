<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\PublicationStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
