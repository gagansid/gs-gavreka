<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\AccountSecurity;
use App\Filament\Pages\Auth\RecoverAccount;
use App\Filament\Resources\ProjectHandlers\CreateRecord as CreateProject;
use App\Filament\Resources\UserHandlers\CreateRecord as CreateUser;
use App\Filament\Resources\UserHandlers\EditRecord as EditUser;
use App\Filament\Shared\RoleAssignments;
use App\Http\Middleware\RequireVerifiedChannels;
use App\Models\BuyerProfile;
use App\Models\ClientPaymentStatus;
use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\ClientProject;
use App\Models\ClientProjectBuyer;
use App\Models\ClientProjectStatus;
use App\Models\MailSenderAccount;
use App\Models\PaymentGateway;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ProjectTranslation;
use App\Models\PublicationStatus;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountRecoveryCodes;
use App\Services\ClientPaymentService;
use App\Services\MailRuntimeConfig;
use App\Services\OperationalHealth;
use App\Services\Payments\Drivers\DuitkuDriver;
use App\Services\PublicProfiles;
use App\Services\SiteSettings;
use App\Services\WhatsAppChannel;
use App\Support\PublicImageSanitizer;
use Filament\Facades\Filament;
use Filament\Livewire\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SecurityWave2HardeningTest extends TestCase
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

    /** @return array{admin: User, buyer: User, project: ClientProject} */
    private function makeClientProjectFixture(): array
    {
        $admin = $this->makeUser('Admin');
        $buyer = $this->makeUser('Buyer', ['name' => 'Rahasia Buyer Korporat']);
        $profile = BuyerProfile::create([
            'user_id' => $buyer->id,
            'company_name' => 'PT Rahasia Klien B2B',
        ]);
        $statusId = ClientProjectStatus::where('code', 'in_progress')->value('id');
        $project = ClientProject::create([
            'buyer_profile_id' => $profile->id,
            'code' => 'GVR-SW2-'.strtoupper(substr(md5((string) microtime(true)), 0, 6)),
            'title' => 'Proyek Security Wave 2',
            'currency' => 'IDR',
            'initial_amount' => 10_000_000,
            'active_total_amount' => 10_000_000,
            'client_project_status_id' => $statusId,
        ]);
        $project->assignees()->sync([$admin->id => ['is_primary' => true]]);
        ClientProjectBuyer::create([
            'client_project_id' => $project->id,
            'user_id' => $buyer->id,
            'invited_by' => $admin->id,
            'is_primary' => true,
            'accepted_at' => now(),
        ]);

        return compact('admin', 'buyer', 'project');
    }

    public function test_sec01_buyer_accounts_are_isolated_from_cms_forms_filters_persistence_and_public_profiles(): void
    {
        $fx = $this->makeClientProjectFixture();
        $contributor = $this->makeUser('Project Contributor', ['name' => 'Kontributor Internal']);
        $buyer = $fx['buyer'];

        // 1. Scopes strictly separate Buyer from internal staff.
        $this->assertTrue($buyer->isBuyerAccount());
        $this->assertFalse($contributor->isBuyerAccount());
        $this->assertFalse(User::query()->internalStaff()->whereKey($buyer->id)->exists());
        $this->assertTrue(User::query()->internalStaff()->whereKey($contributor->id)->exists());

        // 2. Project create page rendered for Project Contributor never leaks confidential Buyer names in dropdown HTML.
        $this->actingAs($contributor);
        $createResp = $this->get('/admin/projects/create');
        $createResp->assertOk();
        $createResp->assertDontSee('Rahasia Buyer Korporat');

        // 3. Persistence layer rejects assigning a Buyer as Post or Project author.
        try {
            Post::create(['author_id' => $buyer->id]);
            $this->fail('Expected Buyer author_id on Post to fail validation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('author_id', $e->errors());
        }

        $projectStatusId = ProjectStatus::where('code', 'in_development')->value('id');
        try {
            Project::create(['author_id' => $buyer->id, 'project_status_id' => $projectStatusId]);
            $this->fail('Expected Buyer author_id on Project to fail validation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('author_id', $e->errors());
        }

        // 4. Form submission attempting to inject a Buyer UUID into Project `members` is rejected.
        $draftId = PublicationStatus::where('code', 'draft')->value('id');
        Livewire::test(CreateProject::class)
            ->fillForm([
                'project_status_id' => $projectStatusId,
                'members' => [$buyer->id],
                'translations' => [[
                    'locale' => 'id',
                    'title' => 'Proyek Uji Isolasi Buyer',
                    'slug' => 'proyek-uji-isolasi-buyer',
                    'body' => 'Konten portofolio',
                    'publication_status_id' => $draftId,
                ]],
            ])
            ->call('create')
            ->assertHasFormErrors(['members']);

        // 5. Even if a legacy pivot row existed directly in DB, PublicProfiles & /id/authors/{buyer} never expose Buyer.
        $this->actingAs($fx['admin']);
        $publishedId = PublicationStatus::where('code', 'published')->value('id');
        $pubProject = Project::create(['author_id' => $contributor->id, 'project_status_id' => $projectStatusId]);
        ProjectTranslation::create([
            'project_id' => $pubProject->id,
            'locale' => 'id',
            'title' => 'Portofolio Publik',
            'slug' => 'portofolio-publik-sec01',
            'body' => 'Isi proyek terbit',
            'publication_status_id' => $publishedId,
            'published_at' => now()->subMinute(),
        ]);
        DB::table('project_user')->insert(['project_id' => $pubProject->id, 'user_id' => $buyer->id]);

        $this->assertNotContains($buyer->id, PublicProfiles::available([$buyer->id, $contributor->id], 'id'));
        $this->assertContains($contributor->id, PublicProfiles::available([$buyer->id, $contributor->id], 'id'));

        auth()->logout();
        $this->get('/id/authors/'.$buyer->id)->assertNotFound();
    }

    public function test_sec02_user_policy_blocks_privilege_escalation_and_credential_changes_evict_sessions(): void
    {
        $owner = $this->makeUser('Owner');
        $highAdmin = $this->makeUser('Admin');
        $lowWriter = $this->makeUser('Content Writer');

        // Custom "Staff Manager" role holding users.* CRUD, but NOT Admin's financial/settings permissions.
        $staffManagerRole = Role::create(['name' => 'Staff Manager', 'guard_name' => 'web']);
        $staffManagerRole->syncPermissions([
            'dashboard.access',
            'users.view',
            'users.view_all',
            'users.create',
            'users.update',
            'users.delete',
            'users.restore',
            'posts.view',
            'posts.create',
            'posts.update',
            'posts.delete',
            'posts.restore',
            'publication.submit',
            'media.view',
            'media.create',
            'media.update',
            'media.delete',
            'media.restore',
        ]);
        $staffManager = User::factory()->create();
        $staffManager->assignRole($staffManagerRole);

        // Staff Manager holds all permissions of Content Writer -> allowed to manage Content Writer.
        $this->assertTrue(RoleAssignments::canManageUser($staffManager, $lowWriter));
        $this->assertTrue(Gate::forUser($staffManager)->allows('update', $lowWriter));

        // Staff Manager lacks Admin's permissions (e.g. client_payments.verify, settings.email.update) -> blocked!
        $this->assertFalse(RoleAssignments::canManageUser($staffManager, $highAdmin));
        $this->assertFalse(Gate::forUser($staffManager)->allows('update', $highAdmin));
        $this->assertFalse(Gate::forUser($staffManager)->allows('delete', $highAdmin));
        $this->assertFalse(Gate::forUser($staffManager)->allows('update', $owner));

        // HTTP/Livewire access to edit higher-privileged Admin is denied (403).
        $this->actingAs($staffManager)
            ->get('/admin/users/'.$highAdmin->id.'/edit')
            ->assertForbidden();

        // Owner resetting another user's password or deactivating them evicts their database sessions immediately.
        config(['session.driver' => 'database']);
        DB::table('sessions')->insert([
            'id' => 'target-active-session-sec02',
            'user_id' => $highAdmin->id,
            'ip_address' => '203.0.113.55',
            'user_agent' => 'TargetBrowser',
            'payload' => base64_encode('a:0:{}'),
            'last_activity' => time(),
        ]);

        $this->actingAs($owner);
        Livewire::test(EditUser::class, ['record' => $highAdmin->id])
            ->fillForm(['password' => 'ResetByOwner2026!'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'target-active-session-sec02']);
    }

    public function test_sec03_require_verified_channels_enforces_livewire_updates_and_blocks_global_search(): void
    {
        $admin = $this->makeUser('Admin');
        $post = Post::create(['author_id' => $admin->id]);
        PostTranslation::create([
            'post_id' => $post->id,
            'locale' => 'id',
            'title' => 'Rahasia Internal Belum Verifikasi',
            'slug' => 'rahasia-internal-sec03',
            'body' => 'Isi internal',
            'publication_status_id' => PublicationStatus::where('code', 'draft')->value('id'),
        ]);

        // 1. Before requiring email verification, admin loads /admin/posts and obtains a valid signed Livewire snapshot.
        $this->actingAs($admin);
        $pageHtml = $this->get('/admin/posts')->assertOk()->getContent();
        preg_match('/wire:snapshot="([^"]+)"/', (string) $pageHtml, $m);
        $this->assertNotEmpty($m[1] ?? null);
        $rawSnapshotJson = html_entity_decode($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // 2. Policy is turned on while admin's email is unverified.
        app(SiteSettings::class)->put('require_email_verification', '1', 'security');
        $admin->forceFill(['email_verified_at' => null])->saveQuietly();
        $this->assertTrue(RequireVerifiedChannels::hasUnverifiedRequiredChannels($admin->fresh()));

        // Replaying a Livewire update from the already-open /admin/posts tab is now intercepted and redirected!
        $updatePath = '/livewire-'.substr(md5('a'), 0, 8).'/update';
        // Discover the actual registered Livewire update URI from the router.
        foreach (app('router')->getRoutes() as $route) {
            if (str_ends_with((string) $route->getName(), 'livewire.update')) {
                $updatePath = '/'.ltrim($route->uri(), '/');
                break;
            }
        }

        $resp = $this->actingAs($admin)
            ->withHeaders(['X-Livewire' => 'true'])
            ->postJson($updatePath, [
                '_token' => csrf_token(),
                'components' => [[
                    'snapshot' => $rawSnapshotJson,
                    'updates' => [],
                    'calls' => [],
                ]],
            ]);
        $this->assertTrue(in_array($resp->getStatusCode(), [302, 403], true), 'Expected unverified Livewire mutation on /admin/posts to be blocked.');

        // 3. Profile page AccountSecurity remains accessible so the user can complete verification,
        // while GlobalSearch returns zero records even if queried directly (and HTTP Livewire updates to it return 403).
        $profileResp = $this->actingAs($admin)->get('/admin/profile');
        $profileResp->assertOk();

        Livewire::actingAs($admin)
            ->test(GlobalSearch::class)
            ->set('search', 'Rahasia Internal')
            ->assertDontSee('Rahasia Internal Belum Verifikasi');

        Livewire::actingAs($admin)->test(AccountSecurity::class)->assertOk();
    }

    public function test_sec04_smtp_blocks_internal_ssrf_hosts_and_ports_and_whatsapp_pins_dns(): void
    {
        foreach ([
            ['127.0.0.1', 587],
            ['localhost', 587],
            ['169.254.169.254', 587],
            ['10.0.0.5', 587],
            ['192.168.1.1', 587],
            ['[::1]', 587],
            ['metadata.google.internal', 587],
            ['smtp.gmail.com', 6379], // Redis port probing blocked
            ['smtp.gmail.com', 3306], // MySQL port probing blocked
            ['user:pass@smtp.gmail.com', 587],
        ] as [$badHost, $badPort]) {
            $this->assertFalse(
                MailRuntimeConfig::isValidSmtpEndpoint($badHost, $badPort),
                "Expected unsafe SMTP endpoint {$badHost}:{$badPort} to be rejected.",
            );
        }

        $this->assertTrue(MailRuntimeConfig::isValidSmtpEndpoint('smtp.gmail.com', 587));
        $this->assertTrue(MailRuntimeConfig::isValidSmtpEndpoint('smtp.example.test', 465));

        // Explicit allowlist permits internal corporate relay.
        config(['gavreka.mail_allowed_hosts' => ['relay.corp.internal']]);
        $this->assertTrue(MailRuntimeConfig::isValidSmtpEndpoint('relay.corp.internal', 2525));

        // Model persistence blocks saving SSRF custom SMTP on MailSenderAccount.
        try {
            MailSenderAccount::create([
                'name' => 'SSRF Probe Sender',
                'from_name' => 'Probe',
                'from_address' => 'probe@gavreka.test',
                'use_custom_smtp' => true,
                'smtp_host' => '127.0.0.1',
                'smtp_port' => 6379,
            ]);
            $this->fail('Expected SSRF MailSenderAccount to be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('smtp_host', $e->errors());
        }

        // WhatsAppChannel resolveValidatedEndpoint returns structured validation with curl_resolve array.
        $wa = app(WhatsAppChannel::class);
        $blocked = $wa->resolveValidatedEndpoint('http://127.0.0.1:6379/send');
        $this->assertFalse($blocked['valid']);
        $allowedPublicIp = $wa->resolveValidatedEndpoint('https://1.1.1.1:8443/send');
        $this->assertTrue($allowedPublicIp['valid']);
    }

    public function test_sec05_tripay_customer_fee_midtrans_partial_refund_and_duitku_production_status_check(): void
    {
        Mail::fake();
        $fx = $this->makeClientProjectFixture();
        $service = app(ClientPaymentService::class);
        $this->actingAs($fx['admin']);

        // 1. TriPay webhook with customer-borne fee (`total_amount = 2_004_500`, `fee_customer = 4_500`) settles `2_000_000` term.
        $tripay = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_TRIPAY,
            'code' => 'tripay-sec05',
            'name' => ['id' => 'TriPay', 'en' => 'TriPay'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => true,
            'supported_currencies' => ['IDR'],
            'sandbox_merchant_id' => 'T0001',
            'sandbox_client_key' => 'DEV-TRIPAY-API',
            'sandbox_server_key' => 'TRIPAY-PRIV-SEC05',
        ]);
        $termTripay = $service->createTerm($fx['project'], $fx['admin'], ['title' => 'Termin TriPay Fee', 'amount' => 2_000_000]);
        $txTripay = ClientPaymentTransaction::create([
            'client_payment_term_id' => $termTripay->id,
            'payment_gateway_id' => $tripay->id,
            'driver' => PaymentGateway::DRIVER_TRIPAY,
            'initiated_by' => $fx['buyer']->id,
            'order_id' => 'GVR-TP-SEC05-001',
            'mode' => PaymentGateway::MODE_SANDBOX,
            'status' => ClientPaymentTransaction::STATUS_PENDING,
            'amount' => 2_000_000,
            'currency' => 'IDR',
        ]);

        $tripayBody = json_encode([
            'reference' => 'DEV-T0001-99',
            'merchant_ref' => $txTripay->order_id,
            'payment_method_code' => 'BRIVA',
            'total_amount' => 2_004_500,
            'fee_customer' => 4_500,
            'fee_merchant' => 0,
            'amount_received' => 2_000_000,
            'status' => 'PAID',
        ], JSON_THROW_ON_ERROR);
        $tripaySig = hash_hmac('sha256', $tripayBody, 'TRIPAY-PRIV-SEC05');

        $this->call('POST', '/webhooks/payments/'.$tripay->code, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => $tripaySig,
        ], $tripayBody)->assertOk();
        $this->assertTrue($termTripay->fresh()->isPaid());

        // 2. Midtrans `partial_refund` logs warning without marking the entire paid term as refunded.
        $midtrans = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_MIDTRANS,
            'code' => 'midtrans-sec05',
            'name' => ['id' => 'Midtrans', 'en' => 'Midtrans'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => true,
            'supported_currencies' => ['IDR'],
            'sandbox_client_key' => 'SB-Mid-client-sec05',
            'sandbox_server_key' => 'SB-Mid-server-sec05',
        ]);
        $paidStatusId = ClientPaymentStatus::where('code', 'paid')->value('id');
        $termMid = $service->createTerm($fx['project'], $fx['admin'], ['title' => 'Termin Midtrans Partial', 'amount' => 3_000_000]);
        $termMid->update(['payment_status_id' => $paidStatusId, 'paid_at' => now(), 'paid_mode' => ClientPaymentTerm::PAID_MODE_SANDBOX]);
        $txMid = ClientPaymentTransaction::create([
            'client_payment_term_id' => $termMid->id,
            'payment_gateway_id' => $midtrans->id,
            'driver' => PaymentGateway::DRIVER_MIDTRANS,
            'initiated_by' => $fx['buyer']->id,
            'order_id' => 'GVR-MID-SEC05-001',
            'mode' => PaymentGateway::MODE_SANDBOX,
            'status' => ClientPaymentTransaction::STATUS_PAID,
            'amount' => 3_000_000,
            'currency' => 'IDR',
            'paid_at' => now(),
        ]);

        $gross = '3000000.00';
        $midSig = hash('sha512', $txMid->order_id.'200'.$gross.'SB-Mid-server-sec05');
        $this->postJson('/webhooks/payments/'.$midtrans->code, [
            'order_id' => $txMid->order_id,
            'status_code' => '200',
            'gross_amount' => $gross,
            'refund_amount' => '50000.00',
            'signature_key' => $midSig,
            'transaction_status' => 'partial_refund',
            'currency' => 'IDR',
        ])->assertOk();

        $this->assertTrue($termMid->fresh()->isPaid());
        $this->assertFalse($termMid->fresh()->isRefunded());

        // 3. Duitku Production mode requires active server-to-server `transactionStatus` confirmation.
        $duitkuProd = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_DUITKU,
            'code' => 'duitku-prod-sec05',
            'name' => ['id' => 'Duitku Live', 'en' => 'Duitku Live'],
            'mode' => PaymentGateway::MODE_PRODUCTION,
            'is_active' => true,
            'supported_currencies' => ['IDR'],
            'production_merchant_id' => 'D7777',
            'production_server_key' => 'DUITKU-PROD-KEY-SEC05',
        ]);
        $termDuitku = $service->createTerm($fx['project'], $fx['admin'], ['title' => 'Termin Duitku Live', 'amount' => 1_500_000]);
        $txDuitku = ClientPaymentTransaction::create([
            'client_payment_term_id' => $termDuitku->id,
            'payment_gateway_id' => $duitkuProd->id,
            'driver' => PaymentGateway::DRIVER_DUITKU,
            'initiated_by' => $fx['buyer']->id,
            'order_id' => 'GVR-DK-PROD-001',
            'mode' => PaymentGateway::MODE_PRODUCTION,
            'status' => ClientPaymentTransaction::STATUS_PENDING,
            'amount' => 1_500_000,
            'currency' => 'IDR',
        ]);

        $duitkuSig = md5('D7777'.'1500000'.$txDuitku->order_id.'DUITKU-PROD-KEY-SEC05');

        // When upstream Duitku status API reports unpaid/mismatch, callback is rejected (401).
        Http::fake([
            DuitkuDriver::PRODUCTION_STATUS_URL => Http::sequence()
                ->push(['statusCode' => '01', 'statusMessage' => 'PROCESS', 'amount' => '1500000'], 200)
                ->push(['statusCode' => '00', 'statusMessage' => 'SUCCESS', 'amount' => '1500000'], 200),
        ]);

        $this->post('/webhooks/payments/'.$duitkuProd->code, [
            'merchantCode' => 'D7777',
            'amount' => '1500000',
            'merchantOrderId' => $txDuitku->order_id,
            'resultCode' => '00',
            'signature' => $duitkuSig,
        ])->assertStatus(401);
        $this->assertFalse($termDuitku->fresh()->isPaid());

        // When upstream Duitku status API confirms 00 + exact amount, settlement succeeds.
        $this->post('/webhooks/payments/'.$duitkuProd->code, [
            'merchantCode' => 'D7777',
            'amount' => '1500000',
            'merchantOrderId' => $txDuitku->order_id,
            'resultCode' => '00',
            'signature' => $duitkuSig,
        ])->assertOk();
        $this->assertTrue($termDuitku->fresh()->isPaid());
    }

    public function test_sec06_password_complexity_enforced_across_recovery_user_crud_and_create_owner(): void
    {
        $owner = $this->makeUser('Owner');
        $codes = app(AccountRecoveryCodes::class)->generate($owner);

        // 1. RecoverAccount rejects 12-letter password without numbers.
        Livewire::test(RecoverAccount::class)
            ->fillForm([
                'email' => $owner->email,
                'recovery_code' => $codes[0],
                'password' => 'lettersonlypassword',
                'passwordConfirmation' => 'lettersonlypassword',
            ])
            ->call('recover')
            ->assertHasFormErrors(['password']);

        // 2. UserResource Create rejects 12-letter password without numbers.
        $editorRoleId = Role::where('name', 'Editor')->value('id');
        $this->actingAs($owner);
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Weak Pass Staff',
                'email' => 'weakpass@example.test',
                'password' => 'lettersonlypassword',
                'locale' => 'id',
                'roles' => [$editorRoleId],
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['password']);

        // 3. CreateOwner CLI rejects 12-letter password without numbers, accepts strong alphanumeric password.
        $this->artisan('gavreka:create-owner', ['--name' => 'Weak Owner', '--email' => 'weak-owner@example.test'])
            ->expectsQuestion('Password (minimum 12 characters)', 'lettersonlypassword')
            ->assertFailed();

        $this->artisan('gavreka:create-owner', ['--name' => 'Strong Owner', '--email' => 'strong-owner@example.test'])
            ->expectsQuestion('Password (minimum 12 characters)', 'StrongOwner2026!')
            ->assertSuccessful();
    }

    public function test_sec07_and_sec08_session_encryption_subdomain_check_and_public_image_sanitizer(): void
    {
        // SEC-07: Default session encryption fallback is true and OperationalHealth flags unencrypted sessions or wildcard cookies across subdomains.
        $this->assertStringContainsString("'encrypt' => env('SESSION_ENCRYPT', true)", (string) file_get_contents(config_path('session.php')));

        config(['session.encrypt' => false]);
        $this->assertSame('warn', app(OperationalHealth::class)->report()['checks']['session_security']['status']);

        config(['session.encrypt' => true, 'session.domain' => null]);
        $healthDefault = app(OperationalHealth::class)->report();
        $this->assertSame('ok', $healthDefault['checks']['session_security']['status']);

        config([
            'gavreka.domains.admin' => 'admin.gavreka.id',
            'gavreka.domains.client' => 'client.gavreka.id',
            'session.domain' => '.gavreka.id',
        ]);
        $healthShared = app(OperationalHealth::class)->report();
        $this->assertSame('warn', $healthShared['checks']['session_security']['status']);
        $this->assertFalse($healthShared['checks']['session_security']['details']['host_only_cookie']);

        // SEC-08: PublicImageSanitizer strips trailing polyglot markers, downscales oversized dimensions, and rejects disguised SVG/PHP.
        Storage::fake('public');

        $rawJpg = UploadedFile::fake()->image('camera.jpg', 1200, 800);
        // Append fake metadata / trailing PHP polyglot bytes after JPEG EOI marker.
        $dirtyBytes = file_get_contents($rawJpg->getRealPath())."GPSLatitude=Jakarta<?php system('id'); ?>";
        $dirtyUpload = UploadedFile::fake()->createWithContent('camera.php.jpg', $dirtyBytes);

        $storedPath = PublicImageSanitizer::store($dirtyUpload, 'images', 'public', 600);
        $this->assertMatchesRegularExpression('#^images/[0-9a-f-]+\.jpg$#', $storedPath);
        $cleanSavedBytes = Storage::disk('public')->get($storedPath);
        $this->assertNotNull($cleanSavedBytes);
        $this->assertStringNotContainsString('<?php', $cleanSavedBytes);
        $this->assertStringNotContainsString('GPSLatitude', $cleanSavedBytes);

        $dims = getimagesizefromstring($cleanSavedBytes);
        $this->assertIsArray($dims);
        $this->assertSame(600, $dims[0]);
        $this->assertSame(400, $dims[1]);

        // Spoofed SVG renamed to .png is rejected cleanly.
        $spoofedSvg = UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->expectException(ValidationException::class);
        PublicImageSanitizer::store($spoofedSvg, 'images', 'public');
    }
}
