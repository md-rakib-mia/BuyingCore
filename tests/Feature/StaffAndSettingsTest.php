<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Owner-only staff management, forced password change for new accounts, and company settings.
 */
class StaffAndSettingsTest extends TestCase
{
    private function staffPayload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'New Merchandiser',
            'email' => 'merch@example.com',
            'username' => 'merch.one',
            'phone' => '01812345678',
            'role' => 'staff',
            'permissions' => ['orders', 'production'],
            'password' => 'Temp-Passw0rd-Strong',
            'password_confirmation' => 'Temp-Passw0rd-Strong',
        ], $overrides);
    }

    // ----- Creating accounts -----

    public function test_the_owner_creates_staff_who_must_change_the_temporary_password(): void
    {
        $this->actingAs($this->owner())
            ->post(route('admin.staff.store'), $this->staffPayload())
            ->assertSessionHasNoErrors();

        $staff = User::query()->where('email', 'merch@example.com')->firstOrFail();

        $this->assertSame('staff', $staff->role);
        $this->assertTrue($staff->must_change_password);
        $this->assertTrue($staff->is_active);
        $this->assertNotNull($staff->email_verified_at);
        $this->assertTrue(Hash::check('Temp-Passw0rd-Strong', $staff->password));
        $this->assertEqualsCanonicalizing(['orders', 'production'], $staff->permissions()->pluck('permission')->all());
        $this->assertDatabaseHas('activity_logs', ['action' => 'staff.created']);
    }

    public function test_the_first_login_is_redirected_to_the_password_change_page(): void
    {
        $this->actingAs($this->owner())->post(route('admin.staff.store'), $this->staffPayload());
        auth()->logout();

        $this->post(route('login'), ['login' => 'merch@example.com', 'password' => 'Temp-Passw0rd-Strong']);

        $this->get(route('admin.dashboard'))->assertRedirect(route('password.force'));
    }

    public function test_only_the_owner_can_create_staff(): void
    {
        foreach ([$this->admin(), $this->staff(['orders']), $this->customer()] as $user) {
            $this->actingAs($user)->post(route('admin.staff.store'), $this->staffPayload())->assertForbidden();
        }

        $this->assertDatabaseMissing('users', ['email' => 'merch@example.com']);
    }

    public function test_a_privileged_temporary_password_must_be_strong(): void
    {
        $this->actingAs($this->owner());

        foreach (['short1A', 'alllowercase1234', 'ALLUPPERCASE1234', 'NoDigitsHereAtAll', 'Short1Aa'] as $weak) {
            $this->post(route('admin.staff.store'), $this->staffPayload(['password' => $weak, 'password_confirmation' => $weak]))
                ->assertSessionHasErrors('password');
        }

        $this->post(route('admin.staff.store'), $this->staffPayload(['password_confirmation' => 'different']))
            ->assertSessionHasErrors('password');
    }

    public function test_email_and_username_must_be_unique(): void
    {
        $this->customer(['email' => 'taken@example.com', 'username' => 'taken.user']);
        $this->actingAs($this->owner());

        $this->post(route('admin.staff.store'), $this->staffPayload(['email' => 'taken@example.com']))->assertSessionHasErrors('email');
        $this->post(route('admin.staff.store'), $this->staffPayload(['username' => 'taken.user']))->assertSessionHasErrors('username');
    }

    public function test_the_form_cannot_create_an_owner_or_a_customer_or_grant_owner_only_permissions(): void
    {
        $this->actingAs($this->owner());

        $this->post(route('admin.staff.store'), $this->staffPayload(['role' => 'owner_admin']))->assertSessionHasErrors('role');
        $this->post(route('admin.staff.store'), $this->staffPayload(['role' => 'customer']))->assertSessionHasErrors('role');
        $this->post(route('admin.staff.store'), $this->staffPayload(['permissions' => ['settings']]))->assertSessionHasErrors('permissions.0');
        $this->post(route('admin.staff.store'), $this->staffPayload(['permissions' => ['staff']]))->assertSessionHasErrors('permissions.0');

        $this->assertSame(1, User::query()->where('role', User::ROLE_OWNER_ADMIN)->count());
    }

    // ----- Permissions, activation, reset -----

    public function test_the_owner_can_change_a_staff_members_permissions_and_it_is_audited(): void
    {
        $owner = $this->owner();
        $staff = $this->staff(['orders']);

        $this->actingAs($owner)
            ->put(route('admin.staff.permissions', $staff), ['permissions' => ['invoices', 'payments']])
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(['invoices', 'payments'], $staff->fresh()->permissions()->pluck('permission')->all());

        $log = ActivityLog::query()->where('action', 'staff.permissions_changed')->firstOrFail();
        $this->assertStringContainsString('invoices', json_encode($log->metadata));
    }

    public function test_a_deactivated_staff_member_is_locked_out_immediately(): void
    {
        $owner = $this->owner();
        $staff = $this->staff(['orders']);

        $this->actingAs($owner)->post(route('admin.staff.toggle', $staff))->assertSessionHasNoErrors();
        $this->assertFalse($staff->fresh()->is_active);

        auth()->logout();
        $this->actingAs($staff->fresh())->get(route('admin.orders.index'))->assertRedirect(route('login'));
    }

    public function test_resetting_a_password_forces_a_change_and_never_logs_the_password(): void
    {
        $staff = $this->staff(['orders']);
        $new = 'Reset-Passw0rd-Strong';

        $this->actingAs($this->owner())
            ->post(route('admin.staff.reset-password', $staff), ['password' => $new, 'password_confirmation' => $new])
            ->assertSessionHasNoErrors();

        $fresh = $staff->fresh();
        $this->assertTrue(Hash::check($new, $fresh->password));
        $this->assertTrue($fresh->must_change_password);

        foreach (ActivityLog::query()->get() as $log) {
            $this->assertStringNotContainsString($new, json_encode($log->toArray()));
        }
    }

    public function test_a_password_reset_ends_the_sessions_of_the_account(): void
    {
        $staff = $this->staff(['orders']);

        // The staff member signs in on a "second device" and sees the page.
        $this->post(route('login'), ['login' => $staff->email, 'password' => 'password']);
        $this->get(route('admin.orders.index'))->assertOk();

        $new = 'Reset-Passw0rd-Strong';
        $staff->forceFill(['password' => $new])->save();

        // Drop the in-memory user so the next request re-reads the account, as a real new request would.
        $this->app['auth']->forgetGuards();

        // Their old session is no longer valid: AuthenticateSession compares the stored password hash.
        $this->get(route('admin.orders.index'))->assertRedirect(route('login'));
    }

    public function test_customer_accounts_cannot_be_managed_through_the_staff_screens(): void
    {
        $customer = $this->customer();
        $this->actingAs($this->owner());

        $this->get(route('admin.staff.show', $customer))->assertNotFound();

        // 403 or 404 are both fine: what matters is that nothing changed.
        $this->assertContains($this->post(route('admin.staff.toggle', $customer))->status(), [403, 404]);
        $this->assertContains($this->put(route('admin.staff.permissions', $customer), ['permissions' => ['orders']])->status(), [403, 404]);

        $this->assertTrue($customer->fresh()->is_active);
        $this->assertSame(0, $customer->permissions()->count());
    }

    // ----- Customers -----

    public function test_staff_can_deactivate_a_customer_only_with_the_customers_permission(): void
    {
        $customer = $this->customer();

        $this->actingAs($this->staff(['orders']))->post(route('admin.customers.toggle', $customer))->assertForbidden();
        $this->assertTrue($customer->fresh()->is_active);

        $this->actingAs($this->staff(['customers']))->post(route('admin.customers.toggle', $customer));
        $this->assertFalse($customer->fresh()->is_active);
    }

    public function test_the_customer_detail_page_hides_nothing_it_should_show_but_never_shows_the_password_hash(): void
    {
        $customer = $this->customer();

        $html = $this->actingAs($this->staff(['customers']))->get(route('admin.customers.show', $customer))->assertOk()->getContent();

        $this->assertStringContainsString($customer->name, $html);
        $this->assertStringNotContainsString($customer->password, $html);
    }

    // ----- Settings -----

    private function settingsPayload(array $overrides = []): array
    {
        return array_replace([
            'company_name' => 'BuyingCore Ltd',
            'company_address' => 'Uttara, Dhaka',
            'company_phone' => '01711111111',
            'company_email' => 'info@example.com',
            'invoice_footer' => 'Thank you.',
            'default_moq' => '150',
            'invoice_due_days' => '30',
        ], $overrides);
    }

    public function test_the_owner_can_change_settings_and_the_moq_rule_follows(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->put(route('admin.settings.update'), $this->settingsPayload())->assertSessionHasNoErrors();

        $this->assertSame('BuyingCore Ltd', Setting::get('company_name'));
        $this->assertSame(150, Setting::moq());

        // A 120-piece order now fails with the new number in the message.
        $customer = $this->customer();
        $product = $this->product();
        $this->actingAs($customer)
            ->post(route('customer.orders.store'), $this->orderPayload($product, 120))
            ->assertSessionHasErrors();

        $this->assertDatabaseHas('activity_logs', ['action' => 'settings.updated']);
    }

    public function test_settings_are_validated(): void
    {
        $this->actingAs($this->owner());

        $this->put(route('admin.settings.update'), $this->settingsPayload(['default_moq' => '0']))->assertSessionHasErrors('default_moq');
        $this->put(route('admin.settings.update'), $this->settingsPayload(['default_moq' => 'abc']))->assertSessionHasErrors('default_moq');
        $this->put(route('admin.settings.update'), $this->settingsPayload(['company_name' => '']))->assertSessionHasErrors('company_name');
        $this->put(route('admin.settings.update'), $this->settingsPayload(['company_email' => 'not-an-email']))->assertSessionHasErrors('company_email');
        $this->put(route('admin.settings.update'), $this->settingsPayload(['invoice_due_days' => '-1']))->assertSessionHasErrors('invoice_due_days');
    }

    public function test_only_the_owner_can_write_settings(): void
    {
        foreach ([$this->admin(), $this->staff(['orders', 'reports']), $this->customer()] as $user) {
            $this->actingAs($user)->put(route('admin.settings.update'), $this->settingsPayload())->assertForbidden();
        }

        $this->assertSame('BuyingCore', Setting::get('company_name'));
    }

    public function test_the_audit_log_needs_its_own_permission(): void
    {
        $this->actingAs($this->staff(['orders']))->get(route('admin.audit.index'))->assertForbidden();
        $this->actingAs($this->staff(['audit_logs']))->get(route('admin.audit.index'))->assertOk();
    }
}
