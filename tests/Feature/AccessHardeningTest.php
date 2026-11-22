<?php

namespace Tests\Feature;

use App\Filament\Resources\PublicationStatusTransitionHandlers\CreateRecord as CreateTransition;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\PublicationStatus;
use App\Models\PublicationStatusTransition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AccessHardeningTest extends TestCase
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
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function statusId(string $code): string
    {
        return PublicationStatus::where('code', $code)->value('id');
    }

    public function test_custom_transition_with_submit_permission_cannot_publish_for_writer(): void
    {
        // Simulate a legacy/custom row that bypassed model validation.
        DB::table('publication_status_transitions')->where('from_status_id', $this->statusId('draft'))->where('to_status_id', $this->statusId('published'))->update(['permission' => 'publication.submit']);
        $writer = $this->user('Content Writer');
        $this->actingAs($writer);
        $post = Post::create(['author_id' => $writer->id]);

        try {
            PostTranslation::create(['post_id' => $post->id, 'locale' => 'id', 'title' => 'Judul', 'slug' => 'judul', 'body' => 'Isi', 'publication_status_id' => $this->statusId('published')]);
            $this->fail('Writer must not publish through a custom transition.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame(0, PostTranslation::count());

        $translation = PostTranslation::create(['post_id' => $post->id, 'locale' => 'id', 'title' => 'Judul', 'slug' => 'judul', 'body' => 'Isi', 'publication_status_id' => $this->statusId('draft')]);
        $this->expectException(HttpException::class);
        $translation->update(['publication_status_id' => $this->statusId('scheduled'), 'scheduled_at' => now()->addDay()]);
    }

    public function test_missing_transition_fails_validation_without_null_access(): void
    {
        $this->actingAs($this->user('Editor'));
        $post = Post::create(['author_id' => auth()->id()]);
        $translation = PostTranslation::create(['post_id' => $post->id, 'locale' => 'id', 'title' => 'Judul', 'slug' => 'judul', 'body' => 'Isi', 'publication_status_id' => $this->statusId('draft')]);
        try {
            $translation->update(['publication_status_id' => $this->statusId('archived')]);
            $this->fail('A missing transition must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('publication_status_id', $e->errors());
        }
    }

    public function test_transition_model_and_form_reject_publishing_without_publish_permission(): void
    {
        $this->actingAs($this->user());
        try {
            PublicationStatusTransition::create(['from_status_id' => $this->statusId('archived'), 'to_status_id' => $this->statusId('scheduled'), 'permission' => 'publication.review']);
            $this->fail('Saving must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('permission', $e->errors());
        }

        $custom = PublicationStatus::create(['code' => 'legal_review', 'name' => ['id' => 'Legal', 'en' => 'Legal'], 'color' => 'gray', 'sort_order' => 9, 'is_active' => true]);
        Livewire::test(CreateTransition::class)->fillForm(['from_status_id' => $custom->id, 'to_status_id' => $this->statusId('published'), 'permission' => 'publication.submit'])
            ->call('create')->assertHasFormErrors(['permission']);
        Livewire::test(CreateTransition::class)->fillForm(['from_status_id' => $custom->id, 'to_status_id' => $this->statusId('published'), 'permission' => 'publication.publish'])
            ->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateTransition::class)->fillForm(['from_status_id' => $this->statusId('draft'), 'to_status_id' => $custom->id, 'permission' => 'publication.submit'])
            ->call('create')->assertHasNoFormErrors();

        // Seeded transitions remain valid under the new rule.
        foreach (PublicationStatusTransition::with('toStatus')->get() as $transition) {
            $this->assertTrue(PublicationStatusTransition::permissionAllowed($transition->to_status_id, $transition->permission));
        }
    }
}
