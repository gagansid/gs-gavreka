<?php

namespace Tests\Feature;

use App\Filament\Resources\QueueChannelResource;
use App\Filament\Resources\QueueJobRunHandlers\ListRecords as QueueList;
use App\Filament\Resources\QueueJobRunHandlers\ViewRecord as QueueView;
use App\Filament\Resources\QueueJobRunResource;
use App\Jobs\Email\SendQueuedMailJob;
use App\Jobs\ManagedJob;
use App\Jobs\Payment\ProcessPaymentFollowUpJob;
use App\Jobs\System\ProcessBatchItemJob;
use App\Jobs\System\RunOperationalHealthJob;
use App\Jobs\WhatsApp\SendWhatsAppMessageJob;
use App\Mail\ClientEventMail;
use App\Models\Activity;
use App\Models\BuyerProfile;
use App\Models\ClientProject;
use App\Models\ClientProjectStatus;
use App\Models\QueueChannel;
use App\Models\QueueJobRun;
use App\Models\QueueStatus;
use App\Models\Role;
use App\Models\SystemErrorLog;
use App\Models\User;
use App\Services\AuditPresentation;
use App\Services\ClientNotifier;
use App\Services\DashboardMetrics;
use App\Services\ErrorTracking\ErrorRecorder;
use App\Services\OperationalHealth;
use App\Services\Queue\JobCancelledException;
use App\Services\Queue\QueueTracker;
use App\Services\Queue\QueueWorkflowService;
use App\Services\SiteSettings;
use App\Services\UserReferences;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class QueueManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        ErrorRecorder::resetGuards();
        QueueTracker::resetGuards();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        @unlink(storage_path(QueueWorkflowService::HEARTBEAT_RELATIVE_PATH));
        parent::tearDown();
    }

    private function actingAsRole(string $role = 'Owner'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    public function test_multi_channel_jobs_execute_with_progress_and_do_not_spam_activity_log(): void
    {
        Mail::fake();
        Http::fake(['https://api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $settings = app(SiteSettings::class);
        $settings->put('smtp_host', 'smtp.example.test', 'email');
        $settings->put('smtp_port', 587, 'email');
        $settings->put('mail_from_address', 'noreply@gavreka.test', 'email');
        $settings->put('whatsapp_provider', 'http', 'email');
        $settings->put('whatsapp_gateway_preset', 'fonnte', 'email');
        $settings->put('whatsapp_gateway_url', 'https://api.fonnte.com/send', 'email');
        $settings->put('whatsapp_token', 'wa-super-secret-token-999', 'email', true);

        $auditBefore = Activity::count();

        // 1. Email channel
        SendQueuedMailJob::dispatch(
            kind: SendQueuedMailJob::KIND_GENERIC,
            recipientEmail: 'client.user@example.test',
            subjectLabel: 'Invoice Ready',
            mailData: ['body' => 'Hello from Gavreka'],
        );

        // 2. WhatsApp channel
        SendWhatsAppMessageJob::dispatch(
            phone: '+6281234567890',
            message: 'Status proyek diperbarui.',
            purpose: 'project_update',
        );

        // 3. Payment channel
        ProcessPaymentFollowUpJob::dispatch(mode: ProcessPaymentFollowUpJob::MODE_RECONCILE_OVERDUE);

        // 4. System channel
        RunOperationalHealthJob::dispatch(storeReport: false);

        // 5. Backup channel (via ProcessBatchItemJob routed to backup channel to avoid VACUUM INTO on :memory:)
        ProcessBatchItemJob::dispatch(
            label: 'Verifikasi Arsip Backup',
            items: ['db', 'media', 'manifest'],
            channelCode: QueueChannel::CODE_BACKUP,
        );

        $this->assertSame(5, QueueJobRun::count());
        $this->assertSame($auditBefore, Activity::count(), 'Automatic worker execution must not spam activity_log');

        foreach ([
            QueueChannel::CODE_EMAIL,
            QueueChannel::CODE_WHATSAPP,
            QueueChannel::CODE_PAYMENT,
            QueueChannel::CODE_BACKUP,
            QueueChannel::CODE_SYSTEM,
        ] as $channelCode) {
            $run = QueueJobRun::query()->with(['channel', 'status'])->withChannelCode($channelCode)->first();
            $this->assertNotNull($run, "Missing run for channel {$channelCode}");
            $this->assertStringStartsWith('JOB-', $run->reference_code);
            $this->assertSame(QueueStatus::CODE_COMPLETED, $run->status->code);
            $this->assertSame(100, $run->progress_percent);
            $this->assertNotNull($run->finished_at);
            $this->assertNotNull($run->duration_ms);
            $this->assertGreaterThanOrEqual(2, $run->events()->count());
        }

        // Recipient email and phone are masked in payload_summary; WhatsApp token never appears anywhere.
        $emailRun = QueueJobRun::query()->withChannelCode(QueueChannel::CODE_EMAIL)->firstOrFail();
        $this->assertSame('cl***@example.test', $emailRun->payload_summary['recipient']);
        $waRun = QueueJobRun::query()->withChannelCode(QueueChannel::CODE_WHATSAPP)->firstOrFail();
        $this->assertStringNotContainsString('wa-super-secret-token-999', json_encode($waRun->toArray()));
        $this->assertStringNotContainsString('6281234567890', (string) ($waRun->payload_summary['recipient'] ?? ''));
    }

    public function test_batch_jobs_and_stepped_progress_track_aggregate_completion(): void
    {
        $batch = Bus::batch([
            new ProcessBatchItemJob('Email Blast #1', ['a', 'b', 'c', 'd'], QueueChannel::CODE_EMAIL),
            new ProcessBatchItemJob('Email Blast #2', ['e', 'f'], QueueChannel::CODE_EMAIL),
        ])->name('Monthly Digest')->dispatch();

        $runs = QueueJobRun::query()->where('batch_id', $batch->id)->with('status')->get();
        $this->assertCount(2, $runs);

        $first = $runs->first();
        $this->assertSame(100, $first->progress_percent);
        $this->assertSame(4, $first->total_items);
        $this->assertSame(4, $first->processed_items);

        $summary = $first->batchSummary();
        $this->assertNotNull($summary);
        $this->assertSame(2, $summary['total_jobs']);
        $this->assertSame(2, $summary['processed_jobs']);
        $this->assertSame(100, $summary['progress']);
        $this->assertTrue($summary['finished']);
    }

    public function test_database_queue_tick_processes_jobs_in_priority_order_and_writes_heartbeat(): void
    {
        config()->set('queue.default', 'database');

        ProcessBatchItemJob::dispatch('Low Priority System Task', ['x'], QueueChannel::CODE_SYSTEM);
        ProcessBatchItemJob::dispatch('High Priority Payment Task', ['y'], QueueChannel::CODE_PAYMENT);

        $this->assertSame(2, DB::table('jobs')->count());
        $this->assertSame(2, QueueJobRun::query()->withStatusCode(QueueStatus::CODE_QUEUED)->count());

        $this->artisan('gavreka:queue-tick', ['--max-time' => 15, '--max-jobs' => 10])
            ->assertExitCode(0);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(2, QueueJobRun::query()->withStatusCode(QueueStatus::CODE_COMPLETED)->count());

        $hb = app(QueueWorkflowService::class)->heartbeatStatus();
        $this->assertTrue($hb['healthy']);
        $this->assertNotNull($hb['ran_at']);
        $this->assertSame('database', $hb['connection']);
        $this->assertSame('payment', $hb['queues'][0]);
    }

    public function test_failed_job_redacts_secrets_links_to_error_log_and_notifies_with_cooldown(): void
    {
        $owner = $this->actingAsRole('Owner');

        try {
            FailingSecretTestJob::dispatch('smtp_password=UltraSecretPass999 token=tok_live_123456');
        } catch (\RuntimeException) {
            // Sync queue re-throws after JobExceptionOccurred/JobFailed.
        }

        $run = QueueJobRun::query()->with(['status', 'systemErrorLog'])->firstOrFail();
        $this->assertSame(QueueStatus::CODE_FAILED, $run->status->code);
        $this->assertNotNull($run->system_error_log_id);
        $this->assertSame('queue', $run->systemErrorLog->source);
        $this->assertStringNotContainsString('UltraSecretPass999', (string) $run->error_message);
        $this->assertStringNotContainsString('tok_live_123456', (string) $run->error_message);
        $this->assertStringContainsString('[REDACTED]', (string) $run->error_message);
        $this->assertSame('[REDACTED]', $run->payload_summary['api_key'] ?? null);
        $this->assertSame(1, $owner->fresh()->notifications()->count());

        // Second identical failure inside 15-minute cooldown must not spam another bell notification.
        try {
            FailingSecretTestJob::dispatch('Bearer super_secret_jwt_token_value');
        } catch (\RuntimeException) {
            // Expected on sync queue.
        }

        $this->assertSame(2, QueueJobRun::count());
        $this->assertSame(1, $owner->fresh()->notifications()->count());
    }

    public function test_manual_retry_and_cancel_workflows_enforce_state_and_audit(): void
    {
        $owner = $this->actingAsRole('Owner');
        $workflow = app(QueueWorkflowService::class);

        // 1. Cancel a queued job on database queue removes it from jobs table.
        config()->set('queue.default', 'database');
        ProcessBatchItemJob::dispatch('Cancellable Email Job', ['a'], QueueChannel::CODE_EMAIL);
        $queuedRun = QueueJobRun::query()->latest('queued_at')->firstOrFail();
        $this->assertSame(QueueStatus::CODE_QUEUED, $queuedRun->status->code);
        $this->assertSame(1, DB::table('jobs')->count());

        $cancelled = $workflow->cancel($queuedRun, $owner, 'Duplicate dispatch');
        $this->assertSame(QueueStatus::CODE_CANCELLED, $cancelled->status->code);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame('Duplicate dispatch', $cancelled->cancellation_reason);
        $this->assertDatabaseHas('activity_log', [
            'subject_id' => $queuedRun->id,
            'event' => 'queue_job_cancelled',
        ]);

        // 2. Retry cancelled job creates a child run and executes it.
        config()->set('queue.default', 'sync');
        $retried = $workflow->retry($cancelled, $owner);
        $this->assertNotSame($cancelled->id, $retried->id);
        $this->assertSame($cancelled->id, $retried->parent_run_id);
        $this->assertSame(QueueStatus::CODE_COMPLETED, $retried->fresh(['status'])->status->code);
        $this->assertDatabaseHas('activity_log', [
            'subject_id' => $cancelled->id,
            'event' => 'queue_job_retried',
        ]);

        // 3. Completed job cannot be retried or cancelled.
        $this->expectException(ValidationException::class);
        $workflow->retry($retried->fresh(['status']), $owner);
    }

    public function test_cooperative_cancellation_stops_running_job_cleanly_without_error_log(): void
    {
        $owner = $this->actingAsRole('Owner');
        $workflow = app(QueueWorkflowService::class);

        $processingStatus = QueueStatus::where('code', QueueStatus::CODE_PROCESSING)->firstOrFail();
        $systemChannel = QueueChannel::where('code', QueueChannel::CODE_SYSTEM)->firstOrFail();

        $job = new CooperativeCancelTestJob;
        $run = new QueueJobRun;
        $run->id = $job->queueRunId();
        $run->forceFill([
            'reference_code' => QueueJobRun::generateReferenceCode(),
            'queue_channel_id' => $systemChannel->id,
            'queue_status_id' => $processingStatus->id,
            'connection' => 'database',
            'queue_name' => 'default',
            'job_class' => CooperativeCancelTestJob::class,
            'display_name' => 'Long Job',
            'queued_at' => now('UTC'),
            'started_at' => now('UTC'),
        ])->saveQuietly();

        $flagged = $workflow->cancel($run, $owner, 'Stop mid-run');
        $this->assertTrue($flagged->is_cancellation_requested);

        $caught = false;
        try {
            $job->handle();
        } catch (JobCancelledException) {
            $caught = true;
        }
        $this->assertTrue($caught);
        $this->assertSame(0, SystemErrorLog::count());
    }

    public function test_in_app_bell_stays_instant_when_async_mail_queue_is_enabled(): void
    {
        config()->set('queue.default', 'database');
        Mail::fake();

        $settings = app(SiteSettings::class);
        $settings->put('smtp_host', 'smtp.example.test', 'email');
        $settings->put('queue_async_mail', true, 'email');

        $actor = $this->actingAsRole('Owner');
        $pic = User::factory()->create(['is_active' => true, 'email' => 'pic@gavreka.test']);
        $pic->assignRole('Account / Lead PIC');
        $buyerUser = User::factory()->create(['is_active' => true, 'email' => 'buyer@gavreka.test']);
        $buyerUser->assignRole('Buyer');
        $buyerProfile = BuyerProfile::create(['user_id' => $buyerUser->id, 'company_name' => 'PT Uji Antrean']);

        $draftStatus = ClientProjectStatus::where('code', 'draft')->firstOrFail();
        $project = ClientProject::create([
            'buyer_profile_id' => $buyerProfile->id,
            'code' => 'GVR-2026-0099',
            'title' => 'Portal Async Mail Check',
            'client_project_status_id' => $draftStatus->id,
            'currency' => 'IDR',
        ]);
        $project->assignees()->attach($pic->id, ['is_primary' => true, 'project_role_label' => 'Lead PIC']);

        app(ClientNotifier::class)->notifyProjectTeamChanged($project, $actor, [$pic->id], [], null, $pic->id);

        // Bell notification MUST land immediately in `notifications` table (not stuck in `jobs`).
        $this->assertSame(1, $pic->fresh()->notifications()->count());
        // Outbound email MUST be queued in `jobs` on `email` queue.
        $this->assertSame(1, DB::table('jobs')->where('queue', 'email')->count());
        $emailRun = QueueJobRun::query()->withChannelCode(QueueChannel::CODE_EMAIL)->firstOrFail();
        $this->assertSame(QueueStatus::CODE_QUEUED, $emailRun->status->code);

        // Processing queue tick delivers the email and marks run completed.
        $this->artisan('gavreka:queue-tick')->assertExitCode(0);
        Mail::assertSent(ClientEventMail::class);
        $this->assertSame(QueueStatus::CODE_COMPLETED, $emailRun->fresh(['status'])->status->code);
    }

    public function test_rbac_enforces_queue_permissions_and_protects_core_masters(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner');

        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $writer = User::factory()->create();
        $writer->assignRole('Content Writer');

        $viewOnlyRole = Role::create(['name' => 'Queue Viewer', 'guard_name' => 'web']);
        $viewOnlyRole->syncPermissions(['dashboard.access', 'queues.view']);
        $viewer = User::factory()->create();
        $viewer->assignRole($viewOnlyRole);

        ProcessBatchItemJob::dispatch('RBAC Test Job', ['1'], QueueChannel::CODE_SYSTEM);
        $run = QueueJobRun::firstOrFail();
        $emailChannel = QueueChannel::where('code', QueueChannel::CODE_EMAIL)->firstOrFail();

        // Owner: full access
        $this->assertTrue($owner->can('viewAny', QueueJobRun::class));
        $this->assertTrue($owner->can('retry', $run));
        $this->assertTrue($owner->can('cancel', $run));
        $this->assertTrue($owner->can('dispatch', QueueJobRun::class));
        $this->assertTrue($owner->can('create', QueueChannel::class));

        // Admin: operational queue controls, no manage & no forceDelete
        $this->assertTrue($admin->can('viewAny', QueueJobRun::class));
        $this->assertTrue($admin->can('retry', $run));
        $this->assertTrue($admin->can('cancel', $run));
        $this->assertFalse($admin->can('create', QueueChannel::class));
        $this->assertFalse($admin->can('update', $emailChannel));
        $run->delete();
        $this->assertTrue($owner->can('forceDelete', $run));
        $this->assertFalse($admin->can('forceDelete', $run));
        $run->restore();

        // View-only role: view only, no retry/cancel/dispatch/delete
        $this->assertTrue($viewer->can('viewAny', QueueJobRun::class));
        $this->assertFalse($viewer->can('retry', $run));
        $this->assertFalse($viewer->can('cancel', $run));
        $this->assertFalse($viewer->can('dispatch', QueueJobRun::class));
        $this->assertFalse($viewer->can('delete', $run));

        // Writer: completely blocked
        $this->actingAs($writer);
        $this->get(QueueJobRunResource::getUrl('index'))->assertForbidden();
        $this->get(QueueChannelResource::getUrl('index'))->assertForbidden();

        // Core channel cannot be renamed, deactivated, or deleted
        $this->actingAs($owner);
        $this->assertThrows(fn () => $emailChannel->update(['code' => 'mail_custom']), ValidationException::class);
        $this->assertThrows(fn () => $emailChannel->fresh()->update(['is_active' => false]), ValidationException::class);
        $this->assertThrows(fn () => $emailChannel->fresh()->delete(), ValidationException::class);

        // Core status cannot be deleted
        $queuedStatus = QueueStatus::where('code', QueueStatus::CODE_QUEUED)->firstOrFail();
        $this->assertThrows(fn () => $queuedStatus->delete(), ValidationException::class);

        // Custom channel can be created and deleted when unused
        $custom = QueueChannel::create([
            'code' => 'export',
            'queue_name' => 'export',
            'name' => ['id' => 'Antrean Ekspor', 'en' => 'Export Queue'],
            'color' => 'info',
            'icon' => 'heroicon-o-arrow-down-tray',
            'priority' => 40,
            'default_max_tries' => 3,
            'default_timeout_seconds' => 180,
            'sort_order' => 90,
            'is_active' => true,
            'is_system' => false,
        ]);
        $this->assertTrue($custom->delete());
    }

    public function test_filament_queue_list_channel_filter_detail_and_navigation_badge_work(): void
    {
        $owner = $this->actingAsRole('Owner');

        ProcessBatchItemJob::dispatch('Payment Sync Run', ['inv-1', 'inv-2'], QueueChannel::CODE_PAYMENT);
        try {
            FailingSecretTestJob::dispatch('SMTP auth failed');
        } catch (\RuntimeException) {
            // Expected on sync queue.
        }

        $paymentRun = QueueJobRun::query()->withChannelCode(QueueChannel::CODE_PAYMENT)->firstOrFail();
        $failedRun = QueueJobRun::query()->withStatusCode(QueueStatus::CODE_FAILED)->firstOrFail();

        $this->assertSame('1', QueueJobRunResource::getNavigationBadge());
        $this->assertSame('danger', QueueJobRunResource::getNavigationBadgeColor());

        Livewire::test(QueueList::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$paymentRun, $failedRun])
            ->call('selectChannel', QueueChannel::CODE_PAYMENT)
            ->assertCanSeeTableRecords([$paymentRun])
            ->assertCanNotSeeTableRecords([$failedRun])
            ->call('selectChannel', 'all')
            ->assertCanSeeTableRecords([$paymentRun, $failedRun]);

        Livewire::test(QueueView::class, ['record' => $failedRun->getRouteKey()])
            ->assertOk()
            ->assertSee($failedRun->reference_code)
            ->assertSee($failedRun->display_name);

        $this->get(QueueChannelResource::getUrl('index'))->assertOk();
    }

    public function test_operational_health_dashboard_user_references_audit_and_manual_retention(): void
    {
        $owner = $this->actingAsRole('Owner');
        $triggerUser = User::factory()->create();

        // Completed old run (45 days old) + active old run (must NEVER be pruned)
        $completedStatus = QueueStatus::where('code', QueueStatus::CODE_COMPLETED)->firstOrFail();
        $queuedStatus = QueueStatus::where('code', QueueStatus::CODE_QUEUED)->firstOrFail();
        $failedStatus = QueueStatus::where('code', QueueStatus::CODE_FAILED)->firstOrFail();
        $systemChannel = QueueChannel::where('code', QueueChannel::CODE_SYSTEM)->firstOrFail();

        $oldCompleted = QueueJobRun::create([
            'queue_channel_id' => $systemChannel->id,
            'queue_status_id' => $completedStatus->id,
            'connection' => 'database',
            'queue_name' => 'default',
            'job_class' => RunOperationalHealthJob::class,
            'display_name' => 'Old Completed Job',
            'progress_percent' => 100,
            'queued_at' => now('UTC')->subDays(45),
            'finished_at' => now('UTC')->subDays(45),
            'triggered_by' => $triggerUser->id,
            'triggered_by_name' => $triggerUser->name,
        ]);

        $oldFailed = QueueJobRun::create([
            'queue_channel_id' => $systemChannel->id,
            'queue_status_id' => $failedStatus->id,
            'connection' => 'database',
            'queue_name' => 'default',
            'job_class' => RunOperationalHealthJob::class,
            'display_name' => 'Old Failed Job',
            'progress_percent' => 30,
            'queued_at' => now('UTC')->subDays(45),
            'finished_at' => now('UTC')->subDays(45),
        ]);

        $activeOld = QueueJobRun::create([
            'queue_channel_id' => $systemChannel->id,
            'queue_status_id' => $queuedStatus->id,
            'connection' => 'database',
            'queue_name' => 'default',
            'job_class' => RunOperationalHealthJob::class,
            'display_name' => 'Still Active Job',
            'progress_percent' => 0,
            'queued_at' => now('UTC')->subDays(45),
        ]);

        // OperationalHealth & DashboardMetrics
        $health = app(OperationalHealth::class)->report();
        $this->assertArrayHasKey('queue_worker', $health['checks']);
        $this->assertSame(1, $health['checks']['queue_worker']['details']['failed']);
        $this->assertSame(1, $health['checks']['retention']['details']['queue_candidates']);

        $dashQueues = DashboardMetrics::make(30)->queues();
        $this->assertNotNull($dashQueues);
        $this->assertSame(1, $dashQueues['active']);
        $this->assertSame(1, $dashQueues['failed']);

        // UserReferences blocks forceDelete when user triggered queue runs
        $this->assertContains('queue_job_runs', UserReferences::for($triggerUser));

        // AuditPresentation resolves queue_channel_id & queue_status_id labels
        $activity = Activity::query()->latest('created_at')->first();
        if ($activity) {
            $presented = AuditPresentation::present($activity);
            $this->assertIsArray($presented['rows']);
        }

        // Dry run keeps everything
        $this->artisan('gavreka:prune-queues')->assertExitCode(0);
        $this->assertSame(3, QueueJobRun::withTrashed()->count());

        // --force prunes old completed only; keeps old failed and active
        $this->artisan('gavreka:prune-queues', ['--force' => true])->assertExitCode(0);
        $this->assertNull(QueueJobRun::withTrashed()->find($oldCompleted->id));
        $this->assertNotNull(QueueJobRun::withTrashed()->find($oldFailed->id));
        $this->assertNotNull(QueueJobRun::withTrashed()->find($activeOld->id));

        // --force --include-failed prunes old failed, still protects active job
        $this->artisan('gavreka:prune-queues', ['--force' => true, '--include-failed' => true])->assertExitCode(0);
        $this->assertNull(QueueJobRun::withTrashed()->find($oldFailed->id));
        $this->assertNotNull(QueueJobRun::withTrashed()->find($activeOld->id));
    }
}

class FailingSecretTestJob extends ManagedJob
{
    public function __construct(public string $errorMessage)
    {
        parent::__construct();
    }

    public function queueChannelCode(): string
    {
        return QueueChannel::CODE_EMAIL;
    }

    public function displayTitle(): string
    {
        return 'Failing Secret Payload Job';
    }

    public function safePayloadSummary(): array
    {
        return [
            'api_key' => 'super_secret_api_key_xyz',
            'target' => 'diagnostics',
        ];
    }

    public function handle(): void
    {
        $this->reportProgress(35, 'Connecting to remote endpoint');
        throw new \RuntimeException($this->errorMessage);
    }
}

class CooperativeCancelTestJob extends ManagedJob
{
    public function queueChannelCode(): string
    {
        return QueueChannel::CODE_SYSTEM;
    }

    public function displayTitle(): string
    {
        return 'Cooperative Cancel Job';
    }

    public function handle(): void
    {
        $this->checkCancellation();
    }
}
