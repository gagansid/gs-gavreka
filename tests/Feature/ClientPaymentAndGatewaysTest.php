<?php

namespace Tests\Feature;

use App\Filament\Client\Pages\ClientDashboard;
use App\Filament\Client\Resources\ClientPaymentResource\Pages\ListClientPayments;
use App\Filament\Client\Resources\ClientProjectResource\Pages\ViewClientProject;
use App\Filament\Resources\ClientPaymentTermHandlers\ListRecords as ListAdminPaymentTerms;
use App\Filament\Resources\ClientProjectHandlers\ViewRecord as ViewAdminClientProject;
use App\Filament\Resources\PaymentGatewayHandlers\CreateRecord as CreatePaymentGateway;
use App\Filament\Resources\PaymentGatewayHandlers\EditRecord as EditPaymentGateway;
use App\Models\Activity;
use App\Models\BuyerProfile;
use App\Models\ClientAttachment;
use App\Models\ClientPaymentSubmission;
use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\ClientPaymentWebhookLog;
use App\Models\ClientProject;
use App\Models\ClientProjectBuyer;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\ClientAttachmentService;
use App\Services\ClientPaymentService;
use App\Services\ClientProjectWorkflow;
use App\Services\LocalBackup;
use App\Services\Payments\PaymentGatewayRegistry;
use App\Services\Retention;
use App\Services\UserReferences;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ClientPaymentAndGatewaysTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // No RefreshDatabase transaction wrapper so SQLite VACUUM INTO LocalBackup tests can run cleanly on :memory:.
        $this->artisan('migrate', ['--force' => true]);
        $this->seed();
        $this->withoutVite();
        Storage::fake(ClientAttachmentService::DISK);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function makeUser(string $role, array $overrides = []): User
    {
        $user = User::factory()->create($overrides);
        $user->assignRole($role);

        return $user;
    }

    /** @return array{project: ClientProject, admin: User, finance: User, lead: User, dev: User, buyer: User, otherBuyer: User} */
    private function makeProjectFixture(int $totalAmount = 10000000): array
    {
        $admin = $this->makeUser('Admin', ['name' => 'Admin Gavreka']);
        $finance = $this->makeUser('Finance / Billing', ['name' => 'Finance Staff']);
        $lead = $this->makeUser('Account / Lead PIC', ['name' => 'Lead PIC']);
        $dev = $this->makeUser('Project Developer', ['name' => 'Dev Backend']);
        $buyer = $this->makeUser('Buyer', ['name' => 'Buyer Utama', 'email' => 'buyer.main@example.com']);
        $otherBuyer = $this->makeUser('Buyer', ['name' => 'Buyer Lain', 'email' => 'buyer.other@example.com']);

        $buyerProfile = BuyerProfile::create([
            'user_id' => $buyer->id,
            'company_name' => 'PT Nusantara Digital',
            'billing_address' => 'Jl. Sudirman No. 10, Jakarta',
            'tax_id' => '01.234.567.8-901.000',
        ]);
        $buyerProfile->handlers()->sync([$lead->id => ['is_primary' => true]]);

        BuyerProfile::create([
            'user_id' => $otherBuyer->id,
            'company_name' => 'PT Klien Lain',
        ]);

        $this->actingAs($admin);

        $project = ClientProject::create([
            'buyer_profile_id' => $buyerProfile->id,
            'title' => 'Aplikasi ERP Klien',
            'summary' => 'Sistem ERP manajemen pesanan dan inventori.',
            'currency' => 'IDR',
            'initial_amount' => $totalAmount,
            'active_total_amount' => $totalAmount,
        ]);

        $workflow = app(ClientProjectWorkflow::class);
        $workflow->syncAssignees($project, [
            ['user_id' => $lead->id, 'is_primary' => true, 'project_role_label' => 'Lead'],
            ['user_id' => $dev->id, 'is_primary' => false, 'project_role_label' => 'Backend'],
        ], $admin);

        ClientProjectBuyer::create([
            'client_project_id' => $project->id,
            'user_id' => $buyer->id,
            'is_primary_buyer' => true,
            'invited_by' => $admin->id,
            'accepted_at' => now('UTC'),
        ]);

        $project = $workflow->transition($project, 'estimation', $admin);
        $project = $workflow->approveEstimation($project, $buyer);

        return compact('project', 'admin', 'finance', 'lead', 'dev', 'buyer', 'otherBuyer');
    }

    private function fakePng(string $name = 'bukti-transfer.png'): UploadedFile
    {
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true,
        );

        return UploadedFile::fake()->createWithContent($name, (string) $png);
    }

    public function test_multiple_payment_gateways_crud_permissions_and_production_completeness_guard(): void
    {
        $owner = $this->makeUser('Owner');
        $dev = $this->makeUser('Project Developer');
        $finance = $this->makeUser('Finance / Billing');

        // Without settings.payment.update -> 403 Forbidden.
        $this->actingAs($dev)->get('/admin/payment-gateways')->assertForbidden();
        $this->actingAs($finance)->get('/admin/payment-gateways')->assertForbidden();

        // Owner/Admin with settings.payment.update can create & activate > 1 gateway simultaneously.
        $this->actingAs($owner);
        $this->get('/admin/payment-gateways')->assertOk();

        // 1) Midtrans Sandbox (active)
        Livewire::test(CreatePaymentGateway::class)
            ->fillForm([
                'driver' => PaymentGateway::DRIVER_MIDTRANS,
                'code' => 'midtrans-sb',
                'name' => ['id' => 'Midtrans Sandbox', 'en' => 'Midtrans Sandbox'],
                'mode' => PaymentGateway::MODE_SANDBOX,
                'is_active' => true,
                'is_default' => true,
                'sort_order' => 1,
                'supported_currencies' => ['IDR'],
                'enabled_channels' => ['qris', 'va'],
                'sandbox_merchant_id' => 'G123456789',
                'sandbox_client_key' => 'SB-Mid-client-TEST123',
                'sandbox_server_key' => 'SB-Mid-server-SECRET123',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        // 2) Xendit Production (active)
        Livewire::test(CreatePaymentGateway::class)
            ->fillForm([
                'driver' => PaymentGateway::DRIVER_XENDIT,
                'code' => 'xendit-live',
                'name' => ['id' => 'Xendit Virtual Account', 'en' => 'Xendit Virtual Account'],
                'mode' => PaymentGateway::MODE_PRODUCTION,
                'is_active' => true,
                'is_default' => false,
                'sort_order' => 2,
                'supported_currencies' => ['IDR', 'USD'],
                'enabled_channels' => ['va', 'qris'],
                'production_client_key' => 'xnd_public_production_AAA',
                'production_server_key' => 'xnd_production_SECRET999',
                'production_webhook_secret' => 'whsec_xendit_LIVE_TOKEN',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        // 3) Manual Transfer BCA Production (active)
        Livewire::test(CreatePaymentGateway::class)
            ->fillForm([
                'driver' => PaymentGateway::DRIVER_MANUAL,
                'code' => 'bank-bca',
                'name' => ['id' => 'Transfer Bank BCA', 'en' => 'BCA Bank Transfer'],
                'mode' => PaymentGateway::MODE_PRODUCTION,
                'is_active' => true,
                'is_default' => false,
                'sort_order' => 3,
                'supported_currencies' => ['IDR'],
                'enabled_channels' => ['bank_transfer'],
                'production_extra_config' => [
                    'bank_name' => 'BCA',
                    'account_number' => '8880123456',
                    'account_holder' => 'PT Gavreka Teknologi',
                    'instructions_id' => 'Cantumkan nomor invoice pada berita transfer.',
                    'instructions_en' => 'Include invoice number in transfer note.',
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(3, PaymentGateway::query()->active()->count());

        // Activating Production mode when production_server_key is empty MUST be rejected by server guard.
        try {
            PaymentGateway::create([
                'driver' => PaymentGateway::DRIVER_MIDTRANS,
                'code' => 'midtrans-incomplete-prod',
                'name' => ['id' => 'Midtrans Live Broken', 'en' => 'Midtrans Live Broken'],
                'mode' => PaymentGateway::MODE_PRODUCTION,
                'is_active' => true,
                'supported_currencies' => ['IDR'],
                'production_client_key' => 'Mid-client-only',
                'production_server_key' => null,
            ]);
            $this->fail('Expected ValidationException when activating Production without production_server_key.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('production_server_key', $e->errors());
        }
    }

    public function test_gateway_secrets_are_encrypted_redacted_in_audit_not_hydrated_in_form_and_verified_by_local_backup(): void
    {
        $owner = $this->makeUser('Owner');
        $this->actingAs($owner);

        $gateway = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_XENDIT,
            'code' => 'xendit-sec-check',
            'name' => ['id' => 'Xendit Sec', 'en' => 'Xendit Sec'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => true,
            'supported_currencies' => ['IDR'],
            'sandbox_client_key' => 'xnd_public_dev_PLAINTEXT',
            'sandbox_server_key' => 'xnd_development_TOPSECRET_SB',
            'sandbox_webhook_secret' => 'xnd_whsec_TOPSECRET_SB',
            'production_server_key' => 'xnd_production_TOPSECRET_LIVE',
            'production_webhook_secret' => 'xnd_whsec_TOPSECRET_LIVE',
        ]);

        // 1) Raw DB stores ciphertext, NOT plaintext secrets.
        $raw = DB::table('payment_gateways')->where('id', $gateway->id)->first();
        $this->assertNotSame('xnd_development_TOPSECRET_SB', $raw->sandbox_server_key);
        $this->assertNotSame('xnd_whsec_TOPSECRET_SB', $raw->sandbox_webhook_secret);
        $this->assertNotSame('xnd_production_TOPSECRET_LIVE', $raw->production_server_key);
        $this->assertNotSame('xnd_whsec_TOPSECRET_LIVE', $raw->production_webhook_secret);
        $this->assertStringNotContainsString('TOPSECRET', (string) $raw->sandbox_server_key);
        $this->assertStringNotContainsString('TOPSECRET', (string) $raw->production_server_key);

        // Decrypted via Eloquent casts cleanly.
        $fresh = $gateway->fresh();
        $this->assertSame('xnd_development_TOPSECRET_SB', $fresh->sandbox_server_key);
        $this->assertSame('xnd_production_TOPSECRET_LIVE', $fresh->production_server_key);

        // 2) AuditObserver redacts every key/secret column to [REDACTED] with zero secret leakage.
        $log = Activity::query()->where('subject_id', $gateway->id)->where('event', 'created')->firstOrFail();
        $attrs = $log->properties['attributes'];
        foreach ([
            'sandbox_client_key', 'sandbox_server_key', 'sandbox_webhook_secret',
            'production_server_key', 'production_webhook_secret',
        ] as $col) {
            $this->assertSame('[REDACTED]', $attrs[$col], "{$col} must be redacted in audit log.");
        }
        $logJson = $log->toJson();
        $this->assertStringNotContainsString('TOPSECRET', $logJson);
        $this->assertStringNotContainsString('xnd_public_dev_PLAINTEXT', $logJson);

        // 3) Edit form NEVER hydrates raw secrets into Livewire state and preserves stored secrets when left blank.
        $component = Livewire::test(EditPaymentGateway::class, ['record' => $gateway->id])
            ->assertSet('data.sandbox_server_key', null)
            ->assertSet('data.sandbox_webhook_secret', null)
            ->assertSet('data.production_server_key', null)
            ->assertSet('data.production_webhook_secret', null)
            ->assertDontSee('xnd_development_TOPSECRET_SB')
            ->assertDontSee('xnd_production_TOPSECRET_LIVE');

        $component
            ->fillForm(['name' => ['id' => 'Xendit Sec Updated', 'en' => 'Xendit Sec Updated']])
            ->call('save')
            ->assertHasNoFormErrors();

        $afterSave = $gateway->fresh();
        $this->assertSame('Xendit Sec Updated', $afterSave->name['id']);
        $this->assertSame('xnd_development_TOPSECRET_SB', $afterSave->sandbox_server_key);
        $this->assertSame('xnd_production_TOPSECRET_LIVE', $afterSave->production_server_key);

        // 4) LocalBackup::create() & verify() decrypt and verify payment_gateways encrypted columns.
        $originalStorage = storage_path();
        $originalPublicRoot = config('filesystems.disks.public.root');
        $originalPrivateRoot = config('filesystems.disks.client_private.root');
        $temp = sys_get_temp_dir().'/gavreka-pg-backup-'.bin2hex(random_bytes(8));
        mkdir($temp.'/media', 0700, true);
        mkdir($temp.'/client-private', 0700, true);

        try {
            $this->app->useStoragePath($temp);
            config([
                'filesystems.disks.public.root' => $temp.'/media',
                'filesystems.disks.client_private.root' => $temp.'/client-private',
            ]);

            $backup = app(LocalBackup::class);
            $dir = $backup->create();
            $verification = $backup->verify($dir);
            $this->assertGreaterThanOrEqual(4, $verification['encrypted_values_checked']);
        } finally {
            $this->app->useStoragePath($originalStorage);
            config([
                'filesystems.disks.public.root' => $originalPublicRoot,
                'filesystems.disks.client_private.root' => $originalPrivateRoot,
            ]);
            File::deleteDirectory($temp);
        }
    }

    public function test_setup_guides_for_all_providers_are_bilingual_and_test_connection_distinguishes_sandbox_vs_production(): void
    {
        $registry = app(PaymentGatewayRegistry::class);

        foreach (PaymentGateway::DRIVERS as $driverCode) {
            $driver = $registry->driver($driverCode);
            foreach (['id', 'en'] as $locale) {
                $guide = $driver->setupGuide(
                    $locale,
                    'https://client.gavreka.id/webhooks/payments/sample-gw',
                    'https://client.gavreka.id/payments/return/{transaction}',
                );

                $this->assertNotEmpty($guide['title']);
                $this->assertNotEmpty($guide['summary']);
                $this->assertNotEmpty($guide['prerequisites']);
                $this->assertNotEmpty($guide['sandbox_steps']);
                $this->assertNotEmpty($guide['production_steps']);
                $this->assertNotEmpty($guide['field_mapping']);
                $this->assertNotEmpty($guide['webhook_instructions']);
                $this->assertNotEmpty($guide['simulation_steps']);
                $this->assertNotEmpty($guide['go_live_checklist']);

                if ($driverCode !== PaymentGateway::DRIVER_MANUAL) {
                    $this->assertStringContainsString(
                        'https://client.gavreka.id/webhooks/payments/sample-gw',
                        implode(' ', $guide['webhook_instructions']),
                    );
                }
            }
        }

        // Dynamic setup guide in Filament CreatePaymentGateway switches when Select Provider changes.
        $owner = $this->makeUser('Owner');
        $this->actingAs($owner);
        app()->setLocale('id');

        Livewire::test(CreatePaymentGateway::class)
            ->assertSee('Panduan Cara Setting Midtrans')
            ->set('data.driver', PaymentGateway::DRIVER_XENDIT)
            ->assertSee('Panduan Cara Setting Xendit')
            ->set('data.driver', PaymentGateway::DRIVER_TRIPAY)
            ->assertSee('Panduan Cara Setting Tripay')
            ->set('data.driver', PaymentGateway::DRIVER_DUITKU)
            ->assertSee('Panduan Cara Setting Duitku')
            ->set('data.driver', PaymentGateway::DRIVER_MANUAL)
            ->assertSee('Panduan Cara Setting Transfer Bank Manual');

        // testConnection with Http::fake() distinguishes Sandbox vs Production endpoints & auth keys.
        Http::fake([
            'https://api.sandbox.midtrans.com/*' => Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 404),
            'https://api.midtrans.com/*' => Http::response(['status_code' => '401', 'status_message' => 'Access denied'], 401),
            'https://api.xendit.co/balance' => Http::response(['balance' => 100000], 200),
            'https://tripay.co.id/api-sandbox/merchant/payment-channel' => Http::response(['success' => true, 'data' => []], 200),
            'https://sandbox.duitku.com/webapi/api/merchant/paymentmethod/getpaymentmethod' => Http::response(['responseCode' => '00', 'paymentFee' => []], 200),
        ]);

        $service = app(ClientPaymentService::class);

        $midtrans = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_MIDTRANS,
            'code' => 'midtrans-conn-test',
            'name' => ['id' => 'Midtrans', 'en' => 'Midtrans'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => false,
            'sandbox_client_key' => 'SB-c',
            'sandbox_server_key' => 'SB-s-valid',
            'production_client_key' => 'Prod-c',
            'production_server_key' => 'Prod-s-bad',
        ]);

        $sbRes = $service->testGatewayConnection($midtrans, PaymentGateway::MODE_SANDBOX, $owner);
        $this->assertTrue($sbRes['ok']);
        $this->assertSame('sandbox', $midtrans->fresh()->last_test_mode);
        $this->assertSame('ok', $midtrans->fresh()->last_test_status);

        $prodRes = $service->testGatewayConnection($midtrans, PaymentGateway::MODE_PRODUCTION, $owner);
        $this->assertFalse($prodRes['ok']);
        $this->assertSame('production', $midtrans->fresh()->last_test_mode);
        $this->assertSame('failed', $midtrans->fresh()->last_test_status);

        $xendit = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_XENDIT,
            'code' => 'xendit-conn-test',
            'name' => ['id' => 'Xendit', 'en' => 'Xendit'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => false,
            'sandbox_server_key' => 'xnd_development_ok',
            'sandbox_webhook_secret' => 'tok_ok',
        ]);
        $this->assertTrue($service->testGatewayConnection($xendit, PaymentGateway::MODE_SANDBOX, $owner)['ok']);

        $tripay = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_TRIPAY,
            'code' => 'tripay-conn-test',
            'name' => ['id' => 'Tripay', 'en' => 'Tripay'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => false,
            'sandbox_merchant_id' => 'T1234',
            'sandbox_client_key' => 'DEV-APIKEY',
            'sandbox_server_key' => 'DEV-PRIVKEY',
        ]);
        $this->assertTrue($service->testGatewayConnection($tripay, PaymentGateway::MODE_SANDBOX, $owner)['ok']);

        $duitku = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_DUITKU,
            'code' => 'duitku-conn-test',
            'name' => ['id' => 'Duitku', 'en' => 'Duitku'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => false,
            'sandbox_merchant_id' => 'DS1234',
            'sandbox_server_key' => 'DK-APIKEY',
        ]);
        $this->assertTrue($service->testGatewayConnection($duitku, PaymentGateway::MODE_SANDBOX, $owner)['ok']);
    }

    public function test_installment_terms_enforce_project_value_cap_and_lock_paid_terms(): void
    {
        $fx = $this->makeProjectFixture(10000000);
        $service = app(ClientPaymentService::class);

        $dp = $service->createTerm($fx['project'], $fx['admin'], [
            'title' => 'DP 30%',
            'percentage' => 30,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        $this->assertSame(3000000, $dp->amount);
        $this->assertStringStartsWith('INV/GVR/', $dp->invoice_number);

        $t1 = $service->createTerm($fx['project'], $fx['admin'], [
            'title' => 'Termin 1 (40%)',
            'percentage' => 40,
        ]);
        $this->assertSame(4000000, $t1->amount);

        // Exceeding active_total_amount (3M + 4M + 4M = 11M > 10M) MUST be rejected.
        try {
            $service->createTerm($fx['project'], $fx['admin'], [
                'title' => 'Termin Lebih',
                'amount' => 4000000,
            ]);
            $this->fail('Expected ValidationException when terms exceed active_total_amount.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        // Exact remaining balance (3M) succeeds -> total = 10M.
        $final = $service->createTerm($fx['project'], $fx['admin'], [
            'title' => 'Pelunasan 30%',
            'amount' => 3000000,
        ]);
        $this->assertSame(3000000, $final->amount);

        // Settle DP via manual submission & verification -> paid term is locked from edit/delete/forceDelete.
        $sub = $service->submitManualProof($dp, $fx['buyer'], [
            'transfer_amount' => 3000000,
            'transfer_date' => now()->toDateString(),
            'sender_bank_name' => 'BCA',
            'sender_account_name' => 'Buyer Utama',
        ], [$this->fakePng()]);
        $dp = $service->verifyManualProof($sub, $fx['finance']);
        $this->assertTrue($dp->isPaid());

        try {
            $dp->update(['amount' => 9999999]);
            $this->fail('Paid term must reject direct amount modification.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        try {
            $dp->delete();
            $this->fail('Paid term must reject soft delete.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('term', $e->errors());
        }

        try {
            $dp->forceDelete();
            $this->fail('Paid term must reject forceDelete.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('term', $e->errors());
        }
    }

    public function test_multi_gateway_checkout_return_url_does_not_settle_and_webhook_anti_spoofing_and_idempotency(): void
    {
        $fx = $this->makeProjectFixture(20000000);
        $service = app(ClientPaymentService::class);
        $this->actingAs($fx['admin']);

        $midtrans = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_MIDTRANS,
            'code' => 'midtrans-checkout',
            'name' => ['id' => 'Midtrans Snap', 'en' => 'Midtrans Snap'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => true,
            'supported_currencies' => ['IDR'],
            'sandbox_client_key' => 'SB-Mid-client-1',
            'sandbox_server_key' => 'SB-Mid-server-KEY1',
            'production_client_key' => 'Mid-client-LIVE1',
            'production_server_key' => 'Mid-server-LIVEKEY1',
        ]);

        $xendit = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_XENDIT,
            'code' => 'xendit-checkout',
            'name' => ['id' => 'Xendit Invoice', 'en' => 'Xendit Invoice'],
            'mode' => PaymentGateway::MODE_PRODUCTION,
            'is_active' => true,
            'supported_currencies' => ['IDR'],
            'sandbox_server_key' => 'xnd_development_SANDBOX_KEY',
            'sandbox_webhook_secret' => 'xnd_cb_SANDBOX_TOKEN',
            'production_server_key' => 'xnd_production_LIVE_KEY',
            'production_webhook_secret' => 'xnd_cb_LIVE_TOKEN',
        ]);

        $term1 = $service->createTerm($fx['project'], $fx['admin'], ['title' => 'DP 50% (Sandbox Test)', 'amount' => 10000000]);
        $term2 = $service->createTerm($fx['project'], $fx['admin'], ['title' => 'Pelunasan 50% (Production)', 'amount' => 10000000]);

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-sb-123',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-sb-123',
            ], 201),
            'https://api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv_xendit_live_001',
                'invoice_url' => 'https://checkout.xendit.co/web/inv_xendit_live_001',
                'status' => 'PENDING',
                'expiry_date' => now('UTC')->addDay()->toIso8601String(),
            ], 200),
        ]);

        // Buyer initiates checkout on Midtrans (Sandbox) & Xendit (Production).
        $midCheckout = $service->initiateGatewayCheckout($term1, $midtrans, $fx['buyer']);
        /** @var ClientPaymentTransaction $midTx */
        $midTx = $midCheckout['transaction'];
        $this->assertSame('sandbox', $midTx->mode);
        $this->assertStringContainsString('sandbox.midtrans.com', (string) $midTx->checkout_url);

        $xenCheckout = $service->initiateGatewayCheckout($term2, $xendit, $fx['buyer']);
        /** @var ClientPaymentTransaction $xenTx */
        $xenTx = $xenCheckout['transaction'];
        $this->assertSame('production', $xenTx->mode);
        $this->assertStringContainsString('checkout.xendit.co', (string) $xenTx->checkout_url);

        // Return URL browser redirect with spoofed query params MUST NOT mark term as paid.
        $this->actingAs($fx['buyer'])
            ->get('/payments/return/'.$midTx->id.'?transaction_status=settlement&status_code=200')
            ->assertOk()
            ->assertSee($midTx->order_id);
        $this->assertFalse($term1->fresh()->isPaid());
        $this->assertSame('pending', $midTx->fresh()->status);

        // Unauthorized other buyer accessing return URL gets 404.
        $this->actingAs($fx['otherBuyer'])
            ->get('/payments/return/'.$midTx->id)
            ->assertNotFound();

        // 1) Invalid Midtrans signature -> 401 + logged in client_payment_webhook_logs.
        $this->postJson('/webhooks/payments/'.$midtrans->code, [
            'order_id' => $midTx->order_id,
            'status_code' => '200',
            'gross_amount' => '10000000.00',
            'transaction_status' => 'settlement',
            'signature_key' => 'forged-invalid-signature',
        ])->assertStatus(401);

        $badLog = ClientPaymentWebhookLog::query()->where('external_order_id', $midTx->order_id)->latest('received_at')->firstOrFail();
        $this->assertFalse($badLog->signature_valid);
        $this->assertSame(ClientPaymentWebhookLog::STATUS_REJECTED_SIGNATURE, $badLog->processing_status);
        $this->assertSame('[REDACTED]', $badLog->sanitized_payload['signature_key']);

        // 2) Valid signature but mismatched amount -> 422 rejected_mismatch.
        $wrongAmount = '5000000.00';
        $sigWrongAmount = hash('sha512', $midTx->order_id.'200'.$wrongAmount.'SB-Mid-server-KEY1');
        $this->postJson('/webhooks/payments/'.$midtrans->code, [
            'order_id' => $midTx->order_id,
            'status_code' => '200',
            'gross_amount' => $wrongAmount,
            'transaction_status' => 'settlement',
            'signature_key' => $sigWrongAmount,
        ])->assertStatus(422);
        $this->assertFalse($term1->fresh()->isPaid());

        // 3) Cross-mode attack: Sandbox callback token targeting Production Xendit tx -> 422 rejected_mismatch!
        $this->withHeaders(['x-callback-token' => 'xnd_cb_SANDBOX_TOKEN'])
            ->postJson('/webhooks/payments/'.$xendit->code, [
                'id' => 'inv_xendit_live_001',
                'external_id' => $xenTx->order_id,
                'status' => 'PAID',
                'amount' => 10000000,
                'currency' => 'IDR',
            ])->assertStatus(422);
        $this->assertFalse($term2->fresh()->isPaid());
        $this->assertDatabaseHas('client_payment_webhook_logs', [
            'external_order_id' => $xenTx->order_id,
            'processing_status' => ClientPaymentWebhookLog::STATUS_REJECTED_MISMATCH,
        ]);

        // 4) Valid Midtrans Sandbox webhook -> settles term1 with paid_mode='sandbox' & SB receipt.
        $gross = '10000000.00';
        $validMidSig = hash('sha512', $midTx->order_id.'200'.$gross.'SB-Mid-server-KEY1');
        $midPayload = [
            'order_id' => $midTx->order_id,
            'status_code' => '200',
            'gross_amount' => $gross,
            'transaction_status' => 'settlement',
            'payment_type' => 'qris',
            'transaction_id' => 'mid-tx-001',
            'signature_key' => $validMidSig,
        ];
        $this->postJson('/webhooks/payments/'.$midtrans->code, $midPayload)->assertOk();

        $term1Fresh = $term1->fresh();
        $this->assertTrue($term1Fresh->isPaid());
        $this->assertSame('sandbox', $term1Fresh->paid_mode);
        $this->assertStringContainsString('SB-', (string) $term1Fresh->receipt_number);
        $firstReceipt = $term1Fresh->receipt_number;

        // Idempotency: duplicate Midtrans webhook returns 200 ignored_duplicate without changing receipt.
        $this->postJson('/webhooks/payments/'.$midtrans->code, $midPayload)
            ->assertOk()
            ->assertJson(['status' => ClientPaymentWebhookLog::STATUS_IGNORED_DUPLICATE]);
        $this->assertSame($firstReceipt, $term1->fresh()->receipt_number);

        // 5) Valid Xendit Production webhook -> settles term2 with paid_mode='production' & Live receipt.
        $xenPayload = [
            'id' => 'inv_xendit_live_001',
            'external_id' => $xenTx->order_id,
            'status' => 'PAID',
            'amount' => 10000000,
            'currency' => 'IDR',
            'payment_channel' => 'BCA',
        ];
        $this->withHeaders(['x-callback-token' => 'xnd_cb_LIVE_TOKEN'])
            ->postJson('/webhooks/payments/'.$xendit->code, $xenPayload)
            ->assertOk();

        $term2Fresh = $term2->fresh();
        $this->assertTrue($term2Fresh->isPaid());
        $this->assertSame('production', $term2Fresh->paid_mode);
        $this->assertNotNull($term2Fresh->receipt_number);
        $this->assertStringNotContainsString('SB-', (string) $term2Fresh->receipt_number);

        // Idempotency on duplicate Xendit webhook.
        $this->withHeaders(['x-callback-token' => 'xnd_cb_LIVE_TOKEN'])
            ->postJson('/webhooks/payments/'.$xendit->code, $xenPayload)
            ->assertOk()
            ->assertJson(['status' => ClientPaymentWebhookLog::STATUS_IGNORED_DUPLICATE]);

        // Sandbox transaction is strictly separated from Production revenue in project paymentSummary.
        $summary = $fx['project']->fresh()->paymentSummary();
        $this->assertSame(10000000, $summary['production_paid_total']);
        $this->assertSame(10000000, $summary['sandbox_paid_total']);

        // Payment gateway referenced by transactions cannot be forceDeleted.
        $midtrans->delete();
        try {
            $midtrans->fresh()->forceDelete();
            $this->fail('Gateway referenced by transactions must block forceDelete.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('gateway', $e->errors());
        }

        // UserReferences detects initiated_by references.
        $this->assertContains('client_payment_transactions', UserReferences::for($fx['buyer']));
    }

    public function test_manual_transfer_flow_rejection_reupload_verification_refund_and_k4_anti_idor(): void
    {
        $fx = $this->makeProjectFixture(15000000);
        $service = app(ClientPaymentService::class);
        $this->actingAs($fx['admin']);

        $bca = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_MANUAL,
            'code' => 'manual-bca-flow',
            'name' => ['id' => 'Transfer BCA', 'en' => 'BCA Bank Transfer'],
            'mode' => PaymentGateway::MODE_PRODUCTION,
            'is_active' => true,
            'supported_currencies' => ['IDR'],
            'production_extra_config' => [
                'bank_name' => 'BCA',
                'account_number' => '1122334455',
                'account_holder' => 'PT Gavreka',
                'instructions_id' => 'Transfer sesuai nominal.',
                'instructions_en' => 'Transfer exact amount.',
            ],
        ]);

        $term = $service->createTerm($fx['project'], $fx['admin'], [
            'title' => 'DP Proyek Manual',
            'amount' => 5000000,
            'due_date' => now()->addDays(7)->toDateString(),
        ]);

        // Buyer Dashboard shows openInvoicesCount = 1 and includes payment in actionNeededItems.
        Filament::setCurrentPanel(Filament::getPanel('client'));
        $this->actingAs($fx['buyer']);
        $dashboardData = (new ClientDashboard)->viewData();
        $this->assertSame(1, $dashboardData['openInvoicesCount']);
        $this->assertTrue(collect($dashboardData['actionNeededItems'])->contains(fn (array $item): bool => $item['type'] === 'payment'));

        // Buyer submits first manual proof -> stored on client_private disk.
        $firstSub = $service->submitManualProof($term, $fx['buyer'], [
            'payment_gateway_id' => $bca->id,
            'transfer_amount' => 5000000,
            'transfer_date' => now()->toDateString(),
            'sender_bank_name' => 'BCA',
            'sender_account_name' => 'PT Nusantara Digital',
            'reference_note' => 'Transfer pertama',
        ], [$this->fakePng('bukti-buram.png')]);

        $this->assertSame('pending_verification', $term->fresh()->statusCode());
        /** @var ClientAttachment $proofAtt */
        $proofAtt = $firstSub->attachments()->firstOrFail();
        Storage::disk(ClientAttachmentService::DISK)->assertExists($proofAtt->path);

        // Developer (K4) without client_payments.view:
        // - 403 on /admin/client-payments, invoice, receipt
        // - 404 on payment proof attachment download
        // - cannot see Payments tab in project workspace
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($fx['dev']);
        $this->get('/admin/client-payments')->assertForbidden();
        $this->get('/admin/client-payments/'.$term->id.'/invoice')->assertForbidden();
        $this->get('/admin/client-attachments/'.$proofAtt->id)->assertNotFound();

        Livewire::test(ViewAdminClientProject::class, ['record' => $fx['project']->id])
            ->call('setTab', 'payments')
            ->assertSet('activeTab', 'overview');

        // Reject without reason fails validation.
        try {
            $service->rejectManualProof($firstSub, $fx['finance'], '');
            $this->fail('Rejection reason must be required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('rejection_reason', $e->errors());
        }

        // Finance rejects first proof with reason -> term becomes rejected.
        $rejected = $service->rejectManualProof($firstSub, $fx['finance'], 'Foto struk terlalu buram, mohon unggah ulang.');
        $this->assertSame(ClientPaymentSubmission::STATUS_REJECTED, $rejected->review_status);
        $this->assertSame('rejected', $term->fresh()->statusCode());

        // Buyer re-uploads clear proof -> Finance verifies -> Paid + Receipt issued.
        $secondSub = $service->submitManualProof($term->fresh(), $fx['buyer'], [
            'payment_gateway_id' => $bca->id,
            'transfer_amount' => 5000000,
            'transfer_date' => now()->toDateString(),
            'sender_bank_name' => 'BCA',
            'sender_account_name' => 'PT Nusantara Digital',
            'reference_note' => 'Transfer ulang jelas',
        ], [$this->fakePng('bukti-jelas.png')]);

        $verifiedTerm = $service->verifyManualProof($secondSub, $fx['finance']);
        $this->assertTrue($verifiedTerm->isPaid());
        $this->assertSame('manual', $verifiedTerm->paid_mode);
        $this->assertSame($fx['finance']->id, $verifiedTerm->verified_by);
        $this->assertNotNull($verifiedTerm->receipt_number);

        // Authorized Finance & owning Buyer can download proof; other buyer gets 404.
        $this->actingAs($fx['finance'])->get('/admin/client-attachments/'.$proofAtt->id)->assertOk();
        $this->actingAs($fx['buyer'])->get('/client/attachments/'.$proofAtt->id)->assertOk();
        $this->actingAs($fx['otherBuyer'])->get('/client/attachments/'.$proofAtt->id)->assertNotFound();

        // Printable Invoice & Receipt ID/EN: 200 for owning Buyer & Admin/Finance, 404 for other buyer, 403 for Developer.
        foreach (['id', 'en'] as $lang) {
            $this->actingAs($fx['buyer'])
                ->get('/client/payments/'.$verifiedTerm->id.'/invoice?lang='.$lang)
                ->assertOk()
                ->assertSee($verifiedTerm->invoice_number);

            $this->actingAs($fx['buyer'])
                ->get('/client/payments/'.$verifiedTerm->id.'/receipt?lang='.$lang)
                ->assertOk()
                ->assertSee($verifiedTerm->receipt_number);

            $this->actingAs($fx['finance'])
                ->get('/admin/client-payments/'.$verifiedTerm->id.'/invoice?lang='.$lang)
                ->assertOk()
                ->assertSee($verifiedTerm->invoice_number);

            $this->actingAs($fx['finance'])
                ->get('/admin/client-payments/'.$verifiedTerm->id.'/receipt?lang='.$lang)
                ->assertOk()
                ->assertSee($verifiedTerm->receipt_number);
        }

        // Anti-IDOR on Invoice/Receipt for other buyer -> 404.
        $this->actingAs($fx['otherBuyer'])
            ->get('/client/payments/'.$verifiedTerm->id.'/invoice')
            ->assertNotFound();
        $this->actingAs($fx['otherBuyer'])
            ->get('/client/payments/'.$verifiedTerm->id.'/receipt')
            ->assertNotFound();

        // Developer still 403 on Receipt too.
        $this->actingAs($fx['dev'])
            ->get('/admin/client-payments/'.$verifiedTerm->id.'/receipt')
            ->assertForbidden();

        // Buyer Portal ClientPaymentResource & Admin ClientPaymentTermResource render cleanly.
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($fx['finance']);
        Livewire::test(ListAdminPaymentTerms::class)
            ->assertCanSeeTableRecords([$verifiedTerm]);

        Filament::setCurrentPanel(Filament::getPanel('client'));
        $this->actingAs($fx['buyer']);
        Livewire::test(ListClientPayments::class)
            ->assertCanSeeTableRecords([$verifiedTerm]);
        Livewire::test(ViewClientProject::class, ['record' => $fx['project']->id])
            ->call('setTab', 'payments')
            ->assertSet('activeTab', 'payments')
            ->assertSee($verifiedTerm->invoice_number);

        // Other buyer cannot see this term in Buyer Portal payments table.
        $this->actingAs($fx['otherBuyer']);
        Livewire::test(ListClientPayments::class)
            ->assertCanNotSeeTableRecords([$verifiedTerm]);

        // Finance with client_payments.refund can refund a paid term with required reason.
        $refunded = $service->refundTerm($verifiedTerm, $fx['finance'], 'Kelebihan pembayaran sesuai addendum.');
        $this->assertTrue($refunded->isRefunded());
        $this->assertSame('Kelebihan pembayaran sesuai addendum.', $refunded->refund_reason);

        // Developer cannot call refundTerm (403).
        try {
            $service->refundTerm($refunded, $fx['dev'], 'Unauthorized attempt');
            $this->fail('Developer must be denied refunding.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Retention class includes all new payment models in TRASH_MODELS.
        foreach ([
            ClientPaymentSubmission::class,
            ClientPaymentTransaction::class,
            ClientPaymentTerm::class,
            PaymentGateway::class,
        ] as $modelClass) {
            $this->assertContains($modelClass, Retention::TRASH_MODELS);
        }
    }

    public function test_tripay_and_duitku_webhooks_verify_cryptographic_signatures(): void
    {
        $fx = $this->makeProjectFixture(10000000);
        $service = app(ClientPaymentService::class);
        $this->actingAs($fx['admin']);

        $tripay = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_TRIPAY,
            'code' => 'tripay-sb',
            'name' => ['id' => 'Tripay', 'en' => 'Tripay'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => true,
            'sandbox_merchant_id' => 'T9999',
            'sandbox_client_key' => 'DEV-KEY-1',
            'sandbox_server_key' => 'TRIPAY-PRIVATE-SECRET',
        ]);

        $duitku = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_DUITKU,
            'code' => 'duitku-sb',
            'name' => ['id' => 'Duitku', 'en' => 'Duitku'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => true,
            'sandbox_merchant_id' => 'DS9999',
            'sandbox_server_key' => 'DUITKU-API-SECRET',
        ]);

        $t1 = $service->createTerm($fx['project'], $fx['admin'], ['title' => 'Termin Tripay', 'amount' => 2500000]);
        $t2 = $service->createTerm($fx['project'], $fx['admin'], ['title' => 'Termin Duitku', 'amount' => 2500000]);

        Http::fake([
            'https://tripay.co.id/api-sandbox/transaction/create' => Http::response([
                'success' => true,
                'data' => ['reference' => 'DEV-T9999-001', 'checkout_url' => 'https://tripay.co.id/checkout/DEV-T9999-001', 'expired_time' => now('UTC')->addDay()->timestamp],
            ], 200),
            'https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry' => Http::response([
                'statusCode' => '00',
                'reference' => 'DS-REF-001',
                'paymentUrl' => 'https://sandbox.duitku.com/topup/DS-REF-001',
            ], 200),
        ]);

        /** @var ClientPaymentTransaction $tripayTx */
        $tripayTx = $service->initiateGatewayCheckout($t1, $tripay, $fx['buyer'])['transaction'];
        /** @var ClientPaymentTransaction $duitkuTx */
        $duitkuTx = $service->initiateGatewayCheckout($t2, $duitku, $fx['buyer'])['transaction'];

        // Tripay valid HMAC-SHA256 webhook
        $tripayBody = json_encode([
            'reference' => 'DEV-T9999-001',
            'merchant_ref' => $tripayTx->order_id,
            'payment_method_code' => 'QRIS',
            'total_amount' => 2500000,
            'status' => 'PAID',
        ], JSON_THROW_ON_ERROR);
        $tripaySig = hash_hmac('sha256', $tripayBody, 'TRIPAY-PRIVATE-SECRET');

        $this->call(
            'POST',
            '/webhooks/payments/'.$tripay->code,
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_CALLBACK_SIGNATURE' => $tripaySig,
                'HTTP_X_CALLBACK_EVENT' => 'payment_status',
            ],
            $tripayBody,
        )->assertOk();
        $this->assertTrue($t1->fresh()->isPaid());
        $this->assertSame('sandbox', $t1->fresh()->paid_mode);

        // Duitku valid MD5 webhook
        $duitkuSig = md5('DS9999'.'2500000'.$duitkuTx->order_id.'DUITKU-API-SECRET');
        $this->post('/webhooks/payments/'.$duitku->code, [
            'merchantCode' => 'DS9999',
            'amount' => '2500000',
            'merchantOrderId' => $duitkuTx->order_id,
            'resultCode' => '00',
            'paymentCode' => 'SP',
            'reference' => 'DS-REF-001',
            'signature' => $duitkuSig,
        ])->assertOk();
        $this->assertTrue($t2->fresh()->isPaid());
        $this->assertSame('sandbox', $t2->fresh()->paid_mode);
    }

    public function test_admin_workspace_payments_tab_actions_and_buyer_livewire_pay_now_modal(): void
    {
        $fx = $this->makeProjectFixture(12000000);
        $this->actingAs($fx['admin']);

        $midtrans = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_MIDTRANS,
            'code' => 'midtrans-livewire',
            'name' => ['id' => 'Midtrans Snap', 'en' => 'Midtrans Snap'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => true,
            'is_default' => true,
            'supported_currencies' => ['IDR'],
            'sandbox_client_key' => 'SB-Mid-client-LW',
            'sandbox_server_key' => 'SB-Mid-server-LW',
        ]);

        // Admin creates installment term via Project Workspace Payments tab modal.
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ViewAdminClientProject::class, ['record' => $fx['project']->id])
            ->call('setTab', 'payments')
            ->assertSet('activeTab', 'payments')
            ->callAction('createPaymentTerm', data: [
                'title' => 'DP 25% Livewire',
                'percentage' => 25,
                'amount' => 3000000,
                'due_date' => now()->addDays(10)->toDateString(),
            ])
            ->assertHasNoActionErrors();

        $term = ClientPaymentTerm::query()->where('client_project_id', $fx['project']->id)->firstOrFail();
        $this->assertSame(3000000, $term->amount);

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-tok-lw',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-tok-lw',
            ], 201),
        ]);

        // Buyer opens Pay Now modal inside Project Workspace Payments tab and initiates Midtrans checkout.
        Filament::setCurrentPanel(Filament::getPanel('client'));
        $this->actingAs($fx['buyer']);

        Livewire::test(ViewClientProject::class, ['record' => $fx['project']->id])
            ->call('setTab', 'payments')
            ->callAction(TestAction::make('payNow')->arguments(['term' => $term->id]), data: [
                'payment_gateway_id' => $midtrans->id,
            ])
            ->assertHasNoActionErrors()
            ->assertRedirect('https://app.sandbox.midtrans.com/snap/v4/redirection/snap-tok-lw');

        $this->assertDatabaseHas('client_payment_transactions', [
            'client_payment_term_id' => $term->id,
            'payment_gateway_id' => $midtrans->id,
            'mode' => PaymentGateway::MODE_SANDBOX,
            'status' => ClientPaymentTransaction::STATUS_PENDING,
        ]);

        // Admin reviewProof modal action on ClientPaymentTermResource verifies manual proof.
        $manualGw = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_MANUAL,
            'code' => 'manual-lw',
            'name' => ['id' => 'Bank Mandiri', 'en' => 'Bank Mandiri'],
            'mode' => PaymentGateway::MODE_PRODUCTION,
            'is_active' => true,
            'supported_currencies' => ['IDR'],
            'production_extra_config' => [
                'bank_name' => 'Mandiri',
                'account_number' => '1300099887766',
                'account_holder' => 'PT Gavreka',
            ],
        ]);
        app(ClientPaymentService::class)->submitManualProof($term, $fx['buyer'], [
            'payment_gateway_id' => $manualGw->id,
            'transfer_amount' => 3000000,
            'transfer_date' => now()->toDateString(),
            'sender_bank_name' => 'Mandiri',
            'sender_account_name' => 'Buyer Utama',
        ], [$this->fakePng('struk-mandiri.png')]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($fx['finance']);

        Livewire::test(ListAdminPaymentTerms::class)
            ->callTableAction('reviewProof', $term, data: [
                'decision' => 'approve',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertTrue($term->fresh()->isPaid());
        $this->assertSame('manual', $term->fresh()->paid_mode);
    }
}
