<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\TwoFactorService;
use App\Support\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    /** @return array{0: User, 1: array<int, string>} the account with 2FA on, and its plain recovery codes */
    private function withTwoFactor(?User $user = null): array
    {
        $user ??= $this->admin();
        $service = app(TwoFactorService::class);
        $secret = $service->beginSetup($user);
        $codes = $service->confirm($user, Totp::codeForStep($secret, Totp::currentStep()));

        return [$user->fresh(), $codes];
    }

    private function currentCode(User $user, int $stepOffset = 0): string
    {
        return Totp::codeForStep((string) $user->fresh()->two_factor_secret, Totp::currentStep() + $stepOffset);
    }

    private function signIn(User $user)
    {
        return $this->post(route('login'), ['login' => $user->email, 'password' => 'password']);
    }

    // ----- Setup -----

    public function test_setup_needs_a_valid_code_before_two_factor_turns_on(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.security.start'), ['password' => 'password'])->assertRedirect(route('admin.security.show'));

        $admin->refresh();
        $this->assertFalse($admin->hasTwoFactor(), 'A started setup is not active yet.');
        $this->assertNotEmpty($admin->two_factor_secret);

        $this->actingAs($admin)->post(route('admin.security.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($admin->fresh()->hasTwoFactor());

        $response = $this->actingAs($admin)->post(route('admin.security.confirm'), ['code' => $this->currentCode($admin)]);
        $response->assertRedirect(route('admin.security.show'));

        $this->assertTrue($admin->fresh()->hasTwoFactor());
        $this->assertCount(8, session('recovery_codes'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.2fa_enabled']);
    }

    public function test_the_secret_and_recovery_codes_are_stored_encrypted_and_hashed(): void
    {
        [$admin, $codes] = $this->withTwoFactor();
        $row = DB::table('users')->where('id', $admin->id)->first();

        $this->assertNotSame($admin->two_factor_secret, $row->two_factor_secret);
        $this->assertStringNotContainsString($admin->two_factor_secret, (string) $row->two_factor_secret);
        $this->assertStringNotContainsString($codes[0], (string) $row->two_factor_recovery_codes);
        $this->assertCount(8, $admin->two_factor_recovery_codes);
        $this->assertTrue(password_verify($codes[0], $admin->two_factor_recovery_codes[0]));
    }

    public function test_the_secret_never_appears_in_the_audit_log(): void
    {
        [$admin, $codes] = $this->withTwoFactor();

        $dump = json_encode(ActivityLog::query()->get()->toArray());
        $this->assertStringNotContainsString($admin->two_factor_secret, $dump);
        $this->assertStringNotContainsString($codes[0], $dump);
    }

    public function test_setup_cannot_be_restarted_while_two_factor_is_on(): void
    {
        [$admin] = $this->withTwoFactor();

        $this->expectException(ValidationException::class);
        app(TwoFactorService::class)->beginSetup($admin);
    }

    // ----- Sign-in -----

    public function test_a_two_factor_account_is_not_signed_in_after_the_password_alone(): void
    {
        [$admin] = $this->withTwoFactor();

        $this->signIn($admin)->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_the_right_code_completes_the_sign_in_and_a_wrong_one_does_not(): void
    {
        [$admin] = $this->withTwoFactor();

        $this->signIn($admin);
        $this->post(route('two-factor.verify'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.2fa_failed']);

        $this->post(route('two-factor.verify'), ['code' => $this->currentCode($admin, 1)])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        [$admin] = $this->withTwoFactor();
        $code = $this->currentCode($admin, 1);

        $this->signIn($admin);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertRedirect(route('admin.dashboard'));

        $this->post(route('logout'));
        $this->assertGuest();

        $this->signIn($admin);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();

        // The code of the step before the used one is refused as well.
        $this->post(route('two-factor.verify'), ['code' => $this->currentCode($admin)])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_challenge_cannot_be_reached_without_a_correct_password_first(): void
    {
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
        $this->post(route('two-factor.verify'), ['code' => '123456'])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_the_challenge_expires(): void
    {
        [$admin] = $this->withTwoFactor();
        $this->signIn($admin);

        $this->travel(11)->minutes();

        $this->post(route('two-factor.verify'), ['code' => $this->currentCode($admin, 1)])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_five_wrong_codes_lock_the_account_even_for_the_right_code(): void
    {
        [$admin] = $this->withTwoFactor();

        for ($i = 0; $i < 5; $i++) {
            $this->signIn($admin);
            $this->post(route('two-factor.verify'), ['code' => '111111'])->assertSessionHasErrors('code');
        }

        $this->signIn($admin);
        $this->post(route('two-factor.verify'), ['code' => $this->currentCode($admin, 1)])
            ->assertRedirect(route('login'))->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_an_inactive_account_cannot_finish_the_challenge(): void
    {
        [$admin] = $this->withTwoFactor();
        $this->signIn($admin);
        $admin->forceFill(['is_active' => false])->save();

        $this->post(route('two-factor.verify'), ['code' => $this->currentCode($admin, 1)])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_wrong_password_never_reaches_the_challenge(): void
    {
        [$admin] = $this->withTwoFactor();

        $this->post(route('login'), ['login' => $admin->email, 'password' => 'not-the-password'])->assertSessionHasErrors('login');
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    // ----- Recovery codes -----

    public function test_a_recovery_code_signs_in_once_and_is_then_gone(): void
    {
        [$admin, $codes] = $this->withTwoFactor();

        $this->signIn($admin);
        $this->post(route('two-factor.verify'), ['code' => strtoupper(str_replace('-', ' ', $codes[0]))])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
        $this->assertCount(7, $admin->fresh()->two_factor_recovery_codes);
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.2fa_recovery_used']);

        $this->post(route('logout'));
        $this->signIn($admin);
        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('two-factor.verify'), ['code' => $codes[1]])->assertRedirect(route('admin.dashboard'));
        $this->assertCount(6, $admin->fresh()->two_factor_recovery_codes);
    }

    public function test_new_recovery_codes_need_the_password_and_replace_the_old_ones(): void
    {
        [$admin, $codes] = $this->withTwoFactor();

        $this->actingAs($admin)->post(route('admin.security.recovery-codes'), ['password' => 'wrong'])->assertSessionHasErrors('password');

        $this->actingAs($admin)->post(route('admin.security.recovery-codes'), ['password' => 'password'])->assertRedirect(route('admin.security.show'));
        $new = session('recovery_codes');
        $this->assertCount(8, $new);

        $service = app(TwoFactorService::class);
        $this->assertFalse($service->verifyLogin($admin->fresh(), $codes[0]), 'An old recovery code stops working.');
        $this->assertTrue($service->verifyLogin($admin->fresh(), $new[0]));
    }

    // ----- Turning off, reset -----

    public function test_turning_off_needs_the_password_and_a_code(): void
    {
        [$admin] = $this->withTwoFactor();

        $this->actingAs($admin)->delete(route('admin.security.disable'), ['password' => 'wrong', 'code' => $this->currentCode($admin, 1)])
            ->assertSessionHasErrors('password');
        $this->actingAs($admin)->delete(route('admin.security.disable'), ['password' => 'password', 'code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertTrue($admin->fresh()->hasTwoFactor());

        $this->actingAs($admin)->delete(route('admin.security.disable'), ['password' => 'password', 'code' => $this->currentCode($admin, 1)])
            ->assertRedirect(route('admin.security.show'));

        $fresh = $admin->fresh();
        $this->assertFalse($fresh->hasTwoFactor());
        $this->assertNull($fresh->two_factor_secret);
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.2fa_disabled']);
    }

    public function test_when_two_factor_is_required_it_cannot_be_turned_off(): void
    {
        [$admin] = $this->withTwoFactor();
        config(['buyingcore.two_factor.required' => true]);

        $this->actingAs($admin)->delete(route('admin.security.disable'), ['password' => 'password', 'code' => $this->currentCode($admin, 1)])
            ->assertSessionHasErrors('code');
        $this->assertTrue($admin->fresh()->hasTwoFactor());
    }

    public function test_the_owner_can_reset_a_staff_members_two_factor_and_it_is_audited(): void
    {
        $owner = $this->owner();
        [$staff] = $this->withTwoFactor($this->staff(['orders']));

        $this->actingAs($owner)->post(route('admin.staff.reset-two-factor', $staff))->assertRedirect();

        $fresh = $staff->fresh();
        $this->assertFalse($fresh->hasTwoFactor());
        $this->assertNull($fresh->two_factor_secret);
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.2fa_reset', 'user_id' => $owner->id]);

        // Plain password sign-in works again (until they set it up again).
        $this->post(route('logout'));
        $this->signIn($staff)->assertRedirect();
        $this->assertAuthenticatedAs($staff);
    }

    public function test_only_the_owner_can_reset_two_factor_and_never_their_own_or_another_owner(): void
    {
        [$staff] = $this->withTwoFactor($this->staff(['orders']));
        [$admin] = $this->withTwoFactor();
        $owner = $this->owner();

        $this->actingAs($admin)->post(route('admin.staff.reset-two-factor', $staff))->assertForbidden();
        $this->actingAs($staff)->post(route('admin.staff.reset-two-factor', $staff))->assertForbidden();
        $this->assertTrue($staff->fresh()->hasTwoFactor());

        $this->actingAs($owner)->post(route('admin.staff.reset-two-factor', $owner))->assertForbidden();
    }

    // ----- Required mode -----

    public function test_when_required_staff_without_two_factor_can_only_reach_the_security_page(): void
    {
        config(['buyingcore.two_factor.required' => true]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertRedirect(route('admin.security.show'));
        $this->actingAs($admin)->get(route('admin.orders.index'))->assertRedirect(route('admin.security.show'));
        $this->actingAs($admin)->get(route('admin.security.show'))->assertOk()->assertSee('Set up two-factor sign-in');
        $this->actingAs($admin)->post(route('logout'))->assertRedirect();
    }

    public function test_when_required_json_requests_get_a_403_instead_of_a_redirect(): void
    {
        config(['buyingcore.two_factor.required' => true]);

        $this->actingAs($this->admin())->getJson(route('admin.orders.index'))->assertForbidden();
    }

    public function test_once_set_up_the_required_account_works_normally(): void
    {
        config(['buyingcore.two_factor.required' => true]);
        [$admin] = $this->withTwoFactor();

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
    }

    public function test_customers_are_never_asked_for_two_factor(): void
    {
        config(['buyingcore.two_factor.required' => true]);
        $customer = $this->customer();

        $this->actingAs($customer)->get(route('customer.dashboard'))->assertOk();
        $this->actingAs($customer)->get(route('admin.security.show'))->assertForbidden();
    }

    public function test_when_not_required_nothing_changes_for_accounts_without_two_factor(): void
    {
        config(['buyingcore.two_factor.required' => false]);

        $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk();
    }

    public function test_the_security_page_shows_the_setup_key_and_never_the_secret_after_setup(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.security.start'), ['password' => 'password']);
        $secret = (string) $admin->fresh()->two_factor_secret;

        $this->actingAs($admin)->get(route('admin.security.show'))->assertOk()
            ->assertSee(trim(chunk_split($secret, 4, ' ')), false);

        $this->actingAs($admin)->post(route('admin.security.confirm'), ['code' => $this->currentCode($admin)]);
        $this->actingAs($admin)->get(route('admin.security.show'))->assertOk()->assertDontSee($secret)
            ->assertDontSee(trim(chunk_split($secret, 4, ' ')), false);
    }

    public function test_a_password_reset_does_not_bypass_two_factor(): void
    {
        [$admin] = $this->withTwoFactor();
        $admin->forceFill(['password' => 'A-New-Strong-Passw0rd'])->save();

        $this->post(route('login'), ['login' => $admin->email, 'password' => 'A-New-Strong-Passw0rd'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
    }
}
