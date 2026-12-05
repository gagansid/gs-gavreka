<?php

namespace Tests\Feature;

use App\Filament\Client\Resources\ClientProjectResource\Pages\ViewClientProject;
use App\Filament\Resources\QueueJobRunResource;
use App\Models\BuyerProfile;
use App\Models\ClientPaymentStatus;
use App\Models\ClientPaymentTerm;
use App\Models\ClientProgressUpdate;
use App\Models\ClientProject;
use App\Models\ClientProjectBuyer;
use App\Models\ClientProjectItem;
use App\Models\ClientProjectStatus;
use App\Models\PaymentGateway;
use App\Models\QueueChannel;
use App\Models\QueueJobRun;
use App\Models\QueueStatus;
use App\Models\User;
use App\Services\LocalBackup;
use App\Services\MailRuntimeConfig;
use App\Services\Retention;
use App\Services\SiteSettings;
use Filament\Facades\Filament;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class ProductionPerformanceWave2Test extends TestCase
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

    public function test_site_settings_memoizes_in_memory_and_flushes_on_update(): void
    {
        $settings = app(SiteSettings::class);
        $settings->put('site_name', 'Gavreka Memo Test', 'general');

        // Prime memo with first read.
        $this->assertSame('Gavreka Memo Test', $settings->get('site_name'));

        DB::flushQueryLog();
        DB::enableQueryLog();
        for ($i = 0; $i < 20; $i++) {
            $this->assertSame('Gavreka Memo Test', $settings->get('site_name'));
        }
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries);

        // Updating flushes memo immediately.
        $settings->put('site_name', 'Gavreka Updated Brand', 'general');
        $this->assertSame('Gavreka Updated Brand', $settings->get('site_name'));
    }

    public function test_public_get_skips_smtp_password_query_until_mail_manager_is_resolved(): void
    {
        $settings = app(SiteSettings::class);
        $settings->put('smtp_host', 'smtp.lazy-wave2.test', 'email');
        $settings->put('smtp_port', '587', 'email');
        $settings->put('smtp_password', 'LazySecretPass!', 'email', secret: true);
        MailRuntimeConfig::resetMemo();
        $settings->flushMemo();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/id')->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $smtpSecretQueries = array_filter($queries, static function (array $q): bool {
            return str_contains(strtolower((string) $q['query']), 'settings')
                && in_array('smtp_password', $q['bindings'] ?? [], true);
        });
        $this->assertCount(0, $smtpSecretQueries);

        // Resolving mail.manager triggers lazy MailRuntimeConfig::apply().
        app()->forgetInstance('mail.manager');
        app('mail.manager');
        $this->assertSame('smtp.lazy-wave2.test', config('mail.mailers.smtp.host'));
    }

    public function test_client_project_policy_avoids_n_plus_1_queries_when_relations_loaded(): void
    {
        $pic = $this->makeUser('Account / Lead PIC');
        $buyer = $this->makeUser('Buyer');
        $profile = BuyerProfile::create(['user_id' => $buyer->id, 'company_name' => 'PT Zero N1']);
        $statusId = ClientProjectStatus::where('code', 'in_progress')->value('id');

        $project = ClientProject::create([
            'buyer_profile_id' => $profile->id,
            'code' => 'GVR-PERF-001',
            'title' => 'Proyek Zero N+1',
            'currency' => 'IDR',
            'initial_amount' => 5_000_000,
            'active_total_amount' => 5_000_000,
            'client_project_status_id' => $statusId,
        ]);
        $project->assignees()->sync([$pic->id => ['is_primary' => true]]);
        ClientProjectBuyer::create([
            'client_project_id' => $project->id,
            'user_id' => $buyer->id,
            'invited_by' => $pic->id,
            'is_primary' => true,
            'accepted_at' => now(),
        ]);

        // Preload relations + permissions so only policy relation checks are measured.
        $loaded = ClientProject::with(['status', 'assignees'])->findOrFail($project->id);
        $pic->load(['roles.permissions', 'permissions']);
        $buyer->load(['roles.permissions', 'permissions']);

        DB::flushQueryLog();
        DB::enableQueryLog();
        foreach (['view', 'update', 'viewFinancials', 'manageFinancials', 'updateProgress', 'commentProgress', 'viewInternalNotes', 'viewReviews', 'replyReview', 'transition'] as $ability) {
            $this->assertTrue(Gate::forUser($pic)->allows($ability, $loaded), "Expected PIC to pass {$ability}");
        }
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $assigneePivotQueries = array_filter($queries, static fn (array $q): bool => str_contains((string) $q['query'], 'client_project_assignees'));
        $this->assertCount(0, $assigneePivotQueries);

        // Buyer policy intentionally checks live DB so instant revocation is never bypassed.
        $this->assertTrue(Gate::forUser($buyer)->allows('accessAsBuyer', $loaded));
    }

    public function test_queue_channel_summaries_uses_single_grouped_query(): void
    {
        $emailChannel = QueueChannel::where('code', 'email')->firstOrFail();
        $failedStatus = QueueStatus::where('code', 'failed')->firstOrFail();
        $queuedStatus = QueueStatus::where('code', 'queued')->firstOrFail();

        QueueJobRun::create([
            'reference_code' => 'JOB-PERF-001',
            'queue_channel_id' => $emailChannel->id,
            'queue_status_id' => $failedStatus->id,
            'queue_name' => 'email',
            'connection_name' => 'database',
            'job_class' => 'App\\Jobs\\Email\\SendQueuedMailJob',
            'display_name' => 'Failed Email',
        ]);
        QueueJobRun::create([
            'reference_code' => 'JOB-PERF-002',
            'queue_channel_id' => $emailChannel->id,
            'queue_status_id' => $queuedStatus->id,
            'queue_name' => 'email',
            'connection_name' => 'database',
            'job_class' => 'App\\Jobs\\Email\\SendQueuedMailJob',
            'display_name' => 'Queued Email',
        ]);

        // Warm table check.
        QueueJobRunResource::channelSummaries();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $summaries = QueueJobRunResource::channelSummaries();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // 3 constant queries (channels, statuses, single GROUP BY) regardless of channel count.
        $this->assertLessThanOrEqual(4, count($queries));

        $emailSummary = collect($summaries)->firstWhere('code', 'email');
        $this->assertNotNull($emailSummary);
        $this->assertSame(2, $emailSummary['total']);
        $this->assertSame(1, $emailSummary['active']);
        $this->assertSame(1, $emailSummary['failed']);
    }

    public function test_buyer_view_client_project_lazy_loads_only_active_tab(): void
    {
        $admin = $this->makeUser('Admin');
        $buyer = $this->makeUser('Buyer');
        $profile = BuyerProfile::create(['user_id' => $buyer->id, 'company_name' => 'PT Lazy Tab']);
        $statusId = ClientProjectStatus::where('code', 'in_progress')->value('id');
        $unpaidId = ClientPaymentStatus::where('code', 'unpaid')->value('id');

        $project = ClientProject::create([
            'buyer_profile_id' => $profile->id,
            'code' => 'GVR-LAZY-001',
            'title' => 'Proyek Lazy Tab Buyer',
            'currency' => 'IDR',
            'initial_amount' => 5_000_000,
            'active_total_amount' => 5_000_000,
            'client_project_status_id' => $statusId,
        ]);
        ClientProjectBuyer::create([
            'client_project_id' => $project->id,
            'user_id' => $buyer->id,
            'invited_by' => $admin->id,
            'is_primary' => true,
            'accepted_at' => now(),
        ]);
        ClientProjectItem::create([
            'client_project_id' => $project->id,
            'title' => 'Item RAB Lazy',
            'quantity' => 1,
            'unit' => 'paket',
            'unit_price' => 5_000_000,
            'subtotal' => 5_000_000,
        ]);
        ClientProgressUpdate::create([
            'client_project_id' => $project->id,
            'author_id' => $admin->id,
            'title' => 'Update Progres Lazy',
            'body_markdown' => 'Konten progres',
            'requires_buyer_check' => true,
        ]);
        ClientPaymentTerm::create([
            'client_project_id' => $project->id,
            'invoice_number' => 'INV/LAZY/0001',
            'title' => 'DP Lazy',
            'amount' => 2_500_000,
            'currency' => 'IDR',
            'issued_at' => now(),
            'payment_status_id' => $unpaidId,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('client'));
        $this->actingAs($buyer);

        $component = Livewire::test(ViewClientProject::class, ['record' => $project->getRouteKey()])
            ->assertOk();

        // Overview tab: items loaded, payments & progressUpdates skipped lazily, banner badges still accurate.
        $overviewData = $component->instance()->viewData();
        $this->assertCount(1, $overviewData['items']);
        $this->assertCount(0, $overviewData['paymentTerms']);
        $this->assertCount(0, $overviewData['progressUpdates']);
        $this->assertSame(1, $overviewData['payableTermsCount']);
        $this->assertSame(1, $overviewData['pendingProgressChecksCount']);

        // Switch to payments tab: paymentTerms loaded, items skipped lazily.
        $component->call('setTab', 'payments')->assertOk();
        $paymentsData = $component->instance()->viewData();
        $this->assertCount(1, $paymentsData['paymentTerms']);
        $this->assertCount(0, $paymentsData['items']);
    }

    public function test_hot_path_performance_indexes_are_created_by_migration(): void
    {
        $expected = [
            'activity_log' => ['al_created_at_idx', 'al_event_idx'],
            'client_project_buyers' => ['cpb_user_active_idx'],
            'client_payment_transactions' => ['cptx_status_expires_idx'],
            'client_payment_terms' => ['cpt_status_mode_curr_idx'],
            'queue_job_runs' => ['qjr_finished_at_idx', 'qjr_status_heartbeat_idx'],
            'website_visits' => ['wv_content_bot_visitor_idx'],
            'page_translations' => ['page_translations_schedule_index'],
            'contact_messages' => ['cm_read_at_idx', 'cm_created_at_idx'],
            'content_slug_aliases' => ['csa_content_translation_idx'],
            'client_project_revisions' => ['cprev_project_resolved_idx'],
            'client_checklist_items' => ['cci_proj_comp_check_idx'],
            'jobs' => ['jobs_queue_res_avail_idx'],
            'client_notification_logs' => ['cnl_created_at_idx'],
            'client_payment_webhook_logs' => ['cpwl_received_at_idx'],
        ];

        foreach ($expected as $table => $indexes) {
            $actualNames = collect(DB::select("PRAGMA index_list(\"{$table}\")"))
                ->pluck('name')
                ->all();

            foreach ($indexes as $indexName) {
                $this->assertContains($indexName, $actualNames, "Missing expected index {$indexName} on table {$table}");
            }
        }
    }

    public function test_local_backup_supports_mysql_dump_verification_and_rotation(): void
    {
        $backup = app(LocalBackup::class);

        // 1) mysqldump argument builder never leaks password on CLI args.
        $args = $backup->buildMysqlDumpArguments([
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => 'gavreka_prod',
            'username' => 'gavreka_user',
            'password' => 'UltraSecretDbPass!',
        ], '/tmp/test.cnf');

        $this->assertContains('--defaults-extra-file=/tmp/test.cnf', $args);
        $this->assertContains('--single-transaction', $args);
        $this->assertContains('--quick', $args);
        $this->assertContains('--routines', $args);
        $this->assertContains('gavreka_prod', $args);
        $this->assertStringNotContainsString('UltraSecretDbPass!', implode(' ', $args));

        // 2) MySQL gzip stream verification + backup rotation inside isolated temporary root.
        $tmpRoot = sys_get_temp_dir().'/gavreka-backup-wave2-'.Str::lower(Str::random(8));
        mkdir($tmpRoot, 0700, true);

        try {
            $key = config('app.key');
            $cipher = config('app.cipher');
            $rawKey = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
            $encrypter = new Encrypter($rawKey, $cipher);

            $mysqlDir = $tmpRoot.'/20261205-020000-mysqlok1';
            mkdir($mysqlDir, 0700, true);

            $sqlDump = "-- MySQL dump 10.13\nCREATE TABLE `users` (`id` char(36) PRIMARY KEY);\nINSERT INTO `users` VALUES ('01a');\n-- Dump completed on 2026-12-05 02:00:01\n";
            $gz = gzopen($mysqlDir.'/database.sql.gz', 'wb9');
            gzwrite($gz, $sqlDump);
            gzclose($gz);

            file_put_contents($mysqlDir.'/recovery.json', json_encode(['key' => $key, 'cipher' => $cipher, 'previous_keys' => []]));
            file_put_contents($mysqlDir.'/manifest.json', json_encode([
                'version' => 1,
                'driver' => 'mysql',
                'database_file' => 'database.sql.gz',
                'created_at' => now()->toIso8601String(),
                'files' => [
                    'database.sql.gz' => hash_file('sha256', $mysqlDir.'/database.sql.gz'),
                    'recovery.json' => hash_file('sha256', $mysqlDir.'/recovery.json'),
                ],
                'canary' => $encrypter->encryptString('gavreka-backup-v1'),
            ]));

            $verified = $backup->verify($mysqlDir, $tmpRoot);
            $this->assertSame('mysql', $verified['driver']);
            $this->assertSame('dump-stream-verified', $verified['restored_to']);
            $this->assertFileExists($mysqlDir.'/verification.json');

            // Truncated MySQL dump fails verification.
            $badDir = $tmpRoot.'/20261205-010000-mysqlbad';
            mkdir($badDir, 0700, true);
            $gzBad = gzopen($badDir.'/database.sql.gz', 'wb9');
            gzwrite($gzBad, "CREATE TABLE `users` (`id` char(36));\n-- truncated without footer");
            gzclose($gzBad);
            file_put_contents($badDir.'/recovery.json', json_encode(['key' => $key, 'cipher' => $cipher, 'previous_keys' => []]));
            file_put_contents($badDir.'/manifest.json', json_encode([
                'version' => 1,
                'driver' => 'mysql',
                'database_file' => 'database.sql.gz',
                'created_at' => now()->toIso8601String(),
                'files' => [
                    'database.sql.gz' => hash_file('sha256', $badDir.'/database.sql.gz'),
                    'recovery.json' => hash_file('sha256', $badDir.'/recovery.json'),
                ],
                'canary' => $encrypter->encryptString('gavreka-backup-v1'),
            ]));

            try {
                $backup->verify($badDir, $tmpRoot);
                $this->fail('Truncated MySQL dump must fail verification.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('incomplete', strtolower($e->getMessage()));
            }

            // 3) Rotation keeps only newest 2 directories out of 4.
            foreach (['20261201-020000-oldest01', '20261202-020000-older002'] as $oldName) {
                mkdir($tmpRoot.'/'.$oldName, 0700, true);
                file_put_contents($tmpRoot.'/'.$oldName.'/manifest.json', '{}');
            }

            $removed = $backup->rotateBackups($tmpRoot, keep: 2, preserveDir: $mysqlDir);
            $this->assertSame(2, $removed);
            $this->assertDirectoryExists($mysqlDir);
            $this->assertDirectoryExists($badDir);
            $this->assertDirectoryDoesNotExist($tmpRoot.'/20261201-020000-oldest01');
            $this->assertDirectoryDoesNotExist($tmpRoot.'/20261202-020000-older002');
        } finally {
            // Cleanup temporary test root.
            if (is_dir($tmpRoot)) {
                $it = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($tmpRoot, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST,
                );
                foreach ($it as $entry) {
                    $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
                }
                @rmdir($tmpRoot);
            }
        }
    }

    public function test_technical_log_retention_is_dry_run_by_default_and_preserves_unread_notifications(): void
    {
        $owner = $this->makeUser('Owner');
        $gateway = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_MANUAL,
            'code' => 'manual-ret-test',
            'name' => ['id' => 'BCA', 'en' => 'BCA'],
            'mode' => PaymentGateway::MODE_PRODUCTION,
            'is_active' => true,
            'supported_currencies' => ['IDR'],
            'production_extra_config' => [
                'bank_name' => 'BCA',
                'account_number' => '1234567890',
                'account_holder' => 'PT Gavreka',
            ],
        ]);

        $old = now('UTC')->subDays(120);
        $recent = now('UTC')->subDays(5);

        DB::table('client_notification_logs')->insert([
            ['id' => (string) Str::uuid7(), 'event' => 'invoice_issued', 'channel' => 'mail', 'notifiable_id' => $owner->id, 'status' => 'sent', 'created_at' => $old],
            ['id' => (string) Str::uuid7(), 'event' => 'invoice_issued', 'channel' => 'mail', 'notifiable_id' => $owner->id, 'status' => 'sent', 'created_at' => $recent],
        ]);

        DB::table('client_payment_webhook_logs')->insert([
            ['id' => (string) Str::uuid7(), 'payment_gateway_id' => $gateway->id, 'driver' => 'manual_transfer', 'signature_valid' => true, 'processing_status' => 'processed', 'http_status' => 200, 'received_at' => $old],
            ['id' => (string) Str::uuid7(), 'payment_gateway_id' => $gateway->id, 'driver' => 'manual_transfer', 'signature_valid' => true, 'processing_status' => 'processed', 'http_status' => 200, 'received_at' => $recent],
        ]);

        DB::table('account_verifications')->insert([
            ['id' => (string) Str::uuid7(), 'user_id' => $owner->id, 'channel' => 'email', 'target' => $owner->email, 'code_hash' => 'hash1', 'expires_at' => $old, 'created_at' => $old],
            ['id' => (string) Str::uuid7(), 'user_id' => $owner->id, 'channel' => 'email', 'target' => $owner->email, 'code_hash' => 'hash2', 'expires_at' => now('UTC')->addHour(), 'created_at' => $recent],
        ]);

        DB::table('failed_jobs')->insert([
            ['uuid' => (string) Str::uuid7(), 'connection' => 'database', 'queue' => 'email', 'payload' => '{}', 'exception' => 'err', 'failed_at' => $old],
            ['uuid' => (string) Str::uuid7(), 'connection' => 'database', 'queue' => 'email', 'payload' => '{}', 'exception' => 'err', 'failed_at' => $recent],
        ]);

        $readNotifId = (string) Str::uuid7();
        $unreadNotifId = (string) Str::uuid7();
        DB::table('notifications')->insert([
            ['id' => $readNotifId, 'type' => 'TestNotif', 'notifiable_type' => User::class, 'notifiable_id' => $owner->id, 'data' => '{}', 'read_at' => $old, 'created_at' => $old, 'updated_at' => $old],
            ['id' => $unreadNotifId, 'type' => 'TestNotif', 'notifiable_type' => User::class, 'notifiable_id' => $owner->id, 'data' => '{}', 'read_at' => null, 'created_at' => $old, 'updated_at' => $old],
        ]);

        // Dry-run by default: finds 5 old candidates, deletes 0.
        $preview = app(Retention::class)->pruneTechnicalLogs(false);
        $this->assertSame(5, $preview['candidates']);
        $this->assertSame(0, $preview['deleted']);

        Artisan::call('gavreka:prune-technical-logs');
        $this->assertDatabaseHas('notifications', ['id' => $readNotifId]);

        // Execute with --force: prunes 5 old rows, keeps recent rows AND keeps old unread notification.
        Artisan::call('gavreka:prune-technical-logs', ['--force' => true]);
        $this->assertSame(1, DB::table('client_notification_logs')->count());
        $this->assertSame(1, DB::table('client_payment_webhook_logs')->count());
        $this->assertSame(1, DB::table('account_verifications')->count());
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertDatabaseMissing('notifications', ['id' => $readNotifId]);
        $this->assertDatabaseHas('notifications', ['id' => $unreadNotifId]);
        $this->assertDatabaseHas('activity_log', ['event' => 'technical_logs_pruned']);
    }
}
