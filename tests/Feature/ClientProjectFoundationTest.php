<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteSettings as SiteSettingsPage;
use App\Filament\Resources\ClientPaymentStatusHandlers\CreateRecord as CreateClientPaymentStatus;
use App\Filament\Resources\ClientProjectStatusHandlers\CreateRecord as CreateClientProjectStatus;
use App\Filament\Resources\ClientProjectStatusHandlers\EditRecord as EditClientProjectStatus;
use App\Filament\Resources\ClientProjectStatusTransitionHandlers\CreateRecord as CreateClientTransition;
use App\Filament\Shared\PermissionCatalog;
use App\Models\Activity;
use App\Models\BusinessModel;
use App\Models\ClientInvitationStatus;
use App\Models\ClientMilestoneStatus;
use App\Models\ClientPaymentStatus;
use App\Models\ClientProjectStatus;
use App\Models\ClientProjectStatusTransition;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Permission;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\PublicationStatus;
use App\Models\Role;
use App\Models\User;
use App\Services\LocalBackup;
use App\Services\OperationalHealth;
use App\Services\RelationAudit;
use App\Services\SiteSettings;
use Database\Seeders\ClientProjectMastersSeeder;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class ClientProjectFoundationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // No transaction wrapper: SQLite VACUUM INTO snapshots require no active transaction.
        $this->artisan('migrate', ['--force' => true]);
        $this->seed();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function user(string $role = 'Owner'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function assertBlocked(callable $action): void
    {
        try {
            $action();
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_path_mode_keeps_existing_routes_and_rejects_client_and_webhooks_page_slugs(): void
    {
        $this->assertNull(config('gavreka.domains.public'));
        $this->assertNull(config('gavreka.domains.admin'));
        $this->assertNull(config('gavreka.domains.client'));

        $this->get('/id')->assertOk();
        $this->get('/en')->assertOk();
        $this->get('/sitemap.xml')->assertOk();
        $this->get('/robots.txt')->assertOk();
        $this->get('/admin/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $page = Page::create(['code' => 'custom_reserved_check']);
        $draftId = PublicationStatus::where('code', 'draft')->value('id');

        foreach (['client', 'Client', 'webhooks', 'Webhooks'] as $reserved) {
            try {
                PageTranslation::create([
                    'page_id' => $page->id,
                    'locale' => 'id',
                    'title' => 'Reserved',
                    'slug' => $reserved,
                    'body' => 'Body',
                    'publication_status_id' => $draftId,
                ]);
                $this->fail("Reserved slug '{$reserved}' must be rejected.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('slug', $e->errors());
                $this->assertSame(__('workflow.page_slug_reserved'), $e->errors()['slug'][0]);
            }
        }
    }

    public function test_subdomain_mode_isolates_public_admin_and_client_surfaces(): void
    {
        $envVars = [
            'GAVREKA_PUBLIC_DOMAIN' => 'gavreka.id',
            'GAVREKA_ADMIN_DOMAIN' => 'admin.gavreka.id',
            'GAVREKA_CLIENT_DOMAIN' => 'client.gavreka.id',
        ];

        $setEnv = static function (array $vars): void {
            foreach ($vars as $key => $value) {
                if ($value === null) {
                    putenv($key);
                    unset($_ENV[$key], $_SERVER[$key]);
                } else {
                    putenv("{$key}={$value}");
                    $_ENV[$key] = $value;
                    $_SERVER[$key] = $value;
                }
            }
        };

        try {
            $setEnv($envVars);
            $this->refreshApplication();
            $this->artisan('migrate', ['--force' => true]);
            $this->seed();
            $this->withoutVite();

            $this->assertSame('gavreka.id', config('gavreka.domains.public'));
            $this->assertSame('admin.gavreka.id', config('gavreka.domains.admin'));
            $this->assertSame('client.gavreka.id', config('gavreka.domains.client'));
            $this->assertSame('', Filament::getPanel('admin')->getPath());
            $this->assertSame(['admin.gavreka.id'], Filament::getPanel('admin')->getDomains());

            app(SiteSettings::class)->put('search_indexing', true);

            // Public host serves public routes and rejects /admin.
            $this->get('http://gavreka.id/id')->assertOk()->assertHeaderMissing('X-Robots-Tag');
            $this->get('http://gavreka.id/sitemap.xml')->assertOk();
            $this->get('http://gavreka.id/robots.txt')->assertOk()->assertSee('Sitemap:');
            $this->get('http://gavreka.id/admin')->assertNotFound();
            $this->get('http://gavreka.id/admin/login')->assertNotFound();

            // Admin host serves panel at root, disallows robots, adds noindex, and rejects public routes.
            $this->get('http://admin.gavreka.id/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->get('http://admin.gavreka.id/robots.txt')
                ->assertOk()
                ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee("User-agent: *\nDisallow: /\n", false);
            $this->get('http://admin.gavreka.id/id')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->get('http://admin.gavreka.id/sitemap.xml')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');

            // Client host disallows robots, adds noindex, and rejects public/admin routes.
            $this->get('http://client.gavreka.id/robots.txt')
                ->assertOk()
                ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee("User-agent: *\nDisallow: /\n", false);
            $this->get('http://client.gavreka.id/id')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->get('http://client.gavreka.id/sitemap.xml')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');

            // Editor preview is bound to the admin host so it shares the host-only admin session cookie.
            $owner = $this->user('Owner');
            $post = Post::create(['author_id' => $owner->id]);
            $translation = PostTranslation::create([
                'post_id' => $post->id,
                'locale' => 'id',
                'title' => 'Draft preview subdomain',
                'slug' => 'draft-preview-subdomain',
                'body' => 'Body',
                'publication_status_id' => PublicationStatus::where('code', 'draft')->value('id'),
            ]);

            $previewUrl = route('editor.preview', ['id', 'blog', $translation->id]);
            $this->assertStringStartsWith('http://admin.gavreka.id/id/preview/blog/', $previewUrl);

            $this->actingAs($owner);
            $this->get($previewUrl)
                ->assertOk()
                ->assertSee('Draft preview subdomain')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
            $this->get('http://gavreka.id/id/preview/blog/'.$translation->id)->assertNotFound();

            // Maintenance mode keeps admin host accessible while returning 503 on public host.
            auth()->logout();
            app(SiteSettings::class)->put('maintenance', true);
            $this->get('http://gavreka.id/id')->assertStatus(503);
            $this->get('http://admin.gavreka.id/login')->assertOk();
        } finally {
            $setEnv(array_fill_keys(array_keys($envVars), null));
            $this->refreshApplication();
        }
    }

    public function test_five_master_status_tables_seed_idempotently_protect_core_codes_and_support_resource_crud(): void
    {
        $this->assertEqualsCanonicalizing(
            ['pending', 'accepted', 'expired', 'revoked'],
            ClientInvitationStatus::pluck('code')->all(),
        );
        $this->assertEqualsCanonicalizing(
            ['draft', 'estimation', 'in_progress', 'in_review', 'revision', 'completed', 'on_hold', 'cancelled'],
            ClientProjectStatus::pluck('code')->all(),
        );
        $this->assertEqualsCanonicalizing(
            ['pending', 'in_progress', 'ready_for_review', 'revision_requested', 'approved'],
            ClientMilestoneStatus::pluck('code')->all(),
        );
        $this->assertEqualsCanonicalizing(
            ['unpaid', 'pending_verification', 'paid', 'rejected', 'overdue', 'cancelled', 'refunded'],
            ClientPaymentStatus::pluck('code')->all(),
        );

        $draft = ClientProjectStatus::where('code', 'draft')->firstOrFail();
        $estimation = ClientProjectStatus::where('code', 'estimation')->firstOrFail();
        $inProgress = ClientProjectStatus::where('code', 'in_progress')->firstOrFail();
        $this->assertFalse($draft->is_visible_to_buyer);
        $this->assertTrue($estimation->is_visible_to_buyer);

        // Official transition matrix seeded cleanly.
        $this->assertTrue(ClientProjectStatusTransition::where('from_status_id', $draft->id)->where('to_status_id', $estimation->id)->where('allowed_actor', 'internal')->exists());
        $this->assertTrue(ClientProjectStatusTransition::where('from_status_id', $estimation->id)->where('to_status_id', $inProgress->id)->where('allowed_actor', 'both')->exists());

        // Seeder is idempotent.
        $transitionCount = ClientProjectStatusTransition::count();
        (new ClientProjectMastersSeeder)->run();
        $this->assertSame(8, ClientProjectStatus::count());
        $this->assertSame($transitionCount, ClientProjectStatusTransition::count());

        // Core system statuses cannot be deleted, deactivated, or have codes changed.
        foreach ([
            ClientInvitationStatus::where('code', 'pending')->firstOrFail(),
            $draft,
            ClientMilestoneStatus::where('code', 'pending')->firstOrFail(),
            ClientPaymentStatus::where('code', 'paid')->firstOrFail(),
        ] as $systemStatus) {
            $this->assertTrue($systemStatus->is_system);
            $this->assertBlocked(fn () => $systemStatus->delete());
            $this->assertBlocked(fn () => $systemStatus->update(['code' => 'hacked_code']));
            $this->assertBlocked(fn () => $systemStatus->update(['is_active' => false]));
            $this->assertBlocked(fn () => $systemStatus->update(['is_system' => false]));
        }

        // Draft can never be made visible to buyers.
        $this->assertBlocked(fn () => $draft->update(['is_visible_to_buyer' => true]));

        // Owner with statuses.* can CRUD non-core statuses and transitions via Filament resources.
        $owner = $this->user('Owner');
        $this->actingAs($owner);

        $this->get('/admin/client-project-statuses')->assertOk()->assertSee('Estimasi');
        $this->get('/admin/client-project-status-transitions')->assertOk();
        $this->get('/admin/client-payment-statuses')->assertOk()->assertSee('Lunas');

        Livewire::test(CreateClientProjectStatus::class)
            ->fillForm([
                'name' => ['id' => 'Uji Kualitas', 'en' => 'Quality Assurance'],
                'code' => 'qa_stage',
                'color' => 'info',
                'description' => ['id' => 'Tahap uji internal.', 'en' => 'Internal QA stage.'],
                'sort_order' => 10,
                'is_visible_to_buyer' => true,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $qa = ClientProjectStatus::where('code', 'qa_stage')->firstOrFail();
        $this->assertFalse($qa->is_system);
        $this->assertSame('Uji Kualitas', $qa->name['id']);

        Livewire::test(EditClientProjectStatus::class, ['record' => $qa->id])
            ->fillForm(['name' => ['id' => 'Uji QA', 'en' => 'QA Testing']])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Uji QA', $qa->fresh()->name['id']);

        // Add transition referencing the custom status -> status is now protected from deletion.
        Livewire::test(CreateClientTransition::class)
            ->fillForm([
                'from_status_id' => $inProgress->id,
                'to_status_id' => $qa->id,
                'permission' => 'client_projects.transition',
                'allowed_actor' => 'internal',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $transition = ClientProjectStatusTransition::where('from_status_id', $inProgress->id)->where('to_status_id', $qa->id)->firstOrFail();
        $this->assertBlocked(fn () => $qa->delete());

        // Removing the transition frees the custom status for delete & force delete.
        $transition->forceDelete();
        $qa->delete();
        $this->assertSoftDeleted($qa);
        $qa->fresh()->forceDelete();
        $this->assertNull(ClientProjectStatus::withTrashed()->find($qa->id));

        // Payment status CRUD via Filament resource.
        Livewire::test(CreateClientPaymentStatus::class)
            ->fillForm([
                'name' => ['id' => 'Sebagian', 'en' => 'Partial'],
                'code' => 'partial',
                'color' => 'info',
                'sort_order' => 10,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $partial = ClientPaymentStatus::where('code', 'partial')->firstOrFail();
        $this->assertTrue(Gate::allows('delete', $partial));
        $this->assertFalse(Gate::allows('delete', ClientPaymentStatus::where('code', 'paid')->firstOrFail()));

        // User without statuses.* permission is denied access to the new resources.
        $this->actingAs($this->user('Content Writer'));
        $this->get('/admin/client-project-statuses')->assertForbidden();
        $this->get('/admin/client-project-status-transitions')->assertForbidden();
        $this->get('/admin/client-payment-statuses')->assertForbidden();
    }

    public function test_permissions_preset_roles_catalog_and_panel_access_follow_specification(): void
    {
        $expectedPermissions = [
            'client_portal.access',
            'settings.payment.update',
            'buyers.view', 'buyers.view_all', 'buyers.create', 'buyers.update', 'buyers.delete', 'buyers.restore', 'buyers.force_delete', 'buyers.assign_team',
            'client_invitations.view', 'client_invitations.view_all', 'client_invitations.create', 'client_invitations.resend', 'client_invitations.revoke',
            'client_projects.view', 'client_projects.view_all', 'client_projects.create', 'client_projects.update', 'client_projects.delete', 'client_projects.restore', 'client_projects.force_delete', 'client_projects.collaborate_all', 'client_projects.assign_team', 'client_projects.transition', 'client_projects.view_financials',
            'client_progress.view', 'client_progress.create', 'client_progress.update', 'client_progress.delete', 'client_progress.comment', 'client_progress.internal_note',
            'client_payments.view', 'client_payments.view_all', 'client_payments.create', 'client_payments.update', 'client_payments.delete', 'client_payments.verify', 'client_payments.refund',
            'client_reviews.view', 'client_reviews.view_all', 'client_reviews.reply', 'client_reviews.moderate',
        ];

        foreach ($expectedPermissions as $name) {
            $this->assertTrue(Permission::where('name', $name)->where('guard_name', 'web')->exists(), "Missing permission: {$name}");
        }

        $owner = $this->user('Owner');
        $admin = $this->user('Admin');
        $leadPic = $this->user('Account / Lead PIC');
        $developer = $this->user('Project Developer');
        $finance = $this->user('Finance / Billing');
        $buyer = $this->user('Buyer');

        // Owner: all operational permissions except client_portal.access.
        $this->assertTrue($owner->can('settings.payment.update'));
        $this->assertTrue($owner->can('client_projects.create'));
        $this->assertTrue($owner->can('client_projects.force_delete'));
        $this->assertTrue($owner->can('buyers.force_delete'));
        $this->assertFalse($owner->can('client_portal.access'));

        // Admin: operational client permissions including collaborate_all/create/verify/moderate/payment settings, no force_delete, no client_portal.access.
        foreach ([
            'settings.payment.update',
            'buyers.view_all',
            'buyers.assign_team',
            'client_invitations.create',
            'client_projects.create',
            'client_projects.view_all',
            'client_projects.collaborate_all',
            'client_projects.assign_team',
            'client_payments.verify',
            'client_payments.refund',
            'client_reviews.moderate',
        ] as $perm) {
            $this->assertTrue($admin->can($perm), "Admin missing {$perm}");
        }
        $this->assertFalse($admin->can('buyers.force_delete'));
        $this->assertFalse($admin->can('client_projects.force_delete'));
        $this->assertFalse($admin->can('client_portal.access'));

        // Account / Lead PIC: no client_projects.create, no *.view_all, no client_invitations.create, no collaborate_all.
        $this->assertTrue($leadPic->can('dashboard.access'));
        $this->assertTrue($leadPic->can('client_projects.view'));
        $this->assertTrue($leadPic->can('client_projects.update'));
        $this->assertTrue($leadPic->can('client_projects.view_financials'));
        $this->assertFalse($leadPic->can('client_projects.create'));
        $this->assertFalse($leadPic->can('client_invitations.create'));
        $this->assertFalse($leadPic->can('client_projects.view_all'));
        $this->assertFalse($leadPic->can('buyers.view_all'));
        $this->assertFalse($leadPic->can('client_projects.collaborate_all'));
        $this->assertFalse($leadPic->can('client_portal.access'));

        // Project Developer: progress + view only, NO financial access (K4).
        $this->assertTrue($developer->can('dashboard.access'));
        $this->assertTrue($developer->can('client_projects.view'));
        $this->assertTrue($developer->can('client_progress.create'));
        $this->assertTrue($developer->can('client_progress.comment'));
        $this->assertTrue($developer->can('client_progress.internal_note'));
        $this->assertTrue($developer->can('client_reviews.view'));
        $this->assertFalse($developer->can('client_projects.view_financials'));
        $this->assertFalse($developer->can('client_payments.view'));
        $this->assertFalse($developer->can('client_payments.verify'));
        $this->assertFalse($developer->can('client_projects.create'));

        // Finance / Billing: financial overview & payment verification/refund.
        $this->assertTrue($finance->can('dashboard.access'));
        $this->assertTrue($finance->can('buyers.view_all'));
        $this->assertTrue($finance->can('client_projects.view_all'));
        $this->assertTrue($finance->can('client_projects.view_financials'));
        $this->assertTrue($finance->can('client_payments.view_all'));
        $this->assertTrue($finance->can('client_payments.verify'));
        $this->assertTrue($finance->can('client_payments.refund'));
        $this->assertFalse($finance->can('client_portal.access'));

        // Buyer: ONLY client_portal.access.
        $this->assertSame(['client_portal.access'], Role::where('name', 'Buyer')->firstOrFail()->permissions->pluck('name')->all());

        // Panel access isolation.
        $adminPanel = Panel::make()->id('admin');
        $clientPanel = Panel::make()->id('client');
        $unknownPanel = Panel::make()->id('other');

        $this->assertFalse($buyer->canAccessPanel($adminPanel));
        $this->assertTrue($buyer->canAccessPanel($clientPanel));
        $this->assertFalse($buyer->canAccessPanel($unknownPanel));

        $this->assertTrue($owner->canAccessPanel($adminPanel));
        $this->assertFalse($owner->canAccessPanel($clientPanel));
        $this->assertTrue($developer->canAccessPanel($adminPanel));
        $this->assertFalse($developer->canAccessPanel($clientPanel));

        $buyer->update(['is_active' => false]);
        $this->assertFalse($buyer->fresh()->canAccessPanel($clientPanel));

        // PermissionCatalog translates every module and action cleanly in both locales.
        foreach (['id', 'en'] as $locale) {
            app()->setLocale($locale);
            $groups = PermissionCatalog::groups(Permission::orderBy('name')->pluck('name'));
            foreach ($groups as $group) {
                $this->assertStringNotContainsString('modules.', $group['label']);
                foreach ($group['items'] as $item) {
                    $this->assertStringNotContainsString('permissions.', $item['label'], "Untranslated permission {$item['name']} in {$locale}");
                }
            }
        }
    }

    public function test_audit_observer_redacts_payment_keys_and_omits_publication_status_on_non_publication_restore(): void
    {
        $owner = $this->user('Owner');
        $this->actingAs($owner);

        // Temporary table to test AuditObserver secret redaction across payment gateway key/secret columns.
        Schema::create('tmp_audit_gateway_secrets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('label');
            $table->string('server_key')->nullable();
            $table->string('sandbox_server_key')->nullable();
            $table->string('webhook_secret')->nullable();
            $table->string('token_hash')->nullable();
            $table->string('api_key')->nullable();
            $table->string('private_key')->nullable();
            $table->timestamps();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->uuid('deleted_by')->nullable();
            $table->softDeletes();
        });

        try {
            $modelClass = new class extends BusinessModel
            {
                protected $table = 'tmp_audit_gateway_secrets';
            };

            $record = $modelClass::create([
                'label' => 'Midtrans Sandbox',
                'server_key' => 'SB-Mid-server-SECRET1',
                'sandbox_server_key' => 'SB-Mid-server-SECRET2',
                'webhook_secret' => 'whsec_SUPERSECRET',
                'token_hash' => 'sha256-raw-token-hash',
                'api_key' => 'api_key_SECRET3',
                'private_key' => 'priv_key_SECRET4',
            ]);

            $createdLog = Activity::where('subject_id', $record->id)->where('event', 'created')->firstOrFail();
            $attrs = $createdLog->properties['attributes'];
            $this->assertSame('Midtrans Sandbox', $attrs['label']);
            foreach (['server_key', 'sandbox_server_key', 'webhook_secret', 'token_hash', 'api_key', 'private_key'] as $secretCol) {
                $this->assertSame('[REDACTED]', $attrs[$secretCol], "{$secretCol} must be redacted");
            }
            $json = $createdLog->toJson();
            foreach (['SB-Mid-server-SECRET1', 'SB-Mid-server-SECRET2', 'whsec_SUPERSECRET', 'sha256-raw-token-hash', 'api_key_SECRET3', 'priv_key_SECRET4'] as $leak) {
                $this->assertStringNotContainsString($leak, $json);
            }

            // Restore on non-publication model must NOT include publication_status_id.
            $customStatus = ClientProjectStatus::create([
                'code' => 'audit_restore_check',
                'name' => ['id' => 'Cek Pulih', 'en' => 'Restore Check'],
                'color' => 'gray',
                'sort_order' => 99,
            ]);
            $customStatus->delete();
            $customStatus->restore();

            $statusRestoreLog = Activity::where('subject_id', $customStatus->id)->where('event', 'restored')->latest('created_at')->firstOrFail();
            $this->assertSame(['deleted_at', 'deleted_by'], $statusRestoreLog->properties['changed_fields']);
            $this->assertNotContains('publication_status_id', $statusRestoreLog->properties['changed_fields']);

            // Restore on publication translation model MUST still include publication_status_id.
            $post = Post::create(['author_id' => $owner->id]);
            $translation = PostTranslation::create([
                'post_id' => $post->id,
                'locale' => 'id',
                'title' => 'Artikel pulih',
                'slug' => 'artikel-pulih',
                'body' => 'Konten',
                'publication_status_id' => PublicationStatus::where('code', 'draft')->value('id'),
            ]);
            $translation->delete();
            $translation->restore();

            $translationRestoreLog = Activity::where('subject_id', $translation->id)->where('event', 'restored')->latest('created_at')->firstOrFail();
            $this->assertContains('publication_status_id', $translationRestoreLog->properties['changed_fields']);
        } finally {
            Schema::dropIfExists('tmp_audit_gateway_secrets');
        }
    }

    public function test_relation_audit_captures_handlers_assignees_buyers_and_pivot_metadata(): void
    {
        $owner = $this->user('Owner');
        $dev = $this->user('Project Developer');
        $buyer = $this->user('Buyer');
        $this->actingAs($owner);

        Schema::create('tmp_rel_projects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->timestamps();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->uuid('deleted_by')->nullable();
            $table->softDeletes();
        });
        Schema::create('tmp_rel_assignees', function (Blueprint $table): void {
            $table->uuid('project_id');
            $table->uuid('user_id');
            $table->boolean('is_primary')->default(false);
            $table->string('project_role_label')->nullable();
        });
        Schema::create('tmp_rel_buyers', function (Blueprint $table): void {
            $table->uuid('project_id');
            $table->uuid('user_id');
            $table->boolean('is_primary_buyer')->default(true);
            $table->timestamp('revoked_at')->nullable();
        });

        try {
            $projectClass = new class extends BusinessModel
            {
                protected $table = 'tmp_rel_projects';

                public function assignees()
                {
                    return $this->belongsToMany(User::class, 'tmp_rel_assignees', 'project_id', 'user_id')
                        ->withPivot(['is_primary', 'project_role_label']);
                }

                public function buyers()
                {
                    return $this->belongsToMany(User::class, 'tmp_rel_buyers', 'project_id', 'user_id')
                        ->withPivot(['is_primary_buyer', 'revoked_at']);
                }
            };

            $project = $projectClass::create(['title' => 'Portal Audit Test']);
            $before = RelationAudit::snapshot($project);

            $project->assignees()->attach($dev->id, ['is_primary' => true, 'project_role_label' => 'Backend']);
            $project->buyers()->attach($buyer->id, ['is_primary_buyer' => true, 'revoked_at' => null]);

            RelationAudit::record($project, $before);

            $log = Activity::where('subject_id', $project->id)->where('event', 'relations_updated')->latest('created_at')->firstOrFail();
            $this->assertSame(['assignees', 'buyers'], $log->properties['changed_fields']);
            $this->assertSame('Backend', $log->properties['attributes']['assignees'][0]['project_role_label']);
            $this->assertTrue((bool) $log->properties['attributes']['assignees'][0]['is_primary']);
            $this->assertTrue((bool) $log->properties['attributes']['buyers'][0]['is_primary_buyer']);
            $this->assertNull($log->properties['attributes']['buyers'][0]['revoked_at']);
        } finally {
            Schema::dropIfExists('tmp_rel_buyers');
            Schema::dropIfExists('tmp_rel_assignees');
            Schema::dropIfExists('tmp_rel_projects');
        }
    }

    public function test_local_backup_and_operational_health_cover_client_private_disk(): void
    {
        $this->assertFalse(config('filesystems.disks.client_private.serve'));
        $this->assertSame('private', config('filesystems.disks.client_private.visibility'));

        $originalStorage = storage_path();
        $originalPublicRoot = config('filesystems.disks.public.root');
        $originalPrivateRoot = config('filesystems.disks.client_private.root');
        $temp = sys_get_temp_dir().'/gavreka-client-private-'.bin2hex(random_bytes(8));

        mkdir($temp.'/media', 0700, true);
        mkdir($temp.'/client-private/project-abc', 0700, true);
        file_put_contents($temp.'/media/cover.txt', 'public cover');
        file_put_contents($temp.'/client-private/project-abc/proof.txt', 'confidential bank proof');

        try {
            $this->app->useStoragePath($temp);
            config([
                'filesystems.disks.public.root' => $temp.'/media',
                'filesystems.disks.client_private.root' => $temp.'/client-private',
            ]);

            $health = app(OperationalHealth::class)->report();
            $this->assertSame('ok', $health['checks']['client_private_storage']['status']);

            // Backup must include client_private files with SHA-256 manifest hashes and 0600 permissions.
            // Use fresh DB connection without active RefreshDatabase transaction for VACUUM INTO.
            $backup = app(LocalBackup::class);
            $dir = $backup->create();
            $manifest = json_decode((string) file_get_contents($dir.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);

            $this->assertArrayHasKey('client-private/project-abc/proof.txt', $manifest['files']);
            $this->assertSame('confidential bank proof', file_get_contents($dir.'/client-private/project-abc/proof.txt'));
            $this->assertSame(0600, fileperms($dir.'/client-private/project-abc/proof.txt') & 0777);
            $this->assertSame(
                hash_file('sha256', $temp.'/client-private/project-abc/proof.txt'),
                $manifest['files']['client-private/project-abc/proof.txt'],
            );

            // Tampering with backed-up private file must fail verification.
            file_put_contents($dir.'/client-private/project-abc/proof.txt', 'tampered');
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Backup integrity check failed.');
            $backup->verify($dir);
        } finally {
            $this->app->useStoragePath($originalStorage);
            config([
                'filesystems.disks.public.root' => $originalPublicRoot,
                'filesystems.disks.client_private.root' => $originalPrivateRoot,
            ]);
            File::deleteDirectory($temp);
        }
    }

    public function test_operational_health_and_backup_reject_client_private_symlinks(): void
    {
        $originalStorage = storage_path();
        $originalPublicRoot = config('filesystems.disks.public.root');
        $originalPrivateRoot = config('filesystems.disks.client_private.root');
        $temp = sys_get_temp_dir().'/gavreka-client-link-'.bin2hex(random_bytes(8));

        mkdir($temp.'/media', 0700, true);
        mkdir($temp.'/real-target', 0700, true);
        symlink($temp.'/real-target', $temp.'/linked-private');

        try {
            $this->app->useStoragePath($temp);
            config([
                'filesystems.disks.public.root' => $temp.'/media',
                'filesystems.disks.client_private.root' => $temp.'/linked-private',
            ]);

            $health = app(OperationalHealth::class)->report();
            $this->assertSame('fail', $health['checks']['client_private_storage']['status']);

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Client private storage must not be a symlink.');
            app(LocalBackup::class)->create();
        } finally {
            $this->app->useStoragePath($originalStorage);
            config([
                'filesystems.disks.public.root' => $originalPublicRoot,
                'filesystems.disks.client_private.root' => $originalPrivateRoot,
            ]);
            File::deleteDirectory($temp);
        }
    }

    public function test_client_projects_and_billing_settings_tab_persists_and_enforces_validation_and_permissions(): void
    {
        $admin = $this->user('Admin');
        $this->actingAs($admin);

        // Verify defaults on mount and save custom values.
        Livewire::test(SiteSettingsPage::class)
            ->assertSet('data.client_project_code_prefix', 'GVR')
            ->assertSet('data.client_invoice_prefix', 'INV/GVR')
            ->assertSet('data.client_receipt_prefix', 'KW/GVR')
            ->assertSet('data.client_default_currency', 'IDR')
            ->assertSet('data.client_default_tax_mode', 'exclude')
            ->assertSet('data.client_default_tax_percent', 0)
            ->assertSet('data.client_invitation_ttl_days', 7)
            ->assertSet('data.client_payment_reminder_enabled', true)
            ->assertSet('data.client_payment_reminder_days_before', 3)
            ->assertSet('data.client_notify_email_invitations', true)
            ->assertSet('data.client_notify_email_estimation', true)
            ->assertSet('data.client_notify_email_progress', true)
            ->assertSet('data.client_notify_email_payments', true)
            ->assertSet('data.client_notify_email_reviews', true)
            ->fillForm([
                'client_project_code_prefix' => 'PRJ',
                'client_invoice_prefix' => 'INV/PRJ',
                'client_receipt_prefix' => 'RCP/PRJ',
                'client_default_currency' => 'USD',
                'client_default_tax_mode' => 'include',
                'client_default_tax_percent' => 11,
                'client_invitation_ttl_days' => 14,
                'client_payment_reminder_enabled' => false,
                'client_payment_reminder_days_before' => 5,
                'client_notify_email_invitations' => true,
                'client_notify_email_estimation' => false,
                'client_notify_email_progress' => false,
                'client_notify_email_payments' => true,
                'client_notify_email_reviews' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $settings = app(SiteSettings::class);
        $this->assertSame('PRJ', $settings->get('client_project_code_prefix'));
        $this->assertSame('INV/PRJ', $settings->get('client_invoice_prefix'));
        $this->assertSame('RCP/PRJ', $settings->get('client_receipt_prefix'));
        $this->assertSame('USD', $settings->get('client_default_currency'));
        $this->assertSame('include', $settings->get('client_default_tax_mode'));
        $this->assertSame(11.0, (float) $settings->get('client_default_tax_percent'));
        $this->assertSame(14, (int) $settings->get('client_invitation_ttl_days'));
        $this->assertFalse((bool) $settings->get('client_payment_reminder_enabled'));
        $this->assertSame(5, (int) $settings->get('client_payment_reminder_days_before'));
        $this->assertTrue((bool) $settings->get('client_notify_email_invitations'));
        $this->assertFalse((bool) $settings->get('client_notify_email_estimation'));
        $this->assertFalse((bool) $settings->get('client_notify_email_progress'));
        $this->assertTrue((bool) $settings->get('client_notify_email_payments'));
        $this->assertFalse((bool) $settings->get('client_notify_email_reviews'));

        // Out-of-range numeric inputs are rejected.
        Livewire::test(SiteSettingsPage::class)
            ->fillForm([
                'client_invitation_ttl_days' => 45,
                'client_payment_reminder_days_before' => 20,
            ])
            ->call('save')
            ->assertHasFormErrors(['client_invitation_ttl_days', 'client_payment_reminder_days_before']);

        // User without settings.general.update cannot overwrite client billing settings.
        $appearanceOnly = User::factory()->create();
        $appearanceOnly->givePermissionTo(['dashboard.access', 'settings.appearance.update']);
        $this->actingAs($appearanceOnly);

        Livewire::test(SiteSettingsPage::class)
            ->fillForm([
                'primary_color' => '#1e3a8a',
                'sidebar_color' => '#1e3a8a',
                'accent_color' => '#93c5fd',
                'client_project_code_prefix' => 'HACK',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('PRJ', app(SiteSettings::class)->get('client_project_code_prefix'));
    }
}
