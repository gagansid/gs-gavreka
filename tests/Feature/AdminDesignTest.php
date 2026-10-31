<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\CategoryHandlers\ListRecords;
use App\Filament\Resources\PostResource;
use App\Filament\Resources\RoleHandlers\CreateRecord;
use App\Filament\Shared\Badge;
use App\Filament\Shared\Theme;
use App\Filament\Widgets\PublishingWorkspace;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\PublicationStatus;
use App\Models\Role;
use App\Models\User;
use App\Services\SiteSettings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Livewire\Attributes\Url;
use Livewire\Livewire;
use Tests\TestCase;

class AdminDesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_login_uses_branded_layout_and_native_authentication(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('fi-auth-shell')->assertSee('Pusat kendali konten dan karya');
        $this->assertSame(Login::class, Filament::getPanel('admin')->getLoginRouteAction());
    }

    public function test_badge_escapes_labels_and_rejects_unknown_tones(): void
    {
        $html = Badge::render('<script>alert(1)</script>', 'unexpected')->toHtml();
        $this->assertStringContainsString('gv-badge-gray', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertSame('#2d4282', Theme::primaryPalette()[600]);
        app(SiteSettings::class)->put('primary_color', '#0f766e', 'appearance');
        $this->assertSame('#0f766e', Theme::primaryPalette()[600]);
    }

    public function test_category_modal_creates_edits_and_retains_audit(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        $this->actingAs($owner);
        Livewire::test(ListRecords::class)
            ->mountAction(TestAction::make('create')->table())
            ->assertActionMounted(TestAction::make('create')->table())
            ->fillForm(['name' => ['id' => 'Desain', 'en' => 'Design'], 'slug' => 'design', 'type' => 'post'])
            ->callMountedAction()->assertHasNoActionErrors();
        $category = Category::where('slug', 'design')->firstOrFail();
        $this->assertSame($owner->id, $category->created_by);
        Livewire::test(ListRecords::class)
            ->mountAction(TestAction::make('edit')->table($category))
            ->assertActionMounted(TestAction::make('edit')->table($category))
            ->fillForm(['name' => ['id' => 'Desain baru', 'en' => 'New design'], 'slug' => 'design', 'type' => 'post'])
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame('Desain baru', $category->fresh()->name['id']);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $category->id, 'event' => 'updated']);
    }

    public function test_global_search_keeps_ownership_scope_and_excludes_trash(): void
    {
        $writer = User::factory()->create();
        $writer->assignRole('Content Writer');
        $other = User::factory()->create();
        foreach ([$writer, $other] as $author) {
            $post = Post::create(['author_id' => $author->id]);
            PostTranslation::create(['post_id' => $post->id, 'locale' => 'id', 'title' => 'Searchable story', 'slug' => 'story-'.$author->id, 'body' => 'Text', 'publication_status_id' => PublicationStatus::where('code', 'draft')->value('id')]);
        }
        $this->actingAs($writer);
        $this->assertCount(1, PostResource::getGlobalSearchResults('Searchable'));
        Post::where('author_id', $writer->id)->first()->delete();
        $this->assertCount(0, PostResource::getGlobalSearchResults('Searchable'));
    }

    public function test_remember_me_queues_persistent_cookie_only_when_selected(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        Livewire::test(Login::class)->fillForm(['email' => $owner->email, 'password' => 'password', 'remember' => false])->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($owner);
        $cookieName = auth()->guard()->getRecallerName();
        $this->assertFalse(Cookie::hasQueued($cookieName));
        auth()->logout();
        Cookie::unqueue($cookieName);
        Livewire::test(Login::class)->fillForm(['email' => $owner->email, 'password' => 'password', 'remember' => true])->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($owner);
        $this->assertTrue(Cookie::hasQueued($cookieName));
        $this->assertNotEmpty($owner->fresh()->getRememberToken());
    }

    public function test_login_uses_inline_email_validation_instead_of_browser_validation(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('novalidate', false);
        Livewire::test(Login::class)->fillForm(['email' => 'asda', 'password' => 'password'])
            ->call('authenticate')->assertHasFormErrors(['email' => 'email']);
        $this->assertGuest();
        Livewire::test(Login::class)->fillForm(['email' => '', 'password' => ''])
            ->call('authenticate')->assertHasFormErrors(['email' => 'required', 'password' => 'required']);
        $this->assertGuest();
    }

    public function test_table_filters_are_deferred_and_not_url_bound_and_master_search_works(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        $this->actingAs($owner);
        $category = Category::create(['name' => ['id' => 'Karya unik', 'en' => 'Unique work'], 'slug' => 'unique-work', 'type' => 'post']);
        $live = Livewire::test(ListRecords::class)->searchTable('Karya unik')->assertCanSeeTableRecords([$category]);
        $this->assertTrue($live->instance()->getTable()->hasDeferredFilters());
        $this->assertSame(FiltersLayout::AboveContentCollapsible, $live->instance()->getTable()->getFiltersLayout());
        $this->assertSame([], (new \ReflectionProperty(ListRecords::class, 'tableFilters'))->getAttributes(Url::class));
        $this->assertSame([5, 10, 25, 50, 100], $live->instance()->getTable()->getPaginationPageOptions());
    }

    public function test_grouped_permission_form_saves_selected_grants(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        $this->actingAs($owner);
        $ids = Permission::whereIn('name', ['posts.view', 'posts.create'])->pluck('id')->all();
        Livewire::test(CreateRecord::class)->fillForm(['name' => 'Limited writer', 'permissions' => $ids])->call('create')->assertHasNoFormErrors();
        $role = Role::where('name', 'Limited writer')->firstOrFail();
        $this->assertEqualsCanonicalizing($ids, $role->permissions->modelKeys());
    }

    public function test_workspace_statistics_respect_ownership_and_zero_baseline(): void
    {
        $writer = User::factory()->create();
        $writer->assignRole('Content Writer');
        $other = User::factory()->create();
        Post::create(['author_id' => $writer->id]);
        Post::create(['author_id' => $other->id]);
        $this->actingAs($writer);
        $data = app(PublishingWorkspace::class)->data();
        $this->assertCount(1, $data['metrics']);
        $this->assertSame(1, $data['metrics'][0]['total']);
        $this->assertNull($data['metrics'][0]['percent']);
        $this->assertSame(1, array_sum($data['trend']));
    }
}
