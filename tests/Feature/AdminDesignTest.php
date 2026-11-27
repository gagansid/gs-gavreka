<?php

namespace Tests\Feature;

use App\Filament\Client\Pages\Auth\ClientLogin;
use App\Filament\Pages\Auth\AccountSecurity;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\SiteSettings as SiteSettingsPage;
use App\Filament\Resources\CategoryHandlers\ListRecords;
use App\Filament\Resources\PostResource;
use App\Filament\Resources\RoleHandlers\CreateRecord;
use App\Filament\Shared\Badge;
use App\Filament\Shared\ResourceFields;
use App\Filament\Shared\Theme;
use App\Models\BuyerProfile;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\PublicationStatus;
use App\Models\Role;
use App\Models\User;
use App\Services\AuthSessionConfig;
use App\Services\SiteSettings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Url;
use Livewire\Livewire;
use Tests\TestCase;

class AdminDesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_login_uses_branded_layout_and_native_authentication(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('fi-auth-shell')->assertSee('Pusat kendali konten dan karya');
        $this->assertSame(Login::class, Filament::getPanel('admin')->getLoginRouteAction());
    }

    public function test_badge_escapes_labels_and_rejects_unknown_tones(): void
    {
        $html = Badge::render('<script>alert(1)</script>', 'unexpected')->toHtml();
        $this->assertStringContainsString('gv-badge-gray', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertSame('#2d4282', Theme::primaryPalette()[600]);
        app(SiteSettings::class)->put('primary_color', '#0f766e', 'appearance');
        $this->assertSame('#0f766e', Theme::primaryPalette()[600]);
    }

    public function test_category_modal_creates_edits_and_retains_audit(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        $this->actingAs($owner);
        Livewire::test(ListRecords::class)
            ->mountAction(TestAction::make('create')->table())
            ->assertActionMounted(TestAction::make('create')->table())
            ->fillForm(['name' => ['id' => 'Desain', 'en' => 'Design'], 'slug' => 'design', 'type' => 'post'])
            ->callMountedAction()->assertHasNoActionErrors();
        $category = Category::where('slug', 'design')->firstOrFail();
        $this->assertSame($owner->id, $category->created_by);
        Livewire::test(ListRecords::class)
            ->mountAction(TestAction::make('edit')->table($category))
            ->assertActionMounted(TestAction::make('edit')->table($category))
            ->fillForm(['name' => ['id' => 'Desain baru', 'en' => 'New design'], 'slug' => 'design', 'type' => 'post'])
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame('Desain baru', $category->fresh()->name['id']);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $category->id, 'event' => 'updated']);
    }

    public function test_global_search_keeps_ownership_scope_and_excludes_trash(): void
    {
        $writer = User::factory()->create();
        $writer->assignRole('Content Writer');
        $other = User::factory()->create();
        foreach ([$writer, $other] as $author) {
            $post = Post::create(['author_id' => $author->id]);
            PostTranslation::create(['post_id' => $post->id, 'locale' => 'id', 'title' => 'Searchable story', 'slug' => 'story-'.$author->id, 'body' => 'Text', 'publication_status_id' => PublicationStatus::where('code', 'draft')->value('id')]);
        }
        $this->actingAs($writer);
        $this->assertCount(1, PostResource::getGlobalSearchResults('Searchable'));
        Post::where('author_id', $writer->id)->first()->delete();
        $this->assertCount(0, PostResource::getGlobalSearchResults('Searchable'));
    }

    public function test_remember_me_queues_persistent_cookie_only_when_selected(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        Livewire::test(Login::class)->fillForm(['email' => $owner->email, 'password' => 'password', 'remember' => false])->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($owner);
        $cookieName = auth()->guard()->getRecallerName();
        $this->assertFalse(Cookie::hasQueued($cookieName));
        auth()->logout();
        Cookie::unqueue($cookieName);
        Livewire::test(Login::class)->fillForm(['email' => $owner->email, 'password' => 'password', 'remember' => true])->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($owner);
        $this->assertTrue(Cookie::hasQueued($cookieName));
        $this->assertNotEmpty($owner->fresh()->getRememberToken());
    }

    public function test_login_uses_inline_email_validation_instead_of_browser_validation(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('novalidate', false);
        Livewire::test(Login::class)->fillForm(['email' => 'asda', 'password' => 'password'])
            ->call('authenticate')->assertHasFormErrors(['email' => 'email']);
        $this->assertGuest();
        Livewire::test(Login::class)->fillForm(['email' => '', 'password' => ''])
            ->call('authenticate')->assertHasFormErrors(['email' => 'required', 'password' => 'required']);
        $this->assertGuest();
    }

    public function test_table_filters_are_deferred_and_not_url_bound_and_master_search_works(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        $this->actingAs($owner);
        $category = Category::create(['name' => ['id' => 'Karya unik', 'en' => 'Unique work'], 'slug' => 'unique-work', 'type' => 'post']);
        $live = Livewire::test(ListRecords::class)->searchTable('Karya unik')->assertCanSeeTableRecords([$category]);
        $this->assertTrue($live->instance()->getTable()->hasDeferredFilters());
        $this->assertSame(FiltersLayout::AboveContentCollapsible, $live->instance()->getTable()->getFiltersLayout());
        $this->assertSame([], (new \ReflectionProperty(ListRecords::class, 'tableFilters'))->getAttributes(Url::class));
        $this->assertSame([5, 10, 25, 50, 100], $live->instance()->getTable()->getPaginationPageOptions());
    }

    public function test_grouped_permission_form_saves_selected_grants(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        $this->actingAs($owner);
        $ids = Permission::whereIn('name', ['posts.view', 'posts.create'])->pluck('id')->all();
        Livewire::test(CreateRecord::class)->fillForm(['name' => 'Limited writer', 'permissions' => $ids])->call('create')->assertHasNoFormErrors();
        $role = Role::where('name', 'Limited writer')->firstOrFail();
        $this->assertEqualsCanonicalizing($ids, $role->permissions->modelKeys());
    }

    public function test_admin_panel_uses_spa_navigation_across_menus_dashboard_and_actions(): void
    {
        $this->assertTrue(Filament::getPanel('admin')->hasSpaMode());

        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        $this->actingAs($owner);

        $post = Post::create(['author_id' => $owner->id]);
        PostTranslation::create([
            'post_id' => $post->id,
            'locale' => 'id',
            'title' => 'Artikel terjadwal SPA',
            'slug' => 'artikel-terjadwal-spa',
            'body' => 'Isi artikel',
            'publication_status_id' => PublicationStatus::where('code', 'scheduled')->value('id'),
            'scheduled_at' => now()->addDay(),
        ]);

        $dashboardHtml = $this->get(Dashboard::getUrl())->assertOk()->getContent();
        $this->assertStringContainsString('wire:navigate', $dashboardHtml);
        $this->assertMatchesRegularExpression('#href="[^"]*/admin/navigation-items"[^>]*wire:navigate#', $dashboardHtml);
        $this->assertMatchesRegularExpression('#<a class="gv-kpi" href="[^"]*/admin/posts" wire:navigate>#', $dashboardHtml);
        $this->assertMatchesRegularExpression('#<a href="[^"]*/admin/posts/create" wire:navigate>#', $dashboardHtml);

        $scheduledHtml = $this->get('/admin/scheduled-content')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<a href="[^"]*/admin/posts/[^"]+/edit" wire:navigate>Artikel terjadwal SPA</a>#', $scheduledHtml);

        $navListHtml = $this->get('/admin/navigation-items')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#href="[^"]*/admin/navigation-items/create"[^>]*wire:navigate#', $navListHtml);

        // Saving non-theme settings or non-topbar profile fields uses SPA navigate; theme/identity changes refresh the shell.
        Livewire::test(SiteSettingsPage::class)
            ->fillForm(['site_name' => 'Gavreka Updated'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(SiteSettingsPage::getUrl());
        $this->assertTrue((bool) (Livewire::test(SiteSettingsPage::class)->fillForm(['site_name' => 'Gavreka SPA'])->call('save')->effects['redirectUsingNavigate'] ?? false));
        $this->assertFalse((bool) (Livewire::test(SiteSettingsPage::class)->fillForm(['primary_color' => '#0f766e'])->call('save')->effects['redirectUsingNavigate'] ?? false));

        // Saving public bio stays in-place (no redirect); changing name refreshes persisted topbar.
        $bioSave = Livewire::test(AccountSecurity::class)->fillForm(['bio' => 'Bio baru'])->call('save')->assertHasNoFormErrors();
        $this->assertArrayNotHasKey('redirect', $bioSave->effects);
        $nameSave = Livewire::test(AccountSecurity::class)->fillForm(['name' => 'Nama Baru'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(AccountSecurity::getUrl(), $nameSave->effects['redirect'] ?? null);
        $this->assertFalse((bool) ($nameSave->effects['redirectUsingNavigate'] ?? false));
    }

    public function test_user_avatar_renders_in_admin_topbar_and_supports_circular_position_editor(): void
    {
        $owner = User::factory()->create(['avatar' => null]);
        $owner->assignRole('Owner');
        $this->actingAs($owner);

        $this->assertNull($owner->getFilamentAvatarUrl());

        $owner->update(['avatar' => 'images/owner-photo.jpg']);
        $this->assertSame(asset('storage/images/owner-photo.jpg'), $owner->fresh()->getFilamentAvatarUrl());
        $this->assertSame(asset('storage/images/owner-photo.jpg'), Filament::getUserAvatarUrl($owner->fresh()));

        $this->get(Dashboard::getUrl())
            ->assertOk()
            ->assertSee('storage/images/owner-photo.jpg', false);

        $avatarField = ResourceFields::image('avatar');
        $this->assertTrue($avatarField->hasImageEditor());
        $this->assertTrue($avatarField->hasCircleCropper());
        $this->assertTrue($avatarField->shouldAutomaticallyOpenImageEditorForAspectRatio());
        $this->assertSame(2, $avatarField->getImageEditorMode());
        $this->assertNotContains('image/svg+xml', $avatarField->getAcceptedFileTypes() ?? []);

        // Clearing an existing avatar forces a full shell refresh so the persisted topbar avatar resets.
        $clearSave = Livewire::test(AccountSecurity::class)->fillForm(['avatar' => null])->call('save')->assertHasNoFormErrors();
        $this->assertNull($owner->fresh()->avatar);
        $this->assertSame(AccountSecurity::getUrl(), $clearSave->effects['redirect'] ?? null);
        $this->assertFalse((bool) ($clearSave->effects['redirectUsingNavigate'] ?? false));
    }

    public function test_unified_profile_and_security_page_uses_full_shell_and_preserves_guards(): void
    {
        $owner = User::factory()->create(['avatar' => 'images/security-avatar.jpg']);
        $owner->assignRole('Owner');
        $this->actingAs($owner);

        $this->assertFalse(AccountSecurity::isSimple());
        $this->get('/admin/my-profile')->assertRedirect('/admin/profile');

        $html = $this->get('/admin/profile')
            ->assertOk()
            ->assertSee('fi-main-sidebar', false)
            ->assertDontSee('fi-simple-layout', false)
            ->assertSee(__('ui.profile_security'))
            ->assertSee(__('ui.security_credentials'))
            ->assertSee(__('ui.profile_public'))
            ->assertSee(__('ui.security_password'))
            ->assertSee(__('ui.security_mfa'))
            ->assertSee(__('ui.security_summary'))
            ->assertSee(__('ui.security_mfa_inactive'))
            ->assertSee('fi-fo-file-upload-editor-circle-cropper', false)
            ->assertSee('storage/images/security-avatar.jpg', false)
            ->getContent();
        $this->assertStringContainsString('gv-mfa-actions', $html);
        $this->assertStringContainsString('data-lpignore="true"', $html);
        $this->assertStringContainsString(__('ui.password_new_placeholder'), $html);
        $this->assertStringContainsString(__('ui.password_confirm_placeholder'), $html);

        $owner->saveAppAuthenticationSecret('SUPERSECRETKEY123');
        $owner->saveAppAuthenticationRecoveryCodes(['hash-one', 'hash-two']);

        $this->get('/admin/profile')
            ->assertOk()
            ->assertSee(__('ui.security_mfa_active'))
            ->assertSee(__('ui.security_recovery_remaining', ['count' => 2]))
            ->assertDontSee('SUPERSECRETKEY123')
            ->assertDontSee('hash-one');

        // Public profile fields save cleanly on the unified page.
        Livewire::test(AccountSecurity::class)
            ->fillForm([
                'bio' => 'Penulis dan pengembang platform.',
                'website' => 'https://gavreka.test',
                'github' => 'https://github.com/gavreka',
                'linkedin' => 'https://linkedin.com/in/gavreka',
            ])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Penulis dan pengembang platform.', $owner->fresh()->bio);
        $this->assertSame('https://gavreka.test', $owner->fresh()->website);

        // Password change requires valid current password and updates the password hash cleanly.
        Livewire::test(AccountSecurity::class)
            ->fillForm([
                'name' => $owner->name,
                'email' => $owner->email,
                'password' => 'new-secure-password-123',
                'passwordConfirmation' => 'new-secure-password-123',
                'currentPassword' => 'wrong-password',
            ])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);

        Livewire::test(AccountSecurity::class)
            ->fillForm([
                'name' => $owner->name,
                'email' => $owner->email,
                'password' => 'new-secure-password-123',
                'passwordConfirmation' => 'new-secure-password-123',
                'currentPassword' => 'password',
            ])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertTrue(Hash::check('new-secure-password-123', $owner->fresh()->password));
    }

    public function test_admin_buttons_carry_consistent_action_icons_across_forms_and_settings(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        $this->actingAs($owner);

        $settingsHtml = $this->get(SiteSettingsPage::getUrl())->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<button[^>]*type="submit"[^>]*>.*?<svg[^>]*>.*?</svg>.*?'.preg_quote(__('admin.save'), '#').'#s', $settingsHtml);

        $createHtml = $this->get('/admin/navigation-items/create')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<button[^>]*type="submit"[^>]*>.*?<svg[^>]*>.*?</svg>.*?'.preg_quote(__('admin.save'), '#').'#s', $createHtml);

        auth()->logout();
        $recoveryHtml = $this->get('/admin/account-recovery')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<button[^>]*type="submit"[^>]*>.*?<svg[^>]*>.*?</svg>.*?'.preg_quote(__('security.recovery_submit'), '#').'#s', $recoveryHtml);
    }

    public function test_remember_me_duration_is_configurable_in_admin_and_persists_across_browser_restart(): void
    {
        $owner = User::factory()->create(['remember_token' => null]);
        $owner->assignRole('Owner');
        $this->actingAs($owner);

        // 1) Admin configures Remember Me duration to 14 days in SiteSettings -> Security.
        Livewire::test(SiteSettingsPage::class)
            ->fillForm(['remember_me_days' => 14])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(14, AuthSessionConfig::rememberDays());
        $this->assertSame(14 * 1440, AuthSessionConfig::rememberMinutes());

        // Validation rejects out-of-range duration (0 or > 365 days).
        Livewire::test(SiteSettingsPage::class)
            ->fillForm(['remember_me_days' => 0])
            ->call('save')
            ->assertHasFormErrors(['remember_me_days']);

        Livewire::test(SiteSettingsPage::class)
            ->fillForm(['remember_me_days' => 400])
            ->call('save')
            ->assertHasFormErrors(['remember_me_days']);

        auth()->logout();

        // 2) Both /admin/login and /client/login show the plain Remember Me label without exposing the day count.
        $rememberLabel = __('filament-panels::auth/pages/login.form.remember.label');
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee($rememberLabel)
            ->assertDontSee('(14 ');
        $this->get('/client/login')
            ->assertOk()
            ->assertSee($rememberLabel)
            ->assertDontSee('(14 ');

        // 3) Admin login with Remember Me queues a 14-day persistent cookie & restores session after browser restart.
        $cookieName = auth()->guard()->getRecallerName();
        Cookie::unqueue($cookieName);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(Login::class)
            ->fillForm(['email' => $owner->email, 'password' => 'password', 'remember' => true])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $recaller = Cookie::queued($cookieName);
        $this->assertNotNull($recaller);
        $expiresInMinutes = (int) round(($recaller->getExpiresTime() - time()) / 60);
        $this->assertGreaterThanOrEqual(14 * 1440 - 2, $expiresInMinutes);
        $this->assertLessThanOrEqual(14 * 1440 + 2, $expiresInMinutes);
        $this->assertNotEmpty($owner->fresh()->getRememberToken());

        // Simulate closing browser: wipe active session & drop session cookie, send ONLY remember cookie.
        DB::table('sessions')->delete();
        auth()->forgetGuards();

        $this->withCookie($cookieName, (string) $recaller->getValue())
            ->get('/admin')
            ->assertOk();

        auth()->forgetGuards();
        $this->withCookie($cookieName, (string) $recaller->getValue())
            ->get('/admin/login')
            ->assertRedirect('/admin');

        // 4) Buyer Portal login with Remember Me also respects 14-day duration & survives browser restart.
        $buyer = User::factory()->create(['remember_token' => null]);
        $buyer->assignRole('Buyer');
        BuyerProfile::create(['user_id' => $buyer->id, 'company_name' => 'PT Ingat Selalu']);

        auth()->logout();
        Cookie::unqueue($cookieName);
        Filament::setCurrentPanel(Filament::getPanel('client'));

        Livewire::test(ClientLogin::class)
            ->fillForm(['email' => $buyer->email, 'password' => 'password', 'remember' => true])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $buyerRecaller = Cookie::queued($cookieName);
        $this->assertNotNull($buyerRecaller);
        $buyerMinutes = (int) round(($buyerRecaller->getExpiresTime() - time()) / 60);
        $this->assertGreaterThanOrEqual(14 * 1440 - 2, $buyerMinutes);
        $this->assertLessThanOrEqual(14 * 1440 + 2, $buyerMinutes);

        DB::table('sessions')->delete();
        auth()->forgetGuards();

        $this->withCookie($cookieName, (string) $buyerRecaller->getValue())
            ->get('/client')
            ->assertOk();

        auth()->forgetGuards();
        $this->withCookie($cookieName, (string) $buyerRecaller->getValue())
            ->get('/client/login')
            ->assertRedirect('/client');
    }
}
