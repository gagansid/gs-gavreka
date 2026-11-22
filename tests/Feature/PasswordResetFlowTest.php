<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Filament\Auth\Notifications\ResetPassword as ResetNotification;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\TestCase;

class PasswordResetFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_reset_notification_and_form_allow_login_and_token_is_single_use(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $user->assignRole('Owner');
        $other = User::factory()->create();
        $original = $other->getRawOriginal('password');
        Livewire::test(RequestPasswordReset::class)->fillForm(['email' => $user->email])->call('request')->assertHasNoFormErrors();
        $sent = Notification::sent($user, ResetNotification::class)->first();
        $this->assertNotNull($sent);
        $mail = $sent->toMail($user);
        $this->assertStringContainsString('/admin/password-reset/reset', $mail->actionUrl);
        $this->get($mail->actionUrl)->assertOk();
        Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => $sent->token])
            ->fillForm(['password' => 'FixtureOnly!LongPass123', 'passwordConfirmation' => 'FixtureOnly!LongPass123'])
            ->call('resetPassword')->assertHasNoFormErrors();
        $this->assertTrue(Hash::check('FixtureOnly!LongPass123', $user->fresh()->password));
        $this->assertFalse(Password::broker()->tokenExists($user, $sent->token));
        Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => $sent->token])
            ->fillForm(['password' => 'AnotherFixture!LongPass123', 'passwordConfirmation' => 'AnotherFixture!LongPass123'])->call('resetPassword');
        $this->assertTrue(Hash::check('FixtureOnly!LongPass123', $user->fresh()->password));
        Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => 'FixtureOnly!LongPass123'])->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($user);
        $this->assertSame($original, $other->fresh()->getRawOriginal('password'));
    }

    public function test_expired_and_wrong_tokens_cannot_change_password(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Owner');
        $original = $user->getRawOriginal('password');
        $token = Password::broker()->createToken($user);
        $this->travel(61)->minutes();
        foreach ([$token, 'invalid-token'] as $candidate) {
            Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => $candidate])
                ->fillForm(['password' => 'FixtureOnly!LongPass123', 'passwordConfirmation' => 'FixtureOnly!LongPass123'])->call('resetPassword');
            $this->assertSame($original, $user->fresh()->getRawOriginal('password'));
        }
    }
}
