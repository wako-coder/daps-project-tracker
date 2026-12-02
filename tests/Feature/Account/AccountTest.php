<?php

namespace Tests\Feature\Account;

use App\Models\User;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $email = 'hana@example.com'): User
    {
        $this->post('/register', [
            'name' => 'Hana Girma',
            'email' => $email,
            'password' => 'a-long-password',
            'password_confirmation' => 'a-long-password',
        ]);

        return User::where('email', $email)->sole();
    }

    private function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);
    }

    public function test_a_new_account_must_verify_its_email_before_using_organizations(): void
    {
        Notification::fake();

        $user = $this->register();

        Notification::assertSentTo($user, VerifyEmail::class);
        $this->assertFalse($user->hasVerifiedEmail());

        $this->get('/orgs')->assertRedirect('/email/verify');
        $this->post('/orgs', ['name' => 'Sneaky'])->assertRedirect('/email/verify');
        $this->get('/email/verify')->assertOk()->assertSee('hana@example.com');

        // The account page stays reachable, so a mistyped address can be corrected.
        $this->get('/profile')->assertOk();
    }

    public function test_the_emailed_link_verifies_the_address(): void
    {
        Notification::fake();
        $user = $this->register();

        $this->get($this->verificationUrl($user))->assertRedirect();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->get('/orgs')->assertOk();
    }

    public function test_a_verification_link_for_someone_else_or_with_a_bad_signature_is_refused(): void
    {
        Notification::fake();
        $user = $this->register();
        $other = User::factory()->unverified()->create();

        $this->get($this->verificationUrl($other))->assertForbidden();
        $this->get($this->verificationUrl($user).'tampered')->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_verification_can_be_switched_off_for_an_installation_without_email(): void
    {
        config(['tracker.require_email_verification' => false]);
        Notification::fake();

        $this->register();

        $this->get('/orgs')->assertOk();
    }

    public function test_a_forgotten_password_can_be_reset_with_the_emailed_link(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'hana@example.com']);

        $this->post('/forgot-password', ['email' => 'hana@example.com'])->assertSessionHasNoErrors();

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->get("/reset-password/{$token}?email=hana@example.com")->assertOk();

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'hana@example.com',
            'password' => 'a-brand-new-password',
            'password_confirmation' => 'a-brand-new-password',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('a-brand-new-password', $user->fresh()->password));

        // The link works once.
        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'hana@example.com',
            'password' => 'another-password-1',
            'password_confirmation' => 'another-password-1',
        ])->assertSessionHasErrors('email');
    }

    public function test_a_user_can_update_their_profile_and_a_new_email_must_be_verified_again(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->put('/user/profile-information', [
            'name' => 'New Name',
            'email' => $user->email,
            'locale' => 'am',
            'timezone' => 'Africa/Nairobi',
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame(['New Name', 'am', 'Africa/Nairobi'], [$user->name, $user->locale, $user->timezone]);
        $this->assertTrue($user->hasVerifiedEmail());

        $this->put('/user/profile-information', [
            'name' => 'New Name',
            'email' => 'Changed@Example.com',
            'timezone' => 'Africa/Nairobi',
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('changed@example.com', $user->email);
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_profile_updates_reject_bad_input_and_cannot_grant_platform_admin(): void
    {
        $user = User::factory()->create();
        $taken = User::factory()->create();

        $this->actingAs($user)->put('/user/profile-information', [
            'name' => 'X',
            'email' => $taken->email,
            'locale' => 'xx',
            'timezone' => 'Mars/Olympus',
        ])->assertSessionHasErrorsIn('updateProfileInformation', ['email', 'locale', 'timezone']);

        $this->put('/user/profile-information', [
            'name' => 'X',
            'email' => $user->email,
            'timezone' => 'UTC',
            'is_platform_admin' => true,
        ]);

        $this->assertFalse($user->fresh()->is_platform_admin);
    }

    public function test_changing_the_password_needs_the_current_one(): void
    {
        $user = User::factory()->create(['password' => 'the-old-password']);

        $this->actingAs($user)->put('/user/password', [
            'current_password' => 'wrong',
            'password' => 'the-new-password',
            'password_confirmation' => 'the-new-password',
        ])->assertSessionHasErrorsIn('updatePassword', 'current_password');

        $this->put('/user/password', [
            'current_password' => 'the-old-password',
            'password' => 'the-new-password',
            'password_confirmation' => 'the-new-password',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('the-new-password', $user->fresh()->password));
    }

    public function test_two_factor_login_can_be_turned_on_and_is_then_required(): void
    {
        $user = User::factory()->create(['password' => 'correct-password']);
        $google2fa = new Google2FA;

        // Turning it on asks for the password again first.
        $this->actingAs($user)->post('/user/two-factor-authentication')->assertRedirect('/user/confirm-password');
        $this->post('/user/confirm-password', ['password' => 'correct-password'])->assertSessionHasNoErrors();

        $this->post('/user/two-factor-authentication')->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertFalse($user->hasTwoFactorEnabled(), 'Not on until a code has been confirmed.');
        $this->get('/profile')->assertOk()->assertSee('<svg', false);

        $secret = decrypt($user->two_factor_secret);
        $this->post('/user/confirmed-two-factor-authentication', ['code' => '000000'])->assertSessionHasErrorsIn('confirmTwoFactorAuthentication', 'code');
        $this->post('/user/confirmed-two-factor-authentication', ['code' => $google2fa->getCurrentOtp($secret)])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
        $this->get('/profile')->assertOk()->assertSee($user->fresh()->recoveryCodes()[0]);

        // Logging in now stops at the code page.
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'correct-password'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
        $this->get('/two-factor-challenge')->assertOk();

        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors();
        $this->assertGuest();

        // A recovery code works, once.
        $recoveryCode = $user->fresh()->recoveryCodes()[0];
        $this->post('/login', ['email' => $user->email, 'password' => 'correct-password']);
        $this->post('/two-factor-challenge', ['recovery_code' => $recoveryCode])->assertRedirect('/orgs');
        $this->assertAuthenticatedAs($user);
        $this->assertNotContains($recoveryCode, $user->fresh()->recoveryCodes());
    }

    public function test_the_two_factor_secret_is_never_exposed(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['two_factor_secret' => encrypt('SECRET'), 'two_factor_recovery_codes' => encrypt('[]')])->save();

        $this->assertArrayNotHasKey('two_factor_secret', $user->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $user->toArray());
    }

    public function test_signing_out_other_devices_needs_the_password(): void
    {
        $user = User::factory()->create(['password' => 'correct-password']);

        $this->actingAs($user)->delete('/profile/sessions', ['password' => 'wrong'])
            ->assertSessionHasErrorsIn('logoutOtherSessions', 'password');

        $this->delete('/profile/sessions', ['password' => 'correct-password'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');
    }

    public function test_the_time_of_the_last_login_is_recorded(): void
    {
        $user = User::factory()->create(['password' => 'correct-password']);
        $this->assertNull($user->last_login_at);

        $this->post('/login', ['email' => $user->email, 'password' => 'correct-password']);

        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_the_language_chosen_while_signed_in_is_saved_on_the_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/locale', ['locale' => 'am']);
        $this->assertSame('am', $user->fresh()->locale);

        // A fresh browser, with nothing in its session, still gets that language.
        $this->flushSession();
        $this->actingAs($user->fresh())->get('/profile')->assertSee('የእርስዎ መለያ');
    }

    public function test_account_emails_can_be_sent_even_when_no_sender_address_is_configured(): void
    {
        $config = require base_path('config/mail.php');

        $this->assertNotEmpty($config['from']['address']);
        $this->assertStringContainsString('@', $config['from']['address']);

        // Really build and send the message (to the in-memory test mailbox).
        $this->register('real-mail@example.com');
        $this->assertAuthenticated();
    }

    public function test_guests_cannot_reach_account_pages(): void
    {
        $this->get('/profile')->assertRedirect('/login');
        $this->put('/user/profile-information', [])->assertRedirect('/login');
        $this->post('/user/two-factor-authentication')->assertRedirect('/login');
    }
}
