<?php

namespace Tests\Feature;

use App\Filament\Resources\ClientProjectHandlers\EditRecord as EditClientProject;
use App\Filament\Resources\ClientProjectHandlers\ViewRecord as ViewAdminClientProject;
use App\Filament\Shared\PermissionGrants;
use App\Models\Activity;
use App\Models\BuyerProfile;
use App\Models\ClientAttachment;
use App\Models\ClientPaymentStatus;
use App\Models\ClientPaymentSubmission;
use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentWebhookLog;
use App\Models\ClientProject;
use App\Models\ClientProjectBuyer;
use App\Models\ClientProjectStatus;
use App\Models\ContactStatus;
use App\Models\MailSenderAccount;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\PaymentGateway;
use App\Models\PublicationStatus;
use App\Models\QueueChannel;
use App\Models\QueueJobRun;
use App\Models\QueueStatus;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditPresentation;
use App\Services\ClientNotifier;
use App\Services\ClientPaymentService;
use App\Services\ClientProjectWorkflow;
use App\Services\ErrorTracking\ErrorSanitizer;
use App\Services\MailSenderResolver;
use App\Services\Retention;
use App\Services\SiteSettings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class FullPlatformAuditFixesTest extends TestCase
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

    /** @return array{owner: User, admin: User, developer: User, buyer: User, profile: BuyerProfile, project: ClientProject} */
    private function makeProjectFixture(string $statusCode = 'in_progress'): array
    {
        $owner = $this->makeUser('Owner');
        $admin = $this->makeUser('Admin');
        $developer = $this->makeUser('Project Developer');
        $buyer = $this->makeUser('Buyer');
        $profile = BuyerProfile::create([
            'user_id' => $buyer->id,
            'company_name' => 'PT Audit Klien',
        ]);

        $statusId = ClientProjectStatus::where('code', $statusCode)->value('id');
        $project = ClientProject::create([
            'buyer_profile_id' => $profile->id,
            'code' => 'GVR-AUD-'.strtoupper(substr(md5((string) microtime(true)), 0, 6)),
            'title' => 'Proyek Audit Platform',
            'currency' => 'IDR',
            'initial_amount' => 10_000_000,
            'active_total_amount' => 10_000_000,
            'client_project_status_id' => $statusId,
            'internal_notes' => 'CONFIDENTIAL_INTERNAL_NOTE_TOKEN',
            'estimated_start_date' => now()->toDateString(),
            'estimated_end_date' => now()->addDays(30)->toDateString(),
        ]);

        $project->assignees()->sync([
            $developer->id => ['is_primary' => true, 'project_role_label' => 'Dev'],
        ]);

        ClientProjectBuyer::create([
            'client_project_id' => $project->id,
            'user_id' => $buyer->id,
            'invited_by' => $admin->id,
            'is_primary' => true,
            'accepted_at' => now(),
        ]);

        return compact('owner', 'admin', 'developer', 'buyer', 'profile', 'project');
    }

    public function test_non_owner_cannot_modify_owner_user_and_owner_role_permissions_are_immutable(): void
    {
        $owner = $this->makeUser('Owner');
        $admin = $this->makeUser('Admin');
        $ownerRole = Role::where('name', 'Owner')->firstOrFail();

        $this->assertFalse(Gate::forUser($admin)->allows('update', $owner));
        $this->assertFalse(Gate::forUser($admin)->allows('delete', $owner));
        $this->assertFalse(Gate::forUser($admin)->allows('restore', $owner));
        $this->assertFalse(Gate::forUser($admin)->allows('forceDelete', $owner));
        $this->assertFalse(Gate::forUser($admin)->allows('delete', $ownerRole));

        $this->assertTrue(Gate::forUser($owner)->allows('update', $owner));

        $beforeCount = $ownerRole->permissions()->count();
        $this->actingAs($admin);
        PermissionGrants::sync($ownerRole, []);
        $this->assertSame($beforeCount, $ownerRole->fresh()->permissions()->count());
    }

    public function test_developer_without_financial_or_internal_note_permissions_cannot_access_guarded_actions_or_internal_notes(): void
    {
        $fx = $this->makeProjectFixture();
        $limitedRole = Role::create(['name' => 'Limited Project Editor', 'guard_name' => 'web']);
        $limitedRole->syncPermissions(['dashboard.access', 'client_projects.view', 'client_projects.update']);
        $limitedUser = $this->makeUser('Limited Project Editor');
        $fx['project']->assignees()->attach($limitedUser->id, ['is_primary' => false, 'project_role_label' => 'Support']);

        $this->actingAs($limitedUser);

        $this->assertFalse($limitedUser->can('client_progress.internal_note'));
        $this->assertFalse($limitedUser->can('client_payments.create'));

        // EditRecord strips internal_notes from form state and prevents overwriting DB.
        Livewire::test(EditClientProject::class, ['record' => $fx['project']->getRouteKey()])
            ->assertOk()
            ->assertDontSee('CONFIDENTIAL_INTERNAL_NOTE_TOKEN')
            ->set('data.title', 'Proyek Audit Updated By Limited Editor')
            ->set('data.internal_notes', 'TAMPERED_NOTE')
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $fx['project']->fresh();
        $this->assertSame('Proyek Audit Updated By Limited Editor', $fresh->title);
        $this->assertSame('CONFIDENTIAL_INTERNAL_NOTE_TOKEN', $fresh->internal_notes);

        // ViewRecord hides unauthorized financial & internal-note actions.
        Livewire::test(ViewAdminClientProject::class, ['record' => $fx['project']->getRouteKey()])
            ->assertOk()
            ->assertActionHidden('createPaymentTerm')
            ->assertActionHidden('postInternalNote');
    }

    public function test_dry_run_trash_pruning_preserves_physical_client_attachment_file_on_disk(): void
    {
        Storage::fake('local');
        $fx = $this->makeProjectFixture();
        $path = 'client-attachments/'.$fx['project']->id.'/spec-sheet.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 audit dry run test');

        $attachment = ClientAttachment::create([
            'client_project_id' => $fx['project']->id,
            'attachable_type' => ClientProject::class,
            'attachable_id' => $fx['project']->id,
            'disk' => 'local',
            'path' => $path,
            'original_name' => 'spec-sheet.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 26,
            'sha256' => hash('sha256', '%PDF-1.4 audit dry run test'),
            'uploaded_by' => $fx['admin']->id,
        ]);

        $attachment->delete();
        DB::table('client_attachments')
            ->where('id', $attachment->id)
            ->update(['deleted_at' => now()->subDays(45)]);

        app(SiteSettings::class)->put('trash_retention_days', '30', 'operations');

        $dryRun = app(Retention::class)->pruneTrash(false);
        $this->assertGreaterThanOrEqual(1, $dryRun['deleted']);
        $this->assertTrue(Storage::disk('local')->exists($path));
        $this->assertDatabaseHas('client_attachments', ['id' => $attachment->id]);

        $executed = app(Retention::class)->pruneTrash(true);
        $this->assertGreaterThanOrEqual(1, $executed['deleted']);
        $this->assertDatabaseMissing('client_attachments', ['id' => $attachment->id]);
    }

    public function test_maintenance_mode_allows_livewire_hashed_endpoints_and_payment_webhooks(): void
    {
        $normalHome = $this->get('/id');
        $normalHome->assertOk();
        $normalHome->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        app(SiteSettings::class)->put('maintenance', '1', 'site');

        $home = $this->get('/id');
        $home->assertStatus(503);

        // Payment webhooks bypass maintenance 503 (missing gateway resolves as 404, not 503).
        $webhook = $this->postJson('/webhooks/payments/nonexistent-gateway', []);
        $this->assertNotSame(503, $webhook->getStatusCode());

        // Livewire 4 hashed endpoints bypass maintenance 503.
        $lw = $this->postJson('/livewire-a1b2c3d4/update', []);
        $this->assertNotSame(503, $lw->getStatusCode());
    }

    public function test_error_sanitizer_redacts_secret_tokens_in_url_path_segments(): void
    {
        $inviteUrl = ErrorSanitizer::sanitizeUrl('https://gavreka.test/client/invite/raw-secret-invite-token-999?token=query-secret');
        $this->assertStringNotContainsString('raw-secret-invite-token-999', $inviteUrl);
        $this->assertStringNotContainsString('query-secret', $inviteUrl);
        $this->assertStringContainsString('/client/invite/[REDACTED]', $inviteUrl);

        $verifyUrl = ErrorSanitizer::sanitizeUrl('https://gavreka.test/admin/verify-email/verify-tok-123');
        $this->assertStringNotContainsString('verify-tok-123', $verifyUrl);
        $this->assertStringContainsString('/admin/verify-email/[REDACTED]', $verifyUrl);

        $resetUrl = ErrorSanitizer::sanitizeUrl('https://gavreka.test/password-reset/reset/reset-tok-456');
        $this->assertStringNotContainsString('reset-tok-456', $resetUrl);
        $this->assertStringContainsString('/password-reset/reset/[REDACTED]', $resetUrl);
    }

    public function test_queue_job_run_blocks_retrying_jobs_carrying_ephemeral_secrets(): void
    {
        $channel = QueueChannel::where('code', 'email')->firstOrFail();
        $failedStatus = QueueStatus::where('code', 'failed')->firstOrFail();

        $otpRun = QueueJobRun::create([
            'reference_code' => 'Q-AUDIT-OTP001',
            'queue_channel_id' => $channel->id,
            'queue_status_id' => $failedStatus->id,
            'queue_name' => 'email',
            'connection_name' => 'database',
            'job_class' => 'App\\Jobs\\Email\\SendQueuedMailJob',
            'display_name' => 'OTP Verification Email',
            'failed_job_uuid' => '00000000-0000-0000-0000-000000000001',
            'payload_summary' => ['kind' => 'account_verification', 'purpose' => 'verification'],
        ]);

        $normalRun = QueueJobRun::create([
            'reference_code' => 'Q-AUDIT-GEN001',
            'queue_channel_id' => $channel->id,
            'queue_status_id' => $failedStatus->id,
            'queue_name' => 'email',
            'connection_name' => 'database',
            'job_class' => 'App\\Jobs\\Email\\SendQueuedMailJob',
            'display_name' => 'General Notification Email',
            'failed_job_uuid' => '00000000-0000-0000-0000-000000000002',
            'payload_summary' => ['purpose' => 'general'],
        ]);

        $this->assertTrue($otpRun->carriesEphemeralSecrets());
        $this->assertFalse($otpRun->canBeRetried());
        $this->assertFalse($normalRun->carriesEphemeralSecrets());
        $this->assertTrue($normalRun->canBeRetried());
    }

    public function test_audit_presentation_resolves_both_before_and_after_reference_labels(): void
    {
        $statuses = ContactStatus::orderBy('sort_order')->take(2)->get();
        $this->assertCount(2, $statuses);
        $userA = $this->makeUser('Admin', ['name' => 'Audit Before Actor']);
        $userB = $this->makeUser('Admin', ['name' => 'Audit After Actor']);

        $activity = new Activity([
            'log_name' => 'audit',
            'description' => 'updated',
            'event' => 'updated',
            'subject_type' => 'App\\Models\\ContactMessage',
            'subject_id' => '01900000-0000-7000-8000-000000000001',
            'properties' => [
                'old' => [
                    'contact_status_id' => $statuses[0]->id,
                    'assigned_to' => $userA->id,
                ],
                'attributes' => [
                    'contact_status_id' => $statuses[1]->id,
                    'assigned_to' => $userB->id,
                ],
                'changed_fields' => ['contact_status_id', 'assigned_to'],
            ],
        ]);
        $activity->created_at = now();

        $presented = AuditPresentation::present($activity);
        $byKey = collect($presented['rows'])->keyBy('key');

        $this->assertSame($statuses[0]->label, $byKey['contact_status_id']['before']['text']);
        $this->assertSame($statuses[1]->label, $byKey['contact_status_id']['after']['text']);
        $this->assertSame('Audit Before Actor', $byKey['assigned_to']['before']['text']);
        $this->assertSame('Audit After Actor', $byKey['assigned_to']['after']['text']);
    }

    public function test_scheduled_publisher_publishes_due_page_translations(): void
    {
        $scheduledId = PublicationStatus::where('code', 'scheduled')->value('id');
        $publishedId = PublicationStatus::where('code', 'published')->value('id');

        $page = Page::create(['code' => 'audit-scheduled-page']);
        $translation = PageTranslation::create([
            'page_id' => $page->id,
            'locale' => 'id',
            'title' => 'Halaman Terjadwal Audit',
            'slug' => 'halaman-terjadwal-audit',
            'body' => 'Konten halaman terjadwal.',
            'publication_status_id' => $scheduledId,
            'scheduled_at' => now()->addMinutes(5),
        ]);

        // Backdate scheduled_at so it is due now.
        DB::table('page_translations')
            ->where('id', $translation->id)
            ->update(['scheduled_at' => now()->subMinute()]);

        Artisan::call('gavreka:publish-scheduled');

        $fresh = $translation->fresh();
        $this->assertSame($publishedId, $fresh->publication_status_id);
        $this->assertNotNull($fresh->published_at);
    }

    public function test_webhook_closes_pending_manual_proofs_on_settlement_and_handles_deleted_term_gracefully(): void
    {
        Storage::fake('local');
        Mail::fake();
        $fx = $this->makeProjectFixture();
        $service = app(ClientPaymentService::class);
        $this->actingAs($fx['admin']);

        $xendit = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_XENDIT,
            'code' => 'xendit-audit-fix',
            'name' => ['id' => 'Xendit Audit', 'en' => 'Xendit Audit'],
            'mode' => PaymentGateway::MODE_PRODUCTION,
            'is_active' => true,
            'supported_currencies' => ['IDR'],
            'production_server_key' => 'xnd_production_secret_audit',
            'production_webhook_secret' => 'xnd_cb_audit_token',
        ]);

        $manual = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_MANUAL,
            'code' => 'manual-audit-fix',
            'name' => ['id' => 'BCA Manual', 'en' => 'BCA Manual'],
            'mode' => PaymentGateway::MODE_PRODUCTION,
            'is_active' => true,
            'supported_currencies' => ['IDR'],
            'production_extra_config' => [
                'bank_name' => 'BCA',
                'account_number' => '1234567890',
                'account_holder' => 'PT Gavreka',
            ],
        ]);

        $term1 = $service->createTerm($fx['project'], $fx['admin'], [
            'title' => 'Termin 1',
            'amount' => 4_000_000,
        ]);
        $term2 = $service->createTerm($fx['project'], $fx['admin'], [
            'title' => 'Termin 2',
            'amount' => 3_000_000,
        ]);

        Http::fake([
            'https://api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv_xendit_audit_1',
                'invoice_url' => 'https://checkout.xendit.co/web/inv_xendit_audit_1',
            ], 200),
        ]);

        $tx1 = $service->initiateGatewayCheckout($term1, $xendit, $fx['buyer'])['transaction'];
        $tx2 = $service->initiateGatewayCheckout($term2, $xendit, $fx['buyer'])['transaction'];

        // Buyer also uploaded a manual transfer proof before gateway webhook arrived.
        $proofFile = UploadedFile::fake()->image('proof.png', 100, 100);
        $submission = $service->submitManualProof($term1, $fx['buyer'], [
            'payment_gateway_id' => $manual->id,
            'transfer_amount' => 4_000_000,
            'transfer_date' => now('Asia/Jakarta')->toDateString(),
            'sender_bank_name' => 'BCA',
            'sender_account_name' => 'Buyer Audit',
        ], [$proofFile]);

        // Settle term1 via Xendit webhook -> term1 becomes paid AND pending manual proof is closed.
        $this->withHeaders(['x-callback-token' => 'xnd_cb_audit_token'])
            ->postJson('/webhooks/payments/'.$xendit->code, [
                'id' => 'inv_xendit_audit_1',
                'external_id' => $tx1->order_id,
                'status' => 'PAID',
                'amount' => 4_000_000,
                'currency' => 'IDR',
            ])
            ->assertOk();

        $this->assertTrue($term1->fresh()->isPaid());
        $this->assertSame(ClientPaymentSubmission::STATUS_REJECTED, $submission->fresh()->review_status);

        // Soft-delete term2, then send webhook -> returns 422 gracefully (no 500) and records rejected_mismatch log.
        $term2->delete();
        $this->withHeaders(['x-callback-token' => 'xnd_cb_audit_token'])
            ->postJson('/webhooks/payments/'.$xendit->code, [
                'id' => 'inv_xendit_audit_2',
                'external_id' => $tx2->order_id,
                'status' => 'PAID',
                'amount' => 3_000_000,
                'currency' => 'IDR',
            ])
            ->assertStatus(422);

        $this->assertDatabaseHas('client_payment_webhook_logs', [
            'external_order_id' => $tx2->order_id,
            'processing_status' => ClientPaymentWebhookLog::STATUS_REJECTED_MISMATCH,
        ]);
    }

    public function test_client_notifier_suppresses_payment_notifications_for_draft_projects(): void
    {
        Mail::fake();
        $fx = $this->makeProjectFixture('draft');
        $service = app(ClientPaymentService::class);
        $this->actingAs($fx['admin']);

        $term = $service->createTerm($fx['project'], $fx['admin'], [
            'title' => 'Draft DP',
            'amount' => 2_000_000,
        ]);

        // Reset any notifications and assert buyer receives none for draft projects.
        DB::table('notifications')->delete();
        app(ClientNotifier::class)->notifyInvoiceIssued($term);
        app(ClientNotifier::class)->notifyPaymentOutcome($term, true);

        $this->assertSame(0, $fx['buyer']->notifications()->count());
        Mail::assertNothingSent();
    }

    public function test_mail_sender_resolver_restores_global_config_and_channel_icon_falls_back_safely(): void
    {
        app(SiteSettings::class)->put('smtp_host', 'smtp.global.test', 'email');
        app(SiteSettings::class)->put('smtp_port', '587', 'email');
        app(SiteSettings::class)->put('mail_from_address', 'global@gavreka.test', 'email');
        app(SiteSettings::class)->put('mail_from_name', 'Gavreka Global', 'email');

        $account = MailSenderAccount::create([
            'name' => 'Billing Custom SMTP',
            'from_name' => 'Billing Team',
            'from_address' => 'billing@gavreka.test',
            'use_custom_smtp' => true,
            'smtp_host' => 'smtp.custom.test',
            'smtp_port' => 465,
            'smtp_scheme' => 'smtps',
            'is_active' => true,
        ]);

        $resolver = app(MailSenderResolver::class);
        $resolver->apply('account:'.$account->id, null);
        $this->assertSame('smtp.custom.test', config('mail.mailers.smtp.host'));
        $this->assertSame('billing@gavreka.test', config('mail.from.address'));

        $resolver->restoreGlobal();
        $this->assertSame('smtp.global.test', config('mail.mailers.smtp.host'));
        $this->assertSame('global@gavreka.test', config('mail.from.address'));

        $this->assertSame('heroicon-o-queue-list', QueueChannel::resolveSafeIcon('heroicon-o-definitely-nonexistent-icon'));
        $this->assertSame('heroicon-o-envelope', QueueChannel::resolveSafeIcon('heroicon-o-envelope'));
    }

    public function test_sandbox_paid_is_excluded_from_remaining_total_and_zero_delta_addendum_is_rejected(): void
    {
        $fx = $this->makeProjectFixture();
        $paidStatusId = ClientPaymentStatus::where('code', 'paid')->value('id');

        ClientPaymentTerm::create([
            'client_project_id' => $fx['project']->id,
            'invoice_number' => 'INV/AUD/SB/0001',
            'title' => 'Sandbox DP',
            'amount' => 4_000_000,
            'currency' => 'IDR',
            'issued_at' => now(),
            'payment_status_id' => $paidStatusId,
            'paid_at' => now(),
            'paid_mode' => ClientPaymentTerm::PAID_MODE_SANDBOX,
        ]);

        $summary = $fx['project']->fresh()->paymentSummary();
        $this->assertSame(0, $summary['production_paid_total']);
        $this->assertSame(4_000_000, $summary['sandbox_paid_total']);
        $this->assertSame(10_000_000, $summary['remaining_total']);

        $this->expectException(ValidationException::class);
        app(ClientProjectWorkflow::class)->proposeAddendum($fx['project'], $fx['admin'], [
            'title' => 'Empty Addendum',
            'amount_delta' => 0,
            'days_delta' => 0,
        ]);
    }
}
