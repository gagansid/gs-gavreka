<?php

namespace Tests\Feature;

use App\Filament\Resources\ContactStatusHandlers\CreateRecord as CreateContactStatus;
use App\Filament\Resources\ContactStatusHandlers\EditRecord as EditContactStatus;
use App\Models\ContactMessage;
use App\Models\ContactStatus;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Backlog points 1 (contact statuses), 2 (operations), 8 (permission matrix) and 9 (scheduled queue). */
class BacklogManagementTest extends TestCase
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

    public function test_contact_statuses_are_managed_as_master_with_core_protection(): void
    {
        $owner = $this->user('Owner');
        $this->actingAs($owner);
        $this->get('/admin/contact-statuses')->assertOk()->assertSee('Baru');

        Livewire::test(CreateContactStatus::class)->fillForm(['name' => ['id' => 'Menunggu balasan', 'en' => 'Awaiting reply'], 'code' => 'waiting', 'color' => 'info', 'sort_order' => 5, 'is_active' => true])
            ->call('create')->assertHasNoFormErrors();
        $waiting = ContactStatus::where('code', 'waiting')->first();
        $this->assertSame('info', $waiting->color);

        $new = ContactStatus::where('code', 'new')->first();
        $this->assertTrue($new->is_system);
        $this->assertFalse(Gate::allows('delete', $new));
        try {
            $new->update(['is_active' => false]);
            $this->fail('Core statuses must stay active.');
        } catch (ValidationException) {
            $this->assertTrue($new->fresh()->is_active);
        }
        Livewire::test(EditContactStatus::class, ['record' => $new->id])->fillForm(['name' => ['id' => 'Masuk', 'en' => 'Incoming']])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Masuk', $new->fresh()->name['id']);

        $waiting->update(['is_active' => false]);
        $message = ContactMessage::create(['name' => 'Tamu', 'email' => 'tamu@example.test', 'subject' => 'Halo', 'message' => 'Isi']);
        $this->get('/admin/contact-messages/'.$message->id.'/edit')->assertOk()->assertDontSee('Menunggu balasan');

        $this->actingAs($this->user('Content Writer'));
        $this->get('/admin/contact-statuses')->assertForbidden();
    }

    public function test_operations_page_is_read_only_and_permission_bound(): void
    {
        $admin = $this->user('Admin');
        $this->assertTrue($admin->can('operations.view'));
        $this->actingAs($admin);
        $html = $this->get('/admin/operations')->assertOk()->assertSee(__('operations.checks_title'))->assertSee('php artisan gavreka:backup')->getContent();
        $this->assertStringNotContainsString($admin->email, $html);
        $this->assertStringNotContainsString((string) config('app.key'), $html);
        $this->assertStringNotContainsString('wire:click', substr($html, strpos($html, 'gv-page-note') ?: 0, 20000));

        $this->actingAs($this->user('Editor'));
        $this->get('/admin/operations')->assertForbidden();
    }

    public function test_permission_matrix_reflects_role_grants_and_requires_access_view(): void
    {
        $this->actingAs($this->user('Owner'));
        $response = $this->get('/admin/permission-matrix')->assertOk()->assertSee('Owner')->assertSee('Content Writer')->assertSee('operations.view');
        $grants = DB::table('role_has_permissions')->count();
        $this->assertSame($grants, substr_count($response->getContent(), 'gv-matrix-yes'));

        $this->actingAs($this->user('Admin'));
        $this->get('/admin/permission-matrix')->assertForbidden();
    }

    public function test_scheduled_queue_respects_ownership_and_flags_overdue(): void
    {
        $owner = $this->user('Owner');
        $writer = $this->user('Creator');
        $this->actingAs($owner);
        $scheduled = PublicationStatus::where('code', 'scheduled')->value('id');
        $mine = PostTranslation::create(['post_id' => Post::create(['author_id' => $writer->id])->id, 'locale' => 'id', 'title' => 'Milik penulis', 'slug' => 'milik-penulis', 'body' => 'Isi', 'publication_status_id' => $scheduled, 'scheduled_at' => now()->addDays(2)]);
        $project = Project::create(['author_id' => $owner->id, 'project_status_id' => ProjectStatus::where('code', 'active')->value('id')]);
        $late = $project->translations()->create(['locale' => 'en', 'title' => 'Owner project', 'slug' => 'owner-project', 'body' => 'Isi', 'publication_status_id' => $scheduled, 'scheduled_at' => now()->addMinute()]);
        DB::table('project_translations')->where('id', $late->id)->update(['scheduled_at' => now()->subHour()]);
        $trashed = PostTranslation::create(['post_id' => Post::create(['author_id' => $owner->id])->id, 'locale' => 'id', 'title' => 'Terbuang', 'slug' => 'terbuang', 'body' => 'Isi', 'publication_status_id' => $scheduled, 'scheduled_at' => now()->addDay()]);
        $trashed->content->delete();

        $this->get('/admin/scheduled-content')->assertOk()->assertSeeInOrder(['Owner project', 'Milik penulis'])->assertSee(__('workspace.scheduled_overdue'))->assertDontSee('Terbuang');

        $this->actingAs($writer);
        $this->get('/admin/scheduled-content')->assertOk()->assertSee('Milik penulis')->assertDontSee('Owner project');
    }
}
