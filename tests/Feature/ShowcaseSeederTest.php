<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\ShowcaseContent;
use Database\Seeders\ShowcaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShowcaseSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        Storage::fake('public');
        $owner = User::factory()->create();
        $owner->assignRole('Owner');
    }

    public function test_showcase_seeds_published_bilingual_projects_with_assets_and_taxonomy(): void
    {
        $this->seed(ShowcaseSeeder::class);

        $this->assertSame(6, Project::count());
        $this->assertSame(12, ProjectTranslation::published()->count());
        $this->assertSame(count(ShowcaseContent::categories()), Category::where('type', 'project')->count());
        $this->assertSame(count(ShowcaseContent::tags()), Tag::count());

        foreach (Project::with('tags', 'members')->get() as $project) {
            Storage::disk('public')->assertExists($project->cover_image);
            $this->assertCount(3, $project->gallery);
            foreach ($project->gallery as $path) {
                Storage::disk('public')->assertExists($path);
            }
            $this->assertNotEmpty($project->technologies);
            $this->assertNotNull($project->category_id);
            $this->assertNotEmpty($project->tags);
            $this->assertTrue($project->members->contains($project->author_id));
        }

        $this->get('/id/projects/gs-pos-platform')->assertOk()->assertSee('gs.POS Platform');
        $this->get('/en/projects/gs-pos-cashier')->assertOk()->assertSee('Emergency offline mode');
        $this->assertNull(Project::whereHas('translations', fn ($q) => $q->where('slug', 'gs-task-tracker'))->value('repository_url'));
    }

    public function test_showcase_is_idempotent_and_leaves_trashed_records_alone(): void
    {
        $this->seed(ShowcaseSeeder::class);
        $trashed = Project::whereHas('translations', fn ($q) => $q->where('slug', 'gavreka'))->first();
        $trashed->delete();

        $this->seed(ShowcaseSeeder::class);

        $this->assertSame(6, Project::withTrashed()->count());
        $this->assertSame(12, ProjectTranslation::withTrashed()->count());
        $this->assertSame(count(ShowcaseContent::tags()), Tag::count());
        $this->assertTrue($trashed->fresh()->trashed());
    }
}
