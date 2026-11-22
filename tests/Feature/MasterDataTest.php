<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\ContactStatus;
use App\Models\Post;
use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        $this->actingAs($owner);
    }

    private function assertBlocked(callable $action): void
    {
        try {
            $action();
            $this->fail('Deletion must be blocked.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_masters_in_use_are_protected_from_soft_and_permanent_delete(): void
    {
        $tag = Tag::create(['name' => ['id' => 'A', 'en' => 'A'], 'slug' => 'a']);
        $category = Category::create(['name' => ['id' => 'K', 'en' => 'C'], 'type' => 'post', 'slug' => 'k']);
        $post = Post::create(['author_id' => auth()->id(), 'category_id' => $category->id]);
        $post->tags()->attach($tag->id);
        $post->delete(); // content in Trash still counts as usage

        $this->assertBlocked(fn () => $tag->delete());
        $this->assertBlocked(fn () => $category->delete());
        $this->assertNull($tag->fresh()->deleted_at);
        $this->assertNull($category->fresh()->deleted_at);

        $unused = Tag::create(['name' => ['id' => 'B', 'en' => 'B'], 'slug' => 'b']);
        $unused->delete();
        $unused->forceDelete();
        $this->assertNull(Tag::withTrashed()->find($unused->id));

        $this->assertBlocked(fn () => PublicationStatus::where('code', 'draft')->first()->delete());
        $this->assertBlocked(fn () => ProjectStatus::where('code', 'active')->first()->delete());
    }

    public function test_contact_statuses_protect_core_codes_and_usage(): void
    {
        $new = ContactStatus::where('code', 'new')->first();
        $this->assertBlocked(fn () => $new->delete());
        $this->assertBlocked(fn () => $new->update(['code' => 'baru']));
        $custom = ContactStatus::create(['code' => 'waiting', 'name' => ['id' => 'Menunggu', 'en' => 'Waiting']]);
        ContactMessage::create(['name' => 'Tamu', 'email' => 'tamu@example.test', 'subject' => 'S', 'message' => 'M', 'contact_status_id' => $custom->id]);
        $this->assertBlocked(fn () => $custom->delete());
    }

    public function test_contact_honeypot_label_is_translated_and_hidden(): void
    {
        $this->get('/id/contact')->assertOk()->assertSee('aria-hidden="true" inert', false)->assertSee('Biarkan kolom ini kosong')->assertDontSee('>Website<input', false);
        $this->get('/en/contact')->assertSee('Leave this field empty');
    }
}
