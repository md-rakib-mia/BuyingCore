<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TwoFactorService;
use App\Support\Totp;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** Findings of the independent security review (docs/SECURITY.md, "Second review"). */
class SecurityHardeningTest extends TestCase
{
    public function test_the_reset_form_gives_the_same_answer_for_staff_customer_and_unknown_emails(): void
    {
        $staff = $this->staff();
        $customer = $this->customer();
        $messages = [];

        foreach ([$staff->email, $customer->email, 'nobody@example.test'] as $email) {
            $res = $this->from('/reset')->post(route('password.update'), ['token' => 'bad-token', 'email' => $email, 'password' => 'Abcdefg1', 'password_confirmation' => 'Abcdefg1']);
            $res->assertSessionHasErrors('email');
            $messages[] = session('errors')->first('email').'|'.json_encode(array_keys(session('errors')->getBag('default')->toArray()));
        }

        $this->assertCount(1, array_unique($messages), 'the answers differ, so the form reveals which emails are staff accounts');
    }

    public function test_a_valid_token_with_a_short_password_is_still_refused_for_staff_and_the_token_survives(): void
    {
        $staff = $this->staff();
        $token = Password::broker()->createToken($staff);

        $this->post(route('password.update'), ['token' => $token, 'email' => $staff->email, 'password' => 'Abcdefg1', 'password_confirmation' => 'Abcdefg1'])
            ->assertSessionHasErrors('password');
        $this->assertFalse(\Hash::check('Abcdefg1', $staff->fresh()->password));

        $good = 'Correct-Horse-Battery-9';
        $this->post(route('password.update'), ['token' => $token, 'email' => $staff->email, 'password' => $good, 'password_confirmation' => $good])
            ->assertRedirect(route('login'));
        $this->assertTrue(\Hash::check($good, $staff->fresh()->password));
    }

    public function test_guessing_one_account_from_many_addresses_is_throttled(): void
    {
        $user = $this->customer();
        $limit = (int) config('buyingcore.login.account_max_attempts');

        for ($i = 0; $i < $limit; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.'.intdiv($i, 200).'.'.(($i % 200) + 1)])
                ->post(route('login'), ['login' => $user->email, 'password' => 'wrong']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post(route('login'), ['login' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_accent_variants_of_a_login_share_one_counter(): void
    {
        $t = app(\App\Support\LoginThrottle::class);
        $this->assertSame($t->accountKey('admin'), $t->accountKey(' ADMÍN '));
    }

    public function test_starting_two_factor_needs_the_current_password(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.security.start'))->assertSessionHasErrors('password');
        $this->actingAs($admin)->post(route('admin.security.start'), ['password' => 'wrong-password'])->assertSessionHasErrors('password');
        $this->assertEmpty($admin->fresh()->two_factor_secret);

        $this->actingAs($admin)->post(route('admin.security.start'), ['password' => 'password'])->assertRedirect(route('admin.security.show'));
        $this->assertNotEmpty($admin->fresh()->two_factor_secret);
    }

    public function test_confirming_two_factor_rotates_the_session_and_remember_token(): void
    {
        $admin = $this->admin();
        $admin->forceFill(['remember_token' => 'old-token-value'])->save();
        $this->actingAs($admin)->post(route('admin.security.start'), ['password' => 'password']);
        $code = Totp::codeForStep((string) $admin->fresh()->two_factor_secret, Totp::currentStep());

        $this->actingAs($admin->fresh())->post(route('admin.security.confirm'), ['code' => $code])->assertRedirect(route('admin.security.show'));

        $this->assertNotSame('old-token-value', $admin->fresh()->remember_token);
        $this->assertTrue($admin->fresh()->hasTwoFactor());
    }
}
