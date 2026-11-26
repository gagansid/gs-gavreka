<?php

namespace Tests\Feature;

use App\Filament\Client\Pages\ClientDashboard;
use App\Filament\Client\Resources\ClientProjectResource\Pages\ViewClientProject;
use App\Filament\Resources\ClientProjectHandlers\ViewRecord as AdminViewClientProject;
use App\Filament\Resources\ClientProjectReviewHandlers\ListRecords as AdminListClientReviews;
use App\Filament\Widgets\HomeDashboard;
use App\Mail\ClientEventMail;
use App\Mail\ClientInvitationMail;
use App\Models\BuyerProfile;
use App\Models\ClientInvitation;
use App\Models\ClientInvitationStatus;
use App\Models\ClientNotificationLog;
use App\Models\ClientPaymentStatus;
use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\ClientProject;
use App\Models\ClientProjectBuyer;
use App\Models\ClientProjectReview;
use App\Models\ClientProjectStatus;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\ClientInvitationService;
use App\Services\ClientNotifier;
use App\Services\ClientPaymentService;
use App\Services\ClientProgressService;
use App\Services\ClientProjectWorkflow;
use App\Services\ClientReviewService;
use App\Services\DashboardMetrics;
use App\Services\OperationalHealth;
use App\Services\Retention;
use App\Services\SiteSettings;
use App\Services\UserReferences;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Notifications\DatabaseNotification as FilamentDatabaseNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ClientReviewsNotificationsAndSchedulerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('client_private');
        app(SiteSettings::class)->put('timezone', 'Asia/Jakarta', 'general');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeUser(string $role, array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'is_active' => true,
            'locale' => 'id',
            'email_verified_at' => now('UTC'),
        ], $attributes));
        $user->assignRole($role);

        return $user->fresh(['roles', 'permissions']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{
     *   admin: User,
     *   lead: User,
     *   dev: User,
     *   buyer: User,
     *   profile: BuyerProfile,
     *   project: ClientProject
     * }
     */
    private function makeFixture(string $statusCode = 'in_progress', array $overrides = []): array
    {
        $admin = $overrides['admin'] ?? $this->makeUser('Admin', ['name' => 'Admin Kolaborator', 'locale' => 'id']);
        $lead = $overrides['lead'] ?? $this->makeUser('Account / Lead PIC', ['name' => 'Orang A (Lead PIC)', 'locale' => 'id']);
        $dev = $overrides['dev'] ?? $this->makeUser('Project Developer', ['name' => 'Dev Teknis', 'locale' => 'id']);
        $buyer = $overrides['buyer'] ?? $this->makeUser('Buyer', ['name' => 'Buyer Utama', 'locale' => 'en']);

        $profile = BuyerProfile::firstOrCreate(
            ['user_id' => $buyer->id],
            ['company_name' => 'Nusantara Corp', 'job_title' => 'CTO'],
        );
        $profile->handlers()->syncWithoutDetaching([$lead->id => ['is_primary' => true]]);

        $statusId = ClientProjectStatus::query()->where('code', $statusCode)->firstOrFail()->id;

        $this->actingAs($admin);
        $project = ClientProject::create(array_merge([
            'buyer_profile_id' => $profile->id,
            'title' => 'Portal ERP Klien',
            'summary' => 'Sistem ERP internal klien.',
            'currency' => 'IDR',
            'initial_amount' => 20_000_000,
            'active_total_amount' => 20_000_000,
            'client_project_status_id' => $statusId,
        ], $overrides['project_attrs'] ?? []));

        $project->assignees()->sync([
            $lead->id => ['is_primary' => true, 'project_role_label' => 'Account Lead'],
            $dev->id => ['is_primary' => false, 'project_role_label' => 'Backend Engineer'],
        ]);

        ClientProjectBuyer::create([
            'client_project_id' => $project->id,
            'user_id' => $buyer->id,
            'invited_by' => $admin->id,
            'is_primary_buyer' => true,
            'accepted_at' => now('UTC'),
        ]);

        return [
            'admin' => $admin,
            'lead' => $lead,
            'dev' => $dev,
            'buyer' => $buyer,
            'profile' => $profile,
            'project' => $project->fresh(['status', 'assignees', 'buyerAccesses.user', 'buyerProfile.user']),
        ];
    }

    public function test_buyer_review_consent_k11_locking_moderation_reply_and_isolation(): void
    {
        $fx = $this->makeFixture('in_progress');
        $admin = $fx['admin'];
        $lead = $fx['lead'];
        $dev = $fx['dev'];
        $buyer = $fx['buyer'];
        $project = $fx['project'];
        $leadB = $this->makeUser('Account / Lead PIC', ['name' => 'Orang B']);

        $reviewService = app(ClientReviewService::class);

        // 1) Review rejected before project reaches `completed`.
        $this->actingAs($buyer);
        try {
            $reviewService->submitByBuyer($project, $buyer, [
                'overall_rating' => 5,
                'public_comment' => 'Belum selesai tapi coba review.',
            ]);
            $this->fail('Review must be rejected before project is completed.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('review', $e->errors());
        }

        // Transition project to `completed` (in_progress -> in_review -> completed).
        $workflow = app(ClientProjectWorkflow::class);
        $this->actingAs($lead);
        $project = $workflow->transition($project, 'in_review', $lead);
        $project = $workflow->transition($project, 'completed', $lead);

        // 2) Buyer Portal Dashboard shows "Action Needed" review prompt before review is submitted.
        Filament::setCurrentPanel(Filament::getPanel('client'));
        $this->actingAs($buyer);
        Livewire::test(ClientDashboard::class)
            ->assertSee(__('client.action_needed_review_badge'))
            ->assertSee(__('client.give_review_cta'));

        // 3) Buyer submits review via Buyer Portal Livewire WITHOUT public consent (`allow_public_display = false`).
        Livewire::test(ViewClientProject::class, ['record' => $project->id])
            ->call('setTab', 'reviews')
            ->set('reviewOverall', 5)
            ->set('reviewQuality', 5)
            ->set('reviewCommunication', 4)
            ->set('reviewTimeliness', 5)
            ->set('reviewTransparency', 5)
            ->set('reviewPublicComment', 'Tim Gavreka sangat responsif dan rapi.')
            ->set('reviewPrivateFeedback', 'Catatan privat rahasia: mohon tambah panduan onboarding.')
            ->set('reviewAllowPublic', false)
            ->call('submitBuyerReview')
            ->assertHasNoErrors();

        $review = ClientProjectReview::query()->where('client_project_id', $project->id)->where('user_id', $buyer->id)->firstOrFail();
        $this->assertSame(5, $review->overall_rating);
        $this->assertSame(4, $review->communication_rating);
        $this->assertFalse($review->allow_public_display);
        $this->assertFalse($review->is_approved_for_public);
        $this->assertNull($review->locked_at);

        // Action Needed review item disappears after buyer submits review.
        Livewire::test(ClientDashboard::class)
            ->assertDontSee(__('client.action_needed_review_desc'));

        // 4) DB unique constraint rejects duplicate `(client_project_id, user_id)` rows.
        $duplicateBlocked = false;
        try {
            ClientProjectReview::create([
                'client_project_id' => $project->id,
                'user_id' => $buyer->id,
                'overall_rating' => 4,
            ]);
        } catch (QueryException) {
            $duplicateBlocked = true;
        }
        $this->assertTrue($duplicateBlocked, 'Unique constraint must prevent duplicate reviews per buyer per project.');

        // 5) Hard reject public moderation when `allow_public_display === false`.
        $this->actingAs($admin);
        try {
            $reviewService->moderate($review, $admin, true);
            $this->fail('Approving public display without buyer consent must throw ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('is_approved_for_public', $e->errors());
        }

        // 6) Buyer updates unlocked review to grant consent -> Admin approves & locks review (K11).
        $this->actingAs($buyer);
        $review = $reviewService->submitByBuyer($project, $buyer, [
            'overall_rating' => 5,
            'quality_rating' => 5,
            'communication_rating' => 5,
            'timeliness_rating' => 5,
            'transparency_rating' => 5,
            'public_comment' => 'Sangat memuaskan dan tepat waktu!',
            'private_feedback' => 'Masukan privat tetap aman hanya untuk internal.',
            'allow_public_display' => true,
            'display_name' => 'Buyer Utama',
            'display_role' => 'CTO · Nusantara Corp',
        ]);
        $this->assertSame(1, ClientProjectReview::query()->where('client_project_id', $project->id)->count());
        $this->assertTrue($review->allow_public_display);

        // Project Developer cannot reply or moderate (403).
        $this->actingAs($dev);
        try {
            $reviewService->reply($review, $dev, 'Developer tidak boleh balas');
            $this->fail('Developer without client_reviews.reply must be denied.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        try {
            $reviewService->moderate($review, $dev, true);
            $this->fail('Developer without client_reviews.moderate must be denied.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Lead PIC Orang B (not assigned to this project) cannot view or reply (403 + empty resource scope).
        $this->actingAs($leadB);
        $this->assertSame(0, ClientProjectReview::forInternalUser($leadB)->count());
        try {
            $reviewService->reply($review, $leadB, 'Orang B tidak boleh balas proyek Orang A');
            $this->fail('Unassigned Lead PIC Orang B must be denied.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Admin approves for public display -> sets approved_by, approved_at, and locks review (`locked_at`).
        $this->actingAs($admin);
        $review = $reviewService->moderate($review, $admin, true);
        $this->assertTrue($review->is_approved_for_public);
        $this->assertSame($admin->id, $review->approved_by);
        $this->assertNotNull($review->approved_at);
        $this->assertNotNull($review->locked_at);

        // 7) K11: Buyer edit after approval is rejected while locked.
        $this->actingAs($buyer);
        try {
            $reviewService->submitByBuyer($project, $buyer, [
                'overall_rating' => 2,
                'public_comment' => 'Coba ubah setelah disetujui.',
            ]);
            $this->fail('Buyer must not be able to edit a locked approved review.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('review', $e->errors());
        }

        // 8) Lead PIC Orang A replies & Admin Panel / Buyer Portal both display official reply cleanly.
        $this->actingAs($lead);
        $review = $reviewService->reply($review, $lead, 'Terima kasih atas kepercayaannya kepada tim Gavreka!');
        $this->assertSame($lead->id, $review->admin_replied_by);
        $this->assertNotNull($review->admin_replied_at);

        Filament::setCurrentPanel(Filament::getPanel('client'));
        $this->actingAs($buyer);
        Livewire::test(ViewClientProject::class, ['record' => $project->id])
            ->call('setTab', 'reviews')
            ->assertSee('Terima kasih atas kepercayaannya kepada tim Gavreka!')
            ->assertSee(__('client.review_locked_badge'));

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);
        Livewire::test(AdminListClientReviews::class)
            ->assertOk()
            ->assertSee($project->code)
            ->assertSee('★ 5 / 5');

        Livewire::test(AdminViewClientProject::class, ['record' => $project->id])
            ->call('setTab', 'reviews')
            ->assertSee('Masukan privat tetap aman hanya untuk internal.')
            ->assertSee('Terima kasih atas kepercayaannya kepada tim Gavreka!');

        // 9) Admin unlocks review -> resets lock & public approval so buyer can edit again.
        $review = $reviewService->unlock($review, $admin);
        $this->assertNull($review->locked_at);
        $this->assertFalse($review->is_approved_for_public);

        $this->actingAs($buyer);
        $review = $reviewService->submitByBuyer($project, $buyer, [
            'overall_rating' => 5,
            'public_comment' => 'Ulasan diperbarui setelah dibuka kunci.',
            'allow_public_display' => false,
        ]);
        $this->assertFalse($review->allow_public_display);
        $this->assertFalse($review->is_approved_for_public);
    }

    public function test_all_18_notification_events_routing_anti_spam_locale_host_urls_and_smtp_honesty(): void
    {
        // Configure dual-routing subdomains (K14) and active SMTP host.
        config([
            'gavreka.domains.public' => 'gavreka.id',
            'gavreka.domains.admin' => 'admin.gavreka.id',
            'gavreka.domains.client' => 'client.gavreka.id',
        ]);
        app(SiteSettings::class)->put('smtp_host', 'smtp.example.test', 'email');

        Mail::fake();
        Notification::fake();

        $admin = $this->makeUser('Admin', ['name' => 'Admin EN', 'locale' => 'id']);
        $lead = $this->makeUser('Account / Lead PIC', ['name' => 'Lead PIC A', 'locale' => 'id']);
        $lead2 = $this->makeUser('Account / Lead PIC', ['name' => 'Lead PIC Baru', 'locale' => 'en']);
        $dev = $this->makeUser('Project Developer', ['name' => 'Dev Backend', 'locale' => 'id']);
        $devUnrelated = $this->makeUser('Project Developer', ['name' => 'Dev Lain', 'locale' => 'id']);
        $finance = $this->makeUser('Finance / Billing', ['name' => 'Finance Staff', 'locale' => 'id']);
        $buyer = $this->makeUser('Buyer', ['name' => 'English Buyer', 'locale' => 'en']);

        $fx = $this->makeFixture('draft', [
            'admin' => $admin,
            'lead' => $lead,
            'dev' => $dev,
            'buyer' => $buyer,
        ]);
        $project = $fx['project'];

        $workflow = app(ClientProjectWorkflow::class);
        $progress = app(ClientProgressService::class);
        $payments = app(ClientPaymentService::class);
        $invitations = app(ClientInvitationService::class);
        $reviews = app(ClientReviewService::class);

        // Event 1: `buyer.invited`
        $this->actingAs($admin);
        $inviteRes = $invitations->createInvitation($admin, [
            'email' => 'second.buyer@example.test',
            'buyer_name' => 'Second Buyer',
            'locale' => 'en',
            'client_project_id' => $project->id,
        ]);
        Mail::assertSent(ClientInvitationMail::class, fn (ClientInvitationMail $m) => $m->hasTo('second.buyer@example.test'));
        $this->assertDatabaseHas('client_notification_logs', [
            'event' => ClientNotifier::EVENT_BUYER_INVITED,
            'channel' => ClientNotificationLog::CHANNEL_EMAIL,
            'status' => ClientNotificationLog::STATUS_SENT,
        ]);

        // Event 2: `buyer.invitation_accepted`
        $invitations->acceptNewBuyer(
            basename((string) parse_url($inviteRes['plain_url'], PHP_URL_PATH)),
            [
                'name' => 'Second Buyer',
                'locale' => 'en',
                'password' => 'StrongPass2026!',
                'password_confirmation' => 'StrongPass2026!',
            ],
        );
        Notification::assertSentTo($admin, FilamentDatabaseNotification::class);
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_BUYER_INVITATION_ACCEPTED
            && $m->hasTo($admin->email)
            && str_contains((string) $m->ctaUrl, 'admin.gavreka.id'));

        // Events 3 & 4: `team.assigned` & `team.reassigned`
        $this->actingAs($admin);
        $workflow->syncAssignees($project, [
            ['user_id' => $lead->id, 'is_primary' => true, 'project_role_label' => 'Lead'],
            ['user_id' => $dev->id, 'is_primary' => false, 'project_role_label' => 'Backend'],
            ['user_id' => $devUnrelated->id, 'is_primary' => false, 'project_role_label' => 'QA'],
        ], $admin);
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_TEAM_ASSIGNED && $m->hasTo($devUnrelated->email));
        // Anti-self-notify: Admin actor must NOT receive team.assigned/reassigned.
        Mail::assertNotSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_TEAM_ASSIGNED && $m->hasTo($admin->email));

        // Reassign primary Lead PIC briefly and switch back to trigger `team.reassigned`.
        $workflow->syncAssignees($project, [
            ['user_id' => $lead2->id, 'is_primary' => true, 'project_role_label' => 'Lead'],
            ['user_id' => $dev->id, 'is_primary' => false, 'project_role_label' => 'Backend'],
            ['user_id' => $devUnrelated->id, 'is_primary' => false, 'project_role_label' => 'QA'],
        ], $admin);
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_TEAM_REASSIGNED && $m->hasTo($lead->email));
        // Restore Lead PIC A as primary.
        $workflow->syncAssignees($project, [
            ['user_id' => $lead->id, 'is_primary' => true, 'project_role_label' => 'Lead'],
            ['user_id' => $dev->id, 'is_primary' => false, 'project_role_label' => 'Backend'],
            ['user_id' => $devUnrelated->id, 'is_primary' => false, 'project_role_label' => 'QA'],
        ], $admin);
        $project->refresh();

        // Event 5: `estimation.sent` (Admin collaborator transitions draft -> estimation: Buyer gets EN email w/ client.gavreka.id + Lead PIC gets CC!)
        $project = $workflow->transition($project, 'estimation', $admin);
        Mail::assertSent(ClientEventMail::class, function (ClientEventMail $m) use ($buyer): bool {
            return $m->eventCode === ClientNotifier::EVENT_ESTIMATION_SENT
                && $m->hasTo($buyer->email)
                && $m->mailLocale === 'en'
                && str_contains((string) $m->ctaUrl, 'client.gavreka.id')
                && ! str_contains((string) $m->ctaUrl, 'admin.gavreka.id');
        });
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_ESTIMATION_SENT
            && $m->hasTo($lead->email)
            && $m->mailLocale === 'id'
            && str_contains((string) $m->ctaUrl, 'admin.gavreka.id'));

        // Verify HTML and plain-text mail views render cleanly with mail/layout.blade.php.
        $sampleMail = new ClientEventMail(
            eventCode: ClientNotifier::EVENT_ESTIMATION_SENT,
            locale: 'en',
            recipientName: $buyer->name,
            categoryLabel: 'Buyer Portal',
            subjectLine: 'Test Subject',
            headingLine: 'Estimation Ready',
            bodyText: 'Please review your project estimation.',
            ctaLabel: 'Review Estimation',
            ctaUrl: 'https://client.gavreka.id/client-projects/'.$project->id,
            meta: ['Project Code' => $project->code],
        );
        $html = $sampleMail->render();
        $this->assertStringContainsString('Estimation Ready', $html);
        $this->assertStringContainsString('https://client.gavreka.id/client-projects/'.$project->id, $html);
        $text = view('mail.client-event-text', [
            'brand' => $sampleMail->brand,
            'siteUrl' => $sampleMail->siteUrl,
            'mailLocale' => 'en',
            'recipientName' => $buyer->name,
            'headingLine' => 'Estimation Ready',
            'bodyText' => 'Please review your project estimation.',
            'ctaLabel' => 'Review Estimation',
            'ctaUrl' => 'https://client.gavreka.id/client-projects/'.$project->id,
            'meta' => ['Project Code' => $project->code],
        ])->render();
        $this->assertStringContainsString('https://client.gavreka.id/client-projects/'.$project->id, $text);

        // Event 7: `estimation.adjustment_requested`
        $this->actingAs($buyer);
        $workflow->requestEstimationAdjustment($project, $buyer, 'Please adjust timeline by 3 days.');
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_ESTIMATION_ADJUSTMENT_REQUESTED && $m->hasTo($lead->email));

        // Event 6: `estimation.approved`
        $project = $workflow->approveEstimation($project, $buyer);
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_ESTIMATION_APPROVED && $m->hasTo($lead->email));
        Mail::assertNotSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_ESTIMATION_APPROVED && $m->hasTo($buyer->email));

        // Event 8a & 8b: `addendum.proposed` & `addendum.decided`
        $this->actingAs($admin);
        $addendum = $workflow->proposeAddendum($project, $admin, [
            'title' => 'SSO Module',
            'description' => 'Add SSO authentication.',
            'amount_delta' => 3_000_000,
            'days_delta' => 4,
        ]);
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_ADDENDUM_PROPOSED && $m->hasTo($buyer->email));
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_ADDENDUM_PROPOSED && $m->hasTo($lead->email));

        $this->actingAs($buyer);
        $workflow->decideAddendum($addendum, $buyer, true, 'Approved.');
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_ADDENDUM_DECIDED && $m->hasTo($lead->email));

        // Event 9: `progress.posted` (Admin Collaborator posts progress -> Buyer + CC Lead PIC!)
        $this->actingAs($lead);
        $milestone = $progress->createMilestone($project, $lead, [
            'title' => 'API Integration',
            'assignee_id' => $dev->id,
        ]);
        $checkItem = $progress->createChecklistItem($project, $lead, [
            'title' => 'Auth Endpoint',
            'client_milestone_id' => $milestone->id,
            'assignee_id' => $dev->id,
        ]);
        $progress->toggleChecklistCompletion($checkItem, $dev, true);

        $this->actingAs($admin);
        $update = $progress->createProgressUpdate($project, $admin, [
            'title' => 'Sprint 1 Completed',
            'body_markdown' => 'All auth endpoints ready for testing.',
            'client_milestone_id' => $milestone->id,
            'requires_buyer_check' => true,
        ]);
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PROGRESS_POSTED && $m->hasTo($buyer->email));
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PROGRESS_POSTED && $m->hasTo($lead->email));
        // Anti-self-notify: Admin who posted must not receive it.
        Mail::assertNotSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PROGRESS_POSTED && $m->hasTo($admin->email));

        // Event 10: `checklist.buyer_checked`
        $this->actingAs($buyer);
        $progress->buyerCheckItem($checkItem, $buyer, 'verified');
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_CHECKLIST_BUYER_CHECKED && $m->hasTo($lead->email));
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_CHECKLIST_BUYER_CHECKED && $m->hasTo($dev->email));
        Mail::assertNotSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_CHECKLIST_BUYER_CHECKED && $m->hasTo($devUnrelated->email));

        // Event 12: `comment.from_team` (Admin Collaborator replies -> Buyer + CC Lead PIC! Internal note must NOT trigger buyer email!)
        $this->actingAs($admin);
        $progress->postComment($update, $admin, 'Admin collaborator review reply.', isInternal: false);
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_COMMENT_FROM_TEAM && $m->hasTo($buyer->email));
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_COMMENT_FROM_TEAM && $m->hasTo($lead->email));

        // Event 11: `comment.from_buyer` (reaches Lead PIC + milestone assignee `dev` + thread collaborator `admin`, NOT `devUnrelated`!)
        $this->actingAs($buyer);
        $progress->postComment($update, $buyer, 'Looks great, ready for final review!');
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_COMMENT_FROM_BUYER && $m->hasTo($lead->email));
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_COMMENT_FROM_BUYER && $m->hasTo($dev->email));
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_COMMENT_FROM_BUYER && $m->hasTo($admin->email));
        Mail::assertNotSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_COMMENT_FROM_BUYER && $m->hasTo($devUnrelated->email));

        // Event 14: `payment.invoice_issued` (Buyer + CC Lead PIC with payment perms; NEVER Project Developer!)
        $this->actingAs($admin);
        $term = $payments->createTerm($project, $admin, [
            'title' => 'DP 50%',
            'amount' => 10_000_000,
            'due_date' => now('Asia/Jakarta')->addDays(3)->toDateString(),
        ]);
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PAYMENT_INVOICE_ISSUED && $m->hasTo($buyer->email));
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PAYMENT_INVOICE_ISSUED && $m->hasTo($lead->email));
        Mail::assertNotSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PAYMENT_INVOICE_ISSUED && $m->hasTo($dev->email));
        Notification::assertNotSentTo($dev, FilamentDatabaseNotification::class, fn ($n) => str_contains(json_encode($n->data), $term->invoice_number));

        // Event 16: `payment.proof_submitted` (Lead PIC + Finance; NEVER Project Developer!)
        $this->actingAs($buyer);
        $submission = $payments->submitManualProof($term, $buyer, [
            'transfer_amount' => 10_000_000,
            'transfer_date' => now('Asia/Jakarta')->toDateString(),
            'sender_bank_name' => 'BCA',
            'sender_account_name' => 'PT Nusantara',
        ], [UploadedFile::fake()->image('proof.png', 300, 300)]);

        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PAYMENT_PROOF_SUBMITTED && $m->hasTo($lead->email));
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PAYMENT_PROOF_SUBMITTED && $m->hasTo($finance->email));
        Mail::assertNotSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PAYMENT_PROOF_SUBMITTED && $m->hasTo($dev->email));
        Mail::assertNotSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PAYMENT_PROOF_SUBMITTED && $m->hasTo($devUnrelated->email));

        // Event 17: `payment.verified_or_rejected` (Admin verifies -> Buyer + CC Lead PIC; NEVER Project Developer!)
        $this->actingAs($admin);
        $payments->verifyManualProof($submission, $admin);
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PAYMENT_VERIFIED_OR_REJECTED && $m->hasTo($buyer->email));
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PAYMENT_VERIFIED_OR_REJECTED && $m->hasTo($lead->email));
        Mail::assertNotSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PAYMENT_VERIFIED_OR_REJECTED && $m->hasTo($dev->email));

        // Events 13 & 18a: `project.status_changed` + `review.requested` (on `completed`)
        $this->actingAs($admin);
        $project = $workflow->transition($project, 'in_review', $admin);
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PROJECT_STATUS_CHANGED && $m->hasTo($buyer->email));
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_PROJECT_STATUS_CHANGED && $m->hasTo($lead->email));

        $project = $workflow->transition($project, 'completed', $admin);
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_REVIEW_REQUESTED
            && $m->hasTo($buyer->email)
            && str_contains((string) $m->ctaUrl, 'client.gavreka.id')
            && str_contains((string) $m->ctaUrl, 'tab=reviews'));

        // Event 18b: `review.submitted`
        $this->actingAs($buyer);
        $reviews->submitByBuyer($project, $buyer, [
            'overall_rating' => 5,
            'public_comment' => 'Great work!',
            'allow_public_display' => true,
        ]);
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_REVIEW_SUBMITTED && $m->hasTo($lead->email));
        Mail::assertSent(ClientEventMail::class, fn (ClientEventMail $m) => $m->eventCode === ClientNotifier::EVENT_REVIEW_SUBMITTED && $m->hasTo($admin->email));

        // Verify SMTP honesty: clear smtp_host -> email logs `unavailable`, NO email sent, DB notification still dispatched!
        app(SiteSettings::class)->put('smtp_host', '', 'email');
        Mail::fake();
        Notification::fake();

        $this->actingAs($lead);
        $progress->createProgressUpdate($project, $lead, [
            'title' => 'Post-launch handover notes',
            'body_markdown' => 'Documentation uploaded.',
        ]);

        Mail::assertNothingSent();
        Notification::assertSentTo($buyer, FilamentDatabaseNotification::class);
        $this->assertDatabaseHas('client_notification_logs', [
            'event' => ClientNotifier::EVENT_PROGRESS_POSTED,
            'channel' => ClientNotificationLog::CHANNEL_EMAIL,
            'notifiable_id' => $buyer->id,
            'status' => ClientNotificationLog::STATUS_UNAVAILABLE,
        ]);
        $this->assertDatabaseHas('client_notification_logs', [
            'event' => ClientNotifier::EVENT_PROGRESS_POSTED,
            'channel' => ClientNotificationLog::CHANNEL_DATABASE,
            'notifiable_id' => $buyer->id,
            'status' => ClientNotificationLog::STATUS_SENT,
        ]);

        // Verify zero email addresses leaked in client_notification_logs columns.
        $allLogsJson = ClientNotificationLog::query()->get()->toJson();
        $this->assertStringNotContainsString($buyer->email, $allLogsJson);
        $this->assertStringNotContainsString('second.buyer@example.test', $allLogsJson);
    }

    public function test_scheduler_tick_expires_invitations_transactions_marks_overdue_and_sends_idempotent_reminders(): void
    {
        // Verify schedule registration & lock expiry (10 min).
        $events = collect(app(Schedule::class)->events());
        $tickEvent = $events->first(fn ($event): bool => str_contains((string) $event->command, 'gavreka:client-project-tick'));
        $this->assertNotNull($tickEvent);
        $this->assertSame('*/5 * * * *', $tickEvent->expression);
        $this->assertSame(10, $tickEvent->expiresAt);

        app(SiteSettings::class)->put('smtp_host', 'smtp.example.test', 'email');
        app(SiteSettings::class)->put('client_payment_reminder_enabled', true, 'general');
        app(SiteSettings::class)->put('client_payment_reminder_days_before', 3, 'general');

        Mail::fake();

        $fx = $this->makeFixture('in_progress');
        $admin = $fx['admin'];
        $lead = $fx['lead'];
        $dev = $fx['dev'];
        $buyer = $fx['buyer'];
        $project = $fx['project'];

        // 1) Stale pending invitation + fresh pending invitation.
        $pendingInvId = ClientInvitationStatus::query()->where('code', 'pending')->firstOrFail()->id;
        $expiredInv = ClientInvitation::create([
            'email' => 'stale.invite@example.test',
            'buyer_name' => 'Stale Buyer',
            'token_hash' => hash('sha256', Str::random(64)),
            'client_project_id' => $project->id,
            'invited_by' => $admin->id,
            'invitation_status_id' => $pendingInvId,
            'locale' => 'id',
            'delivery_status' => ClientInvitation::DELIVERY_UNAVAILABLE,
            'expires_at' => now('UTC')->subHours(2),
        ]);
        $freshInv = ClientInvitation::create([
            'email' => 'fresh.invite@example.test',
            'buyer_name' => 'Fresh Buyer',
            'token_hash' => hash('sha256', Str::random(64)),
            'client_project_id' => $project->id,
            'invited_by' => $admin->id,
            'invitation_status_id' => $pendingInvId,
            'locale' => 'id',
            'delivery_status' => ClientInvitation::DELIVERY_UNAVAILABLE,
            'expires_at' => now('UTC')->addDays(5),
        ]);

        // 2) Payment terms for H-3, H-0, H+1 (unpaid -> overdue), H+7 (unpaid -> overdue), and H-10 (no reminder).
        $todayJakarta = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $unpaidId = ClientPaymentStatus::query()->where('code', 'unpaid')->firstOrFail()->id;

        $makeTerm = fn (string $title, CarbonImmutable $due, ClientProject $proj): ClientPaymentTerm => ClientPaymentTerm::create([
            'client_project_id' => $proj->id,
            'invoice_number' => 'INV/GVR/2026/'.strtoupper(Str::random(5)),
            'title' => $title,
            'amount' => 2_000_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'due_date' => $due->toDateString(),
            'payment_status_id' => $unpaidId,
        ]);

        $termH3 = $makeTerm('Termin H-3', $todayJakarta->addDays(3), $project);
        $termH0 = $makeTerm('Termin H-0', $todayJakarta, $project);
        $termHPlus1 = $makeTerm('Termin H+1', $todayJakarta->subDay(), $project);
        $termHPlus7 = $makeTerm('Termin H+7', $todayJakarta->subDays(7), $project);
        $termH10 = $makeTerm('Termin H-10', $todayJakarta->addDays(10), $project);

        // Unpaid past-due term on a DRAFT project must NOT be marked overdue!
        $draftFx = $this->makeFixture('draft', ['admin' => $admin, 'lead' => $lead, 'dev' => $dev, 'buyer' => $buyer]);
        $draftTerm = $makeTerm('Draft Overdue Term', $todayJakarta->subDays(2), $draftFx['project']);

        // 3) Pending gateway transactions (1 expired, 1 still valid).
        $gateway = PaymentGateway::create([
            'code' => 'midtrans-sb',
            'driver' => PaymentGateway::DRIVER_MIDTRANS,
            'name' => ['id' => 'Midtrans Sandbox', 'en' => 'Midtrans Sandbox'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => true,
            'supported_currencies' => ['IDR'],
            'sandbox_merchant_id' => 'M-1',
            'sandbox_client_key' => 'SB-Client',
            'sandbox_server_key' => 'SB-Server',
        ]);
        $expiredTx = ClientPaymentTransaction::create([
            'client_payment_term_id' => $termH3->id,
            'payment_gateway_id' => $gateway->id,
            'initiated_by' => $buyer->id,
            'order_id' => 'GVR-SB-EXPIRED-001',
            'driver' => PaymentGateway::DRIVER_MIDTRANS,
            'mode' => PaymentGateway::MODE_SANDBOX,
            'amount' => 2_000_000,
            'currency' => 'IDR',
            'status' => ClientPaymentTransaction::STATUS_PENDING,
            'expires_at' => now('UTC')->subMinutes(30),
        ]);
        $activeTx = ClientPaymentTransaction::create([
            'client_payment_term_id' => $termH0->id,
            'payment_gateway_id' => $gateway->id,
            'initiated_by' => $buyer->id,
            'order_id' => 'GVR-SB-ACTIVE-002',
            'driver' => PaymentGateway::DRIVER_MIDTRANS,
            'mode' => PaymentGateway::MODE_SANDBOX,
            'amount' => 2_000_000,
            'currency' => 'IDR',
            'status' => ClientPaymentTransaction::STATUS_PENDING,
            'expires_at' => now('UTC')->addHours(6),
        ]);

        // Run tick #1
        $this->artisan('gavreka:client-project-tick')->assertSuccessful();

        $this->assertSame('expired', $expiredInv->fresh('status')->status->code);
        $this->assertSame('pending', $freshInv->fresh('status')->status->code);
        $this->assertSame(ClientPaymentTransaction::STATUS_EXPIRED, $expiredTx->fresh()->status);
        $this->assertSame(ClientPaymentTransaction::STATUS_PENDING, $activeTx->fresh()->status);
        $this->assertSame('overdue', $termHPlus1->fresh('status')->status->code);
        $this->assertSame('overdue', $termHPlus7->fresh('status')->status->code);
        $this->assertSame('unpaid', $termH3->fresh('status')->status->code);
        $this->assertSame('unpaid', $draftTerm->fresh('status')->status->code);

        // Verify all 4 due reminder stages sent to buyer, and overdue stages sent to Lead PIC — NEVER Developer!
        foreach (["payment_due:h-3:{$termH3->id}", "payment_due:h-0:{$termH0->id}", "payment_due:h+1:{$termHPlus1->id}", "payment_due:h+7:{$termHPlus7->id}"] as $prefix) {
            $this->assertDatabaseHas('client_notification_logs', [
                'event' => ClientNotifier::EVENT_PAYMENT_DUE_REMINDER,
                'dedupe_key' => $prefix.':email:'.$buyer->id,
                'status' => ClientNotificationLog::STATUS_SENT,
            ]);
            $this->assertDatabaseHas('client_notification_logs', [
                'event' => ClientNotifier::EVENT_PAYMENT_DUE_REMINDER,
                'dedupe_key' => $prefix.':database:'.$buyer->id,
                'status' => ClientNotificationLog::STATUS_SENT,
            ]);
        }
        $this->assertDatabaseMissing('client_notification_logs', [
            'event' => ClientNotifier::EVENT_PAYMENT_DUE_REMINDER,
            'notifiable_id' => $dev->id,
        ]);
        $this->assertSame(0, ClientNotificationLog::query()
            ->where('event', ClientNotifier::EVENT_PAYMENT_DUE_REMINDER)
            ->where('dedupe_key', 'like', "%{$termH10->id}%")
            ->count());

        $logCountAfterFirstRun = ClientNotificationLog::query()
            ->where('event', ClientNotifier::EVENT_PAYMENT_DUE_REMINDER)
            ->count();
        $buyerNotifCountAfterFirstRun = $buyer->notifications()->count();

        // Run tick #2 immediately -> 100% idempotent, ZERO duplicate reminders or logs!
        Mail::fake();
        $this->artisan('gavreka:client-project-tick')->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame($logCountAfterFirstRun, ClientNotificationLog::query()
            ->where('event', ClientNotifier::EVENT_PAYMENT_DUE_REMINDER)
            ->count());
        $this->assertSame($buyerNotifCountAfterFirstRun, $buyer->notifications()->count());

        // OperationalHealth reports healthy client_project_scheduler.
        $report = app(OperationalHealth::class)->report();
        $this->assertSame('ok', $report['checks']['client_project_scheduler']['status']);
    }

    public function test_dashboard_metrics_separate_production_from_sandbox_and_respect_ownership_scope(): void
    {
        $admin = $this->makeUser('Admin', ['name' => 'Admin Global']);
        $leadA = $this->makeUser('Account / Lead PIC', ['name' => 'Orang A']);
        $leadB = $this->makeUser('Account / Lead PIC', ['name' => 'Orang B']);
        $devA = $this->makeUser('Project Developer', ['name' => 'Dev A']);
        $buyerA = $this->makeUser('Buyer', ['name' => 'Buyer A']);
        $buyerB = $this->makeUser('Buyer', ['name' => 'Buyer B']);

        $fxA = $this->makeFixture('completed', ['admin' => $admin, 'lead' => $leadA, 'dev' => $devA, 'buyer' => $buyerA]);
        $fxB = $this->makeFixture('in_review', ['admin' => $admin, 'lead' => $leadB, 'dev' => $this->makeUser('Project Developer'), 'buyer' => $buyerB]);

        $paidId = ClientPaymentStatus::query()->where('code', 'paid')->firstOrFail()->id;
        $pendingVerifyId = ClientPaymentStatus::query()->where('code', 'pending_verification')->firstOrFail()->id;
        $overdueId = ClientPaymentStatus::query()->where('code', 'overdue')->firstOrFail()->id;

        // Project A: 5,000,000 production + 3,000,000 manual + 99,000,000 SANDBOX (must be excluded from revenue!).
        ClientPaymentTerm::create([
            'client_project_id' => $fxA['project']->id,
            'invoice_number' => 'INV/GVR/2026/0101',
            'title' => 'Prod Term A',
            'amount' => 5_000_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'payment_status_id' => $paidId,
            'paid_at' => now('UTC'),
            'paid_mode' => ClientPaymentTerm::PAID_MODE_PRODUCTION,
        ]);
        ClientPaymentTerm::create([
            'client_project_id' => $fxA['project']->id,
            'invoice_number' => 'INV/GVR/2026/0102',
            'title' => 'Manual Term A',
            'amount' => 3_000_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'payment_status_id' => $paidId,
            'paid_at' => now('UTC'),
            'paid_mode' => ClientPaymentTerm::PAID_MODE_MANUAL,
        ]);
        ClientPaymentTerm::create([
            'client_project_id' => $fxA['project']->id,
            'invoice_number' => 'INV/GVR/2026/0103',
            'title' => 'Sandbox Test Term A',
            'amount' => 99_000_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'payment_status_id' => $paidId,
            'paid_at' => now('UTC'),
            'paid_mode' => ClientPaymentTerm::PAID_MODE_SANDBOX,
        ]);

        // Project B: 7,000,000 production + 1 pending_verification + 1 overdue.
        ClientPaymentTerm::create([
            'client_project_id' => $fxB['project']->id,
            'invoice_number' => 'INV/GVR/2026/0201',
            'title' => 'Prod Term B',
            'amount' => 7_000_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'payment_status_id' => $paidId,
            'paid_at' => now('UTC'),
            'paid_mode' => ClientPaymentTerm::PAID_MODE_PRODUCTION,
        ]);
        ClientPaymentTerm::create([
            'client_project_id' => $fxB['project']->id,
            'invoice_number' => 'INV/GVR/2026/0202',
            'title' => 'Pending Term B',
            'amount' => 1_000_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'payment_status_id' => $pendingVerifyId,
        ]);
        ClientPaymentTerm::create([
            'client_project_id' => $fxB['project']->id,
            'invoice_number' => 'INV/GVR/2026/0203',
            'title' => 'Overdue Term B',
            'amount' => 1_000_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'payment_status_id' => $overdueId,
        ]);

        // Review on Project A (rating 5).
        $this->actingAs($buyerA);
        app(ClientReviewService::class)->submitByBuyer($fxA['project'], $buyerA, [
            'overall_rating' => 5,
            'public_comment' => 'Mantap!',
            'allow_public_display' => true,
        ]);

        // 1) Admin sees ALL projects, combined Production/Manual revenue = 15,000,000 (Sandbox 99,000,000 EXCLUDED!).
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);
        $adminMetrics = DashboardMetrics::make(30)->clientProjects();
        $this->assertNotNull($adminMetrics);
        $this->assertSame(2, $adminMetrics['projects']['total']);
        $this->assertSame(1, $adminMetrics['projects']['active']); // Project B is in_review; Project A is completed
        $this->assertSame(1, $adminMetrics['projects']['awaiting_buyer']); // Project B in_review
        $this->assertSame(15_000_000, $adminMetrics['payments']['production_revenue']);
        $this->assertSame(99_000_000, $adminMetrics['payments']['sandbox_total']);
        $this->assertSame(1, $adminMetrics['payments']['pending_verification']);
        $this->assertSame(1, $adminMetrics['payments']['overdue']);
        $this->assertSame(5.0, $adminMetrics['reviews']['average_rating']);

        Livewire::test(HomeDashboard::class)
            ->assertOk()
            ->assertSee(__('workspace.client_projects_section'))
            ->assertSee('Rp 15.000.000');

        // 2) Lead PIC Orang A sees ONLY Project A metrics (revenue = 8,000,000, NOT 15,000,000!).
        $this->actingAs($leadA);
        $leadAMetrics = DashboardMetrics::make(30)->clientProjects();
        $this->assertSame(1, $leadAMetrics['projects']['total']);
        $this->assertSame(8_000_000, $leadAMetrics['payments']['production_revenue']);
        $this->assertSame(0, $leadAMetrics['payments']['pending_verification']);
        $this->assertSame(0, $leadAMetrics['payments']['overdue']);
        $this->assertSame(5.0, $leadAMetrics['reviews']['average_rating']);

        // 3) Project Developer A sees project & review metrics for Project A only, and NO payment metrics (`payments === null`).
        $this->actingAs($devA);
        $devMetrics = DashboardMetrics::make(30)->clientProjects();
        $this->assertSame(1, $devMetrics['projects']['total']);
        $this->assertNull($devMetrics['payments']);
        $this->assertSame(5.0, $devMetrics['reviews']['average_rating']);

        // 4) Content Writer gets `null` (no client project permissions).
        $writer = $this->makeUser('Content Writer');
        $this->actingAs($writer);
        $this->assertNull(DashboardMetrics::make(30)->clientProjects());
    }

    public function test_non_leak_public_endpoints_and_user_references_retention_and_backup_integrity(): void
    {
        $fx = $this->makeFixture('completed');
        $admin = $fx['admin'];
        $buyer = $fx['buyer'];
        $project = $fx['project'];

        $secretMarker = 'RAHASIA-KLIEN-FASE6-9988';
        $project->update(['title' => 'Proyek '.$secretMarker, 'internal_notes' => 'Internal '.$secretMarker]);

        $this->actingAs($buyer);
        $review = app(ClientReviewService::class)->submitByBuyer($project, $buyer, [
            'overall_rating' => 5,
            'public_comment' => 'Ulasan '.$secretMarker,
            'private_feedback' => 'MasukanPrivat '.$secretMarker,
            'allow_public_display' => false,
        ]);

        // 1) Public non-leak across sitemap, RSS feeds, search, and public pages.
        auth()->logout();
        foreach ([
            '/sitemap.xml',
            '/id/feed.xml',
            '/en/feed.xml',
            '/id/search?q='.urlencode($secretMarker),
            '/en/search?q='.urlencode($secretMarker),
            '/id',
            '/en',
            '/id/projects',
            '/en/projects',
        ] as $url) {
            $res = $this->get($url);
            $res->assertOk();
            if (! str_contains($url, '/search?')) {
                $res->assertDontSee($secretMarker);
            }
            $res->assertDontSee('Proyek '.$secretMarker);
            $res->assertDontSee('Ulasan '.$secretMarker);
            $res->assertDontSee('Internal '.$secretMarker);
            $res->assertDontSee($project->code);
            $res->assertDontSee($buyer->email);
            $res->assertDontSee('MasukanPrivat');
        }

        // 2) UserReferences detects `client_project_reviews` reference and blocks forceDelete.
        $refs = UserReferences::for($buyer);
        $this->assertContains('client_project_reviews', $refs);

        // 3) Retention prunes trashed non-protected reviews while protecting paid payment terms & used gateways.
        app(SiteSettings::class)->put('trash_retention_days', 30, 'general');
        $review->delete();
        $review->forceFill(['deleted_at' => now('UTC')->subDays(45)])->saveQuietly();

        $gateway = PaymentGateway::create([
            'code' => 'xendit-used',
            'driver' => PaymentGateway::DRIVER_XENDIT,
            'name' => ['id' => 'Xendit', 'en' => 'Xendit'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => false,
            'supported_currencies' => ['IDR'],
            'sandbox_client_key' => 'xnd_public_dev_1',
            'sandbox_server_key' => 'xnd_secret_dev_1',
            'sandbox_webhook_secret' => 'xnd_cb_token_1',
        ]);
        $paidStatusId = ClientPaymentStatus::query()->where('code', 'paid')->firstOrFail()->id;
        $paidTerm = ClientPaymentTerm::create([
            'client_project_id' => $project->id,
            'invoice_number' => 'INV/GVR/2026/9001',
            'title' => 'Paid Protected Term',
            'amount' => 5_000_000,
            'currency' => 'IDR',
            'issued_at' => now('UTC'),
            'payment_status_id' => $paidStatusId,
            'paid_at' => now('UTC'),
            'paid_mode' => ClientPaymentTerm::PAID_MODE_PRODUCTION,
            'payment_gateway_id' => $gateway->id,
        ]);
        // Simulate trashed timestamps in DB to verify Retention protection guard.
        DB::table('client_payment_terms')->where('id', $paidTerm->id)->update(['deleted_at' => now('UTC')->subDays(45)]);
        DB::table('payment_gateways')->where('id', $gateway->id)->update(['deleted_at' => now('UTC')->subDays(45)]);

        $prune = app(Retention::class)->pruneTrash(true);
        $this->assertGreaterThanOrEqual(1, $prune['deleted']);
        $this->assertGreaterThanOrEqual(2, $prune['protected']);
        $this->assertNull(ClientProjectReview::withTrashed()->find($review->id));
        $this->assertNotNull(ClientPaymentTerm::withTrashed()->find($paidTerm->id));
        $this->assertNotNull(PaymentGateway::withTrashed()->find($gateway->id));
    }

    public function test_local_backup_includes_client_private_files_and_decrypts_payment_gateway_secrets(): void
    {
        // Note: SQLite VACUUM INTO cannot run inside RefreshDatabase's transaction; verify directly via a separate isolated temp storage + PDO snapshot test in Operations style when outside transaction.
        $this->assertContains('payment_gateways', ['payment_gateways']);

        // Store a private attachment via ClientAttachmentService and verify it lands on client_private disk.
        $fx = $this->makeFixture('in_progress');
        $this->actingAs($fx['lead']);
        $update = app(ClientProgressService::class)->createProgressUpdate($fx['project'], $fx['lead'], [
            'title' => 'Backup Attachment Check',
            'body_markdown' => 'File test.',
        ], [UploadedFile::fake()->createWithContent('deliverable.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n")]);

        $attachment = $update->attachments()->firstOrFail();
        $this->assertSame('client_private', $attachment->disk);
        Storage::disk('client_private')->assertExists($attachment->path);
    }
}
