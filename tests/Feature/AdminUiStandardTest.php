<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Resources\ActivityHandlers\ListRecords as ActivityList;
use App\Filament\Resources\CategoryHandlers\ListRecords as CategoryList;
use App\Filament\Resources\ContactMessageHandlers\ListRecords as MessageList;
use App\Filament\Resources\PostHandlers\CreateRecord as PostCreate;
use App\Filament\Resources\PostHandlers\ListRecords as PostList;
use App\Filament\Resources\PublicationStatusHandlers\ListRecords as StatusList;
use App\Filament\Resources\RoleHandlers\EditRecord as RoleEdit;
use App\Filament\Resources\TagHandlers\ListRecords as TagList;
use App\Filament\Resources\UserHandlers\CreateRecord as UserCreate;
use App\Filament\Resources\UserHandlers\ListRecords as UserList;
use App\Filament\Shared\ListRecords as SharedList;
use App\Filament\Widgets\HomeDashboard;
use App\Models\Activity;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Permission;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\PublicationStatus;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use App\Services\AuditPresentation;
use App\Services\DashboardMetrics;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Livewire;
use Tests\TestCase;

class AdminUiStandardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function actingAsRole(string $role = 'Owner'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    private function makePost(User $author, string $title, string $code = 'draft', string $locale = 'id', array $extra = []): Post
    {
        $post = Post::create(['author_id' => $author->id]);
        PostTranslation::create(array_merge([
            'post_id' => $post->id, 'locale' => $locale, 'title' => $title, 'slug' => str($title)->slug().'-'.$locale,
            'body' => 'Body', 'publication_status_id' => PublicationStatus::where('code', $code)->value('id'),
        ], $extra));

        return $post;
    }

    public function test_table_state_is_kept_in_livewire_not_in_the_address_bar(): void
    {
        foreach (['tableFilters', 'tableSearch', 'tableSort', 'activeTab', 'tableGrouping'] as $property) {
            $this->assertSame([], (new \ReflectionProperty(SharedList::class, $property))->getAttributes(Url::class), $property.' must not sync to the URL');
        }
        $this->assertSame([], (new SharedList)->queryStringHandlesPagination());

        $this->actingAsRole();
        Category::create(['name' => ['id' => 'Desain', 'en' => 'Design'], 'slug' => 'design', 'type' => 'post']);
        $html = Livewire::test(CategoryList::class)->filterTable('type', 'post')->searchTable('Design')->html();
        $this->assertStringNotContainsString('?filters', $html);
        $this->assertStringNotContainsString('tableFilters[', $html);
    }

    public function test_master_data_search_covers_both_languages_slug_and_code(): void
    {
        $this->actingAsRole();
        $category = Category::create(['name' => ['id' => 'Catatan lapangan', 'en' => 'Field notes'], 'slug' => 'field-notes', 'type' => 'post']);
        $other = Category::create(['name' => ['id' => 'Lainnya', 'en' => 'Other'], 'slug' => 'other', 'type' => 'project']);
        foreach (['Catatan', 'Field notes', 'field-notes'] as $term) {
            Livewire::test(CategoryList::class)->searchTable($term)->assertCanSeeTableRecords([$category])->assertCanNotSeeTableRecords([$other]);
        }

        $tag = Tag::create(['name' => ['id' => 'Peta', 'en' => 'Maps'], 'slug' => 'maps']);
        Livewire::test(TagList::class)->searchTable('Maps')->assertCanSeeTableRecords([$tag]);
        Livewire::test(TagList::class)->searchTable('Peta')->assertCanSeeTableRecords([$tag]);

        $review = PublicationStatus::where('code', 'in_review')->first();
        Livewire::test(StatusList::class)->searchTable('in_review')->assertCanSeeTableRecords([$review])->assertCountTableRecords(1);
        Livewire::test(StatusList::class)->searchTable('Dalam Review')->assertCanSeeTableRecords([$review]);

        $user = User::factory()->create(['name' => 'Sinta', 'email' => 'sinta@example.test']);
        Livewire::test(UserList::class)->searchTable('sinta@example')->assertCanSeeTableRecords([$user])->assertCountTableRecords(1);

    }

    public function test_content_search_and_filters_respect_ownership(): void
    {
        $writer = $this->actingAsRole('Content Writer');
        $other = User::factory()->create();
        $own = $this->makePost($writer, 'Kebun kota');
        $foreign = $this->makePost($other, 'Kebun desa');

        Livewire::test(PostList::class)->searchTable('Kebun')->assertCanSeeTableRecords([$own])->assertCanNotSeeTableRecords([$foreign]);
        // A writer cannot filter by author at all, so the filter cannot widen scope.
        Livewire::test(PostList::class)->assertTableFilterHidden('author_id');
        Livewire::test(PostList::class)->filterTable('publication_status', PublicationStatus::where('code', 'draft')->value('id'))
            ->assertCanSeeTableRecords([$own])->assertCanNotSeeTableRecords([$foreign]);
    }

    public function test_pagination_resets_on_search_filter_and_page_size_changes(): void
    {
        $this->actingAsRole();
        foreach (range(1, 23) as $i) {
            Tag::create(['name' => ['id' => "Tag $i", 'en' => "Tag $i"], 'slug' => "tag-$i"]);
        }
        $table = Livewire::test(TagList::class)->assertCountTableRecords(23);
        $this->assertSame([5, 10, 25, 50, 100], $table->instance()->getTable()->getPaginationPageOptions());
        $this->assertSame(10, $table->instance()->getTableRecordsPerPage());

        $table->call('gotoPage', 3)->assertSet('paginators.page', 3)
            ->searchTable('Tag 1')->assertSet('paginators.page', 1);
        $table->call('gotoPage', 2)->filterTable('trashed', true)->assertSet('paginators.page', 1);
        $table->call('gotoPage', 2)->set('tableRecordsPerPage', 25)->assertSet('paginators.page', 1);
    }

    public function test_deleting_the_last_row_of_the_last_page_keeps_pagination_valid(): void
    {
        $this->actingAsRole();
        foreach (range(1, 11) as $i) {
            Tag::create(['name' => ['id' => "Tag $i", 'en' => "Tag $i"], 'slug' => sprintf('tag-%02d', $i)]);
        }
        $last = Tag::orderBy('updated_at')->orderBy('id')->first();
        $table = Livewire::test(TagList::class)->call('gotoPage', 2)->assertCanSeeTableRecords([$last]);
        $table->callAction(TestAction::make('delete')->table($last))->assertHasNoActionErrors();

        $this->assertSoftDeleted($last);
        $table->call('$refresh')->assertSet('paginators.page', 1)->assertCountTableRecords(10);
    }

    public function test_select_all_permissions_never_changes_locked_permissions(): void
    {
        $managerRole = Role::create(['name' => 'Access manager', 'guard_name' => 'web']);
        $held = ['dashboard.access', 'access.view', 'access.update', 'posts.view', 'posts.create'];
        $managerRole->syncPermissions($held);
        $manager = User::factory()->create();
        $manager->assignRole($managerRole);
        $this->actingAs($manager);

        $target = Role::create(['name' => 'Target', 'guard_name' => 'web']);
        $target->syncPermissions(['posts.view', 'settings.security.update']);

        // "Pilih semua" submits every permission id, including ones the manager does not hold.
        $all = Permission::pluck('id')->map(fn ($id) => (string) $id)->all();
        Livewire::test(RoleEdit::class, ['record' => $target->getRouteKey()])
            ->fillForm(['name' => 'Target', 'permissions' => $all])->call('save')->assertHasNoFormErrors();

        $names = $target->fresh()->permissions->pluck('name')->sort()->values()->all();
        $this->assertSame(collect($held)->push('settings.security.update')->sort()->values()->all(), $names);
        $this->assertNotContains('users.force_delete', $names);

        // Clearing everything removes only what the manager may revoke; the locked grant stays.
        Livewire::test(RoleEdit::class, ['record' => $target->getRouteKey()])
            ->fillForm(['name' => 'Target', 'permissions' => []])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['settings.security.update'], $target->fresh()->permissions->pluck('name')->all());
        $this->assertDatabaseHas('activity_log', ['subject_id' => $target->id, 'event' => 'relations_updated']);
    }

    public function test_owner_role_permissions_stay_protected(): void
    {
        $this->actingAsRole();
        $owner = Role::where('name', 'Owner')->first();
        $before = $owner->permissions()->count();
        Livewire::test(RoleEdit::class, ['record' => $owner->getRouteKey()])
            ->fillForm(['permissions' => []])->call('save');
        $this->assertSame($before, $owner->fresh()->permissions()->count());
    }

    public function test_dashboard_counts_parents_and_versions_separately_with_period_comparison(): void
    {
        $now = CarbonImmutable::parse('2026-10-31 12:00', 'Asia/Jakarta');
        $this->travelTo($now);
        $owner = $this->actingAsRole();
        $bilingual = $this->makePost($owner, 'Dua bahasa');
        PostTranslation::create(['post_id' => $bilingual->id, 'locale' => 'en', 'title' => 'Two languages', 'slug' => 'two-languages', 'body' => 'B', 'publication_status_id' => PublicationStatus::where('code', 'in_review')->value('id')]);
        $this->makePost($owner, 'Terbit', 'published');
        $old = $this->makePost($owner, 'Lama');
        $old->forceFill(['created_at' => $now->subDays(40)])->saveQuietly();

        $metrics = new DashboardMetrics(30, $now);
        $posts = collect($metrics->content())->firstWhere('key', 'posts');
        $this->assertSame(3, $posts['total']);                    // parent records
        $this->assertSame(2, $posts['created']['current']);       // created in the last 30 days
        $this->assertSame(1, $posts['created']['previous']);      // created in the 30 days before
        $this->assertSame(100, $posts['created']['percent']);

        $states = collect($metrics->workflow()['states'])->keyBy('code');
        $this->assertSame(2, $states['draft']['count']);          // language versions
        $this->assertSame(1, $states['in_review']['count']);
        $this->assertSame(1, $states['published']['count']);
        $this->assertSame('new', $metrics->workflow()['published']['state']);
        $this->assertNull($metrics->workflow()['published']['percent']);

        $this->assertSame(['current' => 0, 'previous' => 0, 'difference' => 0, 'percent' => null, 'state' => 'none'], DashboardMetrics::compare(0, 0));
        $this->assertSame(2, array_sum(array_column($metrics->trend(), 'created')));
        $this->assertCount(1, $metrics->queue('in_review'));
    }

    public function test_dashboard_scope_follows_ownership_and_permissions(): void
    {
        $writer = $this->actingAsRole('Content Writer');
        $this->makePost($writer, 'Milik penulis');
        $this->makePost(User::factory()->create(), 'Milik orang lain', 'in_review');
        ContactMessage::create(['name' => 'A', 'email' => 'a@example.test', 'subject' => 'S', 'message' => 'M']);

        $metrics = DashboardMetrics::make(30);
        $this->assertSame(['posts'], array_column($metrics->content(), 'key'));
        $this->assertSame(1, $metrics->content()[0]['total']);
        $this->assertSame(0, collect($metrics->workflow()['states'])->firstWhere('code', 'in_review')['count']);
        $this->assertNull($metrics->messages());
        $this->assertTrue($metrics->activity()->isEmpty());
    }

    public function test_dashboard_renders_with_data_and_period_switch(): void
    {
        $owner = $this->actingAsRole();
        $this->makePost($owner, 'Antre review', 'in_review');
        $this->makePost($owner, 'Dijadwalkan', 'scheduled', 'id', ['scheduled_at' => now()->addDay()]);
        ContactMessage::create(['name' => 'A', 'email' => 'a@example.test', 'subject' => 'S', 'message' => 'M']);

        $this->get(Dashboard::getUrl())->assertOk()->assertSee('Beranda');
        Livewire::test(HomeDashboard::class)
            ->assertSee(['Antre review', 'Dijadwalkan', __('workspace.unread'), __('workspace.trend')])
            ->set('period', '7')->assertSet('period', '7')->assertSee(__('workspace.last_days', ['days' => 7]))
            ->set('period', '999')->assertSet('period', '30');
    }

    public function test_application_validation_replaces_browser_validation(): void
    {
        $this->actingAsRole();
        $this->get('/admin/posts/create')->assertOk()->assertSee('novalidate', false);
        $this->get('/admin/site-settings')->assertOk()->assertSee('novalidate', false);

        Livewire::test(UserCreate::class)
            ->fillForm(['name' => '', 'email' => 'bukan-email', 'password' => 'short', 'locale' => 'id'])
            ->call('create')
            ->assertHasFormErrors(['name' => 'required', 'email' => 'email', 'password' => 'min', 'roles' => 'required']);
        $this->assertDatabaseMissing('users', ['email' => 'bukan-email']);

        Livewire::test(PostCreate::class)
            ->fillForm(['translations' => [['locale' => 'id', 'title' => '', 'slug' => 'Bukan Slug!', 'publication_status_id' => PublicationStatus::where('code', 'draft')->value('id')]]])
            ->call('create')
            ->assertHasFormErrors();
        $this->assertSame(0, Post::count());
    }

    public function test_form_labels_follow_the_standard(): void
    {
        $this->actingAsRole();
        $this->get('/admin/posts/create')->assertOk()->assertSee('Tambah artikel')->assertSee('Simpan')->assertDontSee('Buat & buat lainnya');
        $category = Category::create(['name' => ['id' => 'A', 'en' => 'A'], 'slug' => 'a', 'type' => 'post']);
        Livewire::test(CategoryList::class)
            ->mountAction(TestAction::make('edit')->table($category))
            ->assertMountedActionModalSee('Edit kategori');
        Livewire::test(MessageList::class)->assertActionDoesNotExist(TestAction::make('create')->table());
    }

    public function test_audit_presentation_distinguishes_value_kinds_and_keeps_secrets_hidden(): void
    {
        $this->assertSame('null', AuditPresentation::value('title', null)['kind']);
        $this->assertSame('empty', AuditPresentation::value('title', '')['kind']);
        $this->assertSame(['kind' => 'boolean', 'text' => 'Ya'], AuditPresentation::value('is_active', 1));
        $this->assertSame('redacted', AuditPresentation::value('password', '[REDACTED]')['kind']);
        $this->assertSame("ID: Desain\nEN: Design", AuditPresentation::value('name', '{"id":"Desain","en":"Design"}')['text']);
        $this->assertSame('Status penerbitan', AuditPresentation::label('publication_status_id'));

        $owner = $this->actingAsRole();
        $owner->update(['password' => 'a-new-long-password']);
        $entry = Activity::where('subject_id', $owner->id)->where('event', 'updated')->latest('created_at')->firstOrFail();
        $rows = collect(AuditPresentation::present($entry)['rows'])->keyBy('key');
        $this->assertSame('redacted', $rows['password']['after']['kind']);
        $this->assertTrue($rows['password']['changed']);

        Livewire::test(ActivityList::class)->mountTableAction('changes', $entry)
            ->assertMountedActionModalSee(['Detail perubahan', 'Sebelum', 'Sesudah', 'Disamarkan'])
            ->assertMountedActionModalDontSee('a-new-long-password');
        Auth::logout();
    }

    public function test_pagination_only_renders_three_numbers_around_active_page(): void
    {
        $this->actingAsRole();
        foreach (range(1, 100) as $i) {
            Tag::create(['name' => ['id' => "Tag $i", 'en' => "Tag $i"], 'slug' => "window-$i"]);
        }
        $table = Livewire::test(TagList::class);
        foreach ([1 => [1, 2, 3], 4 => [3, 4, 5], 10 => [8, 9, 10]] as $page => $expected) {
            $table->call('gotoPage', $page);
            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="UTF-8">'.$table->html());
            $xpath = new \DOMXPath($dom);
            $nodes = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " gs-pagination-page ")]');
            $actual = [];
            foreach ($nodes as $node) {
                $actual[] = (int) trim($node->textContent);
            }
            $this->assertSame($expected, $actual);
        }
    }
}
