<?php

namespace Tests\Feature;

use App\Filament\Client\Pages\ClientDashboard;
use App\Filament\Client\Resources\ClientProjectResource\Pages\ViewClientProject;
use App\Filament\Resources\ClientProjectHandlers\ViewRecord as ViewAdminClientProject;
use App\Filament\Resources\ClientProjectResource;
use App\Models\Activity;
use App\Models\BuyerProfile;
use App\Models\ClientAttachment;
use App\Models\ClientChecklistItem;
use App\Models\ClientMilestone;
use App\Models\ClientMilestoneStatus;
use App\Models\ClientProgressComment;
use App\Models\ClientProgressUpdate;
use App\Models\ClientProject;
use App\Models\ClientProjectBuyer;
use App\Models\ClientProjectRevision;
use App\Models\Role;
use App\Models\User;
use App\Services\ClientAttachmentService;
use App\Services\ClientInvitationService;
use App\Services\ClientProgressCalculator;
use App\Services\ClientProgressService;
use App\Services\ClientProjectWorkflow;
use App\Services\Retention;
use App\Services\SiteSettings;
use App\Services\UserReferences;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use ZipArchive;

class ClientProgressAndCommentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        Storage::fake(ClientAttachmentService::DISK);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $role, array $overrides = []): User
    {
        $user = User::factory()->create($overrides);
        $user->assignRole($role);

        return $user;
    }

    /** @return array{user: User, profile: BuyerProfile} */
    private function makeBuyer(string $name, string $email, array $handlers = []): array
    {
        $buyerUser = $this->makeUser('Buyer', ['name' => $name, 'email' => $email]);
        $profile = BuyerProfile::create([
            'user_id' => $buyerUser->id,
            'company_name' => 'PT '.$name,
            'internal_notes' => 'Catatan rahasia profil '.$name,
        ]);

        if ($handlers !== []) {
            $sync = [];
            foreach (array_values($handlers) as $idx => $handler) {
                $sync[$handler->id] = ['is_primary' => $idx === 0];
            }
            $profile->handlers()->sync($sync);
        }

        return ['user' => $buyerUser, 'profile' => $profile];
    }

    /**
     * @return array{project: ClientProject, admin: User, lead: User, dev: User, buyer: User, access: ClientProjectBuyer}
     */
    private function makeActiveProjectFixture(string $statusCode = 'in_progress'): array
    {
        $admin = $this->makeUser('Admin', ['name' => 'Admin Kolaborator']);
        $lead = $this->makeUser('Account / Lead PIC', ['name' => 'Budi Lead']);
        $dev = $this->makeUser('Project Developer', ['name' => 'Siti Frontend']);
        $buyerData = $this->makeBuyer('Client Utama', 'buyer.utama@example.com', [$lead]);

        $this->actingAs($admin);

        $project = ClientProject::create([
            'buyer_profile_id' => $buyerData['profile']->id,
            'title' => 'Portal Transparansi Proyek',
            'summary' => 'Sistem pemantauan progres proyek klien.',
            'currency' => 'IDR',
            'initial_amount' => 25000000,
            'active_total_amount' => 25000000,
            'revision_limit' => 3,
            'internal_notes' => 'RAHASIA-INTERNAL-PROYEK-999',
        ]);

        $workflow = app(ClientProjectWorkflow::class);
        $workflow->syncAssignees($project, [
            ['user_id' => $lead->id, 'is_primary' => true, 'project_role_label' => null],
            ['user_id' => $dev->id, 'is_primary' => false, 'project_role_label' => 'Frontend'],
        ], $admin);

        // Move through workflow to desired status.
        $project = $workflow->transition($project, 'estimation', $admin);
        if (in_array($statusCode, ['in_progress', 'in_review', 'revision'], true)) {
            $project = $workflow->transition($project, 'in_progress', $admin, 'Kick-off resmi');
        }
        if (in_array($statusCode, ['in_review', 'revision'], true)) {
            $project = $workflow->transition($project, 'in_review', $admin);
        }

        Mail::fake();
        app(SiteSettings::class)->put('smtp_host', '', 'email');
        $invService = app(ClientInvitationService::class);
        $invite = $invService->createInvitation($admin, [
            'email' => $buyerData['user']->email,
            'buyer_name' => $buyerData['user']->name,
            'locale' => 'id',
            'client_project_id' => $project->id,
        ]);
        $token = basename((string) parse_url($invite['plain_url'], PHP_URL_PATH));
        $invService->acceptExistingBuyer($token, $buyerData['user']);

        $access = ClientProjectBuyer::query()
            ->where('client_project_id', $project->id)
            ->where('user_id', $buyerData['user']->id)
            ->firstOrFail();

        return [
            'project' => $project->fresh(['status', 'assignees']),
            'admin' => $admin,
            'lead' => $lead,
            'dev' => $dev,
            'buyer' => $buyerData['user'],
            'access' => $access,
        ];
    }

    private function makeValidPdf(string $name = 'dokumen.pdf'): UploadedFile
    {
        $content = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function makeValidZip(string $name = 'source-code.zip'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'gvzip_');
        $zip = new ZipArchive;
        $zip->open($tmpPath, ZipArchive::OVERWRITE | ZipArchive::CREATE);
        $zip->addFromString('readme.txt', 'Gavreka deliverable archive');
        $zip->close();
        $bytes = (string) file_get_contents($tmpPath);
        @unlink($tmpPath);

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    public function test_automatic_progress_calculation_unweighted_and_weighted_milestones(): void
    {
        $fx = $this->makeActiveProjectFixture();
        $project = $fx['project'];
        $lead = $fx['lead'];
        $dev = $fx['dev'];
        $buyer = $fx['buyer'];

        $service = app(ClientProgressService::class);
        $calc = app(ClientProgressCalculator::class);

        $this->actingAs($lead);

        // Initially 0%.
        $summary0 = $calc->summary($project);
        $this->assertSame(0, $summary0['percent']);
        $this->assertSame('checklist', $summary0['mode']);

        // Unweighted mode: 2 milestones without weights summing to 100%, 4 checklist items total.
        $m1 = $service->createMilestone($project, $lead, ['title' => 'Tahap Desain', 'assignee_id' => $lead->id]);
        $m2 = $service->createMilestone($project, $lead, ['title' => 'Tahap Implementasi', 'assignee_id' => $dev->id]);

        $c1 = $service->createChecklistItem($project, $lead, ['title' => 'Wireframe', 'client_milestone_id' => $m1->id]);
        $c2 = $service->createChecklistItem($project, $lead, ['title' => 'Mockup UI', 'client_milestone_id' => $m1->id]);
        $c3 = $service->createChecklistItem($project, $dev, ['title' => 'Halaman Utama', 'client_milestone_id' => $m2->id]);
        $c4 = $service->createChecklistItem($project, $dev, ['title' => 'Halaman Kontak', 'client_milestone_id' => $m2->id]);

        $this->actingAs($dev);
        $service->toggleChecklistCompletion($c1, $dev, true);
        $service->toggleChecklistCompletion($c2, $dev, true);
        $service->toggleChecklistCompletion($c3, $dev, true);

        $summary75 = $calc->summary($project->fresh());
        $this->assertSame('checklist', $summary75['mode']);
        $this->assertSame(75, $summary75['percent']);
        $this->assertSame(4, $summary75['total_items']);
        $this->assertSame(3, $summary75['completed_items']);
        $this->assertSame(0, $summary75['buyer_verified_items']);

        // Buyer verifies 2 items.
        $this->actingAs($buyer);
        $service->buyerCheckItem($c1, $buyer, ClientChecklistItem::BUYER_CHECK_VERIFIED);
        $service->buyerCheckItem($c2, $buyer, ClientChecklistItem::BUYER_CHECK_VERIFIED);

        $summaryVerified = $calc->summary($project->fresh());
        $this->assertSame(2, $summaryVerified['buyer_verified_items']);
        $this->assertSame(1, $summaryVerified['awaiting_buyer_check_items']);

        // Switch to weighted mode: m1 = 40% (2/2 done = 40), m2 = 60% (1/2 done = 30) -> total 70%!
        $this->actingAs($lead);
        $service->updateMilestone($m1, $lead, ['title' => $m1->title, 'weight_percent' => 40, 'milestone_status_id' => $m1->milestone_status_id]);
        $service->updateMilestone($m2, $lead, ['title' => $m2->title, 'weight_percent' => 60, 'milestone_status_id' => $m2->milestone_status_id]);

        $weightedSummary = $calc->summary($project->fresh());
        $this->assertSame('weighted', $weightedSummary['mode']);
        $this->assertSame(70, $weightedSummary['percent']);

        // Approved milestone with 0 checklist items contributes 100% of its weight:
        // m1 = 40% (2/2 = 40), m2 = 40% (1/2 = 20), m3 = 20% (0 items, approved = 20) -> 80%.
        $approvedStatusId = ClientMilestoneStatus::query()->where('code', 'approved')->firstOrFail()->id;
        $service->updateMilestone($m2, $lead, ['title' => $m2->title, 'weight_percent' => 40, 'milestone_status_id' => $m2->milestone_status_id]);
        $service->createMilestone($project, $lead, [
            'title' => 'Serah Terima',
            'weight_percent' => 20,
            'milestone_status_id' => $approvedStatusId,
        ]);

        $weightedWithEmptyApproved = $calc->summary($project->fresh());
        $this->assertSame('weighted', $weightedWithEmptyApproved['mode']);
        $this->assertSame(80, $weightedWithEmptyApproved['percent']);

        // Admin Livewire toggle updates percentage and enforces permission.
        Livewire::actingAs($dev)
            ->test(ViewAdminClientProject::class, ['record' => $project->getKey()])
            ->call('setTab', 'progress')
            ->call('toggleChecklistItem', $c4->id);

        $this->assertTrue($c4->fresh()->is_completed);
        $this->assertSame(100, $calc->summary($project->fresh())['percent']);

        // Unassigned PIC cannot toggle checklist.
        $outsiderPic = $this->makeUser('Account / Lead PIC', ['name' => 'PIC Luar']);
        $this->actingAs($outsiderPic);
        try {
            $service->toggleChecklistCompletion($c4->fresh(), $outsiderPic, false);
            $this->fail('Expected outsider PIC to receive 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_buyer_checklist_verification_and_rejection_on_incomplete_item(): void
    {
        $fx = $this->makeActiveProjectFixture();
        $project = $fx['project'];
        $lead = $fx['lead'];
        $buyer = $fx['buyer'];

        $service = app(ClientProgressService::class);
        $this->actingAs($lead);
        $milestone = $service->createMilestone($project, $lead, ['title' => 'Integrasi API']);
        $itemIncomplete = $service->createChecklistItem($project, $lead, [
            'title' => 'Endpoint Pembayaran',
            'client_milestone_id' => $milestone->id,
        ]);
        $itemDone = $service->createChecklistItem($project, $lead, [
            'title' => 'Login & Profil',
            'client_milestone_id' => $milestone->id,
        ]);
        $service->toggleChecklistCompletion($itemDone, $lead, true);

        // Buyer cannot verify an incomplete item.
        $this->actingAs($buyer);
        try {
            $service->buyerCheckItem($itemIncomplete, $buyer, ClientChecklistItem::BUYER_CHECK_VERIFIED);
            $this->fail('Expected ValidationException for incomplete checklist item.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('checklist', $e->errors());
        }

        // Buyer cannot request revision without a note.
        try {
            $service->buyerCheckItem($itemDone, $buyer, ClientChecklistItem::BUYER_CHECK_NEEDS_REVISION, '');
            $this->fail('Expected ValidationException when revision note is empty.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('note', $e->errors());
        }

        // Buyer verifies completed item via Portal Buyer Livewire.
        Filament::setCurrentPanel(Filament::getPanel('client'));
        Livewire::actingAs($buyer)
            ->test(ViewClientProject::class, ['record' => $project->getKey()])
            ->call('setTab', 'progress')
            ->call('verifyChecklistItem', $itemDone->id);

        $itemDone->refresh();
        $this->assertSame(ClientChecklistItem::BUYER_CHECK_VERIFIED, $itemDone->buyer_check_status);
        $this->assertSame($buyer->id, $itemDone->buyer_checked_by);
        $this->assertNotNull($itemDone->buyer_checked_at);

        // Complete second item and have buyer request revision with mandatory note.
        $this->actingAs($lead);
        $service->toggleChecklistCompletion($itemIncomplete, $lead, true);

        $this->actingAs($buyer);
        $service->buyerCheckItem($itemIncomplete, $buyer, ClientChecklistItem::BUYER_CHECK_NEEDS_REVISION, 'Tolong tambahkan validasi timeout callback.');

        $itemIncomplete->refresh();
        $this->assertSame(ClientChecklistItem::BUYER_CHECK_NEEDS_REVISION, $itemIncomplete->buyer_check_status);
        $this->assertSame('Tolong tambahkan validasi timeout callback.', $itemIncomplete->buyer_check_note);
        $this->assertSame(1, $project->fresh()->revision_count);
        $this->assertSame('revision_requested', $milestone->fresh()->status->code);

        // When team marks item completed again after fixing, buyer check status resets to pending for re-verification.
        $this->actingAs($lead);
        $service->toggleChecklistCompletion($itemIncomplete, $lead, true);
        $this->assertSame(ClientChecklistItem::BUYER_CHECK_PENDING, $itemIncomplete->fresh()->buyer_check_status);
    }

    public function test_direct_buyer_comments_and_replies_from_lead_developer_and_admin_collaborator_with_audit(): void
    {
        $fx = $this->makeActiveProjectFixture();
        $project = $fx['project'];
        $admin = $fx['admin'];
        $lead = $fx['lead'];
        $dev = $fx['dev'];
        $buyer = $fx['buyer'];

        $service = app(ClientProgressService::class);
        $this->actingAs($lead);
        $update = $service->createProgressUpdate($project, $lead, [
            'title' => 'Sprint 1 Selesai',
            'body_markdown' => "## Hasil Sprint 1\n- Halaman beranda selesai\n- Form login aktif",
            'preview_url' => 'https://staging.gavreka.test/sprint-1',
            'requires_buyer_check' => true,
        ]);

        // Buyer posts inline comment directly in Portal Buyer.
        Filament::setCurrentPanel(Filament::getPanel('client'));
        Livewire::actingAs($buyer)
            ->test(ViewClientProject::class, ['record' => $project->getKey()])
            ->call('setTab', 'progress')
            ->set('inlineCommentBody.'.$update->id, 'Tampilan sudah bagus, mohon cek kontras tombol footer.')
            ->call('submitInlineComment', $update->id)
            ->assertHasNoErrors()
            ->assertSee('Tampilan sudah bagus, mohon cek kontras tombol footer.');

        // Lead PIC replies.
        $this->actingAs($lead);
        $leadReply = $service->postComment($update, $lead, 'Siap, segera kami sesuaikan bersama tim frontend.');
        $this->assertSame(__('client.lead_pic'), $service->authorRoleBadge($lead, $project)['label']);

        // Project Developer replies (shows custom project_role_label "Frontend").
        $this->actingAs($dev);
        $devReply = $service->postComment($update, $dev, 'Kontras tombol footer sudah ditingkatkan ke 7.1:1.');
        $this->assertSame('Frontend', $service->authorRoleBadge($dev, $project)['label']);

        // Admin Active Collaborator (NOT assigned to project) replies -> attributed to Admin in Audit Log & CC Lead PIC.
        $this->actingAs($admin);
        $adminReply = $service->postComment($update, $admin, 'Saya bantu review juga di perangkat mobile, hasilnya rapi.');
        $this->assertSame(__('client.role_badge_admin_gavreka'), $service->authorRoleBadge($admin, $project)['label']);

        $audit = Activity::query()
            ->where('subject_type', ClientProgressComment::class)
            ->where('subject_id', $adminReply->id)
            ->where('event', 'created')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame($admin->id, $audit->causer_id);
        $this->assertSame($admin->name, $audit->properties['actor_name']);

        // Lead PIC received CC notification for Admin Collaborator comment.
        $this->assertGreaterThan(0, $lead->notifications()->count());

        // Buyer sees all 4 comments and role badges cleanly on Buyer Portal.
        Filament::setCurrentPanel(Filament::getPanel('client'));
        Livewire::actingAs($buyer)
            ->test(ViewClientProject::class, ['record' => $project->getKey()])
            ->call('setTab', 'progress')
            ->assertSee('Tampilan sudah bagus, mohon cek kontras tombol footer.')
            ->assertSee($leadReply->body)
            ->assertSee($devReply->body)
            ->assertSee($adminReply->body)
            ->assertSee('Frontend')
            ->assertSee(__('client.role_badge_admin_gavreka'));

        // Read-only Supervisor (view_all + progress.view, NO collaborate_all) cannot post comments.
        $supervisorRole = Role::firstOrCreate(['name' => 'Read Only Progress Supervisor', 'guard_name' => 'web']);
        $supervisorRole->syncPermissions(['dashboard.access', 'client_projects.view', 'client_projects.view_all', 'client_progress.view']);
        $supervisor = $this->makeUser('Read Only Progress Supervisor', ['name' => 'Supervisor Pantau']);

        $this->actingAs($supervisor);
        try {
            $service->postComment($update, $supervisor, 'Harus ditolak karena tidak punya izin kolaborasi.');
            $this->fail('Expected read-only supervisor to receive 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_strict_anti_leak_for_internal_notes_and_internal_attachments(): void
    {
        $fx = $this->makeActiveProjectFixture();
        $project = $fx['project'];
        $lead = $fx['lead'];
        $buyer = $fx['buyer'];

        $service = app(ClientProgressService::class);

        $this->actingAs($lead);
        $update = $service->createProgressUpdate($project, $lead, [
            'title' => 'Update Publik Untuk Buyer',
            'body_markdown' => 'Fitur pencarian sudah aktif di staging.',
        ]);

        // Team creates an internal note with an internal PDF attachment.
        $internalPdf = $this->makeValidPdf('margin-internal-rahasia.pdf');
        $internalNote = $service->postComment(
            $project,
            $lead,
            'RAHASIA-INTERNAL-TIM-JANGAN-BOCOR-8842: biaya vendor naik 10%.',
            isInternal: true,
            isRevisionRequest: false,
            files: [$internalPdf],
        );
        $this->assertTrue($internalNote->is_internal);
        $internalAttachment = $internalNote->attachments()->firstOrFail();
        $this->assertTrue($internalAttachment->is_internal);

        // Buyer tries to smuggle is_internal=true via service -> forced to false!
        $this->actingAs($buyer);
        $buyerAttempt = $service->postComment(
            $update,
            $buyer,
            'Mencoba kirim flag internal dari sisi buyer.',
            isInternal: true,
        );
        $this->assertFalse($buyerAttempt->is_internal);

        // Direct model bypass attempt by buyer -> rejected with ValidationException!
        try {
            ClientProgressComment::create([
                'client_project_id' => $project->id,
                'commentable_type' => $update->getMorphClass(),
                'commentable_id' => $update->id,
                'author_id' => $buyer->id,
                'body' => 'Bypass internal',
                'is_internal' => true,
            ]);
            $this->fail('Expected ValidationException when buyer tries creating internal comment directly.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('is_internal', $e->errors());
        }

        // Scope visibleToBuyer excludes internal notes & attachments.
        $this->assertFalse(
            ClientProgressComment::query()->visibleToBuyer()->whereKey($internalNote->id)->exists()
        );
        $this->assertFalse(
            ClientAttachment::query()->visibleToBuyer()->whereKey($internalAttachment->id)->exists()
        );

        // Buyer Portal never renders internal note, internal attachment filename, or project internal_notes.
        Filament::setCurrentPanel(Filament::getPanel('client'));
        Livewire::actingAs($buyer)
            ->test(ViewClientProject::class, ['record' => $project->getKey()])
            ->call('setTab', 'progress')
            ->assertDontSee('RAHASIA-INTERNAL-TIM-JANGAN-BOCOR-8842')
            ->assertDontSee('margin-internal-rahasia.pdf')
            ->assertDontSee('RAHASIA-INTERNAL-PROYEK-999')
            ->call('setTab', 'files')
            ->assertDontSee('margin-internal-rahasia.pdf');

        // Direct download of internal attachment URL by Buyer returns 404 on BOTH client and admin routes!
        $this->actingAs($buyer)
            ->get(route('client.attachments.show', ['attachment' => $internalAttachment->id]))
            ->assertNotFound();

        $this->actingAs($buyer)
            ->get(route('admin.client-attachments.show', ['attachment' => $internalAttachment->id]))
            ->assertNotFound();

        // Finance user (no client_progress.internal_note) cannot see internal notes in Admin or download internal attachment.
        $finance = $this->makeUser('Finance / Billing', ['name' => 'Staf Finance']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($finance)
            ->test(ViewAdminClientProject::class, ['record' => $project->getKey()])
            ->call('setTab', 'discussion')
            ->assertDontSee('RAHASIA-INTERNAL-TIM-JANGAN-BOCOR-8842');

        $this->actingAs($finance)
            ->get(route('admin.client-attachments.show', ['attachment' => $internalAttachment->id]))
            ->assertNotFound();

        // Lead PIC CAN download internal attachment via admin route.
        $this->actingAs($lead)
            ->get(route('admin.client-attachments.show', ['attachment' => $internalAttachment->id]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_private_attachment_security_svg_rejection_isolation_and_instant_revocation(): void
    {
        $fx = $this->makeActiveProjectFixture();
        $project = $fx['project'];
        $admin = $fx['admin'];
        $lead = $fx['lead'];
        $buyer = $fx['buyer'];
        $access = $fx['access'];

        $progressService = app(ClientProgressService::class);
        $attachmentService = app(ClientAttachmentService::class);

        $this->actingAs($lead);
        $update = $progressService->createProgressUpdate($project, $lead, [
            'title' => 'Deliverable Mockup & Paket',
            'body_markdown' => 'Lampiran mockup terbaru.',
        ]);

        // 1. SVG rejected (both .svg and spoofed .png containing SVG XML).
        $svgFile = UploadedFile::fake()->createWithContent('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');
        try {
            $attachmentService->store($svgFile, $project, $update, $lead, false);
            $this->fail('Expected SVG upload to be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('attachments', $e->errors());
        }

        $spoofedPng = UploadedFile::fake()->createWithContent('spoof.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        try {
            $attachmentService->store($spoofedPng, $project, $update, $lead, false);
            $this->fail('Expected spoofed SVG-as-PNG upload to be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('attachments', $e->errors());
        }

        // 2. Dangerous PHP/HTML script rejected.
        $phpFile = UploadedFile::fake()->createWithContent('shell.php', '<?php echo "pwn"; ?>');
        try {
            $attachmentService->store($phpFile, $project, $update, $lead, false);
            $this->fail('Expected PHP upload to be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('attachments', $e->errors());
        }

        // 3. Buyer cannot upload ZIP; internal team CAN upload ZIP and it downloads as attachment (never inline).
        $zipFile = $this->makeValidZip('deliverable.zip');
        $this->actingAs($buyer);
        try {
            $attachmentService->store($zipFile, $project, $update, $buyer, false);
            $this->fail('Expected buyer ZIP upload to be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('attachments', $e->errors());
        }

        $this->actingAs($lead);
        $zipAttachment = $attachmentService->store($this->makeValidZip('deliverable.zip'), $project, $update, $lead, false);
        $this->assertSame('application/zip', $zipAttachment->mime_type);
        $this->assertMatchesRegularExpression('/^'.$project->id.'\/[0-9a-f-]+\.zip$/', $zipAttachment->path);

        $zipResp = $this->actingAs($buyer)->get(route('client.attachments.show', ['attachment' => $zipAttachment->id]));
        $zipResp->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment;', (string) $zipResp->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $zipResp->headers->get('Cache-Control'));

        // 4. Valid PNG stored on client_private with UUID path + sha256 and served inline to authorized buyer.
        $pngFile = UploadedFile::fake()->image('homepage-preview.png', 120, 80);
        $pngAttachment = $attachmentService->store($pngFile, $project, $update, $lead, false);
        $this->assertSame(ClientAttachmentService::DISK, $pngAttachment->disk);
        $this->assertSame(64, strlen($pngAttachment->sha256));
        $this->assertStringNotContainsString('homepage-preview', $pngAttachment->path);
        Storage::disk(ClientAttachmentService::DISK)->assertExists($pngAttachment->path);

        $okResp = $this->actingAs($buyer)->get(route('client.attachments.show', ['attachment' => $pngAttachment->id]));
        $okResp->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline;', (string) $okResp->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $okResp->headers->get('Cache-Control'));

        // 5. Guest, other buyer, and unassigned PIC all get 404.
        auth()->logout();
        $this->get(route('client.attachments.show', ['attachment' => $pngAttachment->id]))->assertNotFound();

        $otherBuyer = $this->makeBuyer('Buyer Lain', 'other.buyer@example.com')['user'];
        $this->actingAs($otherBuyer)
            ->get(route('client.attachments.show', ['attachment' => $pngAttachment->id]))
            ->assertNotFound();

        $unassignedPic = $this->makeUser('Account / Lead PIC', ['name' => 'PIC Tidak Ditugaskan']);
        $this->actingAs($unassignedPic)
            ->get(route('admin.client-attachments.show', ['attachment' => $pngAttachment->id]))
            ->assertNotFound();

        // 6. Instant revocation: revoking buyer access immediately turns the same attachment URL into 404!
        $this->actingAs($admin);
        app(ClientProjectWorkflow::class)->revokeBuyerAccess($project, $access, $admin);

        $this->actingAs($buyer)
            ->get(route('client.attachments.show', ['attachment' => $pngAttachment->id]))
            ->assertNotFound();
    }

    public function test_comment_15_minute_edit_window_and_resolved_lock(): void
    {
        $fx = $this->makeActiveProjectFixture();
        $project = $fx['project'];
        $lead = $fx['lead'];
        $buyer = $fx['buyer'];
        $service = app(ClientProgressService::class);

        $baseTime = Carbon::create(2026, 11, 26, 10, 0, 0, 'UTC');
        Carbon::setTestNow($baseTime);

        $this->actingAs($lead);
        $update = $service->createProgressUpdate($project, $lead, [
            'title' => 'Update Fitur Checkout',
            'body_markdown' => 'Checkout siap diuji.',
        ]);

        $this->actingAs($buyer);
        $comment1 = $service->postComment($update, $buyer, 'Versi awal komentar buyer.');
        $comment2 = $service->postComment($update, $buyer, 'Komentar kedua untuk uji resolved.');

        // Minute +5: author can edit -> edited_at set & logged to audit.
        Carbon::setTestNow($baseTime->copy()->addMinutes(5));
        $edited = $service->editComment($comment1, $buyer, 'Versi revisi komentar di menit ke-5.');
        $this->assertSame('Versi revisi komentar di menit ke-5.', $edited->body);
        $this->assertNotNull($edited->edited_at);

        // Another user cannot edit buyer's comment even within 15 minutes.
        $this->actingAs($lead);
        try {
            $service->editComment($edited, $lead, 'Mencoba edit komentar orang lain.');
            $this->fail('Expected 403 when non-author attempts edit.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Minute +6: resolve comment2 -> buyer can no longer edit comment2.
        Carbon::setTestNow($baseTime->copy()->addMinutes(6));
        $service->resolveComment($comment2, $lead);
        $this->assertNotNull($comment2->fresh()->resolved_at);

        $this->actingAs($buyer);
        try {
            $service->editComment($comment2->fresh(), $buyer, 'Edit setelah resolved harus ditolak.');
            $this->fail('Expected ValidationException for resolved comment edit.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('body', $e->errors());
        }

        // Minute +16: edit window expired -> rejected!
        Carbon::setTestNow($baseTime->copy()->addMinutes(16));
        try {
            $service->editComment($edited->fresh(), $buyer, 'Edit di menit ke-16 harus ditolak.');
            $this->fail('Expected ValidationException after 15-minute edit window.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('body', $e->errors());
        }
    }

    public function test_revision_requests_increment_revision_count_and_can_be_resolved(): void
    {
        $fx = $this->makeActiveProjectFixture('in_review');
        $project = $fx['project'];
        $lead = $fx['lead'];
        $buyer = $fx['buyer'];
        $service = app(ClientProgressService::class);

        $this->actingAs($lead);
        $milestone = $service->createMilestone($project, $lead, ['title' => 'Finalisasi UI']);
        $update = $service->createProgressUpdate($project, $lead, [
            'title' => 'Siap Review Final',
            'client_milestone_id' => $milestone->id,
            'body_markdown' => 'Semua halaman sudah diunggah ke staging.',
            'requires_buyer_check' => true,
        ]);

        // Buyer submits comment flagged as Revision Request -> creates round #1, increments revision_count, moves in_review -> revision.
        $this->actingAs($buyer);
        $revComment = $service->postComment(
            $update,
            $buyer,
            'Mohon ubah warna header hero agar lebih kontras di mode gelap.',
            isInternal: false,
            isRevisionRequest: true,
        );

        $project->refresh();
        $this->assertTrue($revComment->is_revision_request);
        $this->assertSame(1, $project->revision_count);
        $this->assertSame('revision', $project->status->code);

        $revision = ClientProjectRevision::query()
            ->where('client_project_id', $project->id)
            ->where('source_comment_id', $revComment->id)
            ->firstOrFail();
        $this->assertSame(1, $revision->round_number);
        $this->assertSame($milestone->id, $revision->client_milestone_id);
        $this->assertNull($revision->resolved_at);

        // Team resolves the revision with a resolution note.
        $this->actingAs($lead);
        $resolved = $service->resolveRevision($revision, $lead, 'Header hero sudah diperbarui dengan rasio kontras 8:1.');
        $this->assertNotNull($resolved->resolved_at);
        $this->assertSame($lead->id, $resolved->resolved_by);
        $this->assertSame('Header hero sudah diperbarui dengan rasio kontras 8:1.', $resolved->resolution_note);
        $this->assertNotNull($revComment->fresh()->resolved_at);
    }

    public function test_xss_sanitization_and_preview_url_javascript_rejection(): void
    {
        $fx = $this->makeActiveProjectFixture();
        $project = $fx['project'];
        $lead = $fx['lead'];
        $buyer = $fx['buyer'];
        $service = app(ClientProgressService::class);

        $this->actingAs($lead);

        // javascript: and data: URLs are strictly rejected on preview_url.
        foreach (['javascript:alert(1)', 'JAVASCRIPT:void(0)', 'data:text/html,<script>alert(1)</script>', 'ftp://files.example.com/a'] as $badUrl) {
            try {
                $service->createProgressUpdate($project, $lead, [
                    'title' => 'Uji URL Berbahaya',
                    'body_markdown' => 'Konten aman.',
                    'preview_url' => $badUrl,
                ]);
                $this->fail('Expected ValidationException for unsafe preview_url: '.$badUrl);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('preview_url', $e->errors());
            }
        }

        // Progress update with raw HTML script and unsafe markdown link is sanitized.
        $update = $service->createProgressUpdate($project, $lead, [
            'title' => 'Update Sanitasi',
            'body_markdown' => "Halo **buyer**!\n\n<script>alert('xss-md')</script>\n\n[Klik berbahaya](javascript:alert(1))\n\n<img src=x onerror=alert(2)>",
            'preview_url' => 'https://staging.gavreka.test/demo',
        ]);

        // Buyer posts comment with raw script/HTML payload.
        $this->actingAs($buyer);
        $service->postComment($update, $buyer, '<script>alert("xss-comment")</script><img src=x onerror=alert(3)>');

        // Verify Buyer Portal HTML never contains executable script tags or javascript: hrefs.
        Filament::setCurrentPanel(Filament::getPanel('client'));
        $buyerResponse = Livewire::actingAs($buyer)
            ->test(ViewClientProject::class, ['record' => $project->getKey()])
            ->call('setTab', 'progress');

        $html = $buyerResponse->html();
        $this->assertStringNotContainsString("<script>alert('xss-md')</script>", $html);
        $this->assertStringNotContainsString('<script>alert("xss-comment")</script>', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
        $this->assertStringNotContainsString('alert(2)', $html);
        $this->assertStringNotContainsString('<img src=x onerror=alert(', $html);
        // Escaped text appears safely as literal characters.
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss-comment&quot;)&lt;/script&gt;&lt;img src=x onerror=alert(3)&gt;', $html);

        // Verify Admin panel Discussion tab also escapes comment body safely.
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $adminHtml = Livewire::actingAs($lead)
            ->test(ViewAdminClientProject::class, ['record' => $project->getKey()])
            ->call('setTab', 'discussion')
            ->html();

        $this->assertStringNotContainsString('<script>alert("xss-comment")</script>', $adminHtml);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss-comment&quot;)&lt;/script&gt;', $adminHtml);
    }

    public function test_buyer_dashboard_action_needed_and_user_references_and_retention(): void
    {
        $fx = $this->makeActiveProjectFixture();
        $project = $fx['project'];
        $lead = $fx['lead'];
        $dev = $fx['dev'];
        $buyer = $fx['buyer'];
        $service = app(ClientProgressService::class);

        $this->actingAs($lead);
        $milestone = $service->createMilestone($project, $lead, ['title' => 'Tahap QA', 'assignee_id' => $dev->id]);
        $item = $service->createChecklistItem($project, $lead, [
            'title' => 'Uji Responsif Mobile',
            'client_milestone_id' => $milestone->id,
            'assignee_id' => $dev->id,
        ]);
        $service->toggleChecklistCompletion($item, $dev, true);
        $update = $service->createProgressUpdate($project, $lead, [
            'title' => 'Staging QA Siap Dicek',
            'body_markdown' => 'Silakan tinjau versi staging terbaru.',
            'requires_buyer_check' => true,
        ], [UploadedFile::fake()->image('qa-shot.png', 80, 60)]);

        // Buyer Dashboard Action Needed widget displays both checklist check and requires_buyer_check update.
        Filament::setCurrentPanel(Filament::getPanel('client'));
        Livewire::actingAs($buyer)
            ->test(ClientDashboard::class)
            ->assertSee(__('client.action_needed_checklist_badge'))
            ->assertSee(__('client.action_needed_progress_badge'))
            ->assertSee('Staging QA Siap Dicek');

        // UserReferences detects Phase 4 models.
        $devRefs = UserReferences::for($dev);
        $this->assertContains('client_milestones', $devRefs);
        $this->assertContains('client_checklist_items', $devRefs);

        $leadRefs = UserReferences::for($lead);
        $this->assertContains('client_progress_updates', $leadRefs);
        $this->assertContains('client_attachments', $leadRefs);

        // Retention::TRASH_MODELS registers all 6 Phase 4 models before ClientProject.
        $projectIdx = array_search(ClientProject::class, Retention::TRASH_MODELS, true);
        $this->assertIsInt($projectIdx);
        foreach ([
            ClientAttachment::class,
            ClientProjectRevision::class,
            ClientProgressComment::class,
            ClientProgressUpdate::class,
            ClientChecklistItem::class,
            ClientMilestone::class,
        ] as $modelClass) {
            $idx = array_search($modelClass, Retention::TRASH_MODELS, true);
            $this->assertIsInt($idx, $modelClass.' missing from Retention::TRASH_MODELS');
            $this->assertLessThan($projectIdx, $idx, $modelClass.' must be pruned before ClientProject');
        }

        // Admin workspace view URL loads cleanly.
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($lead)
            ->get(ClientProjectResource::getUrl('view', ['record' => $project]))
            ->assertOk()
            ->assertSee('100% (1/1)');
    }

    public function test_admin_and_buyer_livewire_modal_workflows_and_files_tab(): void
    {
        $fx = $this->makeActiveProjectFixture('in_review');
        $project = $fx['project'];
        $lead = $fx['lead'];
        $buyer = $fx['buyer'];

        // Admin creates milestone, quick-adds checklist item, posts progress update with attachment, and posts internal note via Livewire.
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($lead)
            ->test(ViewAdminClientProject::class, ['record' => $project->getKey()])
            ->call('setTab', 'progress')
            ->callAction('createMilestone', [
                'title' => 'Tahap Peluncuran',
                'milestone_status_id' => ClientMilestoneStatus::query()->where('code', 'in_progress')->value('id'),
                'weight_percent' => 100,
                'sort_order' => 1,
            ])
            ->assertHasNoActionErrors();

        $milestone = ClientMilestone::query()->where('client_project_id', $project->id)->firstOrFail();

        Livewire::actingAs($lead)
            ->test(ViewAdminClientProject::class, ['record' => $project->getKey()])
            ->call('setTab', 'progress')
            ->set('quickChecklistTitle', 'Verifikasi SSL & DNS')
            ->set('quickChecklistMilestoneId', $milestone->id)
            ->call('addQuickChecklistItem')
            ->assertHasNoErrors();

        $checklist = ClientChecklistItem::query()->where('client_project_id', $project->id)->firstOrFail();

        Livewire::actingAs($lead)
            ->test(ViewAdminClientProject::class, ['record' => $project->getKey()])
            ->call('setTab', 'progress')
            ->call('toggleChecklistItem', $checklist->id)
            ->callAction('createProgressUpdate', [
                'title' => 'Release Candidate 1',
                'client_milestone_id' => $milestone->id,
                'body_markdown' => 'Semua fitur siap dicek buyer.',
                'preview_url' => 'https://rc1.gavreka.test',
                'requires_buyer_check' => true,
                'attachments' => [UploadedFile::fake()->image('rc1-screen.png', 100, 100)],
            ])
            ->assertHasNoActionErrors()
            ->call('setTab', 'discussion')
            ->callAction('postInternalNote', [
                'body' => 'Catatan internal sebelum go-live.',
                'attachments' => [$this->makeValidPdf('internal-checklist.pdf')],
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Catatan internal sebelum go-live.');

        $update = ClientProgressUpdate::query()->where('client_project_id', $project->id)->firstOrFail();
        $this->assertCount(1, $update->attachments);

        // Buyer opens Progress tab, requests checklist revision via modal, posts inline comment, edits comment within 15 min, and checks Files tab.
        Filament::setCurrentPanel(Filament::getPanel('client'));
        Livewire::actingAs($buyer)
            ->test(ViewClientProject::class, ['record' => $project->getKey()])
            ->call('setTab', 'progress')
            ->assertSee('Release Candidate 1')
            ->assertSee('rc1-screen.png')
            ->assertDontSee('Catatan internal sebelum go-live.')
            ->assertDontSee('internal-checklist.pdf')
            ->callAction('requestChecklistRevision', [
                'note' => 'Mohon pastikan redirect HTTPS juga aktif untuk www.',
            ], ['item' => $checklist->id])
            ->assertHasNoActionErrors()
            ->set('inlineCommentBody.'.$update->id, 'Komentar awal buyer RC1')
            ->call('submitInlineComment', $update->id)
            ->assertHasNoErrors();

        $buyerComment = ClientProgressComment::query()
            ->where('client_project_id', $project->id)
            ->where('author_id', $buyer->id)
            ->firstOrFail();

        Livewire::actingAs($buyer)
            ->test(ViewClientProject::class, ['record' => $project->getKey()])
            ->call('setTab', 'progress')
            ->callAction('editBuyerComment', [
                'body' => 'Komentar buyer RC1 (sudah diperjelas)',
            ], ['comment' => $buyerComment->id])
            ->assertHasNoActionErrors()
            ->call('setTab', 'files')
            ->assertSee('rc1-screen.png')
            ->assertDontSee('internal-checklist.pdf');

        $this->assertSame('Komentar buyer RC1 (sudah diperjelas)', $buyerComment->fresh()->body);
        $this->assertNotNull($buyerComment->fresh()->edited_at);

        // Admin resolves the revision round via Livewire modal.
        $revision = ClientProjectRevision::query()->where('client_project_id', $project->id)->firstOrFail();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($lead)
            ->test(ViewAdminClientProject::class, ['record' => $project->getKey()])
            ->call('setTab', 'discussion')
            ->callAction('resolveRevision', [
                'resolution_note' => 'Redirect HTTPS www sudah diaktifkan dan diuji.',
            ], ['revision' => $revision->id])
            ->assertHasNoActionErrors();

        $this->assertTrue($revision->fresh()->isResolved());
    }
}
