<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteSettings as SiteSettingsPage;
use App\Filament\Resources\ContactMessageHandlers\EditRecord as EditMessage;
use App\Filament\Resources\MailSenderAccountHandlers\CreateRecord as MailSenderCreate;
use App\Filament\Resources\MailSenderAccountHandlers\EditRecord as MailSenderEdit;
use App\Filament\Resources\MailSenderAccountResource;
use App\Filament\Resources\QueueJobRunHandlers\ListRecords as QueueList;
use App\Mail\AccountVerificationMail;
use App\Mail\ClientInvitationMail;
use App\Mail\ContactReplyMail;
use App\Mail\TestEmailMail;
use App\Models\Activity;
use App\Models\ClientInvitation;
use App\Models\ClientNotificationLog;
use App\Models\ContactMessage;
use App\Models\MailSenderAccount;
use App\Models\QueueChannel;
use App\Models\QueueJobRun;
use App\Models\QueueStatus;
use App\Models\User;
use App\Services\AccountVerificationService;
use App\Services\ClientInvitationService;
use App\Services\ContactReplies;
use App\Services\ErrorTracking\ErrorRecorder;
use App\Services\MailSenderResolver;
use App\Services\Queue\QueueTracker;
use App\Services\Queue\QueueWorkflowService;
use App\Services\SiteSettings;
use App\Services\UserReferences;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class QueueOutboundAndMailSendersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        ErrorRecorder::resetGuards();
        QueueTracker::resetGuards();
        MailSenderResolver::resetMemo();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        @unlink(storage_path(QueueWorkflowService::HEARTBEAT_RELATIVE_PATH));
        MailSenderResolver::resetMemo();
        parent::tearDown();
    }

    private function actingAsRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create(array_merge(['is_active' => true], $attributes));
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    private function configureGlobalMailAndWhatsApp(): void
    {
        $settings = app(SiteSettings::class);
        $settings->put('mail_from_name', 'Gavreka Global', 'email');
        $settings->put('mail_from_address', 'noreply@gavreka.test', 'email');
        $settings->put('smtp_host', 'smtp.global.test', 'email');
        $settings->put('smtp_port', 587, 'email');
        $settings->put('smtp_scheme', 'smtp', 'email');
        $settings->put('contact_email', 'halo@gavreka.test', 'general');

        $settings->put('whatsapp_provider', 'http', 'email');
        $settings->put('whatsapp_gateway_preset', 'fonnte', 'email');
        $settings->put('whatsapp_gateway_url', 'https://api.fonnte.com/send', 'email');
        $settings->put('whatsapp_token', 'secret-wa-token-abc', 'email', true);
    }

    public function test_all_outbound_mail_and_whatsapp_flows_queue_first_on_database_driver_and_deliver_on_tick(): void
    {
        config()->set('queue.default', 'database');
        Mail::fake();
        Http::fake(['https://api.fonnte.com/send' => Http::response(['status' => true], 200)]);

        $this->configureGlobalMailAndWhatsApp();
        $owner = $this->actingAsRole('Owner', ['email' => 'owner@gavreka.test', 'phone' => '+6281234567890']);

        // 1. Test Email from Site Settings queues first
        Livewire::test(SiteSettingsPage::class)
            ->callAction('test_email')
            ->assertNotified(__('fields.test_email_queued'));

        // 2. Test WhatsApp from Site Settings queues first
        Livewire::test(SiteSettingsPage::class)
            ->mountAction('test_whatsapp')
            ->fillForm(['phone' => '+6281234567890'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified(__('fields.test_whatsapp_queued'));

        // 3. Contact Reply queues first (default queue_async_mail = true)
        $message = ContactMessage::create([
            'name' => 'Tamu',
            'email' => 'tamu@example.test',
            'subject' => 'Permintaan Proyek',
            'message' => 'Halo tim Gavreka',
        ]);
        $reply = ContactReplies::send($message, 'Re: Permintaan Proyek', 'Terima kasih sudah menghubungi kami.');
        $this->assertFalse($reply->delivered);

        // 4. Client Invitation queues first & marks delivery_status = queued
        $inviteResult = app(ClientInvitationService::class)->createInvitation($owner, [
            'email' => 'buyer.baru@example.test',
            'buyer_name' => 'Buyer Baru',
            'company_name' => 'PT Uji',
            'locale' => 'id',
        ]);
        /** @var ClientInvitation $invitation */
        $invitation = $inviteResult['invitation'];
        $this->assertSame(ClientInvitation::DELIVERY_QUEUED, $invitation->delivery_status);
        $this->assertDatabaseHas('client_notification_logs', [
            'event' => 'buyer.invited',
            'status' => ClientNotificationLog::STATUS_QUEUED,
        ]);

        // 5. Email & WhatsApp account verification OTPs queue first
        $verifier = app(AccountVerificationService::class);
        $verifier->sendEmailVerification($owner);
        $verifier->sendWhatsAppVerification($owner, '+6281299988877');

        // Nothing sent synchronously yet! Everything sits in Laravel `jobs`.
        Mail::assertNothingSent();
        Http::assertNothingSent();
        $this->assertSame(4, DB::table('jobs')->where('queue', 'email')->count());
        $this->assertSame(2, DB::table('jobs')->where('queue', 'whatsapp')->count());

        // Security check: OTP & invitation jobs MUST NOT store retry_spec or leak secrets in payload_summary.
        $inviteRun = QueueJobRun::query()->where('subject_id', $invitation->id)->firstOrFail();
        $this->assertNull($inviteRun->retry_spec);
        $this->assertStringNotContainsString($inviteResult['plain_url'], json_encode($inviteRun->payload_summary));

        $waVerifyRun = QueueJobRun::query()
            ->withChannelCode(QueueChannel::CODE_WHATSAPP)
            ->orderByDesc('id')
            ->firstOrFail();
        $this->assertNull($waVerifyRun->retry_spec);
        $this->assertArrayNotHasKey('message_length', $waVerifyRun->payload_summary ?? []);

        // Process the queue via gavreka:queue-tick
        $this->artisan('gavreka:queue-tick')->assertExitCode(0);

        $this->assertSame(0, DB::table('jobs')->count());
        Mail::assertSent(TestEmailMail::class);
        Mail::assertSent(ContactReplyMail::class);
        Mail::assertSent(ClientInvitationMail::class);
        Mail::assertSent(AccountVerificationMail::class);
        Http::assertSentCount(2);

        // Linked domain records updated to delivered/sent after worker completion
        $this->assertTrue($reply->fresh()->delivered);
        $this->assertSame(ClientInvitation::DELIVERY_SENT, $invitation->fresh()->delivery_status);
        $this->assertDatabaseHas('client_notification_logs', [
            'event' => 'buyer.invited',
            'status' => ClientNotificationLog::STATUS_SENT,
        ]);

        // All 6 tracked QueueJobRuns are completed at 100%
        $runs = QueueJobRun::query()->with('status')->get();
        $this->assertCount(6, $runs);
        foreach ($runs as $run) {
            $this->assertSame(QueueStatus::CODE_COMPLETED, $run->status->code);
            $this->assertSame(100, (int) $run->progress_percent);
        }
    }

    public function test_mail_sender_account_crud_encryption_audit_redaction_default_exclusivity_and_purpose_routing(): void
    {
        $this->configureGlobalMailAndWhatsApp();
        $owner = $this->actingAsRole('Owner');
        $staff = User::factory()->create(['name' => 'Rina Finance', 'email' => 'rina@gavreka.test', 'is_active' => true]);
        $staff->assignRole('Admin');

        // Create account 1 via Filament with custom SMTP password & is_default = true
        Livewire::test(MailSenderCreate::class)
            ->fillForm([
                'name' => 'Finance Billing',
                'user_id' => $staff->id,
                'from_name' => 'Finance Gavreka',
                'from_address' => 'billing@gavreka.test',
                'reply_to_address' => 'finance@gavreka.test',
                'purposes' => ['billing'],
                'use_custom_smtp' => true,
                'smtp_host' => 'smtp.billing.test',
                'smtp_port' => 465,
                'smtp_scheme' => 'smtps',
                'smtp_username' => 'billing@gavreka.test',
                'smtp_password' => 'my-custom-smtp-secret-999',
                'is_default' => true,
                'is_active' => true,
                'sort_order' => 10,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $billingAccount = MailSenderAccount::query()->where('from_address', 'billing@gavreka.test')->firstOrFail();

        // Stored encrypted in DB (never plaintext) & redacted in activity_log
        $rawPassword = DB::table('mail_sender_accounts')->where('id', $billingAccount->id)->value('smtp_password');
        $this->assertNotSame('my-custom-smtp-secret-999', $rawPassword);
        $this->assertSame('my-custom-smtp-secret-999', $billingAccount->smtp_password);

        $audit = Activity::query()->where('subject_id', $billingAccount->id)->where('event', 'created')->firstOrFail();
        $this->assertSame('[REDACTED]', $audit->properties['attributes']['smtp_password'] ?? null);
        $this->assertStringNotContainsString('my-custom-smtp-secret-999', json_encode($audit->properties));

        // Editing with blank smtp_password preserves existing encrypted password
        Livewire::test(MailSenderEdit::class, ['record' => $billingAccount->getRouteKey()])
            ->fillForm(['name' => 'Finance Billing Updated', 'smtp_password' => ''])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('my-custom-smtp-secret-999', $billingAccount->fresh()->smtp_password);

        // Creating second default account automatically unsets is_default on first
        $salesAccount = MailSenderAccount::create([
            'name' => 'Sales Team',
            'from_name' => 'Sales Gavreka',
            'from_address' => 'sales@gavreka.test',
            'reply_to_address' => 'sales@gavreka.test',
            'purposes' => ['contact_reply'],
            'use_custom_smtp' => false,
            'is_default' => true,
            'is_active' => true,
            'sort_order' => 20,
        ]);

        $this->assertFalse($billingAccount->fresh()->is_default);
        $this->assertTrue($salesAccount->fresh()->is_default);

        // Purpose routing: `billing` picks billingAccount (custom SMTP); `general` falls back to default (salesAccount)
        $resolver = app(MailSenderResolver::class);
        $resolvedBilling = $resolver->apply(null, 'billing');
        $this->assertNotNull($resolvedBilling);
        $this->assertSame($billingAccount->id, $resolvedBilling['account_id']);
        $this->assertSame('custom', $resolvedBilling['smtp_source']);
        $this->assertSame('smtp.billing.test', config('mail.mailers.smtp.host'));
        $this->assertSame(465, config('mail.mailers.smtp.port'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('my-custom-smtp-secret-999', config('mail.mailers.smtp.password'));

        $resolvedGeneral = $resolver->resolve(null, 'general');
        $this->assertSame($salesAccount->id, $resolvedGeneral['account_id']);
        $this->assertSame('global', $resolvedGeneral['smtp_source']);

        // UserReferences blocks force-deleting a user linked to a MailSenderAccount
        $this->assertContains('mail_sender_accounts', UserReferences::for($staff));

        // RBAC: Content Writer cannot access /admin/mail-senders
        $writer = $this->actingAsRole('Content Writer');
        $this->get(MailSenderAccountResource::getUrl('index'))->assertForbidden();
        $this->assertFalse($writer->can('viewAny', MailSenderAccount::class));
    }

    public function test_selecting_specific_user_or_mail_sender_account_controls_from_reply_to_and_queue_metadata(): void
    {
        Mail::fake();
        $this->configureGlobalMailAndWhatsApp();

        $admin = $this->actingAsRole('Owner', ['name' => 'Owner Utama', 'email' => 'owner@gavreka.test']);
        $siti = User::factory()->create(['name' => 'Siti Support', 'email' => 'siti@gavreka.test', 'is_active' => true]);
        $siti->assignRole('Admin');

        $budi = User::factory()->create(['name' => 'Budi Account', 'email' => 'budi@gavreka.test', 'is_active' => true]);
        $budi->assignRole('Admin');
        $budiAccount = MailSenderAccount::create([
            'name' => 'Budi Sales Desk',
            'user_id' => $budi->id,
            'from_name' => 'Budi — Sales Gavreka',
            'from_address' => 'budi.sales@gavreka.test',
            'reply_to_address' => 'budi.direct@gavreka.test',
            'use_custom_smtp' => true,
            'smtp_host' => 'smtp.budi.test',
            'smtp_port' => 465,
            'smtp_scheme' => 'smtps',
            'smtp_username' => 'budi.sales@gavreka.test',
            'smtp_password' => 'budi-top-secret-password',
            'is_active' => true,
        ]);

        // 1. Contact Reply choosing Staff User without custom MailSenderAccount (`user:<uuid>`)
        $contact = ContactMessage::create([
            'name' => 'Klien A',
            'email' => 'klien.a@example.test',
            'subject' => 'Tanya Harga',
            'message' => 'Berapa estimasi website?',
        ]);

        Livewire::test(EditMessage::class, ['record' => $contact->id])
            ->mountAction('reply')
            ->setActionData([
                'mail_sender' => MailSenderResolver::keyForUser($siti),
                'subject' => 'Re: Tanya Harga',
                'body' => 'Halo, saya Siti akan membantu estimasi Anda.',
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified(__('editor.reply_sent'));

        Mail::assertSent(ContactReplyMail::class, function (ContactReplyMail $mail): bool {
            return $mail->hasTo('klien.a@example.test')
                && collect($mail->from)->contains(fn (array $f): bool => ($f['address'] ?? null) === 'noreply@gavreka.test')
                && $mail->hasReplyTo('siti@gavreka.test');
        });

        $replyRun = QueueJobRun::query()->withChannelCode(QueueChannel::CODE_EMAIL)->latest('created_at')->firstOrFail();
        $this->assertSame('Siti Support', $replyRun->result_summary['sender_user'] ?? null);
        $this->assertSame('global', $replyRun->result_summary['smtp_source'] ?? null);

        // 2. Test Email choosing MailSenderAccount (`account:<uuid>`) with custom SMTP
        Livewire::test(SiteSettingsPage::class)
            ->mountAction('test_email')
            ->setActionData([
                'mail_sender' => MailSenderResolver::keyForAccount($budiAccount),
                'recipient_email' => 'qa.inbox@example.test',
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified(__('fields.test_email_sent'));

        Mail::assertSent(TestEmailMail::class, function (TestEmailMail $mail): bool {
            $html = $mail->render();
            $this->assertStringContainsString('budi.sales@gavreka.test', $html);
            $this->assertStringContainsString('smtp.budi.test', $html);
            $this->assertStringNotContainsString('budi-top-secret-password', $html);

            return $mail->hasTo('qa.inbox@example.test')
                && collect($mail->from)->contains(fn (array $f): bool => ($f['address'] ?? null) === 'budi.sales@gavreka.test')
                && $mail->hasReplyTo('budi.direct@gavreka.test');
        });

        $testRun = QueueJobRun::query()->withChannelCode(QueueChannel::CODE_EMAIL)->orderByDesc('id')->firstOrFail();
        $this->assertSame('Budi Account', $testRun->result_summary['sender_user'] ?? null);
        $this->assertSame('custom', $testRun->result_summary['smtp_source'] ?? null);
        $this->assertStringNotContainsString('budi-top-secret-password', json_encode($testRun->payload_summary));
        $this->assertStringNotContainsString('budi-top-secret-password', json_encode($testRun->result_summary));

        // 3. Client Invitation & Resend with chosen user sender (`user:<budi>`) resolves to Budi's linked MailSenderAccount
        $created = app(ClientInvitationService::class)->createInvitation($admin, [
            'email' => 'prospek@example.test',
            'buyer_name' => 'Prospek',
            'locale' => 'id',
            'mail_sender' => MailSenderResolver::keyForUser($budi),
        ]);
        Mail::assertSent(ClientInvitationMail::class, fn (ClientInvitationMail $m) => collect($m->from)->contains(fn (array $f): bool => ($f['address'] ?? null) === 'budi.sales@gavreka.test') && $m->hasReplyTo('budi.direct@gavreka.test'));

        app(ClientInvitationService::class)->resend($admin, $created['invitation'], MailSenderResolver::keyForUser($siti));
        Mail::assertSent(ClientInvitationMail::class, fn (ClientInvitationMail $m) => $m->hasReplyTo('siti@gavreka.test'));
    }

    public function test_queue_list_header_dispatch_actions_queue_email_whatsapp_and_payment_reconcile(): void
    {
        config()->set('queue.default', 'database');
        Mail::fake();
        Http::fake(['https://api.fonnte.com/send' => Http::response(['status' => true], 200)]);

        $this->configureGlobalMailAndWhatsApp();
        $owner = $this->actingAsRole('Owner', ['name' => 'Owner Dispatch', 'email' => 'owner@gavreka.test', 'phone' => '+6281234567890']);

        $staff = User::factory()->create(['name' => 'Andi Operasional', 'email' => 'andi@gavreka.test', 'is_active' => true]);
        $staff->assignRole('Admin');

        Livewire::test(QueueList::class)
            ->assertOk()
            ->callAction('dispatchEmail', data: [
                'mail_sender' => MailSenderResolver::keyForUser($staff),
                'recipient_email' => 'target@example.test',
                'subject' => 'Pengumuman Sistem',
                'body' => 'Halo, ini pesan email yang dikirim via antrean.',
            ])
            ->assertHasNoActionErrors()
            ->callAction('dispatchWhatsApp', data: [
                'phone' => '+6281234567890',
                'message' => 'Halo dari antrean WhatsApp Gavreka.',
            ])
            ->assertHasNoActionErrors()
            ->callAction('dispatchPaymentReconcile')
            ->assertHasNoActionErrors();

        $this->assertSame(1, DB::table('jobs')->where('queue', 'email')->count());
        $this->assertSame(1, DB::table('jobs')->where('queue', 'whatsapp')->count());
        $this->assertSame(1, DB::table('jobs')->where('queue', 'payment')->count());

        // Process via the Queue UI button
        Livewire::test(QueueList::class)
            ->callAction('processQueue');

        $this->assertSame(0, DB::table('jobs')->count());
        Http::assertSent(fn (HttpRequest $r) => $r['target'] === '6281234567890' && str_contains((string) $r['message'], 'antrean WhatsApp'));

        $emailRun = QueueJobRun::query()->withChannelCode(QueueChannel::CODE_EMAIL)->with('status')->firstOrFail();
        $this->assertSame(QueueStatus::CODE_COMPLETED, $emailRun->status->code);
        $this->assertSame('Andi Operasional', $emailRun->result_summary['sender_user'] ?? null);

        $this->assertSame(3, Activity::query()->where('event', 'queue_job_dispatched')->count());

        // Unauthorized user cannot invoke dispatch methods on QueueWorkflowService
        $writer = $this->actingAsRole('Content Writer');
        $workflow = app(QueueWorkflowService::class);
        try {
            $workflow->dispatchEmail($writer, 'a@b.test', 'Subj', 'Body');
            $this->fail('Expected 403 for unauthorized dispatchEmail.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_site_settings_per_purpose_mail_sender_routing_and_strict_enforcement(): void
    {
        Mail::fake();
        $this->configureGlobalMailAndWhatsApp();
        $owner = $this->actingAsRole('Owner', ['email' => 'owner@gavreka.test']);

        $csUser = User::factory()->create(['name' => 'Dewi CS', 'email' => 'dewi.cs@gavreka.test', 'is_active' => true]);
        $csUser->assignRole('Admin');

        $inviteAccount = MailSenderAccount::create([
            'name' => 'Onboarding Desk',
            'from_name' => 'Gavreka Onboarding',
            'from_address' => 'onboarding@gavreka.test',
            'reply_to_address' => 'onboarding@gavreka.test',
            'use_custom_smtp' => true,
            'smtp_host' => 'smtp.onboarding.test',
            'smtp_port' => 587,
            'smtp_scheme' => 'smtp',
            'smtp_username' => 'onboarding@gavreka.test',
            'smtp_password' => 'onboarding-secret-123',
            'is_active' => true,
        ]);

        $billingAccount = MailSenderAccount::create([
            'name' => 'Finance Billing',
            'from_name' => 'Finance Gavreka',
            'from_address' => 'finance@gavreka.test',
            'reply_to_address' => 'finance@gavreka.test',
            'use_custom_smtp' => true,
            'smtp_host' => 'smtp.finance.test',
            'smtp_port' => 465,
            'smtp_scheme' => 'smtps',
            'smtp_username' => 'finance@gavreka.test',
            'smtp_password' => 'finance-secret-456',
            'is_active' => true,
        ]);

        // Save per-type routing rules directly in SiteSettings -> Email
        Livewire::test(SiteSettingsPage::class)
            ->fillForm([
                'mail_sender_contact_reply' => MailSenderResolver::keyForUser($csUser),
                'mail_sender_invitation' => MailSenderResolver::keyForAccount($inviteAccount),
                'mail_sender_billing' => MailSenderResolver::keyForAccount($billingAccount),
                'mail_sender_strict' => false,
            ])
            ->call('save')
            ->assertHasNoErrors();

        $resolver = app(MailSenderResolver::class);
        $this->assertFalse($resolver->isLockedFor('contact_reply'));
        $this->assertSame('dewi.cs@gavreka.test', $resolver->resolve(null, 'contact_reply')['reply_to']);
        $this->assertSame('onboarding@gavreka.test', $resolver->resolve(null, 'invitation')['from_address']);
        $this->assertSame('finance@gavreka.test', $resolver->resolve(null, 'billing')['from_address']);

        // Contact reply without choosing a sender automatically follows the `contact_reply` rule (Dewi CS)
        $message = ContactMessage::create([
            'name' => 'Calon Klien',
            'email' => 'calon@example.test',
            'subject' => 'Halo',
            'message' => 'Ingin diskusi.',
        ]);
        ContactReplies::send($message, 'Re: Halo', 'Siap, Dewi CS di sini.');
        Mail::assertSent(ContactReplyMail::class, fn (ContactReplyMail $m) => $m->hasReplyTo('dewi.cs@gavreka.test'));

        // Enable strict mode -> manual overrides are ignored server-side for mapped purposes!
        Livewire::test(SiteSettingsPage::class)
            ->fillForm(['mail_sender_strict' => true])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue($resolver->isLockedFor('invitation'));
        $this->assertTrue($resolver->isLockedFor('contact_reply'));
        $this->assertFalse($resolver->isLockedFor('general')); // unmapped remains unlocked

        // Even when caller tries to override sender to `billingAccount`, strict mode enforces `inviteAccount` for invitations!
        app(ClientInvitationService::class)->createInvitation($owner, [
            'email' => 'buyer.strict@example.test',
            'buyer_name' => 'Buyer Strict',
            'locale' => 'id',
            'mail_sender' => MailSenderResolver::keyForAccount($billingAccount),
        ]);

        Mail::assertSent(ClientInvitationMail::class, fn (ClientInvitationMail $m) => collect($m->from)->contains(fn (array $f): bool => ($f['address'] ?? null) === 'onboarding@gavreka.test') && $m->hasReplyTo('onboarding@gavreka.test'));

        // Quick-add MailSenderAccount directly from SiteSettings -> Email section action
        Livewire::test(SiteSettingsPage::class)
            ->callAction(TestAction::make('addMailSender')->schemaComponent('sender_primary', 'form'), data: [
                'name' => 'Support Quick Add',
                'from_name' => 'Support Gavreka',
                'from_address' => 'support.quick@gavreka.test',
                'reply_to_address' => 'support.quick@gavreka.test',
                'use_custom_smtp' => false,
            ])
            ->assertHasNoActionErrors()
            ->assertNotified(__('mail_senders.notices.sender_added'));

        $this->assertDatabaseHas('mail_sender_accounts', [
            'name' => 'Support Quick Add',
            'from_address' => 'support.quick@gavreka.test',
            'is_active' => 1,
        ]);
    }
}
