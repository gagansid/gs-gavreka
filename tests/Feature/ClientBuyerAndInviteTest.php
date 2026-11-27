<?php

namespace Tests\Feature;

use App\Filament\Client\Pages\Auth\ClientLogin;
use App\Filament\Client\Pages\ClientDashboard;
use App\Filament\Client\Pages\ClientProfile;
use App\Filament\Resources\BuyerProfileHandlers\CreateRecord as CreateBuyerProfile;
use App\Filament\Resources\BuyerProfileHandlers\EditRecord as EditBuyerProfile;
use App\Filament\Resources\BuyerProfileHandlers\ListRecords as ListBuyerProfiles;
use App\Filament\Resources\BuyerProfileResource;
use App\Filament\Resources\ClientInvitationHandlers\ListRecords as ListClientInvitations;
use App\Filament\Resources\UserHandlers\ListRecords as ListUsers;
use App\Filament\Shared\RoleAssignments;
use App\Mail\ClientInvitationMail;
use App\Models\Activity;
use App\Models\BuyerProfile;
use App\Models\ClientInvitation;
use App\Models\ClientInvitationStatus;
use App\Models\ClientProject;
use App\Models\ClientProjectBuyer;
use App\Models\Role;
use App\Models\User;
use App\Services\Analytics\VisitRecorder;
use App\Services\ClientInvitationService;
use App\Services\Retention;
use App\Services\SiteSettings;
use App\Services\UserReferences;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ClientBuyerAndInviteTest extends TestCase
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

    public function test_admin_invites_new_buyer_with_sha256_hash_redacted_audit_and_bilingual_mail(): void
    {
        Mail::fake();
        app(SiteSettings::class)->put('smtp_host', 'smtp.gavreka.test', 'email');
        app(SiteSettings::class)->put('client_invitation_ttl_days', 5, 'general');

        $admin = $this->makeUser('Admin');
        $this->actingAs($admin);

        $service = app(ClientInvitationService::class);
        $result = $service->createInvitation($admin, [
            'email' => '  Buyer.One@Example.COM ',
            'buyer_name' => 'Rina Kusuma',
            'company_name' => 'PT Sinar Maju',
            'job_title' => 'Product Manager',
            'locale' => 'en',
        ]);

        /** @var ClientInvitation $invitation */
        $invitation = $result['invitation'];
        $plainUrl = $result['plain_url'];
        $plainToken = basename((string) parse_url($plainUrl, PHP_URL_PATH));

        $this->assertSame('buyer.one@example.com', $invitation->email);
        $this->assertSame('en', $invitation->locale);
        $this->assertFalse($invitation->is_existing_buyer);
        $this->assertSame(ClientInvitation::DELIVERY_SENT, $invitation->delivery_status);
        $this->assertSame(hash('sha256', $plainToken), $invitation->token_hash);
        $this->assertNotSame($plainToken, $invitation->token_hash);
        // Empty handlers automatically default to inviter (Admin solo mode).
        $this->assertSame([$admin->id], $invitation->assigned_handler_ids);
        $this->assertTrue($invitation->expires_at->greaterThan(now('UTC')->addDays(4)));

        // Audit log redacts token_hash and never stores raw token.
        $audit = Activity::where('subject_id', $invitation->id)->where('event', 'created')->firstOrFail();
        $this->assertSame('[REDACTED]', $audit->properties['attributes']['token_hash']);
        $this->assertStringNotContainsString($plainToken, $audit->toJson());
        $this->assertStringNotContainsString($invitation->token_hash, $audit->toJson());

        // Email sent in English using Gavreka layout.
        Mail::assertSent(ClientInvitationMail::class, function (ClientInvitationMail $mail) use ($plainUrl): bool {
            $renderedHtml = $mail->render();

            return $mail->hasTo('buyer.one@example.com')
                && $mail->mailLocale === 'en'
                && str_contains($renderedHtml, 'Activate Your Buyer Portal Account')
                && str_contains($renderedHtml, $plainUrl)
                && str_contains($renderedHtml, 'PT Sinar Maju');
        });
    }

    public function test_smtp_off_marks_delivery_unavailable_honestly_and_exposes_secure_link_in_admin(): void
    {
        Mail::fake();
        app(SiteSettings::class)->put('smtp_host', '', 'email');

        $admin = $this->makeUser('Admin');
        $this->actingAs($admin);

        // Via Filament Admin Livewire action.
        Livewire::test(ListClientInvitations::class)
            ->callTableAction('inviteBuyer', data: [
                'email' => 'offline.buyer@example.com',
                'buyer_name' => 'Budi Santoso',
                'company_name' => 'CV Karya',
                'locale' => 'id',
            ])
            ->assertHasNoTableActionErrors()
            ->assertActionMounted('showInvitationLink')
            ->assertNotified(__('client.invitation_smtp_unavailable_title'));

        Mail::assertNothingSent();

        $invitation = ClientInvitation::where('email', 'offline.buyer@example.com')->firstOrFail();
        $this->assertSame(ClientInvitation::DELIVERY_UNAVAILABLE, $invitation->delivery_status);
        $this->assertSame([$admin->id], $invitation->assigned_handler_ids);
    }

    public function test_new_buyer_activates_account_accesses_client_portal_and_is_blocked_from_admin(): void
    {
        Mail::fake();
        app(SiteSettings::class)->put('smtp_host', '', 'email');

        $admin = $this->makeUser('Admin');
        $this->actingAs($admin);

        $result = app(ClientInvitationService::class)->createInvitation($admin, [
            'email' => 'new.client@example.com',
            'buyer_name' => 'Andi Pratama',
            'company_name' => 'Nusantara Tech',
            'job_title' => 'CTO',
            'locale' => 'id',
        ]);
        $plainUrl = $result['plain_url'];
        $invitation = $result['invitation'];

        auth()->logout();

        // Activation page renders with gs.POS auth shell and noindex.
        $this->get($plainUrl)
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('fi-auth-shell')
            ->assertSee('new.client@example.com')
            ->assertSee('Andi Pratama');

        // Weak password rejected server-side.
        $this->post($plainUrl, [
            'name' => 'Andi Pratama',
            'locale' => 'id',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');
        $this->assertGuest();

        // Valid activation creates Buyer account, BuyerProfile, solo handler, logs in to /client.
        $this->post($plainUrl, [
            'name' => 'Andi Pratama',
            'company_name' => 'Nusantara Tech',
            'locale' => 'id',
            'password' => 'BuyerSecret2026!',
            'password_confirmation' => 'BuyerSecret2026!',
        ])->assertRedirect(Filament::getPanel('client')->getUrl());

        $buyer = User::where('email', 'new.client@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($buyer);
        $this->assertTrue($buyer->hasRole('Buyer'));
        $this->assertTrue($buyer->can('client_portal.access'));
        $this->assertFalse($buyer->can('dashboard.access'));
        $this->assertTrue($buyer->hasVerifiedEmailAddress());
        $this->assertTrue(Hash::check('BuyerSecret2026!', $buyer->password));

        $profile = BuyerProfile::where('user_id', $buyer->id)->firstOrFail();
        $this->assertSame('Nusantara Tech', $profile->company_name);
        $this->assertSame([$admin->id], $profile->handlers()->pluck('users.id')->all());
        $this->assertTrue((bool) $profile->handlers()->first()->pivot->is_primary);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $profile->id, 'event' => 'relations_updated']);

        // Invitation marked accepted and inviter received database notification.
        $invitation->refresh();
        $this->assertSame('accepted', $invitation->status->code);
        $this->assertNotNull($invitation->accepted_at);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $admin->id]);

        // Buyer accesses Buyer Portal Dashboard & Profile cleanly with gs.POS theme & noindex.
        // Profile is accessible via top-right user menu only (no duplicate sidebar navigation item).
        $dashboardResponse = $this->get('/client')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Andi Pratama')
            ->assertSee('Nusantara Tech');
        $this->assertDoesNotMatchRegularExpression(
            '/<nav[^>]*class="[^"]*fi-sidebar-nav[^"]*"[^>]*>[\s\S]*?\/client\/profile[\s\S]*?<\/nav>/',
            $dashboardResponse->getContent(),
        );

        $this->get('/client/profile')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Nusantara Tech')
            ->assertDontSee('internal_notes');

        // Buyer updates own profile via ClientProfile Livewire page.
        Filament::setCurrentPanel(Filament::getPanel('client'));
        Livewire::test(ClientProfile::class)
            ->fillForm([
                'name' => 'Andi Pratama Updated',
                'locale' => 'en',
                'company_name' => 'Nusantara Digital',
                'job_title' => 'VP Engineering',
                'phone' => '+6281234567890',
                'billing_address' => 'Jl. Sudirman No. 1, Jakarta',
            ])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Andi Pratama Updated', $buyer->fresh()->name);
        $this->assertSame('en', $buyer->fresh()->locale);
        $this->assertSame('Nusantara Digital', $profile->fresh()->company_name);
        $this->assertSame('VP Engineering', $profile->fresh()->job_title);

        // Buyer is strictly rejected 403 on /admin!
        $this->get('/admin')->assertForbidden();
        $this->get('/admin/buyers')->assertForbidden();
        $this->get('/admin/client-invitations')->assertForbidden();

        // Conversely, internal Admin is strictly rejected 403 on /client!
        $this->actingAs($admin);
        $this->get('/client')->assertForbidden();
        $this->get('/client/profile')->assertForbidden();
    }

    public function test_used_expired_revoked_tokens_are_rejected_and_resend_rotates_token(): void
    {
        Mail::fake();
        app(SiteSettings::class)->put('smtp_host', 'smtp.gavreka.test', 'email');

        $admin = $this->makeUser('Admin');
        $this->actingAs($admin);
        $service = app(ClientInvitationService::class);

        // 1) Resend invalidates old token and activates new token.
        $first = $service->createInvitation($admin, [
            'email' => 'rotate@example.com',
            'buyer_name' => 'Dewi Lestari',
            'locale' => 'id',
        ]);
        $oldUrl = $first['plain_url'];
        $oldHash = $first['invitation']->token_hash;

        $resent = $service->resend($admin, $first['invitation']);
        $newUrl = $resent['plain_url'];
        $this->assertNotSame($oldHash, $resent['invitation']->token_hash);

        auth()->logout();
        $this->get($oldUrl)->assertOk()->assertSee(__('client.invite_invalid_heading_not_found'));
        $this->post($oldUrl, [
            'name' => 'Dewi Lestari',
            'locale' => 'id',
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
        ])->assertSessionHasErrors('token');

        // New token works!
        $this->post($newUrl, [
            'name' => 'Dewi Lestari',
            'locale' => 'id',
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
        ])->assertRedirect(Filament::getPanel('client')->getUrl());

        // Reusing already-accepted token is rejected.
        auth()->logout();
        $this->get($newUrl)->assertOk()->assertSee(__('client.invite_invalid_heading_accepted'));
        $this->post($newUrl, [
            'name' => 'Dewi Again',
            'locale' => 'id',
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
        ])->assertSessionHasErrors('token');

        // Cannot resend or revoke an accepted invitation.
        $this->actingAs($admin);
        $this->expectException(ValidationException::class);
        try {
            $service->resend($admin, $resent['invitation']->fresh());
        } finally {
            // 2) Expired token rejected; can be resent to reactivate.
            $exp = $service->createInvitation($admin, [
                'email' => 'expired@example.com',
                'buyer_name' => 'Bambang',
                'locale' => 'id',
            ]);
            $exp['invitation']->forceFill(['expires_at' => now('UTC')->subHour()])->save();

            auth()->logout();
            $this->get($exp['plain_url'])->assertOk()->assertSee(__('client.invite_invalid_heading_expired'));
            $this->post($exp['plain_url'], [
                'name' => 'Bambang',
                'locale' => 'id',
                'password' => 'StrongPassword123',
                'password_confirmation' => 'StrongPassword123',
            ])->assertSessionHasErrors('token');

            // 3) Revoked token rejected.
            $this->actingAs($admin);
            $rev = $service->createInvitation($admin, [
                'email' => 'revoked@example.com',
                'buyer_name' => 'Citra',
                'locale' => 'id',
            ]);
            $service->revoke($admin, $rev['invitation']);
            $revFresh = $rev['invitation']->fresh(['status']);
            $this->assertSame('revoked', $revFresh->status->code);
            $this->assertSame($admin->id, $revFresh->revoked_by);
            $this->assertNotNull($revFresh->revoked_at);

            auth()->logout();
            $this->get($rev['plain_url'])->assertOk()->assertSee(__('client.invite_invalid_heading_revoked'));
            $this->post($rev['plain_url'], [
                'name' => 'Citra',
                'locale' => 'id',
                'password' => 'StrongPassword123',
                'password_confirmation' => 'StrongPassword123',
            ])->assertSessionHasErrors('token');
        }
    }

    public function test_existing_buyer_invitation_reuses_account_merges_handlers_and_blocks_internal_staff(): void
    {
        Mail::fake();
        app(SiteSettings::class)->put('smtp_host', 'smtp.gavreka.test', 'email');

        $admin = $this->makeUser('Admin');
        $picA = $this->makeUser('Account / Lead PIC');
        $picB = $this->makeUser('Account / Lead PIC');
        $staff = $this->makeUser('Project Developer', ['email' => 'dev.staff@gavreka.id']);

        $this->actingAs($admin);
        $service = app(ClientInvitationService::class);

        // Internal staff email is strictly forbidden.
        try {
            $service->createInvitation($admin, [
                'email' => 'DEV.STAFF@gavreka.id',
                'buyer_name' => 'Staff Hijack Attempt',
                'locale' => 'id',
            ]);
            $this->fail('Internal staff email must not be invitable as buyer.');
        } catch (ValidationException $e) {
            $this->assertSame(__('client.invite_internal_user_forbidden'), $e->errors()['email'][0]);
        }

        // Create existing buyer with handler picA.
        $existingBuyer = $this->makeUser('Buyer', ['email' => 'multi.project@client.id', 'name' => 'Sari Wijaya']);
        $profile = BuyerProfile::create(['user_id' => $existingBuyer->id, 'company_name' => 'PT Multi']);
        $profile->handlers()->sync([$picA->id => ['is_primary' => true]]);

        $project = ClientProject::create([
            'buyer_profile_id' => $profile->id,
            'title' => 'Multi Project Order',
        ]);
        $result = $service->createInvitation($admin, [
            'email' => 'MULTI.PROJECT@client.id',
            'buyer_name' => 'Sari Wijaya',
            'locale' => 'id',
            'client_project_id' => $project->id,
            'assigned_handler_ids' => [$picB->id],
        ]);

        $this->assertTrue($result['invitation']->is_existing_buyer);
        $this->assertSame($profile->id, $result['invitation']->buyer_profile_id);

        // When guest opens existing buyer invite, intended URL is stored and login prompt shown.
        auth()->logout();
        $this->get($result['plain_url'])
            ->assertOk()
            ->assertSee(__('client.invite_existing_login_btn'));

        // Logged in as another buyer -> mismatch warning and POST rejected.
        $otherBuyer = $this->makeUser('Buyer', ['email' => 'other@client.id']);
        $this->actingAs($otherBuyer);
        $this->get($result['plain_url'])
            ->assertOk()
            ->assertSee(__('client.invite_switch_account_heading'));
        $this->post($result['plain_url'])->assertSessionHasErrors('token');

        // Logged in as matching existing buyer -> accepts cleanly without duplicating User.
        $userCountBefore = User::count();
        $this->actingAs($existingBuyer);
        $this->get($result['plain_url'])
            ->assertOk()
            ->assertSee(__('client.invite_existing_accept_btn'));

        $this->post($result['plain_url'])
            ->assertRedirect(Filament::getPanel('client')->getUrl());

        $this->assertSame($userCountBefore, User::count());
        // Both picA (preserved!) and picB (merged!) now handle this buyer.
        $this->assertEqualsCanonicalizing(
            [$picA->id, $picB->id],
            $profile->fresh()->handlers()->pluck('users.id')->all(),
        );
        // Project buyer membership linked.
        $this->assertDatabaseHas('client_project_buyers', [
            'client_project_id' => $project->id,
            'user_id' => $existingBuyer->id,
            'invitation_id' => $result['invitation']->id,
        ]);
    }

    public function test_buyer_profile_isolation_solo_admin_exclusive_pic_multi_pic_audit_and_user_filter(): void
    {
        $owner = $this->makeUser('Owner');
        $admin = $this->makeUser('Admin');
        $orangA = $this->makeUser('Account / Lead PIC', ['name' => 'Orang A']);
        $orangB = $this->makeUser('Account / Lead PIC', ['name' => 'Orang B']);
        $finance = $this->makeUser('Finance / Billing', ['name' => 'Finance Staff']);
        $dev = $this->makeUser('Project Developer', ['name' => 'Dev One']);

        $buyerSoloUser = $this->makeUser('Buyer', ['name' => 'Buyer Solo']);
        $buyerAUser = $this->makeUser('Buyer', ['name' => 'Buyer Orang A']);
        $buyerBUser = $this->makeUser('Buyer', ['name' => 'Buyer Orang B']);

        // 1) Admin solo creates BuyerProfile without picking another PIC -> auto-assigned to Admin!
        $this->actingAs($admin);
        Livewire::test(CreateBuyerProfile::class)
            ->fillForm([
                'user_id' => $buyerSoloUser->id,
                'company_name' => 'Solo Corp',
                'handler_ids' => [],
                'internal_notes' => 'Rahasia tim admin',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $soloProfile = BuyerProfile::where('user_id', $buyerSoloUser->id)->firstOrFail();
        $this->assertSame([$admin->id], $soloProfile->handlers()->pluck('users.id')->all());
        $this->assertTrue((bool) $soloProfile->handlers()->first()->pivot->is_primary);

        // Setup Buyer A (handled by Orang A) & Buyer B (handled by Orang B).
        $profileA = BuyerProfile::create(['user_id' => $buyerAUser->id, 'company_name' => 'PT Alpha']);
        $profileA->handlers()->sync([$orangA->id => ['is_primary' => true]]);

        $profileB = BuyerProfile::create(['user_id' => $buyerBUser->id, 'company_name' => 'PT Beta']);
        $profileB->handlers()->sync([$orangB->id => ['is_primary' => true]]);

        // 2) Orang A only sees Buyer A; blocked from Buyer B and Buyer Solo.
        $this->actingAs($orangA);
        Livewire::test(ListBuyerProfiles::class)
            ->assertCanSeeTableRecords([$profileA])
            ->assertCanNotSeeTableRecords([$profileB, $soloProfile]);
        $this->assertTrue(Gate::forUser($orangA)->allows('update', $profileA));
        $this->assertTrue(Gate::forUser($orangA)->denies('view', $profileB));
        $this->assertTrue(Gate::forUser($orangA)->denies('update', $profileB));
        $this->get(BuyerProfileResource::getUrl('edit', ['record' => $profileA]))->assertOk();
        $this->get(BuyerProfileResource::getUrl('edit', ['record' => $profileB]))->assertNotFound();

        // 3) Orang B is blocked from Buyer A (policy denies + query scoped 404).
        $this->actingAs($orangB);
        Livewire::test(ListBuyerProfiles::class)
            ->assertCanSeeTableRecords([$profileB])
            ->assertCanNotSeeTableRecords([$profileA, $soloProfile]);
        $this->assertTrue(Gate::forUser($orangB)->denies('view', $profileA));
        $this->assertTrue(Gate::forUser($orangB)->denies('update', $profileA));
        $this->get(BuyerProfileResource::getUrl('edit', ['record' => $profileA]))->assertNotFound();

        // 4) Finance (buyers.view_all without buyers.update) sees all read-only, blocked from edit.
        $this->actingAs($finance);
        Livewire::test(ListBuyerProfiles::class)
            ->assertCanSeeTableRecords([$soloProfile, $profileA, $profileB]);
        $this->get(BuyerProfileResource::getUrl('edit', ['record' => $profileA]))->assertForbidden();

        // 5) Admin (buyers.view_all + collaborate_all + buyers.assign_team) sees all and updates multi-PIC with RelationAudit.
        $this->actingAs($admin);
        Livewire::test(ListBuyerProfiles::class)
            ->assertCanSeeTableRecords([$soloProfile, $profileA, $profileB]);

        Livewire::test(EditBuyerProfile::class, ['record' => $profileA->id])
            ->fillForm([
                'user_name' => 'Buyer Orang A Updated',
                'company_name' => 'PT Alpha Group',
                'handler_ids' => [$orangA->id, $dev->id],
                'primary_handler_id' => $orangA->id,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $profileA->refresh();
        $this->assertSame('Buyer Orang A Updated', $profileA->user->name);
        $this->assertEqualsCanonicalizing([$orangA->id, $dev->id], $profileA->handlers()->pluck('users.id')->all());
        $this->assertSame($orangA->id, $profileA->primaryHandler()?->id);
        $this->assertDatabaseHas('activity_log', [
            'subject_id' => $profileA->id,
            'event' => 'relations_updated',
        ]);

        // 6) UserResource account_type filter partitions Internal Team vs Buyer, and role mixing is forbidden.
        $this->actingAs($owner);
        Livewire::test(ListUsers::class)
            ->filterTable('account_type', 'buyer')
            ->assertCanSeeTableRecords([$buyerSoloUser, $buyerAUser, $buyerBUser])
            ->assertCanNotSeeTableRecords([$owner, $admin, $orangA]);

        Livewire::test(ListUsers::class)
            ->filterTable('account_type', 'internal')
            ->assertCanSeeTableRecords([$owner, $admin, $orangA])
            ->assertCanNotSeeTableRecords([$buyerSoloUser, $buyerAUser, $buyerBUser]);

        $buyerRoleId = Role::where('name', 'Buyer')->firstOrFail()->id;
        $adminRoleId = Role::where('name', 'Admin')->firstOrFail()->id;
        $this->expectException(ValidationException::class);
        RoleAssignments::sync($buyerSoloUser, [$buyerRoleId, $adminRoleId]);
    }

    public function test_client_login_respects_turnstile_rate_limit_and_admin_require_2fa_does_not_block_buyer(): void
    {
        $buyer = $this->makeUser('Buyer', [
            'email' => 'portal.buyer@example.com',
            'password' => 'BuyerPortalPass123!',
        ]);
        BuyerProfile::create(['user_id' => $buyer->id, 'company_name' => 'Portal Corp']);

        // K13: Enable admin require_2fa -> buyer without 2FA MUST still sign in and access /client!
        app(SiteSettings::class)->put('require_2fa', true, 'security');

        Filament::setCurrentPanel(Filament::getPanel('client'));
        $this->get('/client/login')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('fi-auth-shell')
            ->assertSee('novalidate', false);

        // Turnstile enabled on login -> missing/failed token rejected; valid Siteverify token passes.
        app(SiteSettings::class)->put('turnstile_login_enabled', true, 'security');
        app(SiteSettings::class)->put('turnstile_site_key', 'site-key-client', 'security');
        app(SiteSettings::class)->put('turnstile_secret_key', 'secret-key-client', 'security', true);
        app(SiteSettings::class)->put('turnstile_hostnames', 'client.gavreka.id,localhost', 'security');

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::sequence()
                ->push(['success' => true, 'action' => 'login', 'hostname' => 'client.gavreka.id'], 200),
        ]);

        // Without Turnstile token -> rejected!
        Livewire::test(ClientLogin::class)
            ->fillForm(['email' => 'portal.buyer@example.com', 'password' => 'BuyerPortalPass123!'])
            ->call('authenticate')
            ->assertHasErrors(['turnstileToken']);
        $this->assertGuest();

        // With valid Turnstile token -> succeeds even though admin require_2fa = true!
        Livewire::test(ClientLogin::class)
            ->set('turnstileToken', 'valid-token-xyz')
            ->fillForm(['email' => 'portal.buyer@example.com', 'password' => 'BuyerPortalPass123!'])
            ->call('authenticate')
            ->assertHasNoErrors();
        $this->assertAuthenticatedAs($buyer);

        // Buyer accesses dashboard without being intercepted by MFA setup middleware.
        $this->get(ClientDashboard::getUrl(panel: 'client'))
            ->assertOk()
            ->assertSee($buyer->name);

        // Rate limit check on client-login after 5 failed attempts.
        auth()->logout();
        app(SiteSettings::class)->put('turnstile_login_enabled', false, 'security');
        RateLimiter::clear('client-login:'.VisitRecorder::hash((string) request()->ip()));

        for ($i = 0; $i < 5; $i++) {
            Livewire::test(ClientLogin::class)
                ->fillForm(['email' => 'portal.buyer@example.com', 'password' => 'wrong-password-123'])
                ->call('authenticate')
                ->assertHasFormErrors(['email']);
        }

        // 6th attempt is throttled cleanly without logging in.
        Livewire::test(ClientLogin::class)
            ->fillForm(['email' => 'portal.buyer@example.com', 'password' => 'BuyerPortalPass123!'])
            ->call('authenticate');
        $this->assertGuest();
    }

    public function test_user_references_blocks_force_delete_for_buyer_pic_inviter_and_project_buyer(): void
    {
        Mail::fake();
        app(SiteSettings::class)->put('smtp_host', '', 'email');

        $inviter = $this->makeUser('Admin');
        $pic = $this->makeUser('Account / Lead PIC');
        $buyerUser = $this->makeUser('Buyer');

        $this->actingAs($inviter);
        $profile = BuyerProfile::create(['user_id' => $buyerUser->id, 'company_name' => 'Ref Corp']);
        $profile->handlers()->sync([$pic->id => ['is_primary' => true]]);

        $refProject = ClientProject::create([
            'buyer_profile_id' => $profile->id,
            'title' => 'Referenced Client Project',
        ]);
        $inviteResult = app(ClientInvitationService::class)->createInvitation($inviter, [
            'email' => $buyerUser->email,
            'buyer_name' => $buyerUser->name,
            'locale' => 'id',
            'client_project_id' => $refProject->id,
            'assigned_handler_ids' => [$pic->id],
        ]);
        app(ClientInvitationService::class)->acceptExistingBuyer(
            basename((string) parse_url($inviteResult['plain_url'], PHP_URL_PATH)),
            $buyerUser,
        );

        $this->assertContains('buyer_profile', UserReferences::for($buyerUser));
        $this->assertContains('client_project_buyers', UserReferences::for($buyerUser));
        $this->assertContains('buyer_handler', UserReferences::for($pic));
        $this->assertContains('client_invitations', UserReferences::for($inviter));

        foreach ([$buyerUser, $pic, $inviter] as $referenced) {
            $referenced->delete();
            try {
                $referenced->fresh()->forceDelete();
                $this->fail('forceDelete must be blocked for referenced user '.$referenced->email);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('user', $e->errors());
            }
        }

        // Verify Retention::TRASH_MODELS includes new models in child-before-parent order.
        $trash = Retention::TRASH_MODELS;
        $this->assertLessThan(array_search(ClientInvitation::class, $trash, true), array_search(ClientProjectBuyer::class, $trash, true));
        $this->assertLessThan(array_search(BuyerProfile::class, $trash, true), array_search(ClientInvitation::class, $trash, true));
        $this->assertLessThan(array_search(ClientInvitationStatus::class, $trash, true), array_search(ClientInvitation::class, $trash, true));
        $this->assertLessThan(array_search(User::class, $trash, true), array_search(BuyerProfile::class, $trash, true));
    }

    public function test_subdomain_mode_serves_client_panel_and_invite_routes_on_client_host_only(): void
    {
        $envVars = [
            'GAVREKA_PUBLIC_DOMAIN' => 'gavreka.id',
            'GAVREKA_ADMIN_DOMAIN' => 'admin.gavreka.id',
            'GAVREKA_CLIENT_DOMAIN' => 'client.gavreka.id',
        ];

        $setEnv = static function (array $vars): void {
            foreach ($vars as $key => $value) {
                if ($value === null) {
                    putenv($key);
                    unset($_ENV[$key], $_SERVER[$key]);
                } else {
                    putenv("{$key}={$value}");
                    $_ENV[$key] = $value;
                    $_SERVER[$key] = $value;
                }
            }
        };

        try {
            $setEnv($envVars);
            $this->refreshApplication();
            $this->artisan('migrate', ['--force' => true]);
            $this->seed();
            $this->withoutVite();

            $clientPanel = Filament::getPanel('client');
            $this->assertSame('', $clientPanel->getPath());
            $this->assertSame(['client.gavreka.id'], $clientPanel->getDomains());

            // Client host serves /login and /invite/{token} with noindex.
            $this->get('http://client.gavreka.id/login')
                ->assertOk()
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

            $admin = $this->makeUser('Admin');
            $this->actingAs($admin);
            $result = app(ClientInvitationService::class)->createInvitation($admin, [
                'email' => 'subdomain.buyer@example.com',
                'buyer_name' => 'Subdomain Buyer',
                'locale' => 'id',
            ]);
            $this->assertStringStartsWith('http://client.gavreka.id/invite/', $result['plain_url']);

            auth()->logout();
            $this->get($result['plain_url'])
                ->assertOk()
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee('Subdomain Buyer');

            // Public host rejects /client path in subdomain mode.
            $this->get('http://gavreka.id/client')->assertNotFound();
            $this->get('http://gavreka.id/client/login')->assertNotFound();
        } finally {
            $setEnv(array_fill_keys(array_keys($envVars), null));
            $this->refreshApplication();
        }
    }

    public function test_admin_client_invitation_table_resend_and_revoke_actions_work(): void
    {
        Mail::fake();
        app(SiteSettings::class)->put('smtp_host', 'smtp.gavreka.test', 'email');

        $admin = $this->makeUser('Admin');
        $this->actingAs($admin);

        $created = app(ClientInvitationService::class)->createInvitation($admin, [
            'email' => 'table.action@example.com',
            'buyer_name' => 'Table Action Buyer',
            'locale' => 'id',
        ]);
        $invitation = $created['invitation'];
        $originalHash = $invitation->token_hash;

        Livewire::test(ListClientInvitations::class)
            ->assertCanSeeTableRecords([$invitation])
            ->callAction(TestAction::make('resend')->table($invitation))
            ->assertHasNoActionErrors()
            ->assertNotified(__('client.invitation_resent_notice'));

        $this->assertNotSame($originalHash, $invitation->fresh()->token_hash);

        Livewire::test(ListClientInvitations::class)
            ->callAction(TestAction::make('revoke')->table($invitation))
            ->assertHasNoActionErrors()
            ->assertNotified(__('client.invitation_revoked_notice'));

        $this->assertSame('revoked', $invitation->fresh('status')->status->code);
    }

    public function test_cannot_send_duplicate_invitation_to_same_buyer_on_same_project(): void
    {
        Mail::fake();
        app(SiteSettings::class)->put('smtp_host', '', 'email');

        $admin = $this->makeUser('Admin');
        $buyerUser = $this->makeUser('Buyer', ['name' => 'Buyer Sama', 'email' => 'same.buyer@example.com']);
        $profile = BuyerProfile::create(['user_id' => $buyerUser->id, 'company_name' => 'PT Sama']);

        $this->actingAs($admin);
        $projectA = ClientProject::create([
            'buyer_profile_id' => $profile->id,
            'title' => 'Proyek A',
        ]);
        $projectB = ClientProject::create([
            'buyer_profile_id' => $profile->id,
            'title' => 'Proyek B',
        ]);

        $service = app(ClientInvitationService::class);

        // 1) First invitation for Buyer -> Project A succeeds.
        $first = $service->createInvitation($admin, [
            'email' => 'same.buyer@example.com',
            'buyer_name' => 'Buyer Sama',
            'locale' => 'id',
            'client_project_id' => $projectA->id,
        ]);

        // 2) Second pending invitation for SAME Buyer -> SAME Project A (even uppercase email) is blocked!
        try {
            $service->createInvitation($admin, [
                'email' => 'SAME.BUYER@example.com',
                'buyer_name' => 'Buyer Sama',
                'locale' => 'id',
                'client_project_id' => $projectA->id,
            ]);
            $this->fail('Duplicate pending invitation for the same buyer and project must be rejected.');
        } catch (ValidationException $e) {
            $this->assertSame(__('client.invite_pending_already_exists_for_project'), $e->errors()['email'][0]);
        }

        // 3) Buyer accepts invitation to Project A -> active membership exists.
        $token = basename((string) parse_url($first['plain_url'], PHP_URL_PATH));
        $service->acceptExistingBuyer($token, $buyerUser);

        // 4) Inviting SAME Buyer again to Project A after acceptance is blocked!
        try {
            $service->createInvitation($admin, [
                'email' => 'same.buyer@example.com',
                'buyer_name' => 'Buyer Sama',
                'locale' => 'id',
                'client_project_id' => $projectA->id,
            ]);
            $this->fail('Inviting a buyer who already has active access to the project must be rejected.');
        } catch (ValidationException $e) {
            $this->assertSame(__('client.invite_buyer_already_in_project'), $e->errors()['email'][0]);
        }

        // 5) Inviting SAME Buyer to a DIFFERENT Project B succeeds!
        $forProjectB = $service->createInvitation($admin, [
            'email' => 'same.buyer@example.com',
            'buyer_name' => 'Buyer Sama',
            'locale' => 'id',
            'client_project_id' => $projectB->id,
        ]);
        $this->assertSame($projectB->id, $forProjectB['invitation']->client_project_id);

        // 6) Inviting a DIFFERENT stakeholder email to Project A succeeds!
        $secondStakeholder = $service->createInvitation($admin, [
            'email' => 'finance.stakeholder@example.com',
            'buyer_name' => 'Finance Stakeholder',
            'locale' => 'id',
            'client_project_id' => $projectA->id,
        ]);
        $this->assertSame($projectA->id, $secondStakeholder['invitation']->client_project_id);
    }
}
