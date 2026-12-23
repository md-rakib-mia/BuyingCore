<?php

namespace Tests\Feature;

use App\Models\OtpCode;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private function registrationData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Rahim Uddin',
            'email' => 'rahim@example.com',
            'username' => 'rahim_u',
            'phone' => '01712345678',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'terms' => '1',
        ], $overrides);
    }

    public function test_registration_creates_an_unverified_active_customer_and_sends_an_otp(): void
    {
        Mail::fake();

        $this->post(route('register'), $this->registrationData())
            ->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'rahim@example.com')->firstOrFail();

        $this->assertSame(User::ROLE_CUSTOMER, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertNull($user->email_verified_at);
        $this->assertGuest();
        Mail::assertSent(\App\Mail\OtpMail::class, fn ($mail) => $mail->hasTo('rahim@example.com'));
    }

    public function test_registration_cannot_choose_a_role_or_skip_verification(): void
    {
        Mail::fake();

        $this->post(route('register'), $this->registrationData([
            'role' => User::ROLE_OWNER_ADMIN,
            'is_active' => 1,
            'email_verified_at' => now()->toDateTimeString(),
        ]));

        $user = User::where('email', 'rahim@example.com')->firstOrFail();

        $this->assertSame(User::ROLE_CUSTOMER, $user->role);
        $this->assertNull($user->email_verified_at);
    }

    public function test_registration_requires_terms_valid_phone_and_unique_email(): void
    {
        $this->customer(['email' => 'taken@example.com']);

        $this->post(route('register'), $this->registrationData(['terms' => null, 'phone' => '12345', 'email' => 'taken@example.com']))
            ->assertSessionHasErrors(['terms', 'phone', 'email']);
    }

    public function test_phone_is_stored_encrypted_and_found_through_the_blind_index(): void
    {
        $user = $this->customer(['phone' => '01712345678']);

        $raw = DB::table('users')->where('id', $user->id)->first();

        $this->assertStringNotContainsString('1712345678', (string) $raw->phone);
        $this->assertNotNull($raw->phone_index);
        $this->assertSame($user->id, User::wherePhone('+8801712345678')->first()?->id);
        $this->assertSame($user->id, User::wherePhone('01712345678')->first()?->id);
    }

    public function test_correct_code_verifies_the_email_and_signs_the_customer_in(): void
    {
        $user = $this->customer(['email_verified_at' => null]);
        $code = app(OtpService::class)->issue($user);

        $this->withSession(['otp.pending' => ['user_id' => $user->id, 'purpose' => OtpService::PURPOSE_EMAIL]])
            ->post(route('verification.verify'), ['code' => $code])
            ->assertRedirect(route('customer.dashboard'));

        $this->assertAuthenticatedAs($user->fresh());
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_wrong_code_is_rejected_and_the_user_stays_unverified(): void
    {
        $user = $this->customer(['email_verified_at' => null]);
        app(OtpService::class)->issue($user);

        $this->withSession(['otp.pending' => ['user_id' => $user->id, 'purpose' => OtpService::PURPOSE_EMAIL]])
            ->post(route('verification.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_otp_is_locked_after_the_maximum_number_of_wrong_attempts(): void
    {
        $user = $this->customer(['email_verified_at' => null]);
        $code = app(OtpService::class)->issue($user);
        $wrong = $code === '111111' ? '222222' : '111111';
        $session = ['otp.pending' => ['user_id' => $user->id, 'purpose' => OtpService::PURPOSE_EMAIL]];

        for ($i = 0; $i < config('buyingcore.otp.max_attempts'); $i++) {
            $this->withSession($session)->post(route('verification.verify'), ['code' => $wrong]);
        }

        // Even the correct code no longer works once the code is locked.
        $this->withSession($session)->post(route('verification.verify'), ['code' => $code])
            ->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_expired_code_is_rejected(): void
    {
        $user = $this->customer(['email_verified_at' => null]);
        $code = app(OtpService::class)->issue($user);

        $this->travel(config('buyingcore.otp.expiry_minutes') + 1)->minutes();

        $this->withSession(['otp.pending' => ['user_id' => $user->id, 'purpose' => OtpService::PURPOSE_EMAIL]])
            ->post(route('verification.verify'), ['code' => $code])
            ->assertSessionHasErrors('code');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_codes_are_stored_hashed_never_as_plain_text(): void
    {
        $user = $this->customer(['email_verified_at' => null]);
        $code = app(OtpService::class)->issue($user);

        $stored = OtpCode::query()->where('user_id', $user->id)->latest('id')->firstOrFail();

        $this->assertStringNotContainsString($code, json_encode($stored->getAttributes()));
    }

    public function test_verify_endpoint_ignores_an_email_or_user_id_in_the_request(): void
    {
        $victim = $this->customer(['email_verified_at' => null]);
        $code = app(OtpService::class)->issue($victim);

        // No pending OTP in this visitor's session: posting the victim's email and code does nothing.
        $this->post(route('verification.verify'), ['code' => $code, 'email' => $victim->email, 'user_id' => $victim->id])
            ->assertRedirect(route('login'));

        $this->assertNull($victim->fresh()->email_verified_at);
        $this->assertGuest();
    }

    public function test_resend_without_a_pending_session_redirects_to_login(): void
    {
        $this->post(route('verification.resend'), ['email' => 'someone@example.com'])
            ->assertRedirect(route('login'));
    }

    public function test_verified_customer_can_sign_in_with_email_or_username(): void
    {
        $user = $this->customer(['email' => 'buyer@example.com', 'username' => 'buyer_one']);

        $this->post(route('login'), ['login' => 'buyer@example.com', 'password' => 'password'])
            ->assertRedirect(route('customer.dashboard'));
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();

        $this->post(route('login'), ['login' => 'buyer_one', 'password' => 'password'])
            ->assertRedirect(route('customer.dashboard'));
    }

    public function test_privileged_users_land_on_the_admin_dashboard(): void
    {
        $admin = $this->admin();

        $this->post(route('login'), ['login' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_wrong_password_gives_the_same_error_for_known_and_unknown_accounts(): void
    {
        $user = $this->customer();

        $this->post(route('login'), ['login' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('login');
        $knownMessage = session('errors')->first('login');

        $this->post(route('login'), ['login' => 'nobody@example.com', 'password' => 'wrong'])
            ->assertSessionHasErrors('login');
        $unknownMessage = session('errors')->first('login');

        $this->assertSame($knownMessage, $unknownMessage);
        $this->assertGuest();
    }

    public function test_deactivated_accounts_cannot_sign_in(): void
    {
        $user = $this->customer(['is_active' => false]);

        $this->post(route('login'), ['login' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_unverified_customer_is_sent_to_verification_instead_of_being_signed_in(): void
    {
        Mail::fake();
        $user = $this->customer(['email_verified_at' => null]);

        $this->post(route('login'), ['login' => $user->email, 'password' => 'password']);

        $this->assertGuest();
        $this->get(route('verification.notice'))->assertOk();
    }

    public function test_repeated_failures_are_throttled_but_a_later_window_works_again(): void
    {
        $user = $this->customer();

        for ($i = 0; $i < config('buyingcore.login.max_attempts'); $i++) {
            $this->post(route('login'), ['login' => $user->email, 'password' => 'wrong']);
        }

        // Locked out for this login + IP, even with the right password.
        $this->post(route('login'), ['login' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('login');
        $this->assertGuest();

        // The lock decays; it is never permanent.
        $this->travel(config('buyingcore.login.decay_seconds') + 5)->seconds();

        $this->post(route('login'), ['login' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('customer.dashboard'));
    }

    public function test_password_reset_response_is_identical_for_known_and_unknown_emails(): void
    {
        Notification::fake();
        $user = $this->customer();

        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('success');
        $knownMessage = session('success');

        $this->post(route('password.email'), ['email' => 'unknown@example.com'])->assertSessionHas('success');
        $unknownMessage = session('success');

        $this->assertSame($knownMessage, $unknownMessage);
        Notification::assertSentTo($user, ResetPassword::class);
        Notification::assertCount(1);
    }

    public function test_user_with_forced_password_change_is_redirected_until_it_is_changed(): void
    {
        $staff = User::factory()->staff(['orders'])->mustChangePassword()->create();

        $this->actingAs($staff)->get(route('admin.dashboard'))
            ->assertRedirect(route('password.force'));
        $this->actingAs($staff)->get(route('password.force'))->assertOk();
    }
}
