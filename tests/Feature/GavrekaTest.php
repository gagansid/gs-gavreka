<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\ActivityHandlers\ListRecords;
use App\Filament\Resources\PostHandlers\CreateRecord;
use App\Filament\Resources\PostHandlers\EditRecord;
use App\Filament\Resources\PostResource;
use App\Filament\Resources\ProjectResource;
use App\Models\Activity;
use App\Models\Category;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use App\Services\ContentRenderer;
use App\Services\LineDiff;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class GavrekaTest extends TestCase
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
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    private function makePost(User $u): Post
    {
        return Post::create(['author_id' => $u->id]);
    }

    private function translation(Post $p, string $code = 'draft', string $locale = 'id', array $extra = []): PostTranslation
    {
        return PostTranslation::create(array_merge(['post_id' => $p->id, 'locale' => $locale, 'title' => 'A useful title', 'slug' => 'useful-title', 'body' => '# Hello', 'publication_status_id' => PublicationStatus::where('code', $code)->value('id')], $extra));
    }

    public function test_project_sidebar_only_recommends_other_published_projects_in_current_locale(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        $translations = [];
        foreach (['current', 'visible', 'draft', 'scheduled', 'deleted', 'english'] as $name) {
            $project = Project::create(['author_id' => $user->id, 'project_status_id' => ProjectStatus::where('code', 'in_development')->value('id')]);
            $status = in_array($name, ['draft', 'scheduled']) ? $name : 'published';
            $translations[$name] = $project->translations()->create([
                'locale' => $name === 'english' ? 'en' : 'id',
                'title' => 'Project '.$name, 'slug' => $name, 'body' => 'Project content',
                'publication_status_id' => PublicationStatus::where('code', $status)->value('id'),
                'scheduled_at' => $status === 'scheduled' ? now()->addDay() : null,
            ]);
            if ($name === 'deleted') {
                $project->delete();
            }
        }
        $this->get('/id/projects/current')->assertOk()->assertViewHas('relatedProjects', function ($projects) use ($translations) {
            return $projects->modelKeys() === [$translations['visible']->id];
        });
    }

    public function test_public_pages_and_locale_validation(): void
    {
        $this->get('/')->assertRedirect('/id');
        foreach (['/id', '/en', '/id/blog', '/en/projects', '/id/contact', '/en/about', '/id/privacy'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/fr/blog')->assertNotFound();
        $this->get('/id')->assertSee('Berangkat dari ide');
        $this->get('/en')->assertSee('It starts with an idea');
    }

    public function test_public_pagination_preserves_filters_and_translates_navigation(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        app(SiteSettings::class)->put('posts_per_page', 1);

        foreach (['id', 'en'] as $locale) {
            foreach (['first', 'second'] as $slug) {
                $this->translation($this->makePost($user), 'published', $locale, [
                    'title' => 'Editorial '.$slug, 'slug' => $locale.'-'.$slug,
                ]);
            }

            $response = $this->get('/'.$locale.'/blog?q=Editorial');
            $response->assertOk()
                ->assertSee('aria-label="'.($locale === 'id' ? 'Navigasi halaman' : 'Pagination').'"', false)
                ->assertSee('aria-current="page"', false)
                ->assertSee('/'.$locale.'/blog?q=Editorial&amp;page=2', false);
            $this->get('/'.$locale.'/blog?q=Editorial&page=2')
                ->assertOk()->assertSee('rel="prev"', false)->assertDontSee('rel="next"', false);
        }
    }

    public function test_drafts_scheduled_and_deleted_parents_are_private(): void
    {
        $p = $this->makePost($this->user());
        $t = $this->translation($p);
        $this->get('/id/blog/'.$t->slug)->assertNotFound();
        $t->update(['publication_status_id' => PublicationStatus::where('code', 'scheduled')->value('id'), 'scheduled_at' => now()->addHour()]);
        $this->get('/id/blog/'.$t->slug)->assertNotFound();
        $t->update(['publication_status_id' => PublicationStatus::where('code', 'published')->value('id')]);
        $this->get('/id/blog/'.$t->slug)->assertOk();
        $p->delete();
        $this->get('/id/blog/'.$t->slug)->assertNotFound();
        $p->restore();
        $this->assertSame('draft', $t->fresh()->publicationStatus->code);
        $this->get('/id/blog/'.$t->slug)->assertNotFound();
    }

    public function test_language_publication_is_independent(): void
    {
        $p = $this->makePost($this->user());
        $this->translation($p, 'published');
        $this->translation($p, 'draft', 'en');
        $this->get('/id/blog/useful-title')->assertOk()->assertSee('Terjemahan belum tersedia');
        $this->get('/en/blog/useful-title')->assertNotFound();
    }

    public function test_uuid_and_role_foreign_keys_are_strings(): void
    {
        $u = $this->user('Content Writer');
        $this->assertMatchesRegularExpression('/^[a-f0-9-]{36}$/', $u->id);
        $this->assertTrue($u->can('posts.create'));
        $this->assertFalse($u->can('projects.create'));
        $this->assertIsString($u->roles->first()->id);
    }

    public function test_owner_and_writer_data_scopes_and_policies(): void
    {
        $a = $this->user('Content Writer');
        $b = $this->user('Content Writer');
        $pa = $this->makePost($a);
        $pb = $this->makePost($b);
        $this->actingAs($a);
        $this->assertSame([$pa->id], PostResource::getEloquentQuery()->pluck('id')->all());
        $this->assertTrue(Gate::allows('update', $pa));
        $this->assertFalse(Gate::allows('update', $pb));
        $this->assertFalse(ProjectResource::canCreate());
        $this->get('/admin/posts/'.$pb->id.'/edit')->assertNotFound();
        $this->get('/admin/users')->assertForbidden();
    }

    public function test_writer_cannot_publish(): void
    {
        $u = $this->user('Content Writer');
        $p = $this->makePost($u);
        $this->actingAs($u);
        $this->expectException(HttpException::class);
        $this->translation($p, 'published');
    }

    public function test_scheduled_publishing_is_due_only_and_idempotent(): void
    {
        $p = $this->makePost($this->user());
        $t = $this->translation($p, 'scheduled', 'id', ['scheduled_at' => now()->addMinutes(2)]);
        $this->artisan('gavreka:publish-scheduled')->assertSuccessful();
        $this->assertSame('scheduled', $t->fresh()->publicationStatus->code);
        $this->travel(3)->minutes();
        $this->artisan('gavreka:publish-scheduled')->assertSuccessful();
        $this->assertSame('published', $t->fresh()->publicationStatus->code);
        $count = Activity::where('subject_id', $t->id)->count();
        $this->artisan('gavreka:publish-scheduled')->assertSuccessful();
        $this->assertSame($count, Activity::where('subject_id', $t->id)->count());
    }

    public function test_audit_records_before_after_and_hides_credentials(): void
    {
        $u = $this->user();
        $this->actingAs($u);
        $u->update(['name' => 'Changed name', 'password' => 'A changed password 123']);
        $a = Activity::where('subject_id', $u->id)->where('event', 'updated')->latest('created_at')->firstOrFail();
        $this->assertSame('Changed name', $a->properties['attributes']['name']);
        $this->assertNotSame('Changed name', $a->properties['old']['name']);
        $this->assertSame('[REDACTED]', $a->properties['attributes']['password']);
        $this->assertContains('name', $a->properties['changed_fields']);
        app(SiteSettings::class)->put('smtp_password', 'not-in-the-log', 'email', true);
        $this->assertStringNotContainsString('not-in-the-log', Activity::latest('created_at')->get()->toJson());
        $this->assertArrayNotHasKey('smtp_password', app(SiteSettings::class)->all());
        $this->assertSame('not-in-the-log', app(SiteSettings::class)->get('smtp_password'));
    }

    public function test_soft_delete_actor_and_restore(): void
    {
        $u = $this->user();
        $p = $this->makePost($u);
        $this->actingAs($u);
        $p->delete();
        $this->assertSoftDeleted($p);
        $this->assertSame($u->id, $p->fresh()->deleted_by);
        $p->restore();
        $this->assertNull($p->fresh()->deleted_by);
    }

    public function test_category_types_and_master_status_guards(): void
    {
        $c = Category::create(['type' => 'project', 'name' => ['id' => 'Web', 'en' => 'Web'], 'slug' => 'web']);
        try {
            $this->makePost($this->user())->update(['category_id' => $c->id]);
            $this->fail('Wrong category allowed.');
        } catch (ValidationException) {
        }
        $this->expectException(ValidationException::class);
        PublicationStatus::where('code', 'published')->first()->delete();
    }

    public function test_contact_validation_and_persistence(): void
    {
        $this->post('/id/contact', [])->assertSessionHasErrors(['name', 'email', 'subject', 'message']);
        $html = $this->get('/en/contact')->getContent();
        $this->withCookie(config('session.cookie'), session()->getId());
        preg_match('/name="form_token" value="([^"]+)"/', $html, $matches);
        $this->travel(4)->seconds();
        $this->post('/en/contact', ['form_token' => html_entity_decode($matches[1]), 'name' => 'Visitor', 'email' => 'visitor@example.com', 'subject' => 'Hello', 'message' => 'A project idea', 'website' => ''])->assertRedirect();
        $this->assertDatabaseHas('contact_messages', ['email' => 'visitor@example.com']);
    }

    public function test_markdown_does_not_render_scripts_or_unsafe_links(): void
    {
        $html = ContentRenderer::render('<script>alert(1)</script> [bad](javascript:alert(1))');
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
    }

    public function test_admin_routes_render_and_user_without_grants_is_denied(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk();
        $this->actingAs($this->user());
        foreach (['/admin', '/admin/posts', '/admin/posts/create', '/admin/projects/create', '/admin/categories/create', '/admin/tags/create', '/admin/publication-statuses/create', '/admin/publication-status-transitions/create', '/admin/users/create', '/admin/roles/create', '/admin/pages/create', '/admin/media/create', '/admin/site-settings', '/admin/my-profile', '/admin/activities'] as $url) {
            $r = $this->get($url);
            $this->assertSame(200, $r->status(), $url);
        }
        $this->actingAs(User::factory()->create());
        $this->get('/admin')->assertForbidden();
    }

    public function test_livewire_creates_bilingual_draft_and_relations(): void
    {
        $u = $this->user();
        $this->actingAs($u);
        Livewire::test(CreateRecord::class)->fillForm([
            'author_id' => $u->id, 'translations' => [['locale' => 'id', 'title' => 'Cerita pertama', 'slug' => 'cerita-pertama', 'body' => 'Isi tulisan', 'publication_status_id' => PublicationStatus::where('code', 'draft')->value('id')], ['locale' => 'en', 'title' => 'First story', 'slug' => 'first-story', 'body' => 'The story', 'publication_status_id' => PublicationStatus::where('code', 'draft')->value('id')]],
        ])->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('post_translations', ['title' => 'Cerita pertama']);
        $this->assertDatabaseHas('post_translations', ['title' => 'First story']);
    }

    public function test_owner_can_edit_all_records_and_audit_relation_changes(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $p = $this->makePost($owner);
        $this->translation($p);
        $tag = Tag::create(['name' => ['id' => 'Laravel', 'en' => 'Laravel'], 'slug' => 'laravel']);
        Livewire::test(EditRecord::class, ['record' => $p->id])->fillForm(['tags' => [$tag->id]])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($p->tags()->whereKey($tag->id)->exists());
        $this->assertTrue(Activity::where('subject_id', $p->id)->where('event', 'relations_updated')->exists());
    }

    public function test_project_creation_with_bilingual_content(): void
    {
        $u = $this->user('Project Contributor');
        $this->actingAs($u);
        Livewire::test(\App\Filament\Resources\ProjectHandlers\CreateRecord::class)->fillForm([
            'author_id' => $u->id, 'project_status_id' => ProjectStatus::where('code', 'in_development')->value('id'),
            'demo_url' => 'https://example.com', 'technologies' => ['Laravel'],
            'translations' => [['locale' => 'id', 'title' => 'Proyek pertama', 'slug' => 'proyek-pertama', 'body' => 'Karya', 'publication_status_id' => PublicationStatus::where('code', 'draft')->value('id')]],
        ])->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('project_translations', ['title' => 'Proyek pertama']);
        $this->assertSame($u->id, Project::firstOrFail()->author_id);
    }

    public function test_writer_cannot_mutate_approved_scheduled_copy(): void
    {
        $u = $this->user('Content Writer');
        $p = $this->makePost($u);
        $t = $this->translation($p, 'scheduled', 'id', ['scheduled_at' => now()->addHour()]);
        $this->actingAs($u);
        $this->expectException(HttpException::class);
        $t->update(['body' => 'Bypass review']);
    }

    public function test_writer_can_restore_own_deleted_published_content_as_draft(): void
    {
        $u = $this->user('Content Writer');
        $p = $this->makePost($u);
        $t = $this->translation($p, 'published');
        $this->actingAs($u);
        $p->delete();
        $p->restore();
        $this->assertSame('draft', $t->fresh()->publicationStatus->code);
    }

    public function test_rescheduling_to_the_past_is_rejected(): void
    {
        $p = $this->makePost($this->user());
        $t = $this->translation($p, 'scheduled', 'id', ['scheduled_at' => now()->addHour()]);
        $this->expectException(ValidationException::class);
        $t->update(['scheduled_at' => now()->subMinute()]);
    }

    public function test_setting_logs_have_readable_values_and_credentials_are_encrypted(): void
    {
        $settings = app(SiteSettings::class);
        $settings->put('primary_color', '#123456', 'appearance');
        $settings->put('primary_color', '#654321', 'appearance');
        $m = Setting::where('key', 'primary_color')->firstOrFail();
        $a = Activity::where('subject_id', $m->id)->where('event', 'updated')->latest('created_at')->firstOrFail();
        $this->assertSame('#123456', $a->properties['old']['value']);
        $this->assertSame('#654321', $a->properties['attributes']['value']);
        $settings->put('smtp_password', 'private-secret', 'email', true);
        $raw = DB::table('settings')->where('key', 'smtp_password')->value('value');
        $this->assertStringNotContainsString('private-secret', $raw);
    }

    public function test_theme_permission_cannot_change_security_settings(): void
    {
        $u = User::factory()->create();
        $u->givePermissionTo(['dashboard.access', 'settings.appearance.update']);
        $this->actingAs($u);
        Livewire::test(\App\Filament\Pages\SiteSettings::class)->fillForm(['primary_color' => '#334455', 'sidebar_color' => '#112233', 'accent_color' => '#aabbcc', 'require_2fa' => true])->call('save')->assertHasNoFormErrors();
        $this->assertSame('#334455', app(SiteSettings::class)->get('primary_color'));
        $this->assertFalse((bool) app(SiteSettings::class)->get('require_2fa', false));
    }

    public function test_inactive_account_is_denied_and_mfa_secret_is_encrypted(): void
    {
        $this->user(); // keeps an active recovery Owner; the last one cannot be deactivated
        $u = $this->user();
        $u->saveAppAuthenticationSecret('abcdefghijklmnop');
        $this->assertSame('abcdefghijklmnop', $u->fresh()->getAppAuthenticationSecret());
        $this->assertStringNotContainsString('abcdefghijklmnop', $u->getRawOriginal('app_authentication_secret'));
        $u->update(['is_active' => false]);
        $this->actingAs($u);
        $this->get('/admin')->assertForbidden();
    }

    public function test_required_mfa_redirects_to_setup(): void
    {
        $u = $this->user();
        app(SiteSettings::class)->put('require_2fa', true, 'security');
        $this->actingAs($u);
        $this->get('/admin')->assertRedirect();
    }

    public function test_sitemap_excludes_drafts_and_markdown_diff_preserves_common_lines(): void
    {
        $p = $this->makePost($this->user());
        $this->translation($p);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('useful-title');
        $this->get('/robots.txt')->assertSee('Disallow: /');
        $d = LineDiff::compare("One\nTwo", "One\nThree");
        $this->assertFalse($d['before'][0]['changed']);
        $this->assertTrue($d['before'][1]['changed']);
        $this->assertTrue($d['after'][1]['changed']);
    }

    public function test_audit_modal_and_populated_resource_lists_render(): void
    {
        $u = $this->user();
        $this->actingAs($u);
        $p = $this->makePost($u);
        $this->translation($p);
        $this->get('/admin/posts')->assertOk();
        $this->get('/admin/publication-statuses')->assertOk();
        $this->get('/admin/roles')->assertOk();
        $a = Activity::latest('created_at')->firstOrFail();
        Livewire::test(ListRecords::class)->mountTableAction('changes', $a)->assertMountedActionModalSee('Sebelum');
    }

    public function test_owner_login_without_mfa_requirement_succeeds(): void
    {
        $user = $this->user();
        Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => 'password'])->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_writer_cannot_change_shared_metadata_after_publication(): void
    {
        $user = $this->user('Content Writer');
        $post = $this->makePost($user);
        $this->translation($post, 'published');
        $this->actingAs($user);
        $this->assertFalse(Gate::allows('update', $post));
        $this->get('/admin/posts/'.$post->id.'/edit')->assertForbidden();
    }

    public function test_soft_delete_audit_records_state_change_instead_of_losing_context(): void
    {
        $user = $this->user();
        $post = $this->makePost($user);
        $this->actingAs($user);
        $post->delete();
        $log = Activity::where('subject_id', $post->id)->where('event', 'deleted')->firstOrFail();
        $this->assertNull($log->properties['old']['deleted_at']);
        $this->assertNotNull($log->properties['attributes']['deleted_at']);
        $this->assertSame($user->id, $log->properties['attributes']['deleted_by']);
    }
}
