<?php

namespace Tests\Feature;

use App\Filament\Resources\PostHandlers\EditRecord;
use App\Models\Post;
use App\Models\PublicationStatus;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EditorProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_stale_editor_cannot_overwrite_a_translation_saved_by_another_editor(): void
    {
        $this->seed();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create();
        $user->assignRole('Owner');
        $this->actingAs($user);
        $post = Post::create(['author_id' => $user->id]);
        $translation = $post->translations()->create(['locale' => 'id', 'title' => 'Original', 'slug' => 'original', 'body' => 'Original body', 'publication_status_id' => PublicationStatus::where('code', 'draft')->value('id')]);
        $page = Livewire::test(EditRecord::class, ['record' => $post->id]);
        $translation->update(['body' => 'New work from another editor']);
        $page->call('save')->assertHasErrors('data.translations');
        $this->assertSame('New work from another editor', $translation->fresh()->body);
    }
}
