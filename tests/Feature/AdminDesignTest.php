<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\CategoryHandlers\ListRecords;
use App\Filament\Resources\PostResource;
use App\Filament\Shared\Badge;
use App\Filament\Shared\Theme;
use App\Models\Category;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\PublicationStatus;
use App\Models\User;
use App\Services\SiteSettings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
