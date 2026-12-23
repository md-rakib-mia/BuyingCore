<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Role, permission and ownership boundaries. These are the tests that matter most for
 * "a customer must never read another customer's data by changing a URL".
 */
class AccessControlTest extends TestCase
{
    public function test_guests_are_sent_to_login_for_customer_and_admin_areas(): void
    {
        $this->get(route('customer.dashboard'))->assertRedirect(route('login'));
        $this->get(route('customer.orders.index'))->assertRedirect(route('login'));
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('admin.orders.index'))->assertRedirect(route('login'));
    }

    public function test_guests_cannot_use_the_assistant_endpoints(): void
    {
        $this->postJson(route('assistant.ask'), ['message' => 'hello'])->assertUnauthorized();
        $this->getJson(route('assistant.latest'))->assertUnauthorized();
    }

    public function test_customers_cannot_open_any_admin_page(): void
    {
        $customer = $this->customer();
        $order = $this->placeOrder($customer);

        foreach ([
            route('admin.dashboard'),
            route('admin.orders.index'),
            route('admin.orders.show', $order),
            route('admin.customers.index'),
            route('admin.reports.index'),
            route('admin.audit.index'),
            route('admin.settings.edit'),
            route('admin.staff.index'),
        ] as $url) {
            $this->actingAs($customer)->get($url)->assertForbidden();
        }
    }

    public function test_privileged_users_cannot_open_customer_pages(): void
    {
        $this->actingAs($this->admin())->get(route('customer.dashboard'))->assertForbidden();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function moduleRoutes(): array
    {
        return [
            'orders' => ['orders', 'admin.orders.index'],
            'production' => ['production', 'admin.production.index'],
            'deliveries' => ['deliveries', 'admin.deliveries.index'],
            'invoices' => ['invoices', 'admin.invoices.index'],
            'customers' => ['customers', 'admin.customers.index'],
            'products' => ['products', 'admin.products.index'],
            'messages' => ['messages', 'admin.messages.index'],
            'reports' => ['reports', 'admin.reports.index'],
            'audit_logs' => ['audit_logs', 'admin.audit.index'],
            'suppliers' => ['suppliers', 'admin.suppliers.index'],
            'qc' => ['qc', 'admin.qc.index'],
            'accounts' => ['accounts', 'admin.accounts.index'],
            'merchandising' => ['merchandising', 'admin.enquiries.index'],
            'commercial' => ['commercial', 'admin.lc.index'],
        ];
    }

    #[DataProvider('moduleRoutes')]
    public function test_staff_see_only_the_modules_they_were_granted(string $permission, string $routeName): void
    {
        $withAccess = $this->staff([$permission]);
        $without = $this->staff([]);

        $this->actingAs($withAccess)->get(route($routeName))->assertOk();
        $this->actingAs($without)->get(route($routeName))->assertForbidden();
    }

    public function test_admins_get_every_module_except_settings_and_staff_management(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.orders.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.reports.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.settings.edit'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.staff.index'))->assertForbidden();
    }

    public function test_only_the_owner_admin_reaches_settings_and_staff_management(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->get(route('admin.settings.edit'))->assertOk();
        $this->actingAs($owner)->get(route('admin.staff.index'))->assertOk();
    }

    public function test_staff_can_never_be_granted_owner_only_permissions(): void
    {
        $staff = $this->staff(['settings', 'staff']);

        $this->assertFalse($staff->hasPermission('settings'));
        $this->assertFalse($staff->hasPermission('staff'));
        $this->actingAs($staff)->get(route('admin.settings.edit'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.staff.index'))->assertForbidden();
    }

    public function test_a_customer_cannot_view_another_customers_order_by_changing_the_url(): void
    {
        $mine = $this->customer();
        $theirs = $this->customer();
        $theirOrder = $this->placeOrder($theirs);

        $this->actingAs($mine)->get(route('customer.orders.show', $theirOrder->order_number))->assertNotFound();
        $this->actingAs($mine)->get(route('customer.orders.slip', $theirOrder->order_number))->assertNotFound();
        $this->actingAs($mine)->get(route('customer.orders.slip.pdf', $theirOrder->order_number))->assertNotFound();
        $this->actingAs($mine)->post(route('customer.orders.cancel', $theirOrder->order_number), ['reason' => 'not mine'])->assertNotFound();

        $this->assertSame(Order::STATUS_PLACED, $theirOrder->fresh()->status);
    }

    public function test_a_customer_cannot_view_another_customers_invoice(): void
    {
        $mine = $this->customer();
        $theirOrder = $this->placeOrder($this->customer());
        $invoice = Invoice::factory()->issued()->create(['order_id' => $theirOrder->id]);

        $this->actingAs($mine)->get(route('customer.invoices.show', $invoice->invoice_number))->assertNotFound();
        $this->actingAs($mine)->get(route('customer.invoices.pdf', $invoice->invoice_number))->assertNotFound();
    }

    public function test_a_customer_never_sees_their_own_draft_invoice(): void
    {
        $customer = $this->customer();
        $order = $this->placeOrder($customer);
        $draft = Invoice::factory()->create(['order_id' => $order->id]);

        $this->actingAs($customer)->get(route('customer.invoices.show', $draft->invoice_number))->assertNotFound();
        $this->actingAs($customer)->get(route('customer.invoices.index'))
            ->assertOk()
            ->assertDontSee($draft->invoice_number);
    }

    public function test_a_customer_can_open_their_own_issued_invoice(): void
    {
        $customer = $this->customer();
        $order = $this->placeOrder($customer);
        $invoice = Invoice::factory()->issued('5000.00')->create(['order_id' => $order->id]);

        $this->actingAs($customer)->get(route('customer.invoices.show', $invoice->invoice_number))
            ->assertOk()
            ->assertSee($invoice->invoice_number);
    }

    public function test_the_order_list_only_contains_the_customers_own_orders(): void
    {
        $mine = $this->customer();
        $myOrder = $this->placeOrder($mine);
        $otherOrder = $this->placeOrder($this->customer());

        $this->actingAs($mine)->get(route('customer.orders.index'))
            ->assertOk()
            ->assertSee($myOrder->order_number)
            ->assertDontSee($otherOrder->order_number);
    }

    public function test_deactivated_users_are_signed_out_on_their_next_request(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer)->get(route('customer.dashboard'))->assertOk();

        $customer->forceFill(['is_active' => false])->save();

        $this->actingAs($customer)->get(route('customer.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_unverified_customers_cannot_use_the_account_area(): void
    {
        $customer = $this->customer(['email_verified_at' => null]);

        $this->actingAs($customer)->get(route('customer.dashboard'))->assertRedirect(route('login'));
    }

    public function test_the_owner_cannot_deactivate_themselves_but_can_deactivate_an_admin(): void
    {
        $owner = $this->owner();
        $admin = $this->admin();

        $this->actingAs($owner)->post(route('admin.staff.toggle', $owner))->assertForbidden();
        $this->actingAs($owner)->post(route('admin.staff.toggle', $admin))->assertRedirect();
        $this->assertFalse($admin->fresh()->is_active);
    }

    public function test_staff_management_screens_cannot_target_customers(): void
    {
        $owner = $this->owner();
        $customer = $this->customer();

        $this->actingAs($owner)->get(route('admin.staff.show', $customer))->assertNotFound();
    }

    public function test_profile_update_cannot_change_role_or_active_flag(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer)->put(route('customer.profile.update'), [
            'name' => 'New Name',
            'phone' => '01712345678',
            'role' => User::ROLE_OWNER_ADMIN,
            'is_active' => 1,
        ]);

        $this->assertSame(User::ROLE_CUSTOMER, $customer->fresh()->role);
    }

    public function test_the_customer_cannot_read_another_customers_notifications(): void
    {
        $a = $this->customer();
        $b = $this->customer();
        $this->actingAs($b)->post(route('customer.orders.store'), $this->orderPayload($this->product()));

        $notification = $b->notifications()->first();

        $this->assertNotNull($notification, 'Placing an order should store a database notification for the customer.');

        $this->actingAs($a)->post(route('customer.notifications.read', $notification->id))->assertNotFound();
        $this->assertNull($notification->fresh()->read_at);
    }
}
