<?php

namespace Tests\Feature;

use App\Filament\Resources\PostHandlers\CreateRecord;
use App\Filament\Resources\PostHandlers\EditRecord;
use App\Models\ContactMessage;
use App\Models\ContactStatus;
use App\Models\ContentRevision;
use App\Models\Post;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\User;
use App\Services\ContentHistory;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class EditorialToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->owner());
    }

    private function owner(): User
    {
        $u = User::factory()->create();
        $u->assignRole('Owner');

        return $u;
    }

    private function content(string $kind = 'post', string $status = 'draft')
    {
        $parent = $kind === 'post' ? Post::create(['author_id' => auth()->id()]) : Project::create(['author_id' => auth()->id(), 'project_status_id' => ProjectStatus::first()->id]);
        $row = $parent->translations()->create(['locale' => 'id', 'title' => 'Original title', 'slug' => 'original-'.strtolower(Str::random(8)), 'body' => 'Original private text', 'publication_status_id' => PublicationStatus::where('code', $status)->value('id')]);

        return [$parent, $row];
    }

    public function test_preview_is_private_scoped_and_does_not_count_views(): void
    {
        foreach (['post' => 'blog', 'project' => 'projects'] as $type => $kind) {
            [$parent, $row] = $this->content($type);
            $owner = auth()->user();
            $url = route('editor.preview', ['id', $kind, $row->id]);
            $this->get($url)->assertOk()->assertSee('Original private text')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
            $this->get('/en/preview/'.$kind.'/'.$row->id)->assertNotFound();
            $this->get('/id/'.$kind.'/'.$row->slug)->assertNotFound();
            $this->assertSame(0, (int) $parent->fresh()->view_count);
            auth()->logout();
            $this->get($url)->assertForbidden();
            $stranger = User::factory()->create();
            $stranger->givePermissionTo(['dashboard.access', 'posts.view', 'projects.view']);
            $this->actingAs($stranger);
            $this->get($url)->assertForbidden();
            $this->actingAs($owner);
            $parent->delete();
            $this->get($url)->assertNotFound();
        }
    }

    public function test_old_slugs_follow_latest_published_url_and_never_reveal_drafts(): void
    {
        foreach (['post' => 'blog', 'project' => 'projects'] as $type => $kind) {
            [$parent, $row] = $this->content($type, 'published');
            $old = $row->slug;
            $row->update(['slug' => $old.'-second']);
            $row->update(['slug' => $old.'-latest']);
            $this->get('/id/'.$kind.'/'.$old)->assertStatus(301)->assertRedirect('/id/'.$kind.'/'.$old.'-latest');
            $this->get('/id/'.$kind.'/'.$old.'-second')->assertRedirect('/id/'.$kind.'/'.$old.'-latest');
            $row->update(['publication_status_id' => PublicationStatus::where('code', 'draft')->value('id')]);
            $this->get('/id/'.$kind.'/'.$old)->assertNotFound();
            $this->get('/en/'.$kind.'/'.$old)->assertNotFound();
            $row->update(['publication_status_id' => PublicationStatus::where('code', 'published')->value('id')]);
            $parent->delete();
            $this->get('/id/'.$kind.'/'.$old)->assertNotFound();
        }
    }

    public function test_historical_slug_cannot_be_taken_by_another_record(): void
    {
        [$parent, $row] = $this->content();
        $slug = $row->slug;
        $row->update(['slug' => $slug.'-new']);
        [$other, $translation] = $this->content();
        $this->expectException(ValidationException::class);
        $translation->update(['slug' => $slug]);
    }

    public function test_restore_is_scoped_audited_and_returns_only_selected_language_to_draft(): void
    {
        foreach (['post', 'project'] as $type) {
            [$parent, $row] = $this->content($type, 'published');
            $revision = ContentRevision::where('translation_id', $row->id)->firstOrFail();
            $english = $parent->translations()->create(['locale' => 'en', 'title' => 'English title', 'slug' => $row->slug, 'body' => 'English text', 'publication_status_id' => PublicationStatus::where('code', 'published')->value('id')]);
            $row->update(['body' => 'Latest body', 'slug' => $row->slug.'-new']);
            $slug = $row->slug;
            ContentHistory::restore($parent, $revision->id);
            $this->assertSame('Original private text', $row->fresh()->body);
            $this->assertSame($slug, $row->fresh()->slug);
            $this->assertSame('draft', $row->fresh()->publicationStatus->code);
            $this->assertNull($row->fresh()->published_at);
            $this->assertSame('published', $english->fresh()->publicationStatus->code);
            $this->assertDatabaseHas('activity_log', ['event' => 'revision_restored', 'subject_id' => $row->id]);
            $this->assertGreaterThanOrEqual(3, ContentRevision::where('translation_id', $row->id)->count());
        }
    }

    public function test_cannot_restore_a_revision_from_a_different_parent(): void
    {
        [$parent] = $this->content();
        [, $other] = $this->content();
        $this->expectException(ModelNotFoundException::class);
        ContentHistory::restore($parent, ContentRevision::where('translation_id', $other->id)->value('id'));
    }

    public function test_working_copy_recovers_text_without_publishing_and_is_encrypted_and_private(): void
    {
        [$parent, $row] = $this->content();
        $owner = auth()->user();
        $page = Livewire::test(EditRecord::class, ['record' => $parent->id]);
        $key = array_key_first($page->get('data.translations'));
        $page->set('data.translations.'.$key.'.body', 'Unsaved private writing')->call('saveWorkingCopy')->assertHasNoErrors();
        $this->assertSame('Original private text', $row->fresh()->body);
        $this->assertStringNotContainsString('Unsaved private writing', DB::table('editor_drafts')->value('payload'));
        $reopened = Livewire::test(EditRecord::class, ['record' => $parent->id])->assertSet('workingCopyPending', true);
        $reopened->callAction('recoverWorkingCopy')->assertHasNoErrors();
        $this->assertSame('Unsaved private writing', collect($reopened->get('data.translations'))->first()['body']);
        $this->assertSame('draft', $row->fresh()->publicationStatus->code);
        $this->actingAs($this->owner());
        Livewire::test(EditRecord::class, ['record' => $parent->id])->assertSet('workingCopyPending', false);
        $this->actingAs($owner);
        $row->update(['body' => 'Changed elsewhere']);
        Livewire::test(EditRecord::class, ['record' => $parent->id])->callAction('recoverWorkingCopy')->assertHasErrors('data.translations');
    }

    public function test_create_form_can_recover_a_working_copy(): void
    {
        $page = Livewire::test(CreateRecord::class);
        $key = array_key_first($page->get('data.translations'));
        $page->set('data.translations.'.$key.'.title', 'Draft before creation')->call('saveWorkingCopy')->assertHasNoErrors();
        $this->assertDatabaseCount('posts', 0);
        $page = Livewire::test(CreateRecord::class)->assertSet('workingCopyPending', true)->callAction('recoverWorkingCopy')->assertHasNoErrors();
        $this->assertSame('Draft before creation', collect($page->get('data.translations'))->first()['title']);
    }

    public function test_contact_follow_up_validates_assignee_and_tracks_resolution(): void
    {
        $message = ContactMessage::create(['name' => 'Visitor', 'email' => 'visitor@example.test', 'subject' => 'Project enquiry', 'message' => 'A project enquiry.']);
        $this->assertSame('new', $message->status->code);
        $message->update(['assigned_to' => auth()->id(), 'internal_notes' => 'Call tomorrow', 'contact_status_id' => ContactStatus::where('code', 'resolved')->value('id')]);
        $this->assertNotNull($message->fresh()->resolved_at);
        $message->update(['contact_status_id' => ContactStatus::where('code', 'in_progress')->value('id')]);
        $this->assertNull($message->fresh()->resolved_at);
        $invalid = User::factory()->create();
        $this->expectException(ValidationException::class);
        $message->update(['assigned_to' => $invalid->id]);
    }

    public function test_revision_modal_action_restores_and_working_copy_clears_after_save(): void
    {
        [$parent, $row] = $this->content();
        $revision = ContentRevision::where('translation_id', $row->id)->firstOrFail();
        $row->update(['body' => 'New body']);
        Livewire::test(EditRecord::class, ['record' => $parent->id])
            ->callAction('restoreRevision', data: ['revision_id' => $revision->id])->assertHasNoErrors();
        $this->assertSame('Original private text', $row->fresh()->body);
        $page = Livewire::test(EditRecord::class, ['record' => $parent->id]);
        $key = array_key_first($page->get('data.translations'));
        $page->set('data.translations.'.$key.'.title', 'Saved from editor')->call('saveWorkingCopy')->call('save')->assertHasNoErrors();
        $this->assertSame('Saved from editor', $row->fresh()->title);
        $this->assertDatabaseCount('editor_drafts', 0);
    }

    public function test_project_working_copy_recovers_and_unchanged_form_does_not_create_copy(): void
    {
        [$parent, $row] = $this->content('project');
        $page = Livewire::test(\App\Filament\Resources\ProjectHandlers\EditRecord::class, ['record' => $parent->id]);
        $page->call('saveWorkingCopy')->assertHasNoErrors();
        $this->assertDatabaseCount('editor_drafts', 0);
        $key = array_key_first($page->get('data.translations'));
        $page->set('data.translations.'.$key.'.title', 'Recovered project')->call('saveWorkingCopy');
        $page = Livewire::test(\App\Filament\Resources\ProjectHandlers\EditRecord::class, ['record' => $parent->id])
            ->callAction('recoverWorkingCopy')->assertHasNoErrors();
        $this->assertSame('Recovered project', collect($page->get('data.translations'))->first()['title']);
        $this->assertSame('Original title', $row->fresh()->title);
    }

    public function test_contact_notifications_only_reach_active_authorized_admins(): void
    {
        config(['queue.default' => 'database']);
        $owner = auth()->user();
        $inactive = $this->owner();
        $inactive->update(['is_active' => false]);
        $outsider = User::factory()->create();
        $message = ContactMessage::create(['name' => 'Visitor', 'email' => 'visitor@example.test', 'subject' => '<b>Enquiry</b>', 'message' => 'A project enquiry.']);
        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame(0, $inactive->notifications()->count());
        $this->assertSame(0, $outsider->notifications()->count());
        $this->assertStringContainsString('&lt;b&gt;', $owner->notifications()->first()->data['body']);
    }

    public function test_recovered_new_language_defaults_to_draft(): void
    {
        [$parent] = $this->content();
        $page = Livewire::test(EditRecord::class, ['record' => $parent->id]);
        $page->set('data.translations.new-en', ['locale' => 'en', 'title' => 'New language', 'slug' => 'new-language', 'body' => 'Unpublished text'])
            ->call('saveWorkingCopy')->assertHasNoErrors();
        $page = Livewire::test(EditRecord::class, ['record' => $parent->id])->callAction('recoverWorkingCopy')->assertHasNoErrors();
        $english = collect($page->get('data.translations'))->firstWhere('locale', 'en');
        $this->assertSame(PublicationStatus::where('code', 'draft')->value('id'), $english['publication_status_id']);
        $this->assertSame(1, $parent->translations()->count());
    }

    public function test_revision_restore_requires_current_update_permission(): void
    {
        [$parent, $row] = $this->content();
        $revision = ContentRevision::where('translation_id', $row->id)->firstOrFail();
        $reader = User::factory()->create();
        $reader->givePermissionTo(['dashboard.access', 'posts.view']);
        $this->actingAs($reader);
        $this->expectException(AuthorizationException::class);
        ContentHistory::restore($parent, $revision->id);
    }

    public function test_complete_bilingual_workflow_across_creator_and_editor_roles(): void
    {
        $creator = User::factory()->create();
        $creator->assignRole('Creator');
        $editor = User::factory()->create();
        $editor->assignRole('Editor');
        foreach (['post' => 'blog', 'project' => 'projects'] as $type => $kind) {
            $this->actingAs($creator);
            [$parent, $row] = $this->content($type);
            $revision = ContentRevision::where('translation_id', $row->id)->firstOrFail();
            $row->update(['publication_status_id' => PublicationStatus::where('code', 'in_review')->value('id')]);
            $this->actingAs($editor);
            $row->update(['publication_status_id' => PublicationStatus::where('code', 'scheduled')->value('id'), 'scheduled_at' => now()->addMinutes(5)]);
            auth()->logout();
            $this->get('/id/'.$kind.'/'.$row->slug)->assertNotFound();
            $this->travel(6)->minutes();
            $this->artisan('gavreka:publish-scheduled')->assertSuccessful();
            $this->get('/id/'.$kind.'/'.$row->slug)->assertOk();
            $this->get('/en/'.$kind.'/'.$row->slug)->assertNotFound();
            $this->actingAs($editor);
            $old = $row->slug;
            $row->refresh()->update(['slug' => $old.'-final', 'body' => 'Reviewed final text']);
            $this->get('/id/'.$kind.'/'.$old)->assertRedirect('/id/'.$kind.'/'.$old.'-final');
            ContentHistory::restore($parent, $revision->id);
            $this->assertSame('draft', $row->fresh()->publicationStatus->code);
            $this->get('/id/'.$kind.'/'.$old)->assertNotFound();
            $this->travelBack();
        }
    }

    public function test_media_upload_rejects_svg_and_executable_disguised_as_image(): void
    {
        Storage::fake('public');
        foreach ([['bad.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'], ['bad.jpg', '<?php echo "unsafe";']] as [$name, $body]) {
            $upload = UploadedFile::fake()->createWithContent($name, $body)->mimeType($name === 'bad.svg' ? 'image/svg+xml' : 'text/x-php');
            Livewire::test(\App\Filament\Resources\MediaHandlers\CreateRecord::class)
                ->fillForm(['name' => 'Rejected upload', 'path' => [$upload]])->call('create')->assertHasErrors();
        }
        $this->assertDatabaseCount('media', 0);
    }
}
