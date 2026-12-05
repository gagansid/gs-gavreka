<?php

namespace Tests\Feature;

use App\Filament\Resources\ClientPaymentTermHandlers\ListRecords as ListPaymentTerms;
use App\Filament\Resources\ClientProjectHandlers\Concerns\HandlesDiscussionActions;
use App\Filament\Resources\ClientProjectHandlers\Concerns\HandlesPaymentActions;
use App\Filament\Resources\ClientProjectHandlers\Concerns\HandlesProgressActions;
use App\Filament\Resources\ClientProjectHandlers\Concerns\HandlesReviewActions;
use App\Filament\Resources\ClientProjectHandlers\Concerns\HandlesWorkflowAndTeamActions;
use App\Filament\Resources\ClientProjectHandlers\ViewRecord as ViewClientProjectAdmin;
use App\Jobs\Email\SendQueuedMailJob;
use App\Models\BuyerProfile;
use App\Models\ClientPaymentStatus;
use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\ClientProject;
use App\Models\ClientProjectBuyer;
use App\Models\ClientProjectStatus;
use App\Models\Page;
use App\Models\PaymentGateway;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ProjectTranslation;
use App\Models\PublicationStatus;
use App\Models\User;
use App\Services\ClientFinanceExporter;
use App\Services\ClientNotifier;
use App\Services\ClientPaymentService;
use App\Services\ClientReviewService;
use App\Services\SiteSettings;
use App\Support\LegalPages;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BusinessRefactorWave3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        LegalPages::flush();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function makeUser(string $role, array $overrides = []): User
    {
        $user = User::factory()->create($overrides);
        $user->assignRole($role);

        return $user;
    }

    public function test_kyc_legal_pages_terms_and_refund_are_seeded_protected_linked_and_sitemap_ready(): void
    {
        // 1) Seeded & published bilingually, linked in footer and legal sidebar.
        foreach (['/id/terms', '/en/terms', '/id/refund', '/en/refund'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('/terms', false)
                ->assertSee('/refund', false)
                ->assertSee('/privacy', false);
        }

        $this->get('/id')
            ->assertOk()
            ->assertSee('Syarat &amp; Ketentuan', false)
            ->assertSee('Kebijakan Pengembalian Dana', false);

        $this->get('/en')
            ->assertOk()
            ->assertSee('Terms of Service')
            ->assertSee('Refund Policy');

        // 2) Protected system pages: cannot be deleted or have their system code altered.
        $owner = $this->makeUser('Owner');
        $this->actingAs($owner);

        foreach (['terms', 'refund'] as $code) {
            $page = Page::where('code', $code)->firstOrFail();
            $this->assertTrue($page->is_system);
            $this->assertFalse(Gate::forUser($owner)->allows('delete', $page));

            try {
                $page->update(['code' => $code.'-mutated']);
                $this->fail("System page {$code} must not allow code mutation.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('code', $e->errors());
            }
        }

        // 3) Custom slug redirect + dynamic footer link + draft non-leak.
        $terms = Page::where('code', 'terms')->firstOrFail();
        $termsId = $terms->translations()->where('locale', 'id')->firstOrFail();
        $termsId->update(['slug' => 'syarat-ketentuan']);

        auth()->logout();
        $this->get('/id/terms')->assertRedirect('/id/syarat-ketentuan');
        $this->get('/id')->assertOk()->assertSee('/id/syarat-ketentuan', false);

        app(SiteSettings::class)->put('search_indexing', true);
        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee(url('/id/syarat-ketentuan'))
            ->assertSee(url('/en/terms'))
            ->assertSee(url('/id/refund'))
            ->assertSee(url('/en/refund'));

        // Unpublishing refund removes it from footer and returns 404.
        $this->actingAs($owner);
        $draftStatusId = PublicationStatus::where('code', 'draft')->value('id');
        $refundId = Page::where('code', 'refund')->firstOrFail()->translations()->where('locale', 'id')->firstOrFail();
        $refundId->update(['publication_status_id' => $draftStatusId, 'published_at' => null]);

        auth()->logout();
        $this->get('/id/refund')->assertNotFound();
        $this->get('/id')->assertOk()->assertDontSee('/id/refund', false);
    }

    public function test_upgraded_invoice_and_receipt_render_merchant_identity_tax_balance_gateway_ref_and_legal_links(): void
    {
        $admin = $this->makeUser('Admin');
        $dev = $this->makeUser('Project Developer');
        $buyer = $this->makeUser('Buyer', ['locale' => 'id']);
        $otherBuyer = $this->makeUser('Buyer');
        $profile = BuyerProfile::create([
            'user_id' => $buyer->id,
            'company_name' => 'PT Klien Korporat Nusantara',
            'billing_address' => 'Jl. Sudirman No. 88, Jakarta',
            'tax_id' => '01.234.567.8-901.000',
        ]);

        $settings = app(SiteSettings::class);
        $settings->put('client_billing_company_name', 'PT Gavreka Teknologi Digital', 'general');
        $settings->put('client_billing_address', 'Jl. Gatot Subroto Kav. 12, Jakarta Selatan', 'general');
        $settings->put('client_billing_phone', '+62 812-3456-7890', 'general');
        $settings->put('client_billing_tax_id', '99.888.777.6-012.000', 'general');
        $settings->put('client_billing_footer_note_id', 'Pembayaran sah hanya melalui rekening resmi PT Gavreka.', 'general');
        $settings->put('client_billing_footer_note_en', 'Payments are valid only via official PT Gavreka accounts.', 'general');

        $statusId = ClientProjectStatus::where('code', 'in_progress')->value('id');
        $paidId = ClientPaymentStatus::where('code', 'paid')->value('id');

        $project = ClientProject::create([
            'buyer_profile_id' => $profile->id,
            'code' => 'GVR-INV-001',
            'title' => 'Sistem ERP Korporat',
            'currency' => 'IDR',
            'initial_amount' => 11_100_000,
            'tax_percent' => 11,
            'tax_mode' => ClientProject::TAX_MODE_EXCLUDE,
            'active_total_amount' => 11_100_000,
            'client_project_status_id' => $statusId,
        ]);
        $project->assignees()->sync([
            $admin->id => ['is_primary' => true],
            $dev->id => ['is_primary' => false],
        ]);
        ClientProjectBuyer::create([
            'client_project_id' => $project->id,
            'user_id' => $buyer->id,
            'invited_by' => $admin->id,
            'is_primary' => true,
            'accepted_at' => now(),
        ]);

        $gateway = PaymentGateway::create([
            'driver' => PaymentGateway::DRIVER_MIDTRANS,
            'code' => 'midtrans-doc-test',
            'name' => ['id' => 'Midtrans', 'en' => 'Midtrans'],
            'mode' => PaymentGateway::MODE_PRODUCTION,
            'is_active' => true,
            'supported_currencies' => ['IDR'],
            'production_server_key' => 'Mid-server-test-key-1234',
            'production_client_key' => 'Mid-client-test-key-1234',
            'production_merchant_id' => 'G123456789',
        ]);

        $term = ClientPaymentTerm::create([
            'client_project_id' => $project->id,
            'invoice_number' => 'INV/GVR/2026/0801',
            'receipt_number' => 'KW/GVR/2026/0801',
            'title' => 'Termin 1 (50%)',
            'percentage' => 50,
            'amount' => 5_550_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'paid_at' => now('UTC'),
            'paid_mode' => ClientPaymentTerm::PAID_MODE_PRODUCTION,
            'payment_status_id' => $paidId,
            'payment_gateway_id' => $gateway->id,
        ]);

        ClientPaymentTransaction::create([
            'client_payment_term_id' => $term->id,
            'payment_gateway_id' => $gateway->id,
            'initiated_by' => $buyer->id,
            'driver' => PaymentGateway::DRIVER_MIDTRANS,
            'mode' => PaymentGateway::MODE_PRODUCTION,
            'order_id' => 'ORD-GVR-8801',
            'provider_reference' => 'MID-TX-998877',
            'payment_channel' => 'bca_va',
            'amount' => 5_550_000,
            'currency' => 'IDR',
            'status' => ClientPaymentTransaction::STATUS_PAID,
            'paid_at' => now('UTC'),
        ]);

        // Admin views upgraded Indonesian invoice.
        $this->actingAs($admin)
            ->get(route('admin.client-payments.invoice', ['term' => $term->id, 'lang' => 'id']))
            ->assertOk()
            ->assertSee('PT Gavreka Teknologi Digital')
            ->assertSee('Jl. Gatot Subroto Kav. 12, Jakarta Selatan')
            ->assertSee('+62 812-3456-7890')
            ->assertSee('99.888.777.6-012.000')
            ->assertSee('ORD-GVR-8801')
            ->assertSee('MID-TX-998877')
            ->assertSee('BCA_VA')
            ->assertSee('Pembayaran sah hanya melalui rekening resmi PT Gavreka.')
            ->assertSee('/id/terms', false)
            ->assertSee('/id/refund', false);

        // Buyer views upgraded English receipt.
        $this->actingAs($buyer)
            ->get(route('client.payments.receipt', ['term' => $term->id, 'lang' => 'en']))
            ->assertOk()
            ->assertSee('PT Gavreka Teknologi Digital')
            ->assertSee('Payments are valid only via official PT Gavreka accounts.')
            ->assertSee('ORD-GVR-8801')
            ->assertSee('/en/terms', false)
            ->assertSee('/en/refund', false);

        // Strict isolation: Developer gets 403, unrelated buyer gets 404.
        $this->actingAs($dev)
            ->get(route('admin.client-payments.invoice', ['term' => $term->id]))
            ->assertForbidden();

        $this->actingAs($otherBuyer)
            ->get(route('client.payments.receipt', ['term' => $term->id]))
            ->assertNotFound();
    }

    public function test_manual_payment_reminder_enforces_rbac_draft_guard_cooldown_and_queues_email(): void
    {
        Queue::fake();

        $settings = app(SiteSettings::class);
        $settings->put('smtp_host', 'smtp.billing-wave3.test', 'email');
        $settings->put('smtp_port', '587', 'email');
        $settings->put('mail_from_address', 'billing@gavreka.test', 'email');
        $settings->put('queue_async_mail', true, 'email');

        $lead = $this->makeUser('Account / Lead PIC');
        $dev = $this->makeUser('Project Developer');
        $buyer = $this->makeUser('Buyer', ['locale' => 'id']);
        $profile = BuyerProfile::create(['user_id' => $buyer->id, 'company_name' => 'PT Reminder']);
        $activeStatusId = ClientProjectStatus::where('code', 'in_progress')->value('id');
        $draftStatusId = ClientProjectStatus::where('code', 'draft')->value('id');
        $unpaidId = ClientPaymentStatus::where('code', 'unpaid')->value('id');

        $project = ClientProject::create([
            'buyer_profile_id' => $profile->id,
            'code' => 'GVR-REM-001',
            'title' => 'Proyek Reminder Manual',
            'currency' => 'IDR',
            'initial_amount' => 4_000_000,
            'active_total_amount' => 4_000_000,
            'client_project_status_id' => $activeStatusId,
        ]);
        $project->assignees()->sync([
            $lead->id => ['is_primary' => true],
            $dev->id => ['is_primary' => false],
        ]);
        ClientProjectBuyer::create([
            'client_project_id' => $project->id,
            'user_id' => $buyer->id,
            'invited_by' => $lead->id,
            'is_primary' => true,
            'accepted_at' => now(),
        ]);

        $term = ClientPaymentTerm::create([
            'client_project_id' => $project->id,
            'invoice_number' => 'INV/GVR/2026/0901',
            'title' => 'DP 50%',
            'amount' => 2_000_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'due_date' => now('UTC')->addDays(2)->toDateString(),
            'payment_status_id' => $unpaidId,
        ]);

        $draftProject = ClientProject::create([
            'buyer_profile_id' => $profile->id,
            'code' => 'GVR-REM-DRAFT',
            'title' => 'Proyek Draft',
            'currency' => 'IDR',
            'initial_amount' => 1_000_000,
            'active_total_amount' => 1_000_000,
            'client_project_status_id' => $draftStatusId,
        ]);
        $draftProject->assignees()->sync([$lead->id => ['is_primary' => true]]);
        $draftTerm = ClientPaymentTerm::create([
            'client_project_id' => $draftProject->id,
            'invoice_number' => 'INV/GVR/2026/0902',
            'title' => 'Draft Term',
            'amount' => 1_000_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'payment_status_id' => $unpaidId,
        ]);

        // 1) Developer is denied; draft term is denied.
        $this->assertFalse(Gate::forUser($dev)->allows('remind', $term));
        $this->assertFalse(Gate::forUser($lead)->allows('remind', $draftTerm));
        $this->assertTrue(Gate::forUser($lead)->allows('remind', $term));

        try {
            app(ClientPaymentService::class)->sendManualReminder($term, $dev);
            $this->fail('Developer must be forbidden from sending manual payment reminders.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // 2) Lead PIC triggers manual reminder from ClientPaymentTermResource table action.
        $this->actingAs($lead);
        Livewire::test(ListPaymentTerms::class)
            ->callTableAction('sendReminder', $term, data: [
                'mail_sender' => 'default',
                'note' => 'Mohon diselesaikan sebelum hari Jumat ya.',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(1, $buyer->notifications()->count());
        $this->assertStringContainsString('Mohon diselesaikan sebelum hari Jumat ya.', json_encode($buyer->notifications()->first()->data));
        Queue::assertPushed(SendQueuedMailJob::class, fn (SendQueuedMailJob $job): bool => $job->purpose === 'billing'
            && $job->recipientEmail === $buyer->email);
        $this->assertDatabaseHas('activity_log', [
            'event' => 'payment_reminder_sent',
            'subject_id' => $term->id,
        ]);

        // 3) Immediate repeat reminder is blocked by 60-minute anti-spam cooldown.
        try {
            app(ClientPaymentService::class)->sendManualReminder($term, $lead, 'Spam kedua');
            $this->fail('Second immediate manual reminder must be blocked by cooldown.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('term', $e->errors());
        }

        // 4) Second distinct term works from ViewRecord Payments tab action too.
        $term2 = ClientPaymentTerm::create([
            'client_project_id' => $project->id,
            'invoice_number' => 'INV/GVR/2026/0903',
            'title' => 'Pelunasan 50%',
            'amount' => 2_000_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'payment_status_id' => $unpaidId,
        ]);

        Livewire::test(ViewClientProjectAdmin::class, ['record' => $project->getRouteKey()])
            ->call('setTab', 'payments')
            ->callAction(TestAction::make('sendPaymentReminder')->arguments(['term' => $term2->id]), data: [
                'mail_sender' => 'default',
                'note' => 'Pengingat dari workspace proyek.',
            ])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('activity_log', [
            'event' => 'payment_reminder_sent',
            'subject_id' => $term2->id,
        ]);
    }

    public function test_finance_csv_export_enforces_scope_sandbox_filter_formula_sanitization_and_audit(): void
    {
        // 1) Unit check on OWASP CSV formula neutralization.
        $this->assertSame("'=CMD|' /C calc'!A0", ClientFinanceExporter::sanitizeCsvCell("=CMD|' /C calc'!A0"));
        $this->assertSame("'+1+1", ClientFinanceExporter::sanitizeCsvCell('+1+1'));
        $this->assertSame("'-2+3", ClientFinanceExporter::sanitizeCsvCell('-2+3'));
        $this->assertSame("'@SUM(A1:A2)", ClientFinanceExporter::sanitizeCsvCell('@SUM(A1:A2)'));
        $this->assertSame("'\t=1+1", ClientFinanceExporter::sanitizeCsvCell("\t=1+1"));
        $this->assertSame('PT Aman Sejahtera', ClientFinanceExporter::sanitizeCsvCell('PT Aman Sejahtera'));

        $admin = $this->makeUser('Admin');
        $leadA = $this->makeUser('Account / Lead PIC');
        $leadB = $this->makeUser('Account / Lead PIC');
        $dev = $this->makeUser('Project Developer');
        $buyerA = $this->makeUser('Buyer', ['name' => '=HYPERLINK("http://evil.test","Klik")']);
        $buyerB = $this->makeUser('Buyer');

        $profileA = BuyerProfile::create(['user_id' => $buyerA->id, 'company_name' => 'PT Bahaya']);
        $profileB = BuyerProfile::create(['user_id' => $buyerB->id, 'company_name' => 'PT Klien B Rahasia']);
        $statusId = ClientProjectStatus::where('code', 'in_progress')->value('id');
        $paidId = ClientPaymentStatus::where('code', 'paid')->value('id');

        $projectA = ClientProject::create([
            'buyer_profile_id' => $profileA->id,
            'code' => 'GVR-EXP-A',
            'title' => 'Proyek Export A',
            'currency' => 'IDR',
            'initial_amount' => 10_000_000,
            'active_total_amount' => 10_000_000,
            'client_project_status_id' => $statusId,
        ]);
        $projectA->assignees()->sync([$leadA->id => ['is_primary' => true], $dev->id => ['is_primary' => false]]);

        $projectB = ClientProject::create([
            'buyer_profile_id' => $profileB->id,
            'code' => 'GVR-EXP-B',
            'title' => 'Proyek Export B',
            'currency' => 'IDR',
            'initial_amount' => 8_000_000,
            'active_total_amount' => 8_000_000,
            'client_project_status_id' => $statusId,
        ]);
        $projectB->assignees()->sync([$leadB->id => ['is_primary' => true]]);

        ClientPaymentTerm::create([
            'client_project_id' => $projectA->id,
            'invoice_number' => 'INV/EXP/A/0001',
            'receipt_number' => 'KW/EXP/A/0001',
            'title' => 'Prod Term A',
            'amount' => 5_000_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'paid_at' => now('UTC'),
            'paid_mode' => ClientPaymentTerm::PAID_MODE_PRODUCTION,
            'payment_status_id' => $paidId,
        ]);
        ClientPaymentTerm::create([
            'client_project_id' => $projectA->id,
            'invoice_number' => 'INV/EXP/A/0002',
            'receipt_number' => 'KW/EXP/A/SB-0001',
            'title' => 'Sandbox Term A',
            'amount' => 5_000_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'paid_at' => now('UTC'),
            'paid_mode' => ClientPaymentTerm::PAID_MODE_SANDBOX,
            'payment_status_id' => $paidId,
        ]);
        ClientPaymentTerm::create([
            'client_project_id' => $projectB->id,
            'invoice_number' => 'INV/EXP/B/0001',
            'receipt_number' => 'KW/EXP/B/0001',
            'title' => 'Prod Term B',
            'amount' => 8_000_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'paid_at' => now('UTC'),
            'paid_mode' => ClientPaymentTerm::PAID_MODE_PRODUCTION,
            'payment_status_id' => $paidId,
        ]);

        // 2) Developer is strictly forbidden from exporting finance CSV.
        $exporter = app(ClientFinanceExporter::class);
        try {
            $exporter->exportCsv($dev);
            $this->fail('Developer without client_payments.view must be forbidden from CSV export.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // 3) Lead PIC A gets ONLY Project A Production term (no Project B, no Sandbox), formula cell sanitized!
        $responseA = $exporter->exportCsv($leadA, ['status_group' => 'all', 'payment_mode' => ClientFinanceExporter::MODE_PRODUCTION_MANUAL]);
        ob_start();
        $responseA->sendContent();
        $csvA = (string) ob_get_clean();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvA);
        $this->assertStringContainsString('INV/EXP/A/0001', $csvA);
        $this->assertStringContainsString("'=HYPERLINK(", $csvA);
        $this->assertStringNotContainsString('INV/EXP/A/0002', $csvA);
        $this->assertStringNotContainsString('INV/EXP/B/0001', $csvA);
        $this->assertDatabaseHas('activity_log', [
            'event' => 'finance_report_exported',
            'causer_id' => $leadA->id,
        ]);

        // 4) Admin exporting with mode='all' sees all 3 rows including Sandbox.
        $responseAdmin = $exporter->exportCsv($admin, ['status_group' => 'all', 'payment_mode' => ClientFinanceExporter::MODE_ALL]);
        ob_start();
        $responseAdmin->sendContent();
        $csvAdmin = (string) ob_get_clean();

        $this->assertStringContainsString('INV/EXP/A/0001', $csvAdmin);
        $this->assertStringContainsString('INV/EXP/A/0002', $csvAdmin);
        $this->assertStringContainsString('INV/EXP/B/0001', $csvAdmin);

        // 5) Header action exists & succeeds on ListPaymentTerms Livewire page.
        $this->actingAs($admin);
        Livewire::test(ListPaymentTerms::class)
            ->assertActionVisible(TestAction::make('exportFinanceCsv')->table())
            ->callAction(TestAction::make('exportFinanceCsv')->table(), data: [
                'status_group' => 'paid',
                'payment_mode' => ClientFinanceExporter::MODE_PRODUCTION_MANUAL,
            ])
            ->assertHasNoActionErrors();
    }

    public function test_public_testimonials_show_only_consented_approved_reviews_and_never_leak_private_data(): void
    {
        $owner = $this->makeUser('Owner');
        $admin = $this->makeUser('Admin');
        $buyerApproved = $this->makeUser('Buyer', ['name' => 'Raka Pratama', 'email' => 'raka-private@example.test']);
        $buyerPending = $this->makeUser('Buyer', ['name' => 'Dina Pending', 'email' => 'dina-pending@example.test']);
        $buyerPrivate = $this->makeUser('Buyer', ['name' => 'Budi Private', 'email' => 'budi-private@example.test']);

        $completedStatusId = ClientProjectStatus::where('code', 'completed')->value('id');
        $publishedPubId = PublicationStatus::where('code', 'published')->value('id');
        $projectStatusId = ProjectStatus::query()->value('id');

        // Published public portfolio project linked to Client Project 1.
        $this->actingAs($owner);
        $portfolioProject = Project::create([
            'author_id' => $owner->id,
            'project_status_id' => $projectStatusId,
        ]);
        ProjectTranslation::create([
            'project_id' => $portfolioProject->id,
            'locale' => 'id',
            'title' => 'Studi Kasus ERP Publik',
            'slug' => 'studi-kasus-erp-publik',
            'excerpt' => 'Ringkasan studi kasus',
            'body' => 'Detail studi kasus ERP publik.',
            'publication_status_id' => $publishedPubId,
            'published_at' => now('UTC')->subDay(),
            'first_published_at' => now('UTC')->subDay(),
        ]);

        $makeCompletedProject = function (User $buyer, string $code, ?string $portfolioId = null) use ($admin, $completedStatusId): ClientProject {
            $profile = BuyerProfile::create(['user_id' => $buyer->id, 'company_name' => 'Perusahaan '.$buyer->name]);
            $project = ClientProject::create([
                'buyer_profile_id' => $profile->id,
                'portfolio_project_id' => $portfolioId,
                'code' => $code,
                'title' => 'Judul Internal Rahasia '.$code,
                'internal_notes' => 'Catatan Internal Rahasia '.$code,
                'currency' => 'IDR',
                'initial_amount' => 5_000_000,
                'active_total_amount' => 5_000_000,
                'client_project_status_id' => $completedStatusId,
                'completed_at' => now('UTC')->subDay(),
            ]);
            $project->assignees()->sync([$admin->id => ['is_primary' => true]]);
            ClientProjectBuyer::create([
                'client_project_id' => $project->id,
                'user_id' => $buyer->id,
                'invited_by' => $admin->id,
                'is_primary' => true,
                'accepted_at' => now(),
            ]);

            return $project;
        };

        $project1 = $makeCompletedProject($buyerApproved, 'GVR-TESTI-001', $portfolioProject->id);
        $project2 = $makeCompletedProject($buyerPending, 'GVR-TESTI-002');
        $project3 = $makeCompletedProject($buyerPrivate, 'GVR-TESTI-003');

        $reviewService = app(ClientReviewService::class);

        // Review 1: Buyer consents + Admin approves + Admin replies.
        $this->actingAs($buyerApproved);
        $review1 = $reviewService->submitByBuyer($project1, $buyerApproved, [
            'overall_rating' => 5,
            'public_comment' => 'Kolaborasi dengan Gavreka sangat rapi dan tepat waktu.',
            'private_feedback' => 'RAHASIA-PRIVAT-TIDAK-BOLEH-BOCOR-001',
            'allow_public_display' => true,
            'display_name' => 'Raka P.',
            'display_role' => 'VP Engineering · PT Sinar Digital',
        ]);
        $this->actingAs($admin);
        $review1 = $reviewService->moderate($review1, $admin, true);
        $reviewService->reply($review1, $admin, 'Terima kasih banyak atas kepercayaan tim PT Sinar Digital!');

        // Review 2: Buyer consents, NOT yet approved by Admin.
        $this->actingAs($buyerPending);
        $reviewService->submitByBuyer($project2, $buyerPending, [
            'overall_rating' => 4,
            'public_comment' => 'ULASAN-BELUM-DIMODERASI-002',
            'allow_public_display' => true,
        ]);

        // Review 3: Buyer does NOT consent.
        $this->actingAs($buyerPrivate);
        $reviewService->submitByBuyer($project3, $buyerPrivate, [
            'overall_rating' => 5,
            'public_comment' => 'ULASAN-TANPA-IZIN-003',
            'allow_public_display' => false,
        ]);

        // Check public homepage (ID & EN) and linked portfolio project detail.
        auth()->logout();
        foreach (['/id', '/en', '/id/projects/studi-kasus-erp-publik'] as $url) {
            $res = $this->get($url)->assertOk();
            $res->assertSee('Kolaborasi dengan Gavreka sangat rapi dan tepat waktu.');
            $res->assertSee('Raka P.');
            $res->assertSee('VP Engineering · PT Sinar Digital');
            $res->assertSee('Terima kasih banyak atas kepercayaan tim PT Sinar Digital!');

            // Strict privacy & anti-leak assertions:
            $res->assertDontSee('RAHASIA-PRIVAT-TIDAK-BOLEH-BOCOR-001');
            $res->assertDontSee('raka-private@example.test');
            $res->assertDontSee('GVR-TESTI-001');
            $res->assertDontSee('Judul Internal Rahasia GVR-TESTI-001');
            $res->assertDontSee('Catatan Internal Rahasia GVR-TESTI-001');
            $res->assertDontSee('ULASAN-BELUM-DIMODERASI-002');
            $res->assertDontSee('ULASAN-TANPA-IZIN-003');
        }

        // Revoking approval immediately hides testimonial from public surfaces.
        $this->actingAs($admin);
        $reviewService->moderate($review1, $admin, false);
        auth()->logout();

        $this->get('/id')
            ->assertOk()
            ->assertDontSee('Kolaborasi dengan Gavreka sangat rapi dan tepat waktu.');
        $this->get('/id/projects/studi-kasus-erp-publik')
            ->assertOk()
            ->assertDontSee('Kolaborasi dengan Gavreka sangat rapi dan tepat waktu.');
    }

    public function test_refactored_view_record_and_client_notifier_preserve_modular_decomposition_and_behavior(): void
    {
        $traits = class_uses_recursive(ViewClientProjectAdmin::class);
        foreach ([
            HandlesWorkflowAndTeamActions::class,
            HandlesProgressActions::class,
            HandlesDiscussionActions::class,
            HandlesPaymentActions::class,
            HandlesReviewActions::class,
        ] as $expectedTrait) {
            $this->assertContains($expectedTrait, $traits);
        }

        $viewRecordLines = count(file(app_path('Filament/Resources/ClientProjectHandlers/ViewRecord.php')) ?: []);
        $notifierLines = count(file(app_path('Services/ClientNotifier.php')) ?: []);

        $this->assertLessThan(600, $viewRecordLines, 'ViewRecord should stay compact after decomposition.');
        $this->assertLessThan(400, $notifierLines, 'ClientNotifier facade should stay compact after decomposition.');

        $notifier = app(ClientNotifier::class);
        $this->assertTrue($notifier->isEmailCategoryEnabled(ClientNotifier::EVENT_PAYMENT_DUE_REMINDER));
    }
}
