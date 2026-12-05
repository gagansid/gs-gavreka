<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Filament\Resources\SystemErrorLogResource;
use App\Jobs\Email\SendQueuedMailJob;
use App\Jobs\WhatsApp\SendWhatsAppMessageJob;
use App\Models\BuyerProfile;
use App\Models\ClientPaymentStatus;
use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\ClientProgressUpdate;
use App\Models\ClientProject;
use App\Models\ClientProjectBuyer;
use App\Models\ClientProjectStatus;
use App\Models\MailSenderAccount;
use App\Models\PaymentGateway;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\PublicationStatus;
use App\Models\User;
use App\Services\AccountRecoveryCodes;
use App\Services\ClientAttachmentService;
use App\Services\ClientPaymentService;
use App\Services\ClientProgressService;
use App\Services\ErrorTracking\ErrorSanitizer;
use App\Services\SiteSettings;
use App\Services\WhatsAppChannel;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SecurityWave1HardeningTest extends TestCase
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
    private function makeProjectFixture(): array
    {
        $admin = $this->makeUser('Admin');
        $buyer = $this->makeUser('Buyer');
        $profile = BuyerProfile::create([
            'user_id' => $buyer->id,
            'company_name' => 'PT Wave 1 Security',
        ]);
        $statusId = ClientProjectStatus::where('code', 'in_progress')->value('id');
        $project = ClientProject::create([
            'buyer_profile_id' => $profile->id,
            'code' => 'GVR-SEC-'.strtoupper(substr(md5((string) microtime(true)), 0, 6)),
            'title' => 'Proyek Security Wave 1',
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

    public function test_whatsapp_channel_blocks_ssrf_targets_and_supports_explicit_allowlist(): void
    {
        $wa = app(WhatsAppChannel::class);

        foreach ([
            'http://127.0.0.1:3000/api/sendText',
            'http://169.254.169.254/latest/meta-data/',
            'http://10.0.0.15/send',
            'http://172.16.0.10/send',
            'http://192.168.1.50/send',
            'http://[::1]:3000/send',
            'http://localhost:3000/send',
            'http://metadata.google.internal/computeMetadata/v1/',
            'https://user:secret@api.fonnte.com/send',
            'ftp://api.fonnte.com/send',
        ] as $blocked) {
            $this->assertFalse($wa->isValidEndpoint($blocked), "Expected SSRF endpoint to be rejected: {$blocked}");
        }

        $this->assertTrue($wa->isValidEndpoint('https://api.fonnte.com/send'));

        config(['gavreka.whatsapp_allowed_hosts' => ['waha.internal']]);
        $this->assertTrue($wa->isValidEndpoint('http://waha.internal:3000/api/sendText'));
    }

    public function test_custom_admin_routes_enforce_mfa_and_channel_verification_without_leaking_to_guests(): void
    {
        Storage::fake(ClientAttachmentService::DISK);
        $fx = $this->makeProjectFixture();
        $this->actingAs($fx['admin']);

        $png = UploadedFile::fake()->image('secret.png', 40, 40);
        $attachment = app(ClientAttachmentService::class)->store($png, $fx['project'], $fx['project'], $fx['admin'], false);
        $term = app(ClientPaymentService::class)->createTerm($fx['project'], $fx['admin'], [
            'title' => 'DP Security',
            'amount' => 3_000_000,
        ]);

        $draftStatusId = PublicationStatus::where('code', 'draft')->value('id');
        $post = Post::create(['author_id' => $fx['admin']->id]);
        $translation = PostTranslation::create([
            'post_id' => $post->id,
            'locale' => 'id',
            'title' => 'Draft Rahasia',
            'slug' => 'draft-rahasia-sec',
            'body' => 'Konten draft',
            'publication_status_id' => $draftStatusId,
        ]);

        // Enable require_email_verification and require_2fa -> unverified admin without MFA is redirected off custom routes.
        app(SiteSettings::class)->put('require_email_verification', '1', 'security');
        app(SiteSettings::class)->put('require_2fa', '1', 'security');
        $fx['admin']->forceFill(['email_verified_at' => null])->saveQuietly();

        $this->actingAs($fx['admin'])
            ->get(route('admin.client-attachments.show', ['attachment' => $attachment->id]))
            ->assertRedirect();

        $this->actingAs($fx['admin'])
            ->get(route('admin.client-payments.invoice', ['term' => $term->id]))
            ->assertRedirect();

        $this->actingAs($fx['admin'])
            ->get(route('editor.preview', ['id', 'blog', $translation->id]))
            ->assertRedirect();

        // Unauthenticated guests still receive 404 on private attachments (zero enumeration).
        auth()->logout();
        $this->get(route('admin.client-attachments.show', ['attachment' => $attachment->id]))
            ->assertNotFound();
    }

    public function test_pdf_attachment_forces_download_and_images_include_sandbox_csp(): void
    {
        Storage::fake(ClientAttachmentService::DISK);
        $fx = $this->makeProjectFixture();
        $this->actingAs($fx['admin']);

        $pdf = UploadedFile::fake()->createWithContent('proof.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");
        $png = UploadedFile::fake()->image('screenshot.png', 50, 50);

        $service = app(ClientAttachmentService::class);
        $pdfAtt = $service->store($pdf, $fx['project'], $fx['project'], $fx['admin'], false);
        $pngAtt = $service->store($png, $fx['project'], $fx['project'], $fx['admin'], false);

        $pdfResp = $this->actingAs($fx['admin'])->get(route('admin.client-attachments.show', ['attachment' => $pdfAtt->id]));
        $pdfResp->assertOk();
        $this->assertStringStartsWith('attachment;', (string) $pdfResp->headers->get('Content-Disposition'));
        $pdfResp->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");

        $pngResp = $this->actingAs($fx['admin'])->get(route('admin.client-attachments.show', ['attachment' => $pngAtt->id]));
        $pngResp->assertOk();
        $this->assertStringStartsWith('inline;', (string) $pngResp->headers->get('Content-Disposition'));
        $pngResp->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
    }

    public function test_security_headers_and_robots_txt_disallow_client_in_path_mode(): void
    {
        app(SiteSettings::class)->put('search_indexing', '1', 'site');

        $home = $this->get('/id');
        $home->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy');
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $home->headers->get('Content-Security-Policy'));

        $notFound = $this->get('/id/halaman-tidak-ada-xyz-999');
        $notFound->assertStatus(404)
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy');

        $robots = $this->get('/robots.txt');
        $robots->assertOk();
        $robots->assertSee('Disallow: /admin');
        $robots->assertSee('Disallow: /client');
    }

    public function test_error_sanitizer_redacts_subdomain_invite_and_verify_tokens(): void
    {
        $invite = ErrorSanitizer::sanitizeUrl('https://client.gavreka.id/invite/super-secret-sub-invite-token');
        $this->assertStringNotContainsString('super-secret-sub-invite-token', $invite);
        $this->assertStringContainsString('/invite/[REDACTED]', $invite);

        $verify = ErrorSanitizer::sanitizeUrl('https://admin.gavreka.id/verify-email/super-secret-sub-verify-token');
        $this->assertStringNotContainsString('super-secret-sub-verify-token', $verify);
        $this->assertStringContainsString('/verify-email/[REDACTED]', $verify);
    }

    public function test_password_reset_prevents_enumeration_and_enforces_12_char_password_policy(): void
    {
        Notification::fake();

        // Unknown email returns generic success notification without form errors (anti-enumeration).
        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => 'nonexistent-user@example.test'])
            ->call('request')
            ->assertHasNoFormErrors()
            ->assertNotified();

        // Password reset rejects 8-character password (minimum 12 enforced via Password::defaults).
        $user = $this->makeUser('Owner');
        $token = Password::broker()->createToken($user);

        Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
            ->fillForm(['password' => 'Short123', 'passwordConfirmation' => 'Short123'])
            ->call('resetPassword')
            ->assertHasFormErrors(['password']);
    }

    public function test_queued_mail_and_whatsapp_jobs_encrypt_payloads_and_runtime_configs_are_hardened(): void
    {
        $this->assertTrue(is_subclass_of(SendQueuedMailJob::class, ShouldBeEncrypted::class));
        $this->assertTrue(is_subclass_of(SendWhatsAppMessageJob::class, ShouldBeEncrypted::class));

        config(['queue.default' => 'database']);
        dispatch(new SendWhatsAppMessageJob(
            phone: '+6281234567890',
            message: 'Kode OTP rahasia Anda adalah 847291',
            purpose: SendWhatsAppMessageJob::PURPOSE_VERIFICATION_OTP,
            sensitive: true,
            otpCode: '847291',
        ));

        $rawPayload = (string) DB::table('jobs')->where('queue', 'whatsapp')->value('payload');
        $this->assertNotSame('', $rawPayload);
        $this->assertStringNotContainsString('847291', $rawPayload);

        $this->assertGreaterThanOrEqual(660, (int) config('queue.connections.database.retry_after'));
        $this->assertGreaterThanOrEqual(5000, (int) config('database.connections.sqlite.busy_timeout'));
        $this->assertSame('WAL', strtoupper((string) config('database.connections.sqlite.journal_mode')));
        $this->assertFalse((bool) config('filesystems.disks.local.serve'));
        $this->assertNotContains('svg', (array) config('livewire.temporary_file_upload.preview_mimes', []));

        $sender = MailSenderAccount::create([
            'name' => 'Secret SMTP Test',
            'from_name' => 'Sender',
            'from_address' => 'sender@gavreka.test',
            'use_custom_smtp' => true,
            'smtp_host' => 'smtp.gavreka.test',
            'smtp_password' => 'TopSecretSmtpPass!',
        ]);
        $this->assertArrayNotHasKey('smtp_password', $sender->toArray());
    }

    public function test_system_error_log_assignee_options_excludes_soft_deleted_admins(): void
    {
        $activeAdmin = $this->makeUser('Admin', ['name' => 'Active Admin PIC']);
        $deletedAdmin = $this->makeUser('Admin', ['name' => 'Trashed Admin PIC']);
        $deletedAdmin->delete();

        $options = SystemErrorLogResource::assigneeOptions();

        $this->assertArrayHasKey($activeAdmin->id, $options);
        $this->assertArrayNotHasKey($deletedAdmin->id, $options);
    }

    public function test_payment_checkout_reuses_pending_tx_blocks_untrusted_url_and_handles_refund_webhook(): void
    {
        Mail::fake();
        $fx = $this->makeProjectFixture();
        $service = app(ClientPaymentService::class);
        $this->actingAs($fx['admin']);

        $midtrans = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_MIDTRANS,
            'code' => 'midtrans-wave1',
            'name' => ['id' => 'Midtrans Wave 1', 'en' => 'Midtrans Wave 1'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => true,
            'supported_currencies' => ['IDR'],
            'sandbox_server_key' => 'SB-Mid-server-wave1-key',
            'sandbox_client_key' => 'SB-Mid-client-wave1-key',
        ]);

        $term1 = $service->createTerm($fx['project'], $fx['admin'], ['title' => 'Termin Reuse', 'amount' => 2_500_000]);
        $term2 = $service->createTerm($fx['project'], $fx['admin'], ['title' => 'Termin Untrusted', 'amount' => 1_500_000]);

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::sequence()
                ->push([
                    'token' => 'snap-reuse-1',
                    'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-reuse-1',
                ], 201)
                ->push([
                    'token' => 'snap-evil',
                    'redirect_url' => 'https://evil-phishing.example/checkout',
                ], 201),
        ]);

        // First checkout creates tx; second call on same term/gateway reuses it (no duplicate pending tx).
        $first = $service->initiateGatewayCheckout($term1, $midtrans, $fx['buyer']);
        $second = $service->initiateGatewayCheckout($term1, $midtrans, $fx['buyer']);
        $this->assertSame($first['transaction']->id, $second['transaction']->id);
        $this->assertSame(1, ClientPaymentTransaction::where('client_payment_term_id', $term1->id)->count());

        // Untrusted redirect URL is rejected and tx marked failed.
        try {
            $service->initiateGatewayCheckout($term2, $midtrans, $fx['buyer']);
            $this->fail('Untrusted checkout URL must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payment_gateway_id', $e->errors());
        }
        $this->assertDatabaseHas('client_payment_transactions', [
            'client_payment_term_id' => $term2->id,
            'status' => ClientPaymentTransaction::STATUS_FAILED,
        ]);

        // Mark term1 paid, then deliver signed Midtrans refund webhook -> term transitions to refunded!
        $paidStatusId = ClientPaymentStatus::where('code', 'paid')->value('id');
        $term1->update([
            'payment_status_id' => $paidStatusId,
            'paid_at' => now(),
            'paid_mode' => ClientPaymentTerm::PAID_MODE_SANDBOX,
        ]);
        $tx1 = $first['transaction']->fresh();
        $tx1->update(['status' => ClientPaymentTransaction::STATUS_PAID, 'paid_at' => now()]);

        $gross = '2500000.00';
        $sig = hash('sha512', $tx1->order_id.'200'.$gross.'SB-Mid-server-wave1-key');
        $this->postJson('/webhooks/payments/'.$midtrans->code, [
            'order_id' => $tx1->order_id,
            'status_code' => '200',
            'gross_amount' => $gross,
            'signature_key' => $sig,
            'transaction_status' => 'refund',
            'transaction_id' => 'mid-ref-001',
            'currency' => 'IDR',
        ])->assertOk();

        $this->assertTrue($term1->fresh()->isRefunded());
        $this->assertSame(ClientPaymentTransaction::STATUS_REFUNDED, $tx1->fresh()->status);
    }

    public function test_comment_attachment_count_is_capped_and_recovery_evicts_database_sessions(): void
    {
        Storage::fake(ClientAttachmentService::DISK);
        $fx = $this->makeProjectFixture();
        $this->actingAs($fx['admin']);

        $update = ClientProgressUpdate::create([
            'client_project_id' => $fx['project']->id,
            'author_id' => $fx['admin']->id,
            'title' => 'Update Uji Batas Lampiran',
            'body_markdown' => 'Detail progres.',
        ]);

        $nineFiles = [];
        for ($i = 0; $i < 9; $i++) {
            $nineFiles[] = UploadedFile::fake()->image("img-{$i}.png", 20, 20);
        }

        try {
            app(ClientProgressService::class)->postComment($update, $fx['buyer'], 'Terlalu banyak lampiran', files: $nineFiles);
            $this->fail('Expected more than 8 attachments to be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('attachments', $e->errors());
        }

        // AccountRecoveryCodes::recoverPassword evicts database sessions for that user.
        config(['session.driver' => 'database']);
        $owner = $this->makeUser('Owner');
        $codes = app(AccountRecoveryCodes::class)->generate($owner);
        DB::table('sessions')->insert([
            'id' => 'stolen-session-id-wave1',
            'user_id' => $owner->id,
            'ip_address' => '203.0.113.10',
            'user_agent' => 'AttackerBrowser',
            'payload' => base64_encode('a:0:{}'),
            'last_activity' => time(),
        ]);

        app(AccountRecoveryCodes::class)->recoverPassword($owner->email, $codes[0], 'RecoveredStrongPass123!', '198.51.100.1');

        $this->assertDatabaseMissing('sessions', ['id' => 'stolen-session-id-wave1']);
    }
}
