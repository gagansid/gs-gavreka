<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\PublicationStatus;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Tahap 4: maintenance, indexing, Admin role limits and the permanent-deletion path. */
class PlatformGuardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_maintenance_mode_shows_bilingual_message_and_permitted_users_bypass(): void
    {
        $settings = app(SiteSettings::class);
        $settings->put('maintenance', true);

        $this->get('/id')->assertStatus(503)->assertSee('lang="id"', false)->assertSee(__('site.maintenance', [], 'id'))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/en/blog')->assertStatus(503)->assertSee('lang="en"', false)->assertSee(__('site.maintenance', [], 'en'));
        $settings->put('maintenance_message_id', 'Sedang ganti rak buku.');
        $settings->put('maintenance_message_en', 'Swapping the bookshelves.');
        $this->get('/id')->assertStatus(503)->assertSee('Sedang ganti rak buku.');
        $this->get('/en')->assertStatus(503)->assertSee('Swapping the bookshelves.');

        $this->actingAs($this->user('Content Writer'));
        $this->get('/id')->assertStatus(503);
        $this->actingAs($this->user('Admin')); // holds settings.general.update
        $this->get('/id')->assertOk();
        $this->actingAs($this->user('Owner'));
        $this->get('/en/blog')->assertOk();
        $this->get('/admin/login')->assertStatus(302); // admin routes stay reachable
    }

    public function test_robots_and_x_robots_tag_follow_indexing_setting(): void
    {
        $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertSee("Disallow: /\n", false)->assertDontSee('Sitemap:');
        $this->get('/id')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        app(SiteSettings::class)->put('search_indexing', true);
        $this->get('/robots.txt')->assertSee('Disallow: /admin')->assertSee('Sitemap: '.url('/sitemap.xml'));
        $this->get('/id')->assertOk()->assertHeaderMissing('X-Robots-Tag');
        $this->get('/admin/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/id/search?q=ab')->assertHeader('X-Robots-Tag', 'noindex, follow');
    }

    public function test_admin_role_cannot_manage_accounts_roles_security_or_force_delete(): void
    {
        $admin = $this->user('Admin');
        $this->actingAs($admin);
        foreach (['access.view', 'access.update', 'users.view', 'users.create', 'users.update', 'settings.security.update'] as $permission) {
            $this->assertFalse($admin->can($permission), $permission);
        }
        $this->assertTrue($admin->can('settings.general.update'));
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/users/create')->assertForbidden();
        $this->get('/admin/roles')->assertForbidden();
        $this->get('/admin/tags')->assertOk();

        $tag = Tag::create(['name' => ['id' => 'A', 'en' => 'A'], 'slug' => 'a']);
        $tag->delete();
        $this->assertTrue(Gate::allows('restore', $tag));
        $this->assertFalse(Gate::allows('forceDelete', $tag));
        $post = Post::create(['author_id' => $admin->id]);
        $post->delete();
        $this->assertFalse(Gate::allows('forceDelete', $post->fresh()));

        Livewire::test(\App\Filament\Pages\SiteSettings::class)->assertFormFieldIsHidden('turnstile_secret_key');
    }

    public function test_permanent_deletion_requires_trash_permission_and_protects_special_records(): void
    {
        $owner = $this->user('Owner');
        $editor = $this->user('Editor');
        $this->actingAs($owner);

        $tag = Tag::create(['name' => ['id' => 'B', 'en' => 'B'], 'slug' => 'b']);
        $this->assertFalse(Gate::allows('forceDelete', $tag), 'Only records in Trash.');
        $tag->delete();
        $this->assertTrue(Gate::allows('forceDelete', $tag->fresh()));
        $this->assertFalse(Gate::forUser($editor)->allows('forceDelete', $tag->fresh()), 'Requires *.force_delete.');

        $system = PublicationStatus::where('code', 'published')->first();
        $this->assertFalse(Gate::allows('forceDelete', $system));
        try {
            $system->delete();
            $this->fail('Core statuses cannot be deleted.');
        } catch (ValidationException) {
        }

        $ownerRole = Role::where('name', 'Owner')->first();
        $this->assertFalse(Gate::allows('forceDelete', $ownerRole));
        $this->assertFalse(Gate::allows('delete', $owner));
        $this->assertFalse(Gate::allows('forceDelete', $owner));

        $category = Category::create(['name' => ['id' => 'K', 'en' => 'C'], 'type' => 'post', 'slug' => 'k']);
        Post::create(['author_id' => $owner->id, 'category_id' => $category->id]);
        try {
            $category->forceDelete();
            $this->fail('Used masters cannot be deleted permanently.');
        } catch (ValidationException) {
            $this->assertNotNull(Category::withTrashed()->find($category->id));
        }

        $tag->fresh()->forceDelete();
        $this->assertNull(Tag::withTrashed()->find($tag->id));
    }
}
