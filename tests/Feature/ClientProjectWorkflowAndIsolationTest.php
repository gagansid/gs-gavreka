<?php

namespace Tests\Feature;

use App\Filament\Client\Pages\ClientDashboard;
use App\Filament\Client\Resources\ClientProjectResource as BuyerClientProjectResource;
use App\Filament\Client\Resources\ClientProjectResource\Pages\ListClientProjects as BuyerListClientProjects;
use App\Filament\Client\Resources\ClientProjectResource\Pages\ViewClientProject;
use App\Filament\Resources\ClientProjectHandlers\CreateRecord as CreateClientProject;
use App\Filament\Resources\ClientProjectHandlers\EditRecord as EditClientProject;
use App\Filament\Resources\ClientProjectHandlers\ListRecords as ListClientProjects;
use App\Filament\Resources\ClientProjectHandlers\ViewRecord as ViewAdminClientProject;
use App\Filament\Resources\ClientProjectResource;
use App\Models\Activity;
use App\Models\BuyerProfile;
use App\Models\ClientProject;
use App\Models\ClientProjectAddendum;
use App\Models\ClientProjectBuyer;
use App\Models\ClientProjectEstimationNote;
use App\Models\ClientProjectItem;
use App\Models\ClientProjectStatus;
use App\Models\Role;
use App\Models\User;
use App\Services\ClientInvitationService;
use App\Services\ClientProjectWorkflow;
use App\Services\Retention;
use App\Services\SiteSettings;
use App\Services\UserReferences;
use App\Support\Money;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ClientProjectWorkflowAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function makeUser(string $role, array $overrides = []): User
    {
        $user = User::factory()->create($overrides);
        $user->assignRole($role);

        return $user;
    }

    /** @return array{user: User, profile: BuyerProfile} */
    private function makeBuyer(string $name, string $email, ?string $company = null, array $handlers = []): array
    {
        $buyerUser = $this->makeUser('Buyer', ['name' => $name, 'email' => $email]);
        $profile = BuyerProfile::create([
            'user_id' => $buyerUser->id,
            'company_name' => $company,
            'internal_notes' => 'Rahasia profil buyer '.$name,
        ]);

        if ($handlers !== []) {
            $sync = [];
            foreach (array_values($handlers) as $idx => $handler) {
                $sync[$handler->id] = ['is_primary' => $idx === 0];
            }
            $profile->handlers()->sync($sync);
        }

        return ['user' => $buyerUser, 'profile' => $profile];
    }

    private function inviteAndAcceptBuyerForProject(User $inviter, ClientProject $project, User $buyer): ClientProjectBuyer
    {
        Mail::fake();
        app(SiteSettings::class)->put('smtp_host', '', 'email');

        $service = app(ClientInvitationService::class);
        $result = $service->createInvitation($inviter, [
            'email' => $buyer->email,
            'buyer_name' => $buyer->name,
            'locale' => $buyer->locale ?: 'id',
            'client_project_id' => $project->id,
        ]);
        $token = basename((string) parse_url($result['plain_url'], PHP_URL_PATH));
        $service->acceptExistingBuyer($token, $buyer);

        return ClientProjectBuyer::query()
            ->where('client_project_id', $project->id)
            ->where('user_id', $buyer->id)
            ->firstOrFail();
    }

    public function test_admin_solo_creates_project_sends_estimation_and_completes_lifecycle(): void
    {
        $admin = $this->makeUser('Admin', ['name' => 'Admin Solo']);
        $buyer = $this->makeBuyer('Buyer Solo', 'solo.buyer@example.com', 'PT Solo Jaya', [$admin]);

        $this->actingAs($admin);

        // Admin creates project without adding any other PIC (Admin solo mode + RAB items).
        Livewire::test(CreateClientProject::class)
            ->fillForm([
                'buyer_profile_id' => $buyer['profile']->id,
                'title' => 'Website Company Profile Solo',
                'summary' => 'Pembangunan website profil perusahaan modern.',
                'scope_markdown' => "## Ruang Lingkup\n- Landing page\n- CMS bilingual",
                'currency' => 'IDR',
                'discount_amount' => 1000000,
                'tax_percent' => 11,
                'estimated_start_date' => '2026-12-01',
                'estimated_end_date' => '2026-12-31',
                'revision_limit' => 3,
                'internal_notes' => 'Margin target 40% - khusus internal admin.',
                'items' => [
                    [
                        'title' => 'Desain UI/UX',
                        'quantity' => 1,
                        'unit' => 'paket',
                        'unit_price' => 6000000,
                        'description' => 'Wireframe dan mockup responsif',
                    ],
                    [
                        'title' => 'Pengembangan Laravel',
                        'quantity' => 2,
                        'unit' => 'sprint',
                        'unit_price' => 4500000,
                        'description' => 'Backend + frontend bilingual',
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $project = ClientProject::query()->where('title', 'Website Company Profile Solo')->firstOrFail();

        // Unique code generated: GVR-{YEAR}-0001
        $this->assertMatchesRegularExpression('/^GVR-\d{4}-0001$/', $project->code);
        $this->assertSame('draft', $project->status->code);

        // Auto-assigned to Admin solo as primary PIC.
        $this->assertSame([$admin->id], $project->assignees()->pluck('users.id')->all());
        $this->assertTrue((bool) $project->assignees()->first()->pivot->is_primary);

        // Totals recalculated accurately: subtotal 15,000,000 - 1,000,000 = 14,000,000 + 11% (1,540,000) = 15,540,000.
        $this->assertSame(15540000, $project->initial_amount);
        $this->assertSame(15540000, $project->active_total_amount);

        $workflow = app(ClientProjectWorkflow::class);

        // Draft -> Estimation (sets estimation_sent_at).
        $project = $workflow->transition($project, 'estimation', $admin);
        $this->assertSame('estimation', $project->status->code);
        $this->assertNotNull($project->estimation_sent_at);

        // Admin starts work with documented note (before buyer approval) -> in_review -> completed.
        $project = $workflow->transition($project, 'in_progress', $admin, 'Disetujui via rapat kick-off resmi');
        $this->assertSame('in_progress', $project->status->code);

        $project = $workflow->transition($project, 'in_review', $admin);
        $this->assertSame('in_review', $project->status->code);

        $project = $workflow->transition($project, 'completed', $admin);
        $this->assertSame('completed', $project->status->code);
        $this->assertNotNull($project->completed_at);

        // Workspace renders cleanly for Admin Solo.
        $this->get(ClientProjectResource::getUrl('view', ['record' => $project]))
            ->assertOk()
            ->assertSee($project->code)
            ->assertSee('Rp 15.540.000');
    }

    public function test_horizontal_pic_isolation_and_multi_project_developer_scoping(): void
    {
        $admin = $this->makeUser('Admin');
        $orangA = $this->makeUser('Account / Lead PIC', ['name' => 'Orang A']);
        $orangB = $this->makeUser('Account / Lead PIC', ['name' => 'Orang B']);
        $dev = $this->makeUser('Project Developer', ['name' => 'Developer Dua']);

        $buyerX = $this->makeBuyer('Buyer X', 'buyer.x@example.com', 'PT Buyer X', [$orangA]);

        $this->actingAs($admin);
        $workflow = app(ClientProjectWorkflow::class);

        $project1 = ClientProject::create([
            'buyer_profile_id' => $buyerX['profile']->id,
            'title' => 'Proyek Satu Buyer X',
            'initial_amount' => 10000000,
        ]);
        $workflow->syncAssignees($project1, [
            ['user_id' => $orangA->id, 'is_primary' => true, 'project_role_label' => 'Lead PIC'],
        ], $admin);

        $project2 = ClientProject::create([
            'buyer_profile_id' => $buyerX['profile']->id,
            'title' => 'Proyek Dua Buyer X',
            'initial_amount' => 25000000,
        ]);
        $workflow->syncAssignees($project2, [
            ['user_id' => $orangA->id, 'is_primary' => true, 'project_role_label' => 'Lead PIC'],
            ['user_id' => $dev->id, 'is_primary' => false, 'project_role_label' => 'Backend Engineer'],
        ], $admin);

        // 1) Orang A sees & edits both of their projects.
        $this->actingAs($orangA);
        Livewire::test(ListClientProjects::class)
            ->assertCanSeeTableRecords([$project1, $project2]);
        $this->assertTrue(Gate::forUser($orangA)->allows('view', $project1));
        $this->assertTrue(Gate::forUser($orangA)->allows('update', $project1));
        $this->get(ClientProjectResource::getUrl('view', ['record' => $project1]))->assertOk();
        $this->get(ClientProjectResource::getUrl('edit', ['record' => $project1]))->assertOk();

        // 2) Orang B gets 403 on Orang A's projects and sees NOTHING in list or global search.
        $this->actingAs($orangB);
        $this->assertTrue(Gate::forUser($orangB)->denies('view', $project1));
        $this->assertTrue(Gate::forUser($orangB)->denies('update', $project1));
        Livewire::test(ListClientProjects::class)
            ->assertCanNotSeeTableRecords([$project1, $project2])
            ->searchTable('Proyek Satu')
            ->assertCanNotSeeTableRecords([$project1]);
        $this->assertCount(0, ClientProjectResource::getGlobalSearchResults('Proyek Satu'));
        $this->get(ClientProjectResource::getUrl('view', ['record' => $project1]))->assertForbidden();
        $this->get(ClientProjectResource::getUrl('edit', ['record' => $project1]))->assertForbidden();

        // 3) Developer assigned to Project #2 of Buyer X can view Project #2, CANNOT access Project #1 of the same Buyer X!
        $this->actingAs($dev);
        Livewire::test(ListClientProjects::class)
            ->assertCanSeeTableRecords([$project2])
            ->assertCanNotSeeTableRecords([$project1]);
        $this->assertCount(0, ClientProjectResource::getGlobalSearchResults($project1->code));
        $this->assertCount(1, ClientProjectResource::getGlobalSearchResults($project2->code));

        $this->assertTrue(Gate::forUser($dev)->allows('view', $project2));
        $this->assertTrue(Gate::forUser($dev)->denies('view', $project1));
        $this->get(ClientProjectResource::getUrl('view', ['record' => $project2]))->assertOk();
        $this->get(ClientProjectResource::getUrl('view', ['record' => $project1]))->assertForbidden();
    }

    public function test_developer_financial_segregation_hides_ui_and_blocks_persistence_mutations(): void
    {
        $admin = $this->makeUser('Admin');
        $dev = $this->makeUser('Project Developer', ['name' => 'Dev Tanpa Finansial']);
        $buyer = $this->makeBuyer('Buyer Fin', 'buyer.fin@example.com', 'PT Fin', [$admin]);

        $this->actingAs($admin);
        $workflow = app(ClientProjectWorkflow::class);

        $project = ClientProject::create([
            'buyer_profile_id' => $buyer['profile']->id,
            'title' => 'Aplikasi Internal ERP',
            'currency' => 'IDR',
            'internal_notes' => 'Catatan teknis developer boleh dibaca.',
        ]);
        $workflow->syncAssignees($project, [
            ['user_id' => $admin->id, 'is_primary' => true, 'project_role_label' => 'Lead PIC'],
            ['user_id' => $dev->id, 'is_primary' => false, 'project_role_label' => 'Frontend'],
        ], $admin);

        $item = ClientProjectItem::create([
            'client_project_id' => $project->id,
            'title' => 'Modul Akuntansi Rahasia',
            'quantity' => 1,
            'unit' => 'modul',
            'unit_price' => 47500000,
        ]);
        $addendum = $workflow->proposeAddendum($project, $admin, [
            'title' => 'Addendum Integrasi Bank',
            'description' => 'Biaya tambahan integrasi API.',
            'amount_delta' => 12500000,
            'days_delta' => 5,
        ]);

        // Developer views list & workspace: financial amounts, RAB, addendum, and Payments tab MUST NOT appear.
        $this->actingAs($dev);
        $this->assertTrue(Gate::forUser($dev)->allows('view', $project));
        $this->assertTrue(Gate::forUser($dev)->denies('viewFinancials', $project));
        $this->assertTrue(Gate::forUser($dev)->denies('manageFinancials', $project));

        Livewire::test(ListClientProjects::class)
            ->assertCanSeeTableRecords([$project])
            ->assertTableColumnHidden('active_total_amount');

        $this->get(ClientProjectResource::getUrl('view', ['record' => $project]))
            ->assertOk()
            ->assertSee('Aplikasi Internal ERP')
            ->assertDontSee('Rp 47.500.000')
            ->assertDontSee('Modul Akuntansi Rahasia')
            ->assertDontSee('Addendum Integrasi Bank')
            ->assertDontSee(__('client.tab_payments_terms'));

        // Even if Developer switches tab directly to 'payments' via Livewire, it falls back to 'overview'.
        Livewire::test(ViewAdminClientProject::class, ['record' => $project->id])
            ->call('setTab', 'payments')
            ->assertSet('activeTab', 'overview');

        // Persistence layer strictly rejects Developer mutating RAB items, addendums, or monetary columns (403).
        foreach ([
            fn () => ClientProjectItem::create(['client_project_id' => $project->id, 'title' => 'Hack', 'quantity' => 1, 'unit_price' => 1000]),
            fn () => $item->update(['unit_price' => 100]),
            fn () => $item->delete(),
            fn () => $workflow->proposeAddendum($project, $dev, ['title' => 'Hack', 'description' => 'Hack', 'amount_delta' => 5000]),
            fn () => $addendum->update(['amount_delta' => 1]),
            fn () => $project->update(['initial_amount' => 1]),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Developer without view_financials must be denied 403.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_admin_active_collaborator_vs_readonly_supervisor_isolation(): void
    {
        $admin = $this->makeUser('Admin', ['name' => 'Admin Kolaborator']);
        $orangA = $this->makeUser('Account / Lead PIC', ['name' => 'Orang A']);

        // Supervisor role with view_all (and even update!) but WITHOUT collaborate_all.
        $supervisorRole = Role::firstOrCreate(['name' => 'Supervisor Audit', 'guard_name' => 'web']);
        $supervisorRole->syncPermissions([
            'dashboard.access',
            'client_projects.view',
            'client_projects.view_all',
            'client_projects.update',
            'client_projects.view_financials',
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $supervisor = $this->makeUser('Supervisor Audit', ['name' => 'Supervisor ReadOnly']);

        $buyer = $this->makeBuyer('Buyer Collab', 'collab.buyer@example.com', 'PT Collab', [$orangA]);

        $this->actingAs($admin);
        $workflow = app(ClientProjectWorkflow::class);
        $projectA = ClientProject::create([
            'buyer_profile_id' => $buyer['profile']->id,
            'title' => 'Proyek Milik Orang A',
            'initial_amount' => 20000000,
        ]);
        $workflow->syncAssignees($projectA, [
            ['user_id' => $orangA->id, 'is_primary' => true, 'project_role_label' => 'Lead PIC'],
        ], $admin);

        // 1) Admin (view_all + collaborate_all) is NOT assigned to Project A, yet sees Active Collaborator badge & CAN update!
        $this->actingAs($admin);
        $this->assertTrue(Gate::forUser($admin)->allows('view', $projectA));
        $this->assertTrue(Gate::forUser($admin)->allows('update', $projectA));
        $this->assertTrue(Gate::forUser($admin)->allows('isActiveCollaborator', $projectA));

        $this->get(ClientProjectResource::getUrl('view', ['record' => $projectA]))
            ->assertOk()
            ->assertSee(__('client.active_collaborator_badge'));

        Livewire::test(EditClientProject::class, ['record' => $projectA->id])
            ->fillForm(['summary' => 'Diperbarui oleh Admin dalam mode kolaborasi aktif.'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Diperbarui oleh Admin dalam mode kolaborasi aktif.', $projectA->fresh()->summary);

        // Audit logs real actor (Admin Kolaborator).
        $audit = Activity::where('subject_id', $projectA->id)->where('event', 'updated')->latest('created_at')->firstOrFail();
        $this->assertSame('Admin Kolaborator', $audit->properties['actor_name']);

        // 2) Supervisor (view_all WITHOUT collaborate_all) CAN view Project A (200), but is DENIED 403 on edit/update!
        $this->actingAs($supervisor);
        $this->assertTrue(Gate::forUser($supervisor)->allows('view', $projectA));
        $this->assertTrue(Gate::forUser($supervisor)->denies('update', $projectA));
        $this->assertTrue(Gate::forUser($supervisor)->denies('assignTeam', $projectA));
        $this->assertTrue(Gate::forUser($supervisor)->denies('transition', $projectA));

        Livewire::test(ListClientProjects::class)->assertCanSeeTableRecords([$projectA]);
        $this->get(ClientProjectResource::getUrl('view', ['record' => $projectA]))->assertOk();
        $this->get(ClientProjectResource::getUrl('edit', ['record' => $projectA]))->assertForbidden();
    }

    public function test_project_creation_toggle_via_role_permission_and_buyer_handler_prefill(): void
    {
        $picA = $this->makeUser('Account / Lead PIC', ['name' => 'PIC Alpha']);
        $devHelper = $this->makeUser('Project Developer', ['name' => 'Dev Helper']);
        $buyer = $this->makeBuyer('Buyer Toggle', 'toggle.buyer@example.com', 'CV Toggle', [$picA, $devHelper]);

        // Initially, Account / Lead PIC does NOT have client_projects.create -> 403!
        $this->actingAs($picA);
        $this->assertTrue(Gate::forUser($picA)->denies('create', ClientProject::class));
        $this->get(ClientProjectResource::getUrl('create'))->assertForbidden();

        // Grant client_projects.create dynamically via Role & Permission (no role hardcoding!).
        $role = Role::where('name', 'Account / Lead PIC')->firstOrFail();
        $role->givePermissionTo('client_projects.create');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $picA->refresh();
        $this->actingAs($picA);
        $this->assertTrue(Gate::forUser($picA)->allows('create', ClientProject::class));
        $this->get(ClientProjectResource::getUrl('create'))->assertOk();

        // K3: Selecting buyer pre-fills assignees from buyer_handlers (picA as Lead + devHelper).
        $prefilled = ClientProjectResource::prefillAssigneesForBuyer($buyer['profile']->id, $picA);
        $this->assertCount(2, $prefilled);
        $this->assertSame($picA->id, $prefilled[0]['user_id']);
        $this->assertTrue($prefilled[0]['is_primary']);
        $this->assertSame($devHelper->id, $prefilled[1]['user_id']);
        $this->assertFalse($prefilled[1]['is_primary']);

        Livewire::test(CreateClientProject::class)
            ->fillForm([
                'buyer_profile_id' => $buyer['profile']->id,
                'title' => 'Proyek Dibuat Oleh Lead PIC',
                'currency' => 'IDR',
                'initial_amount' => 12000000,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = ClientProject::where('title', 'Proyek Dibuat Oleh Lead PIC')->firstOrFail();
        $this->assertEqualsCanonicalizing(
            [$picA->id, $devHelper->id],
            $created->assignees()->pluck('users.id')->all(),
        );
    }

    public function test_buyer_strict_isolation_anti_idor_multi_project_team_card_and_no_internal_notes_leak(): void
    {
        $admin = $this->makeUser('Admin', ['name' => 'Admin Gavreka']);
        $leadPic = $this->makeUser('Account / Lead PIC', ['name' => 'Budi Lead']);
        $dev = $this->makeUser('Project Developer', ['name' => 'Citra Frontend']);

        $buyerA = $this->makeBuyer('Buyer A', 'buyer.a@example.com', 'PT Alpha', [$leadPic]);
        $buyerB = $this->makeBuyer('Buyer B', 'buyer.b@example.com', 'PT Beta', [$admin]);

        $this->actingAs($admin);
        $workflow = app(ClientProjectWorkflow::class);

        $secretNote = 'INTERNAL_SECRET_MARGIN_DO_NOT_LEAK_9981';

        // 1) Project A1 (estimation, invited & accepted by Buyer A)
        $projectA1 = ClientProject::create([
            'buyer_profile_id' => $buyerA['profile']->id,
            'title' => 'Portal E-Commerce A1',
            'summary' => 'Toko online skala enterprise',
            'scope_markdown' => "### Deliverable\n- Katalog\n<script>alert('xss')</script>",
            'currency' => 'IDR',
            'initial_amount' => 30000000,
            'internal_notes' => $secretNote,
        ]);
        $workflow->syncAssignees($projectA1, [
            ['user_id' => $leadPic->id, 'is_primary' => true, 'project_role_label' => 'Project Manager'],
            ['user_id' => $dev->id, 'is_primary' => false, 'project_role_label' => 'Frontend Engineer'],
        ], $admin);
        $this->inviteAndAcceptBuyerForProject($admin, $projectA1, $buyerA['user']);
        $projectA1 = $workflow->transition($projectA1, 'estimation', $admin);

        // 2) Project A2 (second project for same Buyer A -> 1 buyer many projects!)
        $projectA2 = ClientProject::create([
            'buyer_profile_id' => $buyerA['profile']->id,
            'title' => 'Aplikasi Mobile A2',
            'currency' => 'IDR',
            'initial_amount' => 18000000,
            'internal_notes' => $secretNote,
        ]);
        $workflow->syncAssignees($projectA2, [
            ['user_id' => $admin->id, 'is_primary' => true, 'project_role_label' => null],
        ], $admin);
        $this->inviteAndAcceptBuyerForProject($admin, $projectA2, $buyerA['user']);
        $projectA2 = $workflow->transition($projectA2, 'estimation', $admin);

        // 3) Project A Draft (invited, but still DRAFT -> hidden from buyer -> 404!)
        $projectDraft = ClientProject::create([
            'buyer_profile_id' => $buyerA['profile']->id,
            'title' => 'Proyek Rahasia Draft',
            'currency' => 'IDR',
            'initial_amount' => 9000000,
            'internal_notes' => $secretNote,
        ]);
        $this->inviteAndAcceptBuyerForProject($admin, $projectDraft, $buyerA['user']);

        // 4) Project A Revoked (invited, accepted, moved to estimation, then revoked -> 404!)
        $projectRevoked = ClientProject::create([
            'buyer_profile_id' => $buyerA['profile']->id,
            'title' => 'Proyek Dicabut Akses',
            'currency' => 'IDR',
            'initial_amount' => 7000000,
        ]);
        $revokedAccess = $this->inviteAndAcceptBuyerForProject($admin, $projectRevoked, $buyerA['user']);
        $projectRevoked = $workflow->transition($projectRevoked, 'estimation', $admin);
        $workflow->revokeBuyerAccess($projectRevoked, $revokedAccess, $admin);

        // 5) Project B (belongs to Buyer B -> 404 for Buyer A!)
        $projectB = ClientProject::create([
            'buyer_profile_id' => $buyerB['profile']->id,
            'title' => 'Proyek Eksklusif Buyer B',
            'currency' => 'IDR',
            'initial_amount' => 50000000,
        ]);
        $this->inviteAndAcceptBuyerForProject($admin, $projectB, $buyerB['user']);
        $projectB = $workflow->transition($projectB, 'estimation', $admin);

        // Switch to Buyer Portal as Buyer A.
        Filament::setCurrentPanel(Filament::getPanel('client'));
        $this->actingAs($buyerA['user']);

        // Dashboard shows Action Needed & both active projects (A1 & A2), NEVER Draft/Revoked/B or internal_notes!
        $this->get(ClientDashboard::getUrl(panel: 'client'))
            ->assertOk()
            ->assertSee('Portal E-Commerce A1')
            ->assertSee('Aplikasi Mobile A2')
            ->assertSee(__('client.action_needed_widget_title'))
            ->assertDontSee('Proyek Rahasia Draft')
            ->assertDontSee('Proyek Dicabut Akses')
            ->assertDontSee('Proyek Eksklusif Buyer B')
            ->assertDontSee($secretNote);

        // Buyer projects table only lists A1 & A2.
        Livewire::test(BuyerListClientProjects::class)
            ->assertCanSeeTableRecords([$projectA1, $projectA2])
            ->assertCanNotSeeTableRecords([$projectDraft, $projectRevoked, $projectB]);

        // Detail page of A1 shows Stepper, Team Card (K7 with role labels), safe Markdown (XSS stripped), NO internal_notes!
        $detailResponse = $this->get(BuyerClientProjectResource::getUrl('view', ['record' => $projectA1], panel: 'client'));
        $detailResponse
            ->assertOk()
            ->assertSee('Portal E-Commerce A1')
            ->assertSee(__('client.your_project_team'))
            ->assertSee('Budi Lead')
            ->assertSee('Project Manager')
            ->assertSee('Citra Frontend')
            ->assertSee('Frontend Engineer')
            ->assertSee('Rp 30.000.000')
            ->assertDontSee("<script>alert('xss')</script>", false)
            ->assertDontSee($secretNote)
            ->assertDontSee('internal_notes');

        // Anti-IDOR: Draft, Revoked, and Buyer B's project ALL return 404!
        $this->get(BuyerClientProjectResource::getUrl('view', ['record' => $projectDraft], panel: 'client'))->assertNotFound();
        $this->get(BuyerClientProjectResource::getUrl('view', ['record' => $projectRevoked], panel: 'client'))->assertNotFound();
        $this->get(BuyerClientProjectResource::getUrl('view', ['record' => $projectB], panel: 'client'))->assertNotFound();

        // Policy confirms accessAsBuyer is strictly false for Draft, Revoked, and Buyer B's project.
        $this->assertTrue(Gate::forUser($buyerA['user'])->allows('accessAsBuyer', $projectA1));
        $this->assertTrue(Gate::forUser($buyerA['user'])->denies('accessAsBuyer', $projectDraft));
        $this->assertTrue(Gate::forUser($buyerA['user'])->denies('accessAsBuyer', $projectRevoked));
        $this->assertTrue(Gate::forUser($buyerA['user'])->denies('accessAsBuyer', $projectB));
    }

    public function test_state_machine_estimation_approval_addendum_locking_cancellation_and_restore(): void
    {
        $admin = $this->makeUser('Admin', ['name' => 'Admin Workflow']);
        $leadPic = $this->makeUser('Account / Lead PIC', ['name' => 'Lead Workflow']);
        $buyer = $this->makeBuyer('Buyer Workflow', 'wf.buyer@example.com', 'PT WF', [$leadPic]);

        $this->actingAs($admin);
        $workflow = app(ClientProjectWorkflow::class);

        $project = ClientProject::create([
            'buyer_profile_id' => $buyer['profile']->id,
            'title' => 'Sistem Manajemen Inventori',
            'currency' => 'IDR',
            'discount_amount' => 500000,
            'tax_percent' => 10,
            'estimated_start_date' => '2026-12-01',
            'estimated_end_date' => '2026-12-20',
        ]);
        $workflow->syncAssignees($project, [
            ['user_id' => $leadPic->id, 'is_primary' => true, 'project_role_label' => 'Lead PIC'],
        ], $admin);

        ClientProjectItem::create([
            'client_project_id' => $project->id,
            'title' => 'Modul Stok',
            'quantity' => 1,
            'unit' => 'paket',
            'unit_price' => 10500000,
        ]);
        // (10,500,000 - 500,000) * 1.10 = 11,000,000
        $project->refresh();
        $this->assertSame(11000000, $project->initial_amount);
        $this->assertSame(11000000, $project->active_total_amount);

        // 1) Illegal direct transition (draft -> completed) rejected at workflow & persistence layer!
        try {
            $workflow->transition($project, 'completed', $admin);
            $this->fail('Illegal transition draft -> completed must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('target_status', $e->errors());
        }

        // Direct Eloquent status bypass also rejected by persistence hook!
        $completedId = ClientProjectStatus::where('code', 'completed')->firstOrFail()->id;
        try {
            $project->update(['client_project_status_id' => $completedId]);
            $this->fail('Direct model update bypassing transition table must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('client_project_status_id', $e->errors());
        }

        // 2) on_hold / cancelled without status_reason rejected!
        $project = $workflow->transition($project, 'estimation', $admin);
        foreach (['on_hold', 'cancelled'] as $reasonTarget) {
            try {
                $workflow->transition($project, $reasonTarget, $admin, null);
                $this->fail("Transition to {$reasonTarget} without reason must be rejected.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('status_reason', $e->errors());
            }
        }

        // Invite & accept buyer.
        $this->inviteAndAcceptBuyerForProject($admin, $project, $buyer['user']);

        // 3) Buyer requests estimation adjustment -> stays in estimation & notifies Lead PIC + Admin creator!
        Filament::setCurrentPanel(Filament::getPanel('client'));
        $this->actingAs($buyer['user']);

        Livewire::test(ViewClientProject::class, ['record' => $project->id])
            ->callAction('requestAdjustment', data: [
                'note' => 'Mohon tambahkan fitur export Excel pada laporan bulanan.',
            ])
            ->assertHasNoActionErrors();

        $project->refresh();
        $this->assertSame('estimation', $project->status->code);
        $this->assertSame('Mohon tambahkan fitur export Excel pada laporan bulanan.', $project->estimation_adjustment_note);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $leadPic->id]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $admin->id]);

        // 4) Buyer approves estimation via Livewire -> moves to in_progress & sets approval metadata!
        Livewire::test(ViewClientProject::class, ['record' => $project->id])
            ->callAction('approveEstimation')
            ->assertHasNoActionErrors();

        $project->refresh();
        $this->assertSame('in_progress', $project->status->code);
        $this->assertNotNull($project->estimation_approved_at);
        $this->assertSame($buyer['user']->id, $project->estimation_approved_by);
        $this->assertNull($project->estimation_adjustment_note);

        // 5) Admin proposes two addendums: one approved (+2,500,000, +5 days), one rejected (+1,000,000, +3 days).
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        $addApproved = $workflow->proposeAddendum($project, $admin, [
            'title' => 'Integrasi Barcode Scanner',
            'description' => 'Dukungan pemindai barcode gudang.',
            'amount_delta' => 2500000,
            'days_delta' => 5,
        ]);
        $addRejected = $workflow->proposeAddendum($project, $admin, [
            'title' => 'Modul Multi-Gudang Cabang',
            'description' => 'Opsi cabang tambahan.',
            'amount_delta' => 1000000,
            'days_delta' => 3,
        ]);

        // Buyer approves first addendum and rejects second addendum.
        Filament::setCurrentPanel(Filament::getPanel('client'));
        $this->actingAs($buyer['user']);

        Livewire::test(ViewClientProject::class, ['record' => $project->id])
            ->callAction('approveAddendum', data: ['decision_note' => 'Setuju, penting untuk operasional'], arguments: ['addendum' => $addApproved->id])
            ->assertHasNoActionErrors()
            ->callAction('rejectAddendum', data: ['decision_note' => 'Ditunda untuk fase berikutnya'], arguments: ['addendum' => $addRejected->id])
            ->assertHasNoActionErrors();

        $project->refresh();
        $addApproved->refresh();
        $addRejected->refresh();

        $this->assertSame(ClientProjectAddendum::STATUS_APPROVED, $addApproved->status);
        $this->assertSame(ClientProjectAddendum::STATUS_REJECTED, $addRejected->status);
        // Active total: 11,000,000 + 2,500,000 = 13,500,000 (rejected addendum excluded!).
        $this->assertSame(13500000, $project->active_total_amount);
        // Estimated end date extended by +5 days: 2026-12-20 -> 2026-12-25!
        $this->assertSame('2026-12-25', $project->estimated_end_date->format('Y-m-d'));

        // 6) Approved addendum is LOCKED from edit and delete!
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        try {
            $addApproved->update(['amount_delta' => 9999999]);
            $this->fail('Approved addendum must be locked from editing.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        try {
            $addApproved->delete();
            $this->fail('Approved addendum must be locked from deletion.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('addendum', $e->errors());
        }

        // 7) Cancelling a project automatically revokes all pending invitations for that project!
        Mail::fake();
        app(SiteSettings::class)->put('smtp_host', '', 'email');
        $pendingInvite = app(ClientInvitationService::class)->createInvitation($admin, [
            'email' => 'second.stakeholder@example.com',
            'buyer_name' => 'Stakeholder Kedua',
            'locale' => 'id',
            'client_project_id' => $project->id,
        ])['invitation'];
        $this->assertSame('pending', $pendingInvite->status->code);

        $project = $workflow->transition($project, 'cancelled', $admin, 'Proyek dibatalkan atas kesepakatan bersama.');
        $this->assertSame('cancelled', $project->status->code);

        $pendingInvite->refresh();
        $this->assertSame('revoked', $pendingInvite->status->code);
        $this->assertNotNull($pendingInvite->revoked_at);

        // 8) Soft-deleting a project revokes pending invitations, and restoring resets status to DRAFT!
        $project2 = ClientProject::create([
            'buyer_profile_id' => $buyer['profile']->id,
            'title' => 'Proyek Uji Sampah & Restore',
            'initial_amount' => 5000000,
        ]);
        $workflow->syncAssignees($project2, [['user_id' => $admin->id, 'is_primary' => true]], $admin);
        $project2 = $workflow->transition($project2, 'estimation', $admin);

        $pendingInvite2 = app(ClientInvitationService::class)->createInvitation($admin, [
            'email' => 'trash.stakeholder@example.com',
            'buyer_name' => 'Trash Test Buyer',
            'locale' => 'id',
            'client_project_id' => $project2->id,
        ])['invitation'];

        $project2->delete();
        $this->assertSame('revoked', $pendingInvite2->fresh('status')->status->code);

        $project2->restore();
        $this->assertSame('draft', $project2->fresh('status')->status->code);
        $this->assertDatabaseHas('activity_log', [
            'subject_id' => $project2->id,
            'event' => 'restored',
        ]);
    }

    public function test_client_projects_never_leak_to_public_routes_and_integrity_registries_stay_complete(): void
    {
        app(SiteSettings::class)->put('search_indexing', true, 'general');

        $admin = $this->makeUser('Admin');
        $buyer = $this->makeBuyer('Buyer Publik', 'publik.test@example.com', 'PT Rahasia Publik', [$admin]);

        $this->actingAs($admin);
        $workflow = app(ClientProjectWorkflow::class);
        $project = ClientProject::create([
            'buyer_profile_id' => $buyer['profile']->id,
            'title' => 'ZetaConfidentialClientOrder991',
            'summary' => 'Rahasia klien tidak boleh muncul di publik.',
            'initial_amount' => 15000000,
        ]);
        $workflow->syncAssignees($project, [['user_id' => $admin->id, 'is_primary' => true]], $admin);
        $project = $workflow->transition($project, 'estimation', $admin);

        auth()->logout();

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertDontSee('ZetaConfidentialClientOrder991')
            ->assertDontSee($project->code);

        $this->get('/id/feed.xml')
            ->assertOk()
            ->assertDontSee('ZetaConfidentialClientOrder991');

        $this->get('/en/feed.xml')
            ->assertOk()
            ->assertDontSee('ZetaConfidentialClientOrder991');

        $this->get('/id/search?q=ZetaConfidential')
            ->assertOk()
            ->assertDontSee('ZetaConfidentialClientOrder991')
            ->assertDontSee('Rahasia klien tidak boleh muncul di publik.')
            ->assertDontSee($project->code);

        $this->get('/en/search?q=ZetaConfidential')
            ->assertOk()
            ->assertDontSee('ZetaConfidentialClientOrder991')
            ->assertDontSee('Rahasia klien tidak boleh muncul di publik.')
            ->assertDontSee($project->code);

        $this->get('/id/projects')
            ->assertOk()
            ->assertDontSee('ZetaConfidentialClientOrder991');

        $this->get('/en/projects')
            ->assertOk()
            ->assertDontSee('ZetaConfidentialClientOrder991');

        // Verify UserReferences & Retention::TRASH_MODELS cover all Phase 3 models in child-before-parent order.
        $this->assertContains('client_project_assignees', UserReferences::for($admin));
        $this->assertContains('client_projects', UserReferences::AUDIT_TABLES);
        $this->assertContains('client_project_items', UserReferences::AUDIT_TABLES);
        $this->assertContains('client_project_addendums', UserReferences::AUDIT_TABLES);

        $trash = Retention::TRASH_MODELS;
        $this->assertLessThan(array_search(ClientProject::class, $trash, true), array_search(ClientProjectItem::class, $trash, true));
        $this->assertLessThan(array_search(ClientProject::class, $trash, true), array_search(ClientProjectAddendum::class, $trash, true));
        $this->assertLessThan(array_search(ClientProject::class, $trash, true), array_search(ClientProjectBuyer::class, $trash, true));
        $this->assertLessThan(array_search(BuyerProfile::class, $trash, true), array_search(ClientProject::class, $trash, true));
        $this->assertLessThan(array_search(ClientProjectStatus::class, $trash, true), array_search(ClientProject::class, $trash, true));

        // Verify Money formatting precision (IDR zero-decimal & USD integer cents).
        $this->assertSame('Rp 15.540.000', Money::format(15540000, 'IDR'));
        $this->assertSame('-Rp 500.000', Money::format(-500000, 'IDR'));
        $this->assertSame('+Rp 2.500.000', Money::format(2500000, 'IDR', signed: true));
        $this->assertSame('$1,500.50', Money::format(150050, 'USD'));
        $this->assertSame('-$25.05', Money::format(-2505, 'USD'));
        $this->assertSame(3000000, Money::parseInput('3.000.000'));
        $this->assertSame(0, Money::parseInput('-500.000'));
        $this->assertSame(-500000, Money::parseInput('-500.000', allowNegative: true));
        $this->assertSame('3.000.000', Money::formatInput(3000000));
        $this->assertSame('-500.000', Money::formatInput(-500000, allowNegative: true));
        $this->assertNull(Money::formatInput(null));

        $formattedBreakdown = Money::estimateBreakdown(
            [
                ['quantity' => 2, 'unit_price' => '2.500.000'],
                ['quantity' => 1, 'unit_price' => '1.000.000'],
            ],
            '0',
            '1.000.000',
            10,
        );
        $this->assertSame(6000000, $formattedBreakdown['subtotal_items']);
        $this->assertSame(1000000, $formattedBreakdown['discount_amount']);
        $this->assertSame(500000, $formattedBreakdown['tax_amount']);
        $this->assertSame(5500000, $formattedBreakdown['initial_amount']);
    }

    public function test_formatted_money_inputs_save_cleanly_in_project_addendum_and_payment_term_forms(): void
    {
        $admin = $this->makeUser('Admin', ['name' => 'Admin Money']);
        $buyer = $this->makeBuyer('Buyer Money', 'money.buyer@example.com', 'PT Uang Rapi', [$admin]);
        $this->actingAs($admin);

        Livewire::test(CreateClientProject::class)
            ->fillForm([
                'buyer_profile_id' => $buyer['profile']->id,
                'title' => 'Proyek Format Uang',
                'currency' => 'IDR',
                'discount_amount' => '1.000.000',
                'tax_percent' => 0,
                'items' => [
                    [
                        'title' => 'Modul Inti',
                        'quantity' => 2,
                        'unit' => 'paket',
                        'unit_price' => '5.500.000',
                        'description' => 'Implementasi inti',
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $project = ClientProject::query()->where('title', 'Proyek Format Uang')->firstOrFail();
        $this->assertSame(10000000, $project->initial_amount);
        $this->assertSame(1000000, $project->discount_amount);
        $this->assertSame(5500000, $project->items()->firstOrFail()->unit_price);

        // Propose negative-signed addendum & create payment term using formatted money strings.
        Livewire::test(ViewAdminClientProject::class, ['record' => $project->getRouteKey()])
            ->callAction('proposeAddendum', data: [
                'title' => 'Potongan Lingkup',
                'description' => 'Pengurangan fitur tambahan sesuai kesepakatan.',
                'amount_delta' => '-500.000',
                'days_delta' => -2,
            ])
            ->assertHasNoActionErrors()
            ->callAction('createPaymentTerm', data: [
                'title' => 'DP 30%',
                'percentage' => 30,
                'amount' => '3.000.000',
                'sort_order' => 1,
            ])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('client_project_addendums', [
            'client_project_id' => $project->id,
            'title' => 'Potongan Lingkup',
            'amount_delta' => -500000,
        ]);
        $this->assertDatabaseHas('client_payment_terms', [
            'client_project_id' => $project->id,
            'title' => 'DP 30%',
            'amount' => 3000000,
        ]);
    }

    public function test_estimation_adjustment_history_admin_reply_and_synchronous_database_notifications(): void
    {
        Mail::fake();
        app(SiteSettings::class)->put('smtp_host', '', 'email');

        $admin = $this->makeUser('Admin', ['name' => 'Admin Estimasi']);
        $leadPic = $this->makeUser('Account / Lead PIC', ['name' => 'Lead Estimasi']);
        $dev = $this->makeUser('Project Developer', ['name' => 'Dev Isolasi']);
        $buyer = $this->makeBuyer('Buyer Estimasi', 'est.buyer@example.com', 'PT Estimasi Maju', [$leadPic]);

        $this->actingAs($admin);
        $workflow = app(ClientProjectWorkflow::class);
        $project = ClientProject::create([
            'buyer_profile_id' => $buyer['profile']->id,
            'title' => 'Proyek Riwayat Estimasi',
            'currency' => 'IDR',
            'initial_amount' => 10000000,
        ]);
        $workflow->syncAssignees($project, [
            ['user_id' => $leadPic->id, 'is_primary' => true, 'project_role_label' => 'Lead'],
            ['user_id' => $dev->id, 'is_primary' => false, 'project_role_label' => 'Backend'],
        ], $admin);
        $project = $workflow->transition($project, 'estimation', $admin);
        $this->inviteAndAcceptBuyerForProject($admin, $project, $buyer['user']);

        // Simulate real production/dev QUEUE_CONNECTION=database (no queue worker daemon).
        $previousQueue = config('queue.default');
        config(['queue.default' => 'database']);

        try {
            DB::table('notifications')->delete();
            DB::table('jobs')->delete();

            // 1) Buyer requests estimation adjustment -> recorded in history & bell notification hits DB immediately.
            Filament::setCurrentPanel(Filament::getPanel('client'));
            $this->actingAs($buyer['user']);

            Livewire::test(ViewClientProject::class, ['record' => $project->id])
                ->callAction('requestAdjustment', data: [
                    'note' => 'Mohon sesuaikan harga paket instalasi menjadi 8,5 juta.',
                ])
                ->assertHasNoActionErrors();

            $this->assertDatabaseHas('client_project_estimation_notes', [
                'client_project_id' => $project->id,
                'author_id' => $buyer['user']->id,
                'kind' => ClientProjectEstimationNote::KIND_BUYER_REQUEST,
                'body' => 'Mohon sesuaikan harga paket instalasi menjadi 8,5 juta.',
                'amount_snapshot' => 10000000,
            ]);
            // Must land in `notifications` immediately (never stuck in `jobs` queue!).
            $this->assertDatabaseHas('notifications', ['notifiable_id' => $leadPic->id]);
            $this->assertDatabaseHas('notifications', ['notifiable_id' => $admin->id]);
            $this->assertSame(0, DB::table('jobs')->count());

            // 2) Developer without financial permissions MUST NOT see adjustment request/history and cannot reply.
            Filament::setCurrentPanel(Filament::getPanel('admin'));
            $this->actingAs($dev);
            $this->get(ClientProjectResource::getUrl('view', ['record' => $project]))
                ->assertOk()
                ->assertDontSee('Mohon sesuaikan harga paket instalasi menjadi 8,5 juta.');

            try {
                $workflow->replyEstimationAdjustment($project, $dev, 'Developer tidak boleh membalas estimasi.');
                $this->fail('Developer without manageFinancials must be blocked from replying to estimation adjustments.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            // 3) Admin sees adjustment history and replies -> recorded in history, clears pending banner, notifies Buyer synchronously!
            $this->actingAs($admin);
            $this->get(ClientProjectResource::getUrl('view', ['record' => $project]))
                ->assertOk()
                ->assertSee('Mohon sesuaikan harga paket instalasi menjadi 8,5 juta.');

            Livewire::test(ViewAdminClientProject::class, ['record' => $project->getRouteKey()])
                ->callAction('replyEstimationAdjustment', data: [
                    'reply' => 'Baik, kami berikan diskon khusus sehingga total menjadi Rp 8.500.000. Silakan tinjau kembali.',
                ])
                ->assertHasNoActionErrors();

            $project->refresh();
            $this->assertNull($project->estimation_adjustment_note);
            $this->assertDatabaseHas('client_project_estimation_notes', [
                'client_project_id' => $project->id,
                'author_id' => $admin->id,
                'kind' => ClientProjectEstimationNote::KIND_ADMIN_REPLY,
                'body' => 'Baik, kami berikan diskon khusus sehingga total menjadi Rp 8.500.000. Silakan tinjau kembali.',
            ]);
            // Buyer received bell notification synchronously (0 jobs queued).
            $this->assertDatabaseHas('notifications', ['notifiable_id' => $buyer['user']->id]);
            $this->assertSame(0, DB::table('jobs')->count());

            // 4) Buyer sees full chronological history (request + admin reply) in Buyer Portal.
            Filament::setCurrentPanel(Filament::getPanel('client'));
            $this->actingAs($buyer['user']);
            $this->get(BuyerClientProjectResource::getUrl('view', ['record' => $project], panel: 'client'))
                ->assertOk()
                ->assertSee('Mohon sesuaikan harga paket instalasi menjadi 8,5 juta.')
                ->assertSee('Baik, kami berikan diskon khusus sehingga total menjadi Rp 8.500.000. Silakan tinjau kembali.');

            // 5) Integrity registries include client_project_estimation_notes.
            $this->assertContains('client_estimation_notes', UserReferences::for($buyer['user']));
            $this->assertContains('client_project_estimation_notes', UserReferences::AUDIT_TABLES);
            $this->assertLessThan(
                array_search(ClientProject::class, Retention::TRASH_MODELS, true),
                array_search(ClientProjectEstimationNote::class, Retention::TRASH_MODELS, true),
            );
        } finally {
            config(['queue.default' => $previousQueue]);
        }
    }

    public function test_tax_include_and_exclude_modes_billing_defaults_and_locked_unsaved_modal_render(): void
    {
        // 1) Pure Money breakdown math for Exclude vs Include (exact integer rounding, zero drift).
        $exclude = Money::estimateBreakdown(
            [
                ['quantity' => 1, 'unit_price' => 5000000],
                ['quantity' => 1, 'unit_price' => 4000000],
            ],
            0,
            0,
            11,
            Money::TAX_MODE_EXCLUDE,
        );
        $this->assertSame(Money::TAX_MODE_EXCLUDE, $exclude['tax_mode']);
        $this->assertSame(9000000, $exclude['taxable_base']);
        $this->assertSame(990000, $exclude['tax_amount']);
        $this->assertSame(9990000, $exclude['initial_amount']);

        $include = Money::estimateBreakdown(
            [
                ['quantity' => 1, 'unit_price' => 5000000],
                ['quantity' => 1, 'unit_price' => 4000000],
            ],
            0,
            0,
            11,
            Money::TAX_MODE_INCLUDE,
        );
        $this->assertSame(Money::TAX_MODE_INCLUDE, $include['tax_mode']);
        $this->assertSame(8108108, $include['taxable_base']);
        $this->assertSame(891892, $include['tax_amount']);
        $this->assertSame(9000000, $include['initial_amount']);
        $this->assertSame($include['initial_amount'], $include['taxable_base'] + $include['tax_amount']);

        $admin = $this->makeUser('Admin', ['name' => 'Admin Tax']);
        $buyer = $this->makeBuyer('Buyer Tax', 'tax.buyer@example.com', 'PT Pajak Rapi', [$admin]);
        $this->actingAs($admin);

        // 2) Existing Exclude project created while global default is still exclude.
        $excludeProject = ClientProject::create([
            'buyer_profile_id' => $buyer['profile']->id,
            'title' => 'Proyek Pajak Exclude',
            'currency' => 'IDR',
            'discount_amount' => 0,
            'tax_percent' => 11,
            'tax_mode' => Money::TAX_MODE_EXCLUDE,
        ]);
        ClientProjectItem::create([
            'client_project_id' => $excludeProject->id,
            'title' => 'Paket Utama',
            'quantity' => 1,
            'unit' => 'paket',
            'unit_price' => 9000000,
        ]);
        $excludeProject->refresh();
        $this->assertSame(9990000, $excludeProject->initial_amount);

        // 3) Change global default in SiteSettings to Include 11%; new project inherits it while old Exclude stays 9,990,000.
        app(SiteSettings::class)->put('client_default_tax_mode', Money::TAX_MODE_INCLUDE, 'general');
        app(SiteSettings::class)->put('client_default_tax_percent', 11, 'general');

        Livewire::test(CreateClientProject::class)
            ->assertSet('data.tax_mode', Money::TAX_MODE_INCLUDE)
            ->assertSet('data.tax_percent', 11)
            ->fillForm([
                'buyer_profile_id' => $buyer['profile']->id,
                'title' => 'Proyek Pajak Include',
                'currency' => 'IDR',
                'discount_amount' => 0,
                'items' => [
                    [
                        'title' => 'gs.POS Platform',
                        'quantity' => 1,
                        'unit' => 'paket',
                        'unit_price' => '5.000.000',
                    ],
                    [
                        'title' => 'gs.POS App',
                        'quantity' => 1,
                        'unit' => 'paket',
                        'unit_price' => '4.000.000',
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $includeProject = ClientProject::query()->where('title', 'Proyek Pajak Include')->firstOrFail();
        $this->assertSame(Money::TAX_MODE_INCLUDE, $includeProject->tax_mode);
        $this->assertSame(11.0, (float) $includeProject->tax_percent);
        $this->assertSame(9000000, $includeProject->initial_amount);
        $this->assertSame(9000000, $includeProject->active_total_amount);

        // Existing Exclude project remains unaffected by global setting change.
        $this->assertSame(Money::TAX_MODE_EXCLUDE, $excludeProject->fresh()->tax_mode);
        $this->assertSame(9990000, $excludeProject->fresh()->initial_amount);

        // 4) Persistence rejects invalid tax_mode values.
        try {
            $includeProject->update(['tax_mode' => 'invalid_mode']);
            $this->fail('Invalid tax_mode must fail persistence validation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('tax_mode', $e->errors());
        }

        // 5) Admin Workspace, Admin Edit page (with locked unsaved modal), and Buyer Portal render DPP & Include breakdown.
        app(ClientProjectWorkflow::class)->transition($includeProject, 'estimation', $admin);
        ClientProjectBuyer::create([
            'client_project_id' => $includeProject->id,
            'user_id' => $buyer['user']->id,
            'is_primary_buyer' => true,
            'invited_by' => $admin->id,
            'accepted_at' => now('UTC'),
        ]);

        $this->get(ClientProjectResource::getUrl('view', ['record' => $includeProject]))
            ->assertOk()
            ->assertSee('Rp 8.108.108')
            ->assertSee('Rp 891.892')
            ->assertSee('Rp 9.000.000');

        $this->get(ClientProjectResource::getUrl('edit', ['record' => $includeProject]))
            ->assertOk()
            ->assertSee('id="gv-unsaved-modal"', false)
            ->assertSee('data-gv-confirm-cancel', false)
            ->assertSee('data-gv-confirm-ok', false);

        Filament::setCurrentPanel(Filament::getPanel('client'));
        $this->actingAs($buyer['user']);
        $this->get(BuyerClientProjectResource::getUrl('view', ['record' => $includeProject], panel: 'client'))
            ->assertOk()
            ->assertSee('Rp 8.108.108')
            ->assertSee('Rp 891.892')
            ->assertSee('Rp 9.000.000')
            ->assertSee('id="gv-unsaved-modal"', false);

        // 6) Per-project override back to Exclude recalculates cleanly to 9,990,000.
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);
        Livewire::test(EditClientProject::class, ['record' => $includeProject->getRouteKey()])
            ->fillForm(['tax_mode' => Money::TAX_MODE_EXCLUDE])
            ->call('save')
            ->assertHasNoFormErrors();

        $includeProject->refresh();
        $this->assertSame(Money::TAX_MODE_EXCLUDE, $includeProject->tax_mode);
        $this->assertSame(9990000, $includeProject->initial_amount);
        $this->assertSame(9990000, $includeProject->active_total_amount);
    }
}
