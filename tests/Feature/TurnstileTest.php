<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\SiteSettings as SettingsPage;
use App\Models\Setting;
use App\Models\User;
use App\Services\SiteSettings;
use App\Services\Turnstile;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TurnstileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Http::preventStrayRequests();
    }

    private function fakeHttp(array $responses = []): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($responses);
    }

    private function configure(string $surface): void
    {
        foreach (['turnstile_'.$surface.'_enabled' => true, 'turnstile_site_key' => 'public-key', 'turnstile_secret_key' => 'private-key', 'turnstile_hostnames' => 'example.test'] as $key => $value) {
            app(SiteSettings::class)->put($key, $value, 'security');
        }
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        $user->assignRole('Owner');

        return $user;
    }

    public function test_disabled_surfaces_do_not_render_widgets_or_call_cloudflare(): void
    {
        $this->fakeHttp();
        $this->get('/id/contact')->assertOk()->assertDontSee('data-turnstile');
        $this->get('/admin/login')->assertOk()->assertDontSee('data-turnstile');
        app(Turnstile::class)->verify('contact', null, 'token');
        app(Turnstile::class)->verify('login', null, 'token');
        Http::assertNothingSent();
        $this->configure('contact');
        $this->get('/en/contact')->assertOk()->assertSee('data-turnstile', false)->assertDontSee('private-key');
        $this->get('/admin/login')->assertDontSee('data-turnstile');
        $this->assertFalse(app(Turnstile::class)->enabled('login'));
    }

    public function test_verifier_checks_success_hostname_action_and_fails_closed(): void
    {
        $this->configure('contact');
        foreach ([
            [200, ['success' => false, 'error-codes' => ['timeout-or-duplicate']]],
            [200, ['success' => true, 'hostname' => 'evil.test', 'action' => 'contact']],
            [200, ['success' => true, 'hostname' => 'example.test', 'action' => 'login']],
            [200, ['success' => true]],
            [503, ['success' => true, 'hostname' => 'example.test', 'action' => 'contact']],
            [200, 'invalid-json'],
        ] as [$status, $body]) {
            $this->fakeHttp(['*' => Http::response($body, $status)]);
            try {
                app(Turnstile::class)->verify('contact', 'token', 'captcha');
                $this->fail('Invalid verification accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('captcha', $e->errors());
            }
        }
        $this->fakeHttp(['*' => Http::failedConnection()]);
        try {
            app(Turnstile::class)->verify('contact', 'token', 'captcha');
            $this->fail('Network failure accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('captcha', $e->errors());
        }
        $this->fakeHttp(['*' => Http::response(['success' => true, 'hostname' => 'example.test', 'action' => 'contact'])]);
        app(Turnstile::class)->verify('contact', 'fresh-token', 'captcha');
        Http::assertSent(fn ($request) => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify' && $request['secret'] === 'private-key' && $request['response'] === 'fresh-token');
    }

    public function test_missing_or_oversized_token_and_missing_config_do_not_make_http_requests(): void
    {
        $this->configure('contact');
        $this->fakeHttp();
        foreach ([null, [], '', str_repeat('a', 2049)] as $token) {
            try {
                app(Turnstile::class)->verify('contact', $token, 'captcha');
                $this->fail('Invalid token accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('captcha', $e->errors());
            }
        }
        app(SiteSettings::class)->put('turnstile_secret_key', '', 'security');
        try {
            app(Turnstile::class)->verify('contact', 'fresh-token', 'captcha');
            $this->fail('Missing secret accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('captcha', $e->errors());
        }
        Http::assertNothingSent();
    }

    public function test_contact_requires_verification_before_persistence_and_does_not_flash_tokens(): void
    {
        $this->configure('contact');
        $response = $this->get('/id/contact');
        $this->withCookie(config('session.cookie'), session()->getId());
        preg_match('/name="form_token" value="([^"]+)"/', $response->getContent(), $match);
        $data = ['form_token' => html_entity_decode($match[1]), 'name' => 'Visitor', 'email' => 'visitor@example.test', 'subject' => 'Question', 'message' => 'A project question to the team.'];
        $this->travel(4)->seconds();
        $this->post('/id/contact', $data)->assertSessionHasErrors('cf-turnstile-response');
        $this->assertDatabaseCount('contact_messages', 0);
        $this->fakeHttp(['*' => Http::response(['success' => false])]);
        $this->post('/id/contact', $data + ['cf-turnstile-response' => 'bad-token'])->assertSessionHasErrors('cf-turnstile-response');
        $this->assertNull(session()->getOldInput('cf-turnstile-response'));
        $this->fakeHttp(['*' => Http::response(['success' => true, 'hostname' => 'example.test', 'action' => 'contact'])]);
        $this->post('/id/contact', $data + ['cf-turnstile-response' => 'fresh-token'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('contact_messages', 1);
    }

    public function test_login_requires_verification_resets_tokens_and_preserves_native_authentication(): void
    {
        $owner = $this->owner();
        $this->configure('login');
        $this->get('/id/contact')->assertDontSee('data-turnstile');
        $login = Livewire::test(Login::class)->fillForm(['email' => $owner->email, 'password' => 'password']);
        $login->call('authenticate')->assertHasErrors('turnstileToken')->assertDispatched('turnstile-reset');
        $this->assertGuest();
        $this->fakeHttp(['*' => Http::response(['success' => true, 'hostname' => 'example.test', 'action' => 'login'])]);
        $login->set('turnstileToken', 'fresh-token')->call('authenticate')->assertHasNoErrors()->assertSet('turnstileToken', null);
        $this->assertAuthenticatedAs($owner);
    }

    public function test_login_retry_requires_fresh_token_and_native_rate_limit_still_applies(): void
    {
        $owner = $this->owner();
        $this->configure('login');
        $this->fakeHttp(['*' => Http::response(['success' => true, 'hostname' => 'example.test', 'action' => 'login'])]);
        $login = Livewire::test(Login::class)->fillForm(['email' => $owner->email, 'password' => 'wrong-password']);
        for ($i = 0; $i < 5; $i++) {
            $login->set('turnstileToken', 'fresh-token-'.$i)->call('authenticate')->assertHasErrors('data.email')->assertSet('turnstileToken', null)->assertDispatched('turnstile-reset');
        }
        $login->set('turnstileToken', 'sixth-token')->call('authenticate');
        Http::assertSentCount(5);
        $this->assertGuest();
    }

    public function test_mfa_challenge_continues_without_reusing_the_captcha_token(): void
    {
        $owner = $this->owner();
        $secret = 'JBSWY3DPEHPK3PXP';
        $owner->saveAppAuthenticationSecret($secret);
        $this->configure('login');
        $this->fakeHttp(['*' => Http::response(['success' => true, 'hostname' => 'example.test', 'action' => 'login'])]);
        $login = Livewire::test(Login::class)->fillForm(['email' => $owner->email, 'password' => 'password'])
            ->set('turnstileToken', 'fresh-token')->call('authenticate')->assertHasNoErrors()->assertSet('turnstileToken', null);
        $this->assertGuest();
        $this->assertNotEmpty($login->get('userUndertakingMultiFactorAuthentication'));
        $code = app(Google2FA::class)->getCurrentOtp($secret);
        $login->set('data.multiFactor.app.code', $code)->call('authenticate')->assertHasNoErrors();
        Http::assertSentCount(1);
        $this->assertAuthenticatedAs($owner);
    }

    public function test_settings_require_complete_configuration_and_keep_secret_encrypted_hidden_and_redacted(): void
    {
        $this->actingAs($this->owner());
        $page = Livewire::test(SettingsPage::class);
        $page->fillForm(['turnstile_login_enabled' => true])->call('save')->assertHasErrors(['data.turnstile_site_key', 'data.turnstile_secret_key', 'data.turnstile_hostnames']);
        $this->assertFalse(app(Turnstile::class)->enabled('login'));
        $page->fillForm(['turnstile_site_key' => 'public-key', 'turnstile_secret_key' => 'private-key', 'turnstile_hostnames' => 'https://bad.test/path'])->call('save')->assertHasErrors('data.turnstile_hostnames');
        $page->fillForm(['turnstile_hostnames' => 'example.test'])->call('save')->assertHasNoErrors();
        $this->assertTrue(app(Turnstile::class)->enabled('login'));
        $this->assertFalse(app(Turnstile::class)->enabled('contact'));
        $this->assertTrue(Setting::where('key', 'turnstile_secret_key')->first()->is_secret);
        $this->assertArrayNotHasKey('turnstile_secret_key', app(SiteSettings::class)->all());
        $this->assertStringNotContainsString('private-key', DB::table('settings')->where('key', 'turnstile_secret_key')->value('value'));
        $this->assertStringNotContainsString('private-key', DB::table('activity_log')->pluck('properties')->implode(''));
        Livewire::test(SettingsPage::class)->assertSet('data.turnstile_secret_key', null)->assertDontSee('private-key')->fillForm(['turnstile_login_enabled' => false, 'turnstile_contact_enabled' => true])->call('save')->assertHasNoErrors();
        $this->assertSame('private-key', app(SiteSettings::class)->get('turnstile_secret_key'));
        $this->assertFalse(app(Turnstile::class)->enabled('login'));
        $this->assertTrue(app(Turnstile::class)->enabled('contact'));
    }

    public function test_unprivileged_settings_editor_cannot_change_turnstile(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['dashboard.access', 'settings.appearance.update']);
        $this->actingAs($user);
        Livewire::test(SettingsPage::class)->set('data.turnstile_login_enabled', true)->set('data.turnstile_secret_key', 'injected-secret')->call('save')->assertHasNoErrors();
        $this->assertFalse(app(Turnstile::class)->enabled('login'));
        $this->assertNull(app(SiteSettings::class)->get('turnstile_secret_key'));
    }
}
