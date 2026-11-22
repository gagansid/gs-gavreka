<?php

namespace Tests\Feature;

use App\Filament\Resources\PublicationStatusTransitionHandlers\CreateRecord as CreateTransition;
use App\Filament\Resources\UserHandlers\EditRecord;
use App\Filament\Resources\UserHandlers\ListRecords;
use App\Filament\Shared\RoleAssignments;
use App\Models\Activity;
use App\Models\ContactMessage;
use App\Models\EditorDraft;
use App\Models\Media;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\PublicationStatusTransition;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use App\Services\UserReferences;
use Filament\Actions\ForceDeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    private function trashedUser(): User
    {
        $user = $this->user('Creator');
        $user->delete();

        return $user->fresh() ?? User::withTrashed()->find($user->id);
    }

    private function assertForceDeleteBlocked(User $user, string $kind): void
    {
        try {
            User::withTrashed()->find($user->id)->forceDelete();
            $this->fail("Force delete must be blocked by $kind.");
        } catch (ValidationException $e) {
            $this->assertStringContainsString(__('workflow.user_references.'.$kind), $e->errors()['user'][0]);
        }
        $this->assertNotNull(User::withTrashed()->find($user->id));
    }

    public function test_force_deleting_user_is_blocked_by_each_reference_type(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $projectStatus = ProjectStatus::where('code', 'in_development')->value('id');

        $author = $this->trashedUser();
        Post::create(['author_id' => $author->id]);
        $this->assertForceDeleteBlocked($author, 'content');

        $mediaOwner = $this->trashedUser();
        Media::create(['owner_id' => $mediaOwner->id, 'name' => 'Foto', 'path' => 'images/a.png']);
        $this->assertForceDeleteBlocked($mediaOwner, 'media');

        $member = $this->trashedUser();
        $project = Project::create(['author_id' => $owner->id, 'project_status_id' => $projectStatus]);
        $project->members()->attach($member->id);
        $this->assertForceDeleteBlocked($member, 'project_membership');

        $assignee = $this->trashedUser();
        $message = ContactMessage::create(['name' => 'Tamu', 'email' => 'tamu@example.test', 'subject' => 'Halo', 'message' => 'Pesan']);
        DB::table('contact_messages')->where('id', $message->id)->update(['assigned_to' => $assignee->id]); // assigned while active
        $this->assertForceDeleteBlocked($assignee, 'contact_assignment');

        $actor = $this->trashedUser();
        DB::table('content_revisions')->insert(['id' => (string) Str::uuid7(), 'content_type' => 'post', 'translation_id' => (string) Str::uuid7(), 'locale' => 'id', 'snapshot' => 'x', 'actor_id' => $actor->id, 'created_at' => now()]);
        $this->assertForceDeleteBlocked($actor, 'revisions');

        $auditor = $this->trashedUser();
        $this->actingAs(User::withTrashed()->find($auditor->id));
        Tag::create(['name' => ['id' => 'Satu', 'en' => 'One'], 'slug' => 'satu']);
        $this->actingAs($owner);
        $this->assertForceDeleteBlocked($auditor, 'audit');
    }

    public function test_unreferenced_user_is_force_deleted_with_private_working_copies(): void
    {
        $this->actingAs($this->user());
        $user = $this->trashedUser();
        EditorDraft::create(['user_id' => $user->id, 'content_type' => 'post', 'record_key' => 'new', 'payload' => ['title' => 'x'], 'baseline' => '']);
        User::withTrashed()->find($user->id)->forceDelete();
        $this->assertNull(User::withTrashed()->find($user->id));
        $this->assertSame(0, DB::table('editor_drafts')->where('user_id', $user->id)->count());
        app()->setLocale('en');
        $this->assertStringContainsString('project membership', UserReferences::message(['project_membership']));
    }

    public function test_force_delete_action_reports_reference_block_without_deleting(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $user = $this->trashedUser();
        Post::create(['author_id' => $user->id]);
        Livewire::test(ListRecords::class)
            ->filterTable('trashed', false)
            ->callTableAction(ForceDeleteAction::class, User::withTrashed()->find($user->id))
            ->assertNotified(__('admin.force_delete_blocked'));
        $this->assertNotNull(User::withTrashed()->find($user->id));
    }

    private function roleId(string $name): string
    {
        return Role::where('name', $name)->value('id');
    }

    public function test_non_owner_access_manager_cannot_grant_or_revoke_owner_or_escalate(): void
    {
        $manager = Role::create(['name' => 'Access Manager', 'guard_name' => 'web']);
        $manager->syncPermissions(['dashboard.access', 'access.update', 'access.view', 'users.view', 'users.view_all', 'users.update', 'publication.submit', 'media.view', 'media.create', 'media.update', 'media.delete', 'media.restore', 'posts.view', 'posts.create', 'posts.update', 'posts.delete', 'posts.restore']);
        $actor = $this->user('Access Manager');
        $target = $this->user('Creator');
        $owner = $this->user();
        $this->actingAs($actor);
        $edit = EditRecord::class;

        Livewire::test($edit, ['record' => $target->id])->fillForm(['roles' => [$this->roleId('Creator'), $this->roleId('Owner')]])->call('save')->assertHasFormErrors(['roles']);
        Livewire::test($edit, ['record' => $target->id])->fillForm(['roles' => [$this->roleId('Admin')]])->call('save')->assertHasFormErrors(['roles']);
        $this->assertFalse($target->fresh()->hasRole('Owner'));
        Livewire::test($edit, ['record' => $owner->id])->fillForm(['roles' => [$this->roleId('Content Writer')]])->call('save')->assertHasFormErrors(['roles']);
        $this->assertTrue($owner->fresh()->hasRole('Owner'));

        // Roles whose permissions the actor fully holds stay assignable; locked roles are kept untouched.
        $writer = $this->user('Content Writer');
        Livewire::test($edit, ['record' => $writer->id])->fillForm(['roles' => [$this->roleId('Content Writer'), $this->roleId('Access Manager')]])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($writer->fresh()->hasRole('Access Manager'));

        $this->expectException(ValidationException::class);
        RoleAssignments::sync($target->fresh(), [$this->roleId('Owner')]);
    }

    public function test_owner_can_grant_owner_and_last_active_owner_is_protected(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $edit = EditRecord::class;

        Livewire::test($edit, ['record' => $owner->id])->fillForm(['roles' => [$this->roleId('Admin')]])->call('save')->assertHasErrors(['data.roles']);
        $this->assertTrue($owner->fresh()->hasRole('Owner'));

        foreach ([fn () => $owner->fresh()->update(['is_active' => false]), fn () => $owner->fresh()->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('The last active Owner must be protected.');
            } catch (ValidationException $e) {
                $this->assertSame(__('workflow.owner_required'), collect($e->errors())->flatten()->first());
            }
        }
        $this->assertTrue($owner->fresh()->is_active);
        $this->assertNull($owner->fresh()->deleted_at);

        $second = $this->user('Editor');
        Livewire::test($edit, ['record' => $second->id])->fillForm(['roles' => [$this->roleId('Owner')]])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($second->fresh()->hasRole('Owner'));
        Livewire::test($edit, ['record' => $owner->id])->fillForm(['roles' => [$this->roleId('Admin')]])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($owner->fresh()->hasRole('Owner'));
        $this->assertTrue(Activity::where('event', 'relations_updated')->where('subject_id', $owner->id)->exists());
    }
}
