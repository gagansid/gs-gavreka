<?php

namespace Tests\Feature;

use App\Filament\Pages\ScheduledContent;
use App\Filament\Resources\ClientProjectResource;
use App\Filament\Resources\PostResource;
use App\Filament\Resources\WebsiteVisitResource;
use App\Filament\Shared\PermissionCatalog;
use App\Models\BusinessModel;
use App\Models\ContactMessage;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Permission;
use App\Models\Post;
use App\Models\Project;
use App\Models\PublicationStatus;
use App\Models\Tag;
use App\Models\User;
use App\Models\WebsiteVisit;
use App\Policies\RecordPolicy;
use App\Services\DashboardMetrics;
use App\Services\LocalBackup;
use App\Services\OperationalHealth;
use App\Services\SiteSettings;
use App\Services\UserReferences;
use App\Support\Brand;
use App\Support\LegalPages;
use App\Support\ModelRegistry;
use Database\Seeders\AccessSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class CoreSystemFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        ModelRegistry::flush();
        LegalPages::flush();
        parent::tearDown();
    }

    public function test_mysql_dump_arguments_include_no_tablespaces_by_default_and_respect_override(): void
    {
        $backup = app(LocalBackup::class);

        $defaultArgs = $backup->buildMysqlDumpArguments(['database' => 'core_app'], '/tmp/test.cnf');
        $this->assertContains('--no-tablespaces', $defaultArgs);

        config(['gavreka.backup.mysql_no_tablespaces' => false]);
        $withoutFlag = $backup->buildMysqlDumpArguments(['database' => 'core_app'], '/tmp/test.cnf');
        $this->assertNotContains('--no-tablespaces', $withoutFlag);
    }

    public function test_public_error_preserves_json_on_webhook_endpoints_without_json_accept_header(): void
    {
        $this->seed();

        $response = $this->post('/webhooks/payments/unknown-provider', ['order_id' => 'TEST-1'], [
            'Accept' => '*/*',
        ]);

        $response->assertNotFound();
        $this->assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
    }

    public function test_maintenance_mode_exempts_payment_return_and_separates_public_site_from_client_portal(): void
    {
        $this->seed();
        $this->withoutVite();

        $settings = app(SiteSettings::class);
        $settings->put('maintenance', true);
        $settings->put('client_portal_maintenance', false);

        $this->get('/id')->assertStatus(503);
        $this->assertNotSame(503, $this->get('/payments/return')->getStatusCode());
        $this->get('/client/login')->assertOk();

        $settings->put('maintenance', false);
        $settings->put('client_portal_maintenance', true);

        $this->get('/id')->assertOk();
        $this->get('/client/login')->assertStatus(503);
    }

    public function test_retention_visibility_visitor_force_flag_and_custom_page_review_queue(): void
    {
        $this->seed();

        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        $this->actingAs($owner);

        WebsiteVisit::create([
            'visited_at' => now('UTC')->subDays(120),
            'path' => '/id',
            'route_name' => 'site.home',
            'locale' => 'id',
            'ip_address' => '203.0.113.10',
            'ip_hash' => hash('sha256', '203.0.113.10'),
            'visitor_hash' => hash('sha256', 'old-visitor'),
            'is_counted' => true,
            'is_bot' => false,
            'is_local' => false,
            'browser' => 'Chrome',
            'os' => 'macOS',
            'device' => 'desktop',
        ]);

        $health = app(OperationalHealth::class)->report();
        $retentionDetails = $health['checks']['retention']['details'];
        $this->assertArrayHasKey('technical_log_candidates', $retentionDetails);
        $this->assertArrayHasKey('visit_candidates', $retentionDetails);
        $this->assertSame(1, $retentionDetails['visit_candidates']);

        $this->artisan('core:prune-visits', ['--force' => true])->assertSuccessful();
        $this->assertSame(0, WebsiteVisit::count());

        $workflowBefore = app(DashboardMetrics::class)->workflow();

        $inReviewId = PublicationStatus::where('code', 'in_review')->value('id');
        $customPage = Page::create(['code' => 'layanan-korporat']);
        PageTranslation::create([
            'page_id' => $customPage->id,
            'locale' => 'id',
            'title' => 'Layanan Korporat',
            'slug' => 'layanan-korporat',
            'content' => 'Isi halaman layanan.',
            'publication_status_id' => $inReviewId,
        ]);

        $reviewQueue = app(DashboardMetrics::class)->queue('in_review', 10);
        $this->assertTrue($reviewQueue->contains(fn (array $row): bool => $row['title'] === 'Layanan Korporat'));

        // Editorial workflow counts remain scoped to posts & portfolio projects.
        $this->assertSame($workflowBefore, app(DashboardMetrics::class)->workflow());
    }

    public function test_dynamic_brand_identity_and_legal_about_slug_resolution(): void
    {
        $this->seed();
        $this->withoutVite();

        $settings = app(SiteSettings::class);
        $settings->put('site_name', 'Acme Core');
        $settings->put('primary_color', '#1d4ed8');

        $aboutPage = Page::where('code', 'about')->firstOrFail();
        $aboutId = PageTranslation::where('page_id', $aboutPage->id)->where('locale', 'id')->firstOrFail();
        $aboutId->update(['slug' => 'profil-perusahaan']);
        LegalPages::flush();

        $this->assertSame('Acme Core', Brand::name());
        $this->assertSame('#1d4ed8', Brand::primaryColor());
        $this->assertStringEndsWith('/id/profil-perusahaan', LegalPages::systemUrl('about', 'id'));

        $this->get('/admin/login')->assertOk()->assertSee('Acme Core');
        $this->get('/id')->assertOk()->assertSee('/id/profil-perusahaan', false);
        $this->get('/id/profil-perusahaan')->assertOk();
    }

    public function test_platform_feature_flags_cleanly_toggle_cms_and_client_projects(): void
    {
        $this->seed();
        $this->withoutVite();

        $owner = User::factory()->create();
        $owner->assignRole('Owner');

        $buyer = User::factory()->create();
        $buyer->assignRole('Buyer');

        // Disable CMS & Visitor Analytics while keeping Admin & Client Projects active.
        config([
            'platform.features.cms_website' => false,
            'platform.features.visitor_analytics' => false,
        ]);

        $this->get('/')->assertRedirect('/admin');
        $this->get('/id')->assertNotFound();

        $this->actingAs($owner);
        $this->assertFalse(PostResource::canViewAny());
        $this->assertFalse(ScheduledContent::canAccess());
        $this->assertFalse(WebsiteVisitResource::canViewAny());
        $this->assertTrue(ClientProjectResource::canViewAny());

        $groupedModules = array_column(PermissionCatalog::groups(Permission::pluck('name')->all()), 'module');
        $this->assertNotContains('posts', $groupedModules);
        $this->assertNotContains('analytics', $groupedModules);
        $this->assertContains('client_projects', $groupedModules);

        // Re-enable CMS, disable Client Projects.
        config([
            'platform.features.cms_website' => true,
            'platform.features.client_projects' => false,
        ]);

        $this->get('/client/login')->assertNotFound();
        $this->assertFalse(ClientProjectResource::canViewAny());
        $this->assertFalse($buyer->canAccessPanel(Filament::getPanel('client')));
    }

    public function test_model_registry_auto_discovery_and_record_policy_gate_create(): void
    {
        $this->seed();

        $owner = User::factory()->create();
        $owner->assignRole('Owner');

        $writer = User::factory()->create();
        $writer->assignRole('Content Writer');

        $this->assertTrue(Gate::forUser($owner)->allows('create', Post::class));
        $this->assertTrue(Gate::forUser($writer)->allows('create', Post::class));
        $this->assertFalse(Gate::forUser($writer)->allows('create', Project::class));
        // Even Owner has no global bypass for non-creatable records like ContactMessage.
        $this->assertFalse(Gate::forUser($owner)->allows('create', ContactMessage::class));

        Schema::create('test_work_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->text('secret_note')->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->uuid('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        try {
            ModelRegistry::register(CoreTestWorkOrder::class);

            $this->assertContains('test_work_orders', ModelRegistry::auditTables());
            $this->assertContains('secret_note', ModelRegistry::encryptedColumns()['test_work_orders'] ?? []);
            $this->assertSame('work_orders', RecordPolicy::prefix(CoreTestWorkOrder::class));

            $trashOrder = ModelRegistry::trashModels();
            $workOrderPos = array_search(CoreTestWorkOrder::class, $trashOrder, true);
            $tagPos = array_search(Tag::class, $trashOrder, true);
            $userPos = array_search(User::class, $trashOrder, true);
            $this->assertIsInt($workOrderPos);
            $this->assertLessThan($tagPos, $workOrderPos);
            $this->assertLessThan($userPos, $workOrderPos);

            // AccessSeeder auto-discovers permissionPrefix() and grants new CRUD permissions to Owner.
            app(AccessSeeder::class)->run();
            $owner->unsetRelation('roles')->unsetRelation('permissions');
            $this->assertTrue(Gate::forUser($owner)->allows('create', CoreTestWorkOrder::class));

            $staffActor = User::factory()->create();
            $this->actingAs($staffActor);
            $order = CoreTestWorkOrder::create(['name' => 'WO-001', 'secret_note' => 'Top secret']);
            $this->assertSame($staffActor->id, $order->created_by);
            $this->assertContains('audit', UserReferences::for($staffActor));
        } finally {
            ModelRegistry::flush();
            Schema::dropIfExists('test_work_orders');
        }
    }

    public function test_core_cli_aliases_core_init_and_core_make_module_scaffolding(): void
    {
        $this->seed();

        $commands = Artisan::all();
        foreach ([
            'core:initialize',
            'core:check',
            'core:create-owner',
            'core:health',
            'core:backup',
            'core:queue-tick',
            'core:prune-trash',
            'core:prune-technical-logs',
            'core:prune-visits',
            'core:init',
            'core:make-module',
        ] as $expectedCommand) {
            $this->assertArrayHasKey($expectedCommand, $commands);
        }

        $tempRoot = sys_get_temp_dir().'/core-foundation-test-'.bin2hex(random_bytes(6));
        mkdir($tempRoot, 0755, true);
        $tempEnv = $tempRoot.'/.env.testing.target';
        $preservedKey = 'base64:'.base64_encode(random_bytes(32));
        file_put_contents($tempEnv, "APP_NAME=Gavreka\nAPP_KEY={$preservedKey}\n");

        try {
            $this->artisan('core:init', [
                '--name' => 'Nusantara Ops',
                '--prefix' => 'NSO',
                '--primary-color' => '#0f766e',
                '--cms' => 'false',
                '--analytics' => 'false',
                '--payments' => 'true',
                '--client-projects' => 'true',
                '--env-file' => $tempEnv,
            ])->assertSuccessful();

            $writtenEnv = (string) file_get_contents($tempEnv);
            $this->assertStringContainsString("APP_KEY={$preservedKey}", $writtenEnv);
            $this->assertStringContainsString('APP_NAME="Nusantara Ops"', $writtenEnv);
            $this->assertStringContainsString('PLATFORM_CODE_PREFIX=NSO', $writtenEnv);
            $this->assertStringContainsString('FEATURE_CMS_WEBSITE=false', $writtenEnv);
            $this->assertStringContainsString('FEATURE_CLIENT_PROJECTS=true', $writtenEnv);

            $settings = app(SiteSettings::class);
            $this->assertSame('Nusantara Ops', $settings->get('site_name'));
            $this->assertSame('NSO', $settings->get('client_project_code_prefix'));
            $this->assertSame('INV-NSO', $settings->get('client_invoice_prefix'));

            $moduleRoot = $tempRoot.'/scaffold';
            $this->artisan('core:make-module', [
                'name' => 'InvoiceNote',
                '--group' => 'client_projects',
                '--root' => $moduleRoot,
            ])->assertSuccessful();

            $expectedFiles = [
                $moduleRoot.'/app/Models/InvoiceNote.php',
                $moduleRoot.'/database/factories/InvoiceNoteFactory.php',
                $moduleRoot.'/app/Filament/Resources/InvoiceNoteResource.php',
                $moduleRoot.'/app/Filament/Resources/InvoiceNoteHandlers/ListRecords.php',
                $moduleRoot.'/app/Filament/Resources/InvoiceNoteHandlers/CreateRecord.php',
                $moduleRoot.'/app/Filament/Resources/InvoiceNoteHandlers/EditRecord.php',
                $moduleRoot.'/tests/Feature/InvoiceNoteModuleTest.php',
            ];

            $migrations = glob($moduleRoot.'/database/migrations/*_create_invoice_notes_table.php') ?: [];
            $this->assertCount(1, $migrations);
            $expectedFiles[] = $migrations[0];

            foreach ($expectedFiles as $phpFile) {
                $this->assertFileExists($phpFile);
                $lint = new Process([PHP_BINARY, '-l', $phpFile]);
                $lint->run();
                $this->assertTrue($lint->isSuccessful(), "PHP syntax lint failed for {$phpFile}: ".$lint->getErrorOutput());
            }
        } finally {
            File::deleteDirectory($tempRoot);
        }
    }
}

/**
 * Isolated BusinessModel fixture used to verify ModelRegistry auto-discovery contracts.
 */
class CoreTestWorkOrder extends BusinessModel
{
    protected $table = 'test_work_orders';

    public static function permissionPrefix(): ?string
    {
        return 'work_orders';
    }

    public static function trashRetentionPriority(): int
    {
        return 30;
    }

    protected function casts(): array
    {
        return [
            'secret_note' => 'encrypted',
        ];
    }
}
