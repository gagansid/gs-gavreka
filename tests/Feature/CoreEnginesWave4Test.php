<?php

namespace Tests\Feature;

use App\Contracts\CsvImportHandler;
use App\Contracts\Payable;
use App\Filament\Client\Pages\ClientProfile;
use App\Filament\Pages\Auth\AccountSecurity;
use App\Filament\Pages\Auth\Login;
use App\Filament\Shared\Actions\CsvExportAction;
use App\Filament\Shared\Actions\QueuedCsvImportAction;
use App\Filament\Shared\Actions\WorkflowTransitionAction;
use App\Jobs\System\ProcessCsvImportJob;
use App\Models\Activity;
use App\Models\BusinessModel;
use App\Models\Concerns\HasStatusWorkflow;
use App\Models\PaymentGateway;
use App\Models\Permission;
use App\Models\QueueJobRun;
use App\Models\Tag;
use App\Models\User;
use App\Services\ActiveSessionManager;
use App\Services\Payments\PayableCheckoutService;
use App\Services\SequenceGenerator;
use App\Services\SiteSettings;
use App\Support\TabularCsv;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CoreEnginesWave4Test extends TestCase
{
    use RefreshDatabase;

    public function test_sequence_generator_atomic_increment_period_resets_roman_months_and_timezone_boundaries(): void
    {
        $this->seed();

        $settings = app(SiteSettings::class);
        $settings->put('timezone', 'Asia/Jakarta');
        config(['platform.code_prefix' => 'ACM']);

        $generator = app(SequenceGenerator::class);

        // 2026-12-31 18:30 UTC is already 2027-01-01 01:30 WIB (Asia/Jakarta)!
        $jakartaNewYear = CarbonImmutable::parse('2026-12-31 18:30:00', 'UTC');
        $decemberMoment = CarbonImmutable::parse('2026-12-15 08:00:00', 'UTC');

        $preview = $generator->peek(
            scopeKey: 'erp.purchase_order',
            pattern: '{PREFIX}/PO/{ROMAN_MM}/{YYYY}/{SEQ:4}',
            reset: SequenceGenerator::RESET_MONTHLY,
            at: $decemberMoment,
        );
        $this->assertSame('ACM/PO/XII/2026/0001', $preview);
        $this->assertSame(0, $generator->current('erp.purchase_order', SequenceGenerator::RESET_MONTHLY, $decemberMoment));

        $first = $generator->next(
            scopeKey: 'erp.purchase_order',
            pattern: '{PREFIX}/PO/{ROMAN_MM}/{YYYY}/{SEQ:4}',
            reset: SequenceGenerator::RESET_MONTHLY,
            at: $decemberMoment,
        );
        $second = $generator->next(
            scopeKey: 'erp.purchase_order',
            pattern: '{PREFIX}/PO/{ROMAN_MM}/{YYYY}/{SEQ:4}',
            reset: SequenceGenerator::RESET_MONTHLY,
            at: $decemberMoment,
            minFloor: 9,
        );
        $januaryReset = $generator->next(
            scopeKey: 'erp.purchase_order',
            pattern: '{PREFIX}/PO/{ROMAN_MM}/{YYYY}/{SEQ:4}',
            reset: SequenceGenerator::RESET_MONTHLY,
            at: $jakartaNewYear,
        );

        $this->assertSame('ACM/PO/XII/2026/0001', $first);
        $this->assertSame('ACM/PO/XII/2026/0010', $second);
        $this->assertSame('ACM/PO/I/2027/0001', $januaryReset);
    }

    public function test_payable_contract_and_checkout_service_work_without_client_projects_and_block_untrusted_urls(): void
    {
        $this->seed();

        // Simulate a cloned E-Commerce / Course platform with Client Projects completely disabled.
        config(['platform.features.client_projects' => false]);

        $midtrans = PaymentGateway::create([
            'code' => 'midtrans-sb',
            'name' => ['id' => 'Midtrans Sandbox', 'en' => 'Midtrans Sandbox'],
            'driver' => PaymentGateway::DRIVER_MIDTRANS,
            'is_active' => true,
            'is_default' => true,
            'mode' => PaymentGateway::MODE_SANDBOX,
            'sandbox_merchant_id' => 'G123456789',
            'sandbox_client_key' => 'SB-Mid-client-abc',
            'sandbox_server_key' => 'SB-Mid-server-xyz',
            'supported_currencies' => ['IDR'],
            'enabled_channels' => ['qris', 'va'],
        ]);

        $manual = PaymentGateway::create([
            'code' => 'manual-bca',
            'name' => ['id' => 'Transfer Bank BCA', 'en' => 'BCA Bank Transfer'],
            'driver' => PaymentGateway::DRIVER_MANUAL,
            'is_active' => true,
            'mode' => PaymentGateway::MODE_SANDBOX,
            'supported_currencies' => ['IDR'],
            'sandbox_extra_config' => [
                'bank_name' => 'BCA',
                'account_number' => '1234567890',
                'account_holder' => 'PT Core Nusantara',
            ],
        ]);

        $order = new StandalonePayableOrder(
            key: (string) str()->uuid7(),
            reference: 'ORD/2026/0042',
            title: 'Enterprise Annual License',
            amount: 1500000,
            currency: 'IDR',
            customerName: 'Rina Wijaya',
            customerEmail: 'rina@example.test',
            customerPhone: '+628123456789',
        );

        $service = app(PayableCheckoutService::class);

        $manualResult = $service->createCheckout($order, $manual, ['return_url' => 'https://app.example.test/orders/return']);
        $this->assertTrue($manualResult['is_manual']);
        $this->assertSame('BCA', $manualResult['manual_details']['bank_name']);

        Http::fake([
            'app.sandbox.midtrans.com/*' => Http::sequence()
                ->push([
                    'token' => 'snap-token-123',
                    'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-123',
                ], 201)
                ->push([
                    'token' => 'snap-evil',
                    'redirect_url' => 'https://evil-redirect.example.org/steal',
                ], 201),
        ]);

        $onlineResult = $service->createCheckout(
            payable: $order,
            gateway: $midtrans,
            urls: ['return_url' => 'https://app.example.test/orders/return'],
            orderId: 'ORD-SB-20261211-000042',
        );

        $this->assertFalse($onlineResult['is_manual']);
        $this->assertSame('snap-token-123', $onlineResult['snap_token']);
        $this->assertStringStartsWith('https://app.sandbox.midtrans.com/', (string) $onlineResult['checkout_url']);

        // Untrusted redirect host returned by an upstream response must be blocked.
        $blocked = false;
        try {
            $service->createCheckout($order, $midtrans, ['return_url' => 'https://app.example.test/orders/return']);
        } catch (RuntimeException $e) {
            $blocked = str_contains($e->getMessage(), 'Untrusted checkout URL');
        }
        $this->assertTrue($blocked, 'PayableCheckoutService must reject untrusted checkout URL hosts.');

        // Verify cryptographic Midtrans webhook against expected order amount/currency/mode.
        $grossAmount = '1500000.00';
        $statusCode = '200';
        $validSig = hash('sha512', 'ORD-SB-20261211-000042'.$statusCode.$grossAmount.'SB-Mid-server-xyz');

        $validWebhook = Request::create('/webhooks/payments/midtrans', 'POST', [
            'order_id' => 'ORD-SB-20261211-000042',
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'transaction_status' => 'settlement',
            'payment_type' => 'qris',
            'transaction_id' => 'mid-tx-99',
            'signature_key' => $validSig,
        ]);

        $verified = $service->verifyWebhookForExpectedOrder($midtrans, $validWebhook, 1500000, 'IDR', PaymentGateway::MODE_SANDBOX);
        $this->assertTrue($verified['valid']);
        $this->assertSame(200, $verified['http_status']);

        // Underpayment / mismatched expected amount must fail with 422 even when signature is valid.
        $mismatch = $service->verifyWebhookForExpectedOrder($midtrans, $validWebhook, 2500000, 'IDR', PaymentGateway::MODE_SANDBOX);
        $this->assertFalse($mismatch['valid']);
        $this->assertSame(422, $mismatch['http_status']);
    }

    public function test_active_session_manager_hides_raw_ids_enforces_rbac_and_renders_in_admin_and_client_profiles(): void
    {
        $this->seed();
        $this->withoutVite();

        $owner = User::factory()->create();
        $owner->assignRole('Owner');

        $writer = User::factory()->create(['password' => 'WriterPass!2026', 'remember_token' => 'old-remember-token']);
        $writer->assignRole('Content Writer');

        $limitedUserAdmin = User::factory()->create();
        $limitedUserAdmin->givePermissionTo(['dashboard.access', 'users.view', 'users.update']);

        $buyer = User::factory()->create();
        $buyer->assignRole('Buyer');

        $rawWriterMobileSessionId = 'RAW_SECRET_SESSION_COOKIE_WRITER_MOBILE_999';
        $rawOwnerSessionId = 'RAW_SECRET_SESSION_COOKIE_OWNER_111';
        $rawBuyerTabletSessionId = 'RAW_SECRET_SESSION_COOKIE_BUYER_222';

        DB::table('sessions')->insert([
            [
                'id' => $rawWriterMobileSessionId,
                'user_id' => $writer->id,
                'ip_address' => '203.0.113.77',
                'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Version/17.0 Mobile/15E148 Safari/604.1',
                'payload' => base64_encode('test'),
                'last_activity' => now('UTC')->subMinutes(5)->getTimestamp(),
            ],
            [
                'id' => $rawOwnerSessionId,
                'user_id' => $owner->id,
                'ip_address' => '198.51.100.12',
                'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) Chrome/126.0.0.0 Safari/537.36',
                'payload' => base64_encode('test'),
                'last_activity' => now('UTC')->subMinutes(2)->getTimestamp(),
            ],
            [
                'id' => $rawBuyerTabletSessionId,
                'user_id' => $buyer->id,
                'ip_address' => '203.0.113.88',
                'user_agent' => 'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) Version/17.0 Mobile/15E148 Safari/604.1',
                'payload' => base64_encode('test'),
                'last_activity' => now('UTC')->subMinutes(3)->getTimestamp(),
            ],
        ]);

        $manager = app(ActiveSessionManager::class);
        $writerSessions = $manager->listForUser($writer);
        $this->assertCount(1, $writerSessions);
        $this->assertSame('203.0.113.*', $writerSessions[0]['masked_ip']);
        $this->assertNotSame($rawWriterMobileSessionId, $writerSessions[0]['token']);

        // Render Admin Profile & Security for writer: shows device & masked IP, NEVER leaks raw session ID.
        $this->actingAs($writer);
        $adminProfileHtml = $this->get('/admin/profile')->assertOk()->getContent();
        $this->assertStringContainsString('203.0.113.*', (string) $adminProfileHtml);
        $this->assertStringNotContainsString($rawWriterMobileSessionId, (string) $adminProfileHtml);

        // Writer cannot revoke Owner's session token via parameter tampering.
        $ownerToken = ActiveSessionManager::tokenForSession($rawOwnerSessionId, $owner->id);
        $this->assertFalse($manager->revokeSingleSession($writer, $writer, $ownerToken));
        $this->assertDatabaseHas('sessions', ['id' => $rawOwnerSessionId]);

        // Writer can revoke their own mobile device session via Livewire action.
        Livewire::test(AccountSecurity::class)
            ->callAction('revokeSingleSession', arguments: ['token' => $writerSessions[0]['token']])
            ->assertHasNoActionErrors();
        $this->assertDatabaseMissing('sessions', ['id' => $rawWriterMobileSessionId]);

        // Re-insert another session and test Sign Out of Other Devices (rotates remember_token too).
        DB::table('sessions')->insert([
            'id' => 'WRITER_OTHER_BROWSER_444',
            'user_id' => $writer->id,
            'ip_address' => '203.0.113.44',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Firefox/128.0',
            'payload' => base64_encode('test'),
            'last_activity' => now('UTC')->getTimestamp(),
        ]);

        Livewire::test(AccountSecurity::class)
            ->callAction('revokeOtherSessions', data: ['password' => 'WriterPass!2026'])
            ->assertHasNoActionErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'WRITER_OTHER_BROWSER_444']);
        $this->assertNotSame('old-remember-token', $writer->fresh()->remember_token);

        // Limited user admin CANNOT revoke Owner's sessions (privilege escalation guard).
        $denied = false;
        try {
            $manager->revokeAllForUserByAdmin($limitedUserAdmin, $owner);
        } catch (HttpException $e) {
            $denied = $e->getStatusCode() === 403;
        }
        $this->assertTrue($denied);
        $this->assertDatabaseHas('sessions', ['id' => $rawOwnerSessionId]);

        // Owner CAN revoke another user's sessions and logs explicit user_sessions_revoked audit.
        $manager->revokeAllForUserByAdmin($owner, $buyer);
        $this->assertDatabaseMissing('sessions', ['id' => $rawBuyerTabletSessionId]);
        $this->assertDatabaseHas('activity_log', [
            'subject_id' => $buyer->id,
            'causer_id' => $owner->id,
            'event' => 'user_sessions_revoked',
        ]);

        // Client Portal (/client/profile) also renders Active Sessions cleanly without raw session leakage.
        DB::table('sessions')->insert([
            'id' => $rawBuyerTabletSessionId,
            'user_id' => $buyer->id,
            'ip_address' => '203.0.113.88',
            'user_agent' => 'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) Version/17.0 Mobile/15E148 Safari/604.1',
            'payload' => base64_encode('test'),
            'last_activity' => now('UTC')->getTimestamp(),
        ]);

        $this->actingAs($buyer);
        Livewire::test(ClientProfile::class)
            ->assertSee('203.0.113.*')
            ->assertDontSee($rawBuyerTabletSessionId);
    }

    public function test_auth_security_subscriber_logs_login_and_throttles_failed_attempts_without_secret_leakage(): void
    {
        $this->seed();

        $user = User::factory()->create(['password' => 'ValidSecretPass!12']);
        $user->assignRole('Owner');

        // Non-existent account failures must NEVER write rows into activity_log.
        auth('web')->attempt(['email' => 'ghost-attacker@example.test', 'password' => 'AttemptedGhostSecret!99']);
        $this->assertSame(0, Activity::where('event', 'auth_failed')->count());

        // Rapid failed attempts on an existing user must be throttled to 1 log entry per 60s window
        // and must NEVER store the attempted password string.
        $attemptedSecret = 'WrongAttemptedSecretValue!777';
        for ($i = 0; $i < 4; $i++) {
            auth('web')->attempt(['email' => $user->email, 'password' => $attemptedSecret]);
        }

        $this->assertSame(1, Activity::where('subject_id', $user->id)->where('event', 'auth_failed')->count());

        // Successful Livewire login records auth_login.
        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'ValidSecretPass!12'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertSame(1, Activity::where('subject_id', $user->id)->where('event', 'auth_login')->count());

        auth('web')->logout();
        $this->assertSame(1, Activity::where('subject_id', $user->id)->where('event', 'auth_logout')->count());

        $dump = Activity::query()->where('subject_id', $user->id)->get()->toJson();
        $this->assertStringNotContainsString($attemptedSecret, $dump);
        $this->assertStringNotContainsString('ValidSecretPass!12', $dump);
    }

    public function test_has_status_workflow_enforces_persistence_transitions_permissions_maker_checker_and_notes(): void
    {
        $this->seed();

        Permission::firstOrCreate(['name' => 'pr.submit', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'pr.approve', 'guard_name' => 'web']);

        Schema::create('test_pr_statuses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('test_purchase_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->uuid('status_id');
            $table->text('decision_note')->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->uuid('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        try {
            $draft = Wave4TestPrStatus::create(['code' => 'draft', 'name' => 'Draft', 'sort_order' => 10]);
            Wave4TestPrStatus::create(['code' => 'submitted', 'name' => 'Submitted', 'sort_order' => 20]);
            $approved = Wave4TestPrStatus::create(['code' => 'approved', 'name' => 'Approved', 'sort_order' => 30]);
            Wave4TestPrStatus::create(['code' => 'rejected', 'name' => 'Rejected', 'sort_order' => 40]);

            $requester = User::factory()->create();
            // Even when requester holds BOTH pr.submit and pr.approve, Maker-Checker must block self-approval!
            $requester->givePermissionTo(['dashboard.access', 'pr.submit', 'pr.approve']);

            $manager = User::factory()->create();
            $manager->givePermissionTo(['dashboard.access', 'pr.approve']);

            $unprivileged = User::factory()->create();
            $unprivileged->givePermissionTo(['dashboard.access']);

            $this->actingAs($requester);
            $pr = Wave4TestPurchaseRequest::create(['title' => 'Server Rack Upgrade']);
            $this->assertSame($draft->id, $pr->status_id);

            // Direct Eloquent bypass `draft -> approved` must be rejected at persistence layer!
            $bypassBlocked = false;
            try {
                $pr->update(['status_id' => $approved->id]);
            } catch (ValidationException) {
                $bypassBlocked = true;
            }
            $this->assertTrue($bypassBlocked);
            $pr->refresh();

            // Valid submit transition `draft -> submitted`.
            $transitionAction = WorkflowTransitionAction::make('transitionPr', true);
            $this->assertTrue($transitionAction->record($pr)->isVisible());

            $pr = $pr->transitionStatusTo('submitted', $requester);
            $this->assertSame('submitted', $pr->currentWorkflowStatusCode());

            // Unprivileged user has zero available targets -> WorkflowTransitionAction automatically hides.
            $this->actingAs($unprivileged);
            $this->assertFalse(WorkflowTransitionAction::make()->record($pr)->isVisible());

            // Unprivileged user cannot approve (403).
            $forbidden = false;
            try {
                $pr->transitionStatusTo('approved', $unprivileged);
            } catch (HttpException $e) {
                $forbidden = $e->getStatusCode() === 403;
            }
            $this->assertTrue($forbidden);

            // Maker-Checker: requester cannot approve their own request!
            $this->assertNotContains(
                'approved',
                $pr->availableWorkflowTargets($requester)->pluck('code')->all(),
            );
            $selfApproveBlocked = false;
            try {
                $pr->transitionStatusTo('approved', $requester);
            } catch (ValidationException) {
                $selfApproveBlocked = true;
            }
            $this->assertTrue($selfApproveBlocked);

            // Rejecting requires a non-empty note.
            $emptyRejectBlocked = false;
            try {
                $pr->transitionStatusTo('rejected', $manager, '   ');
            } catch (ValidationException) {
                $emptyRejectBlocked = true;
            }
            $this->assertTrue($emptyRejectBlocked);

            // Independent manager approves with note -> succeeds & records workflow_transitioned audit.
            $pr = $pr->transitionStatusTo('approved', $manager, 'Budget verified Q4');
            $this->assertSame('approved', $pr->currentWorkflowStatusCode());
            $this->assertSame('Budget verified Q4', $pr->decision_note);
            $this->assertDatabaseHas('activity_log', [
                'subject_id' => $pr->id,
                'causer_id' => $manager->id,
                'event' => 'workflow_transitioned',
            ]);
        } finally {
            Schema::dropIfExists('test_purchase_requests');
            Schema::dropIfExists('test_pr_statuses');
        }
    }

    public function test_tabular_csv_formula_protection_semicolon_parsing_and_queued_import_lifecycle(): void
    {
        $this->seed();

        // OWASP Formula Injection checks & streamed UTF-8 BOM verification.
        $this->assertSame("'=CMD|' /C calc'!A0", TabularCsv::sanitizeCell("=CMD|' /C calc'!A0"));
        $this->assertSame("'+SUM(A1:A2)", TabularCsv::sanitizeCell('+SUM(A1:A2)'));
        $this->assertSame("'  @IMPORTXML(1)", TabularCsv::sanitizeCell('  @IMPORTXML(1)'));
        $this->assertSame('Safe Label', TabularCsv::sanitizeCell("Safe\0 Label"));

        $download = TabularCsv::streamDownload('laporan-uji', ['kode', 'catatan'], [
            ['TAG-01', '=HYPERLINK("http://evil.test")'],
        ]);
        ob_start();
        $download->sendContent();
        $streamedContent = (string) ob_get_clean();
        $this->assertTrue(str_starts_with($streamedContent, "\xEF\xBB\xBF"));
        $this->assertStringContainsString("'=HYPERLINK", $streamedContent);
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));

        // Path traversal rejection on staged basename resolution.
        $traversalBlocked = false;
        try {
            TabularCsv::resolvePrivateImportPath('../../.env');
        } catch (RuntimeException) {
            $traversalBlocked = true;
        }
        $this->assertTrue($traversalBlocked);

        // Create a semicolon-delimited UTF-8 BOM CSV (Indonesian Excel format) with 2 valid rows + 1 invalid row.
        $tempCsv = tempnam(sys_get_temp_dir(), 'core-csv-');
        $csvBody = "\xEF\xBB\xBFslug;label_id;label_en\n"
            ."cloud-native;Cloud Native;Cloud Native\n"
            .";Tanpa Slug;Missing Slug\n"
            ."zero-trust;Zero Trust;Zero Trust\n";
        file_put_contents($tempCsv, $csvBody);

        $owner = User::factory()->create();
        $owner->assignRole('Owner');

        try {
            $stagedBasename = TabularCsv::storePrivateImportUpload($tempCsv);
            $stagedFullPath = TabularCsv::resolvePrivateImportPath($stagedBasename);
            $this->assertFileExists($stagedFullPath);

            $job = new ProcessCsvImportJob(
                handlerClass: Wave4TagCsvImportHandler::class,
                storedBasename: $stagedBasename,
                actorId: $owner->id,
                originalFilename: 'tags-indonesia.csv',
            );

            dispatch($job);

            // Private staged CSV file must be deleted immediately after job finishes.
            $this->assertFileDoesNotExist($stagedFullPath);

            $importedA = Tag::query()->where('slug', 'cloud-native')->first();
            $importedB = Tag::query()->where('slug', 'zero-trust')->first();
            $this->assertNotNull($importedA);
            $this->assertNotNull($importedB);
            $this->assertSame($owner->id, $importedA->created_by);

            $run = QueueJobRun::query()->findOrFail($job->queueRunId());
            $this->assertTrue($run->isCompleted());
            $this->assertSame(100, $run->progress_percent);
            $this->assertSame(2, $run->result_summary['imported_count'] ?? null);
            $this->assertSame(1, $run->result_summary['failed_count'] ?? null);
            $this->assertCount(1, $run->result_summary['row_errors'] ?? []);

            $this->assertDatabaseHas('activity_log', [
                'causer_id' => $owner->id,
                'event' => 'csv_import_completed',
            ]);
            $this->assertGreaterThan(0, $owner->notifications()->count());

            // Verify Reusable Filament Actions RBAC visibility for authorized vs unprivileged users.
            $this->actingAs($owner);
            $importAction = QueuedCsvImportAction::make(Wave4TagCsvImportHandler::class);
            $exportAction = CsvExportAction::make('tags', ['slug'], static fn (): array => [], 'taxonomy.view');
            $this->assertTrue($importAction->isVisible());
            $this->assertTrue($exportAction->isVisible());

            $noPermUser = User::factory()->create();
            $noPermUser->givePermissionTo(['dashboard.access']);
            $this->actingAs($noPermUser);
            $this->assertFalse(QueuedCsvImportAction::make(Wave4TagCsvImportHandler::class)->isVisible());
            $this->assertFalse(CsvExportAction::make('tags', ['slug'], static fn (): array => [], 'taxonomy.view')->isVisible());
        } finally {
            @unlink($tempCsv);
        }
    }

    public function test_self_hosted_webfonts_eliminate_external_font_cdn_requests_across_all_surfaces(): void
    {
        $this->seed();
        $this->withoutVite();

        $this->assertFileExists(public_path('fonts/local-fonts.css'));
        $this->assertFileExists(public_path('fonts/filament/filament/inter/inter-latin-wght-normal-DIHYUR35.woff2'));

        foreach (['/id', '/admin/login', '/client/login', '/id/halaman-tidak-ditemukan-404'] as $uri) {
            $html = (string) $this->get($uri)->getContent();
            $this->assertStringContainsString('local-fonts.css', $html, "Surface [{$uri}] should load self-hosted local-fonts.css");
            $this->assertStringNotContainsString('fonts.googleapis.com', $html);
            $this->assertStringNotContainsString('fonts.gstatic.com', $html);
            $this->assertStringNotContainsString('fonts.bunny.net', $html);
        }
    }
}

final readonly class StandalonePayableOrder implements Payable
{
    public function __construct(
        private string $key,
        private string $reference,
        private string $title,
        private int $amount,
        private string $currency,
        private string $customerName,
        private ?string $customerEmail,
        private ?string $customerPhone,
    ) {}

    public function getPayableKey(): string
    {
        return $this->key;
    }

    public function getPayableReference(): string
    {
        return $this->reference;
    }

    public function getPayableTitle(): string
    {
        return $this->title;
    }

    public function getPayableAmount(): int
    {
        return $this->amount;
    }

    public function getPayableCurrency(): string
    {
        return $this->currency;
    }

    public function getPayableCustomerName(): string
    {
        return $this->customerName;
    }

    public function getPayableCustomerEmail(): ?string
    {
        return $this->customerEmail;
    }

    public function getPayableCustomerPhone(): ?string
    {
        return $this->customerPhone;
    }
}

class Wave4TestPrStatus extends Model
{
    use HasUuids;

    protected $table = 'test_pr_statuses';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}

class Wave4TestPurchaseRequest extends BusinessModel
{
    use HasStatusWorkflow;

    protected $table = 'test_purchase_requests';

    public static function participatesInTrashRetention(): bool
    {
        return false;
    }

    public static function workflowStatusModel(): string
    {
        return Wave4TestPrStatus::class;
    }

    public static function workflowTransitionsMap(): array
    {
        return [
            'draft' => [
                'submitted' => 'pr.submit',
            ],
            'submitted' => [
                'approved' => ['permission' => 'pr.approve', 'maker_checker' => true],
                'rejected' => ['permission' => 'pr.approve', 'requires_note' => true],
            ],
        ];
    }

    public static function workflowNoteColumn(): ?string
    {
        return 'decision_note';
    }
}

class Wave4TagCsvImportHandler implements CsvImportHandler
{
    public function label(): string
    {
        return 'Tags';
    }

    public function requiredPermission(): string
    {
        return 'taxonomy.create';
    }

    public function expectedColumns(): array
    {
        return ['slug', 'label_id', 'label_en'];
    }

    public function sampleRows(): array
    {
        return [
            ['devops', 'DevOps', 'DevOps'],
        ];
    }

    public function rules(): array
    {
        return [
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9-]+$/'],
            'label_id' => ['required', 'string', 'max:120'],
            'label_en' => ['required', 'string', 'max:120'],
        ];
    }

    public function importRow(array $row, User $actor): void
    {
        Tag::updateOrCreate(
            ['slug' => $row['slug']],
            ['name' => ['id' => $row['label_id'], 'en' => $row['label_en']]],
        );
    }
}
