<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\AccountSecurity;
use App\Filament\Pages\Auth\RecoverAccount;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\SiteSettings as SiteSettingsPage;
use App\Mail\AccountVerificationMail;
use App\Mail\ContactReplyMail;
use App\Mail\TestEmailMail;
use App\Models\AccountVerification;
use App\Models\Activity;
use App\Models\ContactMessage;
use App\Models\Setting;
use App\Models\User;
use App\Services\AccountRecoveryCodes;
use App\Services\AccountVerificationService;
use App\Services\MailRuntimeConfig;
use App\Services\SiteSettings;
use App\Services\WhatsAppChannel;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AccountSecurityFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function owner(array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'email_verified_at' => null,
            'phone' => null,
            'phone_verified_at' => null,
        ], $attributes));
        $user->assignRole('Owner');

        return $user;
    }

    public function test_phone_normalizes_and_contact_changes_reset_verification_timestamps(): void
    {
        $this->assertSame('+6281234567890', User::normalizePhone('0812-3456-7890'));
        $this->assertSame('+6281234567890', User::normalizePhone('0062 812 3456 7890'));
        $this->assertSame('+14155550199', User::normalizePhone('+1 (415) 555-0199'));
        $this->assertNull(User::normalizePhone('not-a-phone'));
        $this->assertNull(User::normalizePhone('123'));

        $user = $this->owner([
            'email_verified_at' => now()->utc(),
            'phone' => '0812-3456-7890',
            'phone_verified_at' => now()->utc(),
        ]);

        $this->assertSame('+6281234567890', $user->fresh()->phone);
        $this->assertTrue($user->fresh()->hasVerifiedEmailAddress());
        $this->assertTrue($user->fresh()->hasVerifiedPhone());

        $user->update(['email' => 'changed@example.test']);
        $this->assertFalse($user->fresh()->hasVerifiedEmailAddress());
        $this->assertTrue($user->fresh()->hasVerifiedPhone());

        $user->update(['phone' => '0813-9999-8888']);
        $this->assertSame('+6281399998888', $user->fresh()->phone);
        $this->assertFalse($user->fresh()->hasVerifiedPhone());
    }

    public function test_email_verification_sends_enterprise_html_email_and_verifies_via_otp_and_link(): void
    {
        Mail::fake();
        $user = $this->owner(['name' => 'Gagan Suganda', 'locale' => 'id']);
        $this->actingAs($user);

        // Fail-closed without SMTP.
        $this->assertFalse(app(AccountVerificationService::class)->emailAvailable());
        Livewire::test(AccountSecurity::class)->assertActionDisabled('sendEmailVerification');

        try {
            app(AccountVerificationService::class)->sendEmailVerification($user);
            $this->fail('Email verification must fail closed without SMTP.');
        } catch (ValidationException) {
            Mail::assertNothingSent();
        }

        // Configure SMTP and trigger email verification.
        app(SiteSettings::class)->put('smtp_host', 'smtp.example.test', 'email');
        app(SiteSettings::class)->put('contact_email', 'support@gavreka.test', 'general');

        Livewire::test(AccountSecurity::class)
            ->callAction('sendEmailVerification')
            ->assertNotified(__('security.email_code_sent'));

        $capturedCode = null;
        $capturedUrl = null;

        Mail::assertSent(AccountVerificationMail::class, function (AccountVerificationMail $mail) use ($user, &$capturedCode, &$capturedUrl): bool {
            $capturedCode = $mail->code;
            $capturedUrl = $mail->verifyUrl;

            $html = $mail->render();
            $text = view('mail.account-verification-text', [
                'user' => $mail->user,
                'code' => $mail->code,
                'verifyUrl' => $mail->verifyUrl,
                'ttlMinutes' => $mail->ttlMinutes,
                'mailLocale' => $mail->mailLocale,
                'brand' => $mail->brand,
                'requestedAt' => $mail->requestedAt,
                'timezone' => $mail->timezone,
                'siteUrl' => $mail->siteUrl,
            ])->render();

            $this->assertStringContainsString($mail->code, $html);
            $this->assertStringContainsString($mail->verifyUrl, $html);
            $this->assertStringContainsString('Gavreka', $html);
            $this->assertStringContainsString(__('security.mail_category_security', [], 'id'), $html);
            $this->assertStringContainsString(__('security.mail_security_warning_title', [], 'id'), $html);
            $this->assertStringContainsString('support@gavreka.test', $html);
            $this->assertStringContainsString($mail->code, $text);
            $this->assertStringContainsString($mail->verifyUrl, $text);

            return $mail->hasTo($user->email);
        });

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $capturedCode);
        $challenge = AccountVerification::where('user_id', $user->id)->where('channel', 'email')->firstOrFail();
        $this->assertNotSame($capturedCode, $challenge->code_hash);
        $this->assertTrue(Hash::check($capturedCode, $challenge->code_hash));

        // Wrong code fails and increments attempts.
        Livewire::test(AccountSecurity::class)
            ->mountAction('verifyEmailCode')
            ->fillForm(['code' => '000000'])
            ->callMountedAction()
            ->assertNotified(__('security.code_invalid'))
            ->assertActionHalted();
        $this->assertSame(1, $challenge->fresh()->attempts);
        $this->assertFalse($user->fresh()->hasVerifiedEmailAddress());

        // Valid code verifies email and audits cleanly without leaking OTP.
        Livewire::test(AccountSecurity::class)
            ->mountAction('verifyEmailCode')
            ->fillForm(['code' => $capturedCode])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified(__('security.email_verified_success'));

        $this->assertTrue($user->fresh()->hasVerifiedEmailAddress());
        $audit = Activity::where('subject_id', $user->id)->where('event', 'email_verified')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($capturedCode, json_encode($audit->properties));

        // 1-click verification link works for a second user and cannot be reused.
        $second = $this->owner(['email' => 'second@example.test']);
        app(AccountVerificationService::class)->sendEmailVerification($second);
        $linkUrl = null;
        Mail::assertSent(AccountVerificationMail::class, function (AccountVerificationMail $mail) use ($second, &$linkUrl): bool {
            if ($mail->hasTo($second->email)) {
                $linkUrl = $mail->verifyUrl;

                return true;
            }

            return false;
        });

        $this->actingAs($second)->get((string) $linkUrl)->assertRedirect('/admin/profile');
        $this->assertTrue($second->fresh()->hasVerifiedEmailAddress());

        // Reusing the token is rejected.
        $this->actingAs($second)->get((string) $linkUrl)->assertRedirect('/admin/profile');
        $this->assertNull(app(AccountVerificationService::class)->verifyEmailToken(basename((string) $linkUrl)));
    }

    public function test_whatsapp_verification_supports_meta_and_http_gateways_and_verifies_otp(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.123']]], 200),
            'https://gateway.example.test/*' => Http::response(['status' => true], 200),
        ]);

        $user = $this->owner();
        $this->actingAs($user);

        // Fail-closed without WhatsApp configuration.
        $this->assertFalse(app(WhatsAppChannel::class)->available());
        Livewire::test(AccountSecurity::class)->assertActionDisabled('sendWhatsAppVerification');

        // Configure Meta Cloud API (text mode).
        $settings = app(SiteSettings::class);
        $settings->put('whatsapp_provider', 'meta', 'email');
        $settings->put('whatsapp_meta_phone_id', '109876543210', 'email');
        $settings->put('whatsapp_meta_version', 'v21.0', 'email');
        $settings->put('whatsapp_token', 'meta-secret-token-xyz', 'email', true);

        $this->assertTrue(app(WhatsAppChannel::class)->available());

        Livewire::test(AccountSecurity::class)
            ->mountAction('sendWhatsAppVerification')
            ->fillForm(['phone' => '0812-3456-7890'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified(__('security.whatsapp_code_sent'));

        $this->assertSame('+6281234567890', $user->fresh()->phone);

        $otpFromMeta = null;
        Http::assertSent(function (HttpRequest $request) use (&$otpFromMeta): bool {
            if (! str_contains($request->url(), 'https://graph.facebook.com/v21.0/109876543210/messages')) {
                return false;
            }
            $this->assertSame('Bearer meta-secret-token-xyz', $request->header('Authorization')[0] ?? null);
            $this->assertSame('6281234567890', $request['to']);
            $this->assertSame('text', $request['type']);
            preg_match('/\*(\d{6})\*/', (string) ($request['text']['body'] ?? ''), $m);
            $otpFromMeta = $m[1] ?? null;

            return $otpFromMeta !== null;
        });

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $otpFromMeta);

        // Verify WhatsApp OTP through AccountSecurity modal.
        Livewire::test(AccountSecurity::class)
            ->mountAction('verifyWhatsAppCode')
            ->fillForm(['code' => $otpFromMeta])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified(__('security.phone_verified_success'));

        $this->assertTrue($user->fresh()->hasVerifiedPhone());
        $audit = Activity::where('subject_id', $user->id)->where('event', 'phone_verified')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString((string) $otpFromMeta, json_encode($audit->properties));

        // Meta Cloud API template mode.
        $settings->put('whatsapp_meta_template', 'gavreka_otp_auth', 'email');
        $this->assertTrue(app(WhatsAppChannel::class)->sendVerificationCode($user, '+6281234567890', '654321', 15));
        Http::assertSent(fn (HttpRequest $req) => $req['type'] === 'template'
            && ($req['template']['name'] ?? null) === 'gavreka_otp_auth'
            && ($req['template']['components'][0]['parameters'][0]['text'] ?? null) === '654321');

        // HTTP Gateway presets: fonnte, wablas, waha, generic.
        $settings->put('whatsapp_provider', 'http', 'email');
        $settings->put('whatsapp_gateway_url', 'https://gateway.example.test/send', 'email');
        $settings->put('whatsapp_token', 'gw-secret-key', 'email', true);

        foreach ([
            'fonnte' => fn (HttpRequest $r) => ($r->header('Authorization')[0] ?? '') === 'gw-secret-key' && ($r['target'] ?? null) === '6281234567890',
            'wablas' => fn (HttpRequest $r) => ($r->header('Authorization')[0] ?? '') === 'gw-secret-key' && ($r['phone'] ?? null) === '6281234567890',
            'waha' => fn (HttpRequest $r) => ($r->header('X-Api-Key')[0] ?? '') === 'gw-secret-key' && ($r['chatId'] ?? null) === '6281234567890@c.us',
            'generic' => fn (HttpRequest $r) => ($r->header('Authorization')[0] ?? '') === 'Bearer gw-secret-key' && ($r['phone'] ?? null) === '+6281234567890' && ($r['code'] ?? null) === '777888',
        ] as $preset => $assertion) {
            $settings->put('whatsapp_gateway_preset', $preset, 'email');
            $this->assertTrue(app(WhatsAppChannel::class)->sendVerificationCode($user, '+6281234567890', '777888', 15));
            Http::assertSent($assertion);
        }
    }

    public function test_standalone_recovery_codes_generate_redact_and_recover_account(): void
    {
        $owner = $this->owner(['email' => 'owner-recovery@example.test']);
        $this->actingAs($owner);

        // Wrong current password rejected.
        Livewire::test(AccountSecurity::class)
            ->mountAction('generateAccountRecoveryCodes')
            ->fillForm(['password' => 'wrong-password'])
            ->callMountedAction()
            ->assertHasActionErrors(['password']);
        $this->assertSame(0, $owner->fresh()->remainingAccountRecoveryCodesCount());

        // Valid current password generates 8 codes and displays one-time modal.
        Livewire::test(AccountSecurity::class)
            ->mountAction('generateAccountRecoveryCodes')
            ->fillForm(['password' => 'password'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified(__('security.recovery_generated_notice'))
            ->assertActionMounted('showAccountRecoveryCodes');

        $owner->refresh();
        $this->assertSame(AccountRecoveryCodes::COUNT, $owner->remainingAccountRecoveryCodesCount());
        $this->assertNotNull($owner->account_recovery_codes_generated_at);
        $this->assertArrayNotHasKey('account_recovery_codes', $owner->toArray());

        // Generate directly to obtain plaintext codes and verify DB encryption + audit redaction.
        $codes = app(AccountRecoveryCodes::class)->generate($owner);
        $this->assertCount(8, $codes);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $codes[0]);

        $rawColumn = (string) DB::table('users')->where('id', $owner->id)->value('account_recovery_codes');
        $this->assertStringNotContainsString($codes[0], $rawColumn);

        $auditJson = json_encode(Activity::where('subject_id', $owner->id)->pluck('properties')->all());
        $this->assertStringNotContainsString($codes[0], (string) $auditJson);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $owner->id, 'event' => 'recovery_codes_generated']);

        // Login page links to account recovery page.
        auth()->logout();
        $this->get('/admin/login')->assertOk()->assertSee(route('filament.admin.auth.account-recovery'));
        $this->get('/admin/account-recovery')->assertOk()->assertSee(__('security.recovery_page_heading'));

        // Wrong code fails cleanly.
        Livewire::test(RecoverAccount::class)
            ->fillForm([
                'email' => $owner->email,
                'recovery_code' => 'AAAA-BBBB-CCCC',
                'password' => 'RecoveredPassword!2026',
                'passwordConfirmation' => 'RecoveredPassword!2026',
            ])
            ->call('recover')
            ->assertHasErrors(['data.recovery_code']);

        // Valid code resets password, consumes single-use code, and audits safely.
        Livewire::test(RecoverAccount::class)
            ->fillForm([
                'email' => $owner->email,
                'recovery_code' => strtolower(str_replace('-', '', $codes[0])),
                'password' => 'RecoveredPassword!2026',
                'passwordConfirmation' => 'RecoveredPassword!2026',
            ])
            ->call('recover')
            ->assertHasNoErrors()
            ->assertNotified(__('security.recovery_reset_success'))
            ->assertRedirect(filament()->getLoginUrl());

        $owner->refresh();
        $this->assertTrue(Hash::check('RecoveredPassword!2026', $owner->password));
        $this->assertSame(7, $owner->remainingAccountRecoveryCodesCount());
        $this->assertDatabaseHas('activity_log', ['subject_id' => $owner->id, 'event' => 'recovery_code_used']);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $owner->id, 'event' => 'account_recovered']);

        // Reusing the same recovery code fails.
        Livewire::test(RecoverAccount::class)
            ->fillForm([
                'email' => $owner->email,
                'recovery_code' => $codes[0],
                'password' => 'AnotherPassword!2026',
                'passwordConfirmation' => 'AnotherPassword!2026',
            ])
            ->call('recover')
            ->assertHasErrors(['data.recovery_code']);
    }

    public function test_site_settings_protects_whatsapp_secret_enforces_anti_lockout_and_sends_enterprise_test_email(): void
    {
        Mail::fake();
        Http::fake(['https://api.fonnte.com/*' => Http::response(['status' => true], 200)]);

        $owner = $this->owner(['phone' => '+6281234567890']);
        $this->actingAs($owner);

        // Anti-lockout: cannot require email verification without SMTP.
        Livewire::test(SiteSettingsPage::class)
            ->fillForm(['require_email_verification' => true])
            ->call('save')
            ->assertHasErrors(['data.require_email_verification']);

        // Anti-lockout: cannot require email verification when Owner's email is unverified.
        Livewire::test(SiteSettingsPage::class)
            ->fillForm([
                'smtp_host' => 'smtp.example.test',
                'require_email_verification' => true,
            ])
            ->call('save')
            ->assertHasErrors(['data.require_email_verification']);

        // Anti-lockout: cannot require phone verification without WhatsApp config or unverified phone.
        Livewire::test(SiteSettingsPage::class)
            ->fillForm(['require_phone_verification' => true])
            ->call('save')
            ->assertHasErrors(['data.require_phone_verification']);

        // Save WhatsApp config; token stored encrypted, redacted in audit, never hydrated back.
        Livewire::test(SiteSettingsPage::class)
            ->fillForm([
                'smtp_host' => 'smtp.example.test',
                'smtp_port' => 587,
                'whatsapp_provider' => 'http',
                'whatsapp_gateway_preset' => 'fonnte',
                'whatsapp_gateway_url' => 'https://api.fonnte.com/send',
                'whatsapp_token' => 'super-secret-wa-token-999',
            ])
            ->call('save')
            ->assertHasNoErrors();

        $settingRow = Setting::where('key', 'whatsapp_token')->firstOrFail();
        $this->assertTrue($settingRow->is_secret);
        $this->assertNotSame('super-secret-wa-token-999', $settingRow->getRawOriginal('value'));
        $this->assertSame('super-secret-wa-token-999', app(SiteSettings::class)->get('whatsapp_token'));

        $auditDump = json_encode(Activity::where('subject_id', $settingRow->id)->pluck('properties')->all());
        $this->assertStringNotContainsString('super-secret-wa-token-999', (string) $auditDump);

        // Re-mounting SiteSettings never hydrates the secret token; saving blank keeps the secret intact.
        Livewire::test(SiteSettingsPage::class)
            ->assertSet('data.whatsapp_token', null)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('super-secret-wa-token-999', app(SiteSettings::class)->get('whatsapp_token'));

        // Once Owner verifies both channels, policy toggles can be enabled safely.
        $owner->forceFill(['email_verified_at' => now()->utc(), 'phone_verified_at' => now()->utc()])->saveQuietly();
        Livewire::test(SiteSettingsPage::class)
            ->fillForm([
                'require_email_verification' => true,
                'require_phone_verification' => true,
            ])
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue((bool) app(SiteSettings::class)->get('require_email_verification'));
        $this->assertTrue((bool) app(SiteSettings::class)->get('require_phone_verification'));

        // Enterprise test email + WhatsApp test header actions.
        Livewire::test(SiteSettingsPage::class)
            ->callAction('test_email')
            ->assertNotified(__('fields.test_email_sent'));

        Mail::assertSent(TestEmailMail::class, function (TestEmailMail $mail) use ($owner): bool {
            $html = $mail->render();
            $this->assertStringContainsString(__('security.mail_test_badge', [], 'id'), $html);
            $this->assertStringContainsString('smtp.example.test', $html);
            $this->assertStringNotContainsString('super-secret-wa-token-999', $html);

            return $mail->hasTo($owner->email);
        });

        Livewire::test(SiteSettingsPage::class)
            ->mountAction('test_whatsapp')
            ->fillForm(['phone' => '+6281234567890'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified(__('fields.test_whatsapp_sent'));

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.fonnte.com/send' && $r['target'] === '6281234567890');
    }

    public function test_require_verified_channels_middleware_blocks_unverified_without_redirect_loop(): void
    {
        $user = $this->owner(['phone' => '+6281234567890']);
        $this->actingAs($user);

        // Policy off by default: dashboard accessible.
        $this->get(Dashboard::getUrl())->assertOk();

        // Enable email verification requirement.
        app(SiteSettings::class)->put('require_email_verification', true, 'security');
        $this->get(Dashboard::getUrl())->assertRedirect('/admin/profile');
        $this->get('/admin/profile')->assertOk();

        // Verify email -> dashboard allowed.
        $user->forceFill(['email_verified_at' => now()->utc()])->saveQuietly();
        $this->get(Dashboard::getUrl())->assertOk();

        // Enable phone verification requirement -> redirected until phone verified.
        app(SiteSettings::class)->put('require_phone_verification', true, 'security');
        $this->get(Dashboard::getUrl())->assertRedirect('/admin/profile');
        $this->get('/admin/profile')->assertOk();

        $user->forceFill(['phone_verified_at' => now()->utc()])->saveQuietly();
        $this->get(Dashboard::getUrl())->assertOk();
    }

    public function test_contact_reply_mail_renders_enterprise_html_and_plain_text(): void
    {
        $message = ContactMessage::create([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.test',
            'subject' => 'Penawaran Kemitraan',
            'message' => "Halo tim Gavreka,\nKami ingin berdiskusi lebih lanjut.",
        ]);

        $mail = new ContactReplyMail($message, 'Re: Penawaran Kemitraan', 'Terima kasih atas pesan Anda. Tim kami akan segera menjadwalkan sesi diskusi.', 'halo@gavreka.test');
        $html = $mail->render();

        $this->assertStringContainsString('Budi Santoso', $html);
        $this->assertStringContainsString('Terima kasih atas pesan Anda.', $html);
        $this->assertStringContainsString(__('security.mail_category_reply'), $html);
        $this->assertStringContainsString('Kami ingin berdiskusi lebih lanjut.', $html);
    }

    public function test_mail_runtime_config_applies_sanitized_smtp_settings_and_diagnoses_failures(): void
    {
        Mail::fake();
        MailRuntimeConfig::resetMemo();

        $owner = $this->owner();
        $this->actingAs($owner);

        // Without saved SMTP host, test_email warns honestly instead of pretending to send via log mailer.
        $this->assertFalse(MailRuntimeConfig::apply());
        Livewire::test(SiteSettingsPage::class)
            ->callAction('test_email')
            ->assertNotified(__('fields.test_email_smtp_required'));
        Mail::assertNothingSent();

        // Sanitized runtime SMTP config (strips accidental scheme prefix, casts port, infers smtps on 465).
        $settings = app(SiteSettings::class);
        $settings->put('mail_from_name', ' Info Gavreka ', 'email');
        $settings->put('mail_from_address', ' info@gavreka.test ', 'email');
        $settings->put('smtp_host', ' smtp://smtp.gmail.com/ ', 'email');
        $settings->put('smtp_port', '465', 'email');
        $settings->put('smtp_username', ' user@gmail.com ', 'email');
        $settings->put('smtp_password', 'super-secret-app-pass', 'email', true);
        $settings->put('smtp_scheme', '', 'email');

        $this->assertTrue(MailRuntimeConfig::apply($settings));
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('Info Gavreka', config('mail.from.name'));
        $this->assertSame('info@gavreka.test', config('mail.from.address'));
        $this->assertSame('smtp.gmail.com', config('mail.mailers.smtp.host'));
        $this->assertSame(465, config('mail.mailers.smtp.port'));
        $this->assertSame('user@gmail.com', config('mail.mailers.smtp.username'));
        $this->assertSame('super-secret-app-pass', config('mail.mailers.smtp.password'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame(15, config('mail.mailers.smtp.timeout'));

        // Failure diagnostics categorize common SMTP errors safely without leaking credentials.
        $this->assertSame(
            __('fields.test_email_hint_dns'),
            MailRuntimeConfig::diagnoseFailure(new \RuntimeException('php_network_getaddresses: getaddrinfo for smtp.gmail.com failed: nodename nor servname provided, or not known')),
        );
        $this->assertSame(
            __('fields.test_email_hint_auth'),
            MailRuntimeConfig::diagnoseFailure(new \RuntimeException('Failed to authenticate on SMTP server: 535-5.7.8 Username and Password not accepted')),
        );
        $this->assertSame(
            __('fields.test_email_hint_tls'),
            MailRuntimeConfig::diagnoseFailure(new \RuntimeException('stream_socket_enable_crypto(): SSL operation failed: wrong version number')),
        );
        $this->assertSame(
            __('fields.test_email_hint_connection'),
            MailRuntimeConfig::diagnoseFailure(new \RuntimeException('Connection could not be established: Operation timed out')),
        );
        $this->assertSame(
            __('fields.test_email_hint_generic'),
            MailRuntimeConfig::diagnoseFailure(new \RuntimeException('Unexpected transport error')),
        );
    }
}
