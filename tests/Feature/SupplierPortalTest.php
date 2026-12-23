<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseService;
use App\Services\SupplierPortalService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SupplierPortalTest extends TestCase
{
    private function login(?Supplier $s = null, string $n = '1'): User
    {
        $s ??= Supplier::factory()->create();

        return app(SupplierPortalService::class)->createLogin($s, [
            'name' => 'Sup User '.$n, 'email' => "sup{$n}@example.test", 'username' => "sup{$n}", 'password' => 'Temp-Password-123',
        ], $this->admin())->forceFill(['must_change_password' => false]);
    }

    private function po(Supplier $s, bool $place = true, string $notes = 'INTERNAL-NOTE-XYZ'): PurchaseOrder
    {
        $svc = app(PurchaseService::class);
        $po = $svc->createDraft([
            'supplier_id' => $s->id, 'order_date' => today()->toDateString(), 'notes' => $notes,
            'items' => [['description' => 'Cotton fabric', 'unit' => 'kg', 'quantity' => '100', 'unit_cost' => '12.50']],
        ], $this->admin());

        return $place ? $svc->markOrdered($po, $this->admin()) : $po;
    }

    private function bad(callable $fn, string $key): void
    {
        try {
            $fn();
            $this->fail("Expected {$key}");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_login_is_created_with_the_supplier_role_and_must_change_password(): void
    {
        $s = Supplier::factory()->create();
        $u = app(SupplierPortalService::class)->createLogin($s, ['name' => 'A', 'email' => 'a@example.test', 'username' => 'a-user', 'password' => 'Temp-Password-123'], $this->admin());

        $this->assertSame(User::ROLE_SUPPLIER, $u->role);
        $this->assertSame($s->id, $u->supplier_id);
        $this->assertTrue($u->must_change_password);
        $this->assertTrue($u->isSupplier());
        $this->assertFalse($u->isPrivileged());
        $this->assertFalse($u->hasPermission('suppliers'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'supplier.login_created']);
        $this->assertSame(route('supplier.dashboard'), $u->homeUrl());
    }

    public function test_login_validation_and_limits(): void
    {
        $s = Supplier::factory()->create();
        $svc = app(SupplierPortalService::class);
        $ok = ['name' => 'A', 'email' => 'a@example.test', 'username' => 'a-user', 'password' => 'Temp-Password-123'];

        $this->bad(fn () => $svc->createLogin($s, array_merge($ok, ['password' => 'short']), $this->admin()), 'password');
        $this->bad(fn () => $svc->createLogin($s, array_merge($ok, ['email' => 'nope']), $this->admin()), 'email');
        $this->bad(fn () => $svc->createLogin($s, array_merge($ok, ['username' => 'a b']), $this->admin()), 'username');
        $this->bad(fn () => $svc->createLogin($s, array_merge($ok, ['name' => ' ']), $this->admin()), 'name');
        $svc->createLogin($s, $ok, $this->admin());
        $this->bad(fn () => $svc->createLogin($s, $ok, $this->admin()), 'email');
        $this->bad(fn () => $svc->createLogin($s, array_merge($ok, ['email' => 'b@example.test']), $this->admin()), 'username');
        $s->forceFill(['is_active' => false])->save();
        $this->bad(fn () => $svc->createLogin($s, array_merge($ok, ['email' => 'c@example.test', 'username' => 'c-user']), $this->admin()), 'supplier');

        $s2 = Supplier::factory()->create();
        for ($i = 1; $i <= SupplierPortalService::MAX_LOGINS; $i++) {
            $this->login($s2, "x{$i}");
        }
        $this->bad(fn () => $svc->createLogin($s2, ['name' => 'Z', 'email' => 'z@example.test', 'username' => 'zed', 'password' => 'Temp-Password-123'], $this->admin()), 'name');
    }

    public function test_supplier_sees_only_own_placed_orders_and_no_internal_data(): void
    {
        $mine = Supplier::factory()->create();
        $theirs = Supplier::factory()->create();
        $login = $this->login($mine);
        $own = $this->po($mine);
        $draft = $this->po($mine, false);
        $other = $this->po($theirs);

        $this->actingAs($login)->get(route('supplier.dashboard'))->assertOk()
            ->assertSee($own->po_number)->assertDontSee($draft->po_number)->assertDontSee($other->po_number);

        $r = $this->actingAs($login)->get(route('supplier.orders.show', $own->id))->assertOk();
        $r->assertSee('Cotton fabric')->assertSee('1,250.00')->assertDontSee('INTERNAL-NOTE-XYZ');

        $this->actingAs($login)->get(route('supplier.orders.show', $other->id))->assertNotFound();
        $this->actingAs($login)->get(route('supplier.orders.show', $draft->id))->assertNotFound();
        $this->actingAs($login)->post(route('supplier.orders.confirm', $other->id), ['promised_date' => today()->addDays(5)->toDateString()])->assertNotFound();
        $this->assertNull($other->fresh()->promised_date);
    }

    public function test_supplier_cannot_reach_any_other_area(): void
    {
        config(['assistant.enabled' => true]);   // otherwise the assistant is forbidden for everyone and this proves nothing
        $login = $this->login();
        $this->actingAs($login);
        foreach (['admin.dashboard', 'admin.suppliers.index', 'admin.purchases.index', 'admin.materials.index', 'admin.orders.index', 'customer.dashboard', 'customer.orders.index'] as $name) {
            $this->get(route($name))->assertForbidden();
        }
        $this->post(route('assistant.ask'), ['message' => 'hello'])->assertForbidden();
        $this->get(route('assistant.latest'))->assertForbidden();
        $this->assertTrue(\Illuminate\Support\Facades\Gate::forUser($this->customer())->allows('use-assistant'));   // the same switch still serves customers
        $this->assertFalse(\Illuminate\Support\Facades\Gate::forUser($login)->allows('use-assistant'));
    }

    public function test_other_roles_cannot_use_the_portal(): void
    {
        $po = $this->po(Supplier::factory()->create());
        foreach ([$this->customer(), $this->admin(), $this->staff(['suppliers'])] as $user) {
            $this->actingAs($user)->get(route('supplier.dashboard'))->assertForbidden();
            $this->actingAs($user)->get(route('supplier.orders.show', $po->id))->assertForbidden();
        }
        auth()->logout();
        $this->get(route('supplier.dashboard'))->assertRedirect(route('login'));
    }

    public function test_confirming_a_delivery_date(): void
    {
        $s = Supplier::factory()->create();
        $login = $this->login($s);
        $po = $this->po($s);
        $date = today()->addDays(10)->toDateString();

        $this->actingAs($login)->post(route('supplier.orders.confirm', $po->id), ['promised_date' => $date])->assertSessionHasNoErrors();
        $po->refresh();
        $this->assertSame($date, $po->promised_date->toDateString());
        $this->assertSame($login->id, $po->supplier_confirmed_by);
        $this->assertNotNull($po->supplier_confirmed_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'purchase_order.supplier_confirmed']);

        $svc = app(SupplierPortalService::class);
        foreach ([today()->subDay()->toDateString(), today()->addDays(366)->toDateString(), 'junk', ''] as $bad) {
            $this->bad(fn () => $svc->confirmDelivery($po, $login, $bad), 'promised_date');
        }
        $svc->confirmDelivery($po, $login, today()->toDateString());   // today is allowed
        $svc->confirmDelivery($po, $login, today()->addDays(365)->toDateString());   // the limit is allowed
    }

    public function test_confirming_is_refused_when_the_order_is_complete_or_cancelled(): void
    {
        $s = Supplier::factory()->create();
        $login = $this->login($s);
        $po = $this->po($s);
        $po->forceFill(['status' => PurchaseOrder::STATUS_RECEIVED])->save();
        $this->bad(fn () => app(SupplierPortalService::class)->confirmDelivery($po, $login, today()->addDay()->toDateString()), 'promised_date');
        $po->forceFill(['status' => PurchaseOrder::STATUS_CANCELLED])->save();
        $this->bad(fn () => app(SupplierPortalService::class)->confirmDelivery($po, $login, today()->addDay()->toDateString()), 'promised_date');
        $this->actingAs($login)->get(route('supplier.orders.show', $po->id))->assertOk()->assertDontSee('Confirm your delivery date');
    }

    public function test_a_login_of_another_supplier_or_a_non_supplier_cannot_confirm_through_the_service(): void
    {
        $s = Supplier::factory()->create();
        $po = $this->po($s);
        $stranger = $this->login(Supplier::factory()->create(), '2');
        try {
            app(SupplierPortalService::class)->confirmDelivery($po, $stranger, today()->addDay()->toDateString());
            $this->fail('Expected a 404.');
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
            $this->assertNull($po->fresh()->promised_date);
        }
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        app(SupplierPortalService::class)->confirmDelivery($po, $this->admin(), today()->addDay()->toDateString());
    }

    public function test_deactivated_login_or_supplier_is_signed_out(): void
    {
        $s = Supplier::factory()->create();
        $login = $this->login($s);
        app(SupplierPortalService::class)->setLoginActive($s, $login, false, $this->admin());
        $this->actingAs($login->fresh())->get(route('supplier.dashboard'))->assertRedirect(route('login'));

        $login2 = $this->login($s, '3');
        $s->forceFill(['is_active' => false])->save();
        $this->actingAs($login2->fresh())->get(route('supplier.dashboard'))->assertRedirect(route('login'));
    }

    public function test_sign_in_goes_to_the_portal_and_forces_a_password_change(): void
    {
        $s = Supplier::factory()->create();
        app(SupplierPortalService::class)->createLogin($s, ['name' => 'P', 'email' => 'p@example.test', 'username' => 'portal-user', 'password' => 'Temp-Password-123'], $this->admin());

        $this->post(route('login'), ['login' => 'portal-user', 'password' => 'Temp-Password-123'])->assertRedirect(route('supplier.dashboard'));
        $this->get(route('supplier.dashboard'))->assertRedirect(route('password.force'));
        $this->put(route('password.force.update'), ['current_password' => 'Temp-Password-123', 'password' => 'short1A', 'password_confirmation' => 'short1A'])->assertSessionHasErrors('password');
        $this->put(route('password.force.update'), ['current_password' => 'Temp-Password-123', 'password' => 'A-Long-New-Pass-9', 'password_confirmation' => 'A-Long-New-Pass-9'])->assertRedirect(route('supplier.dashboard'));
        $this->get(route('supplier.dashboard'))->assertOk();
    }

    public function test_staff_manage_logins_with_the_suppliers_permission_only(): void
    {
        $s = Supplier::factory()->create();
        $staff = $this->staff(['suppliers']);
        $payload = ['name' => 'N', 'email' => 'n@example.test', 'username' => 'n-user', 'password' => 'Temp-Password-123'];

        $this->actingAs($this->staff(['orders']))->post(route('admin.suppliers.logins.store', $s), $payload)->assertForbidden();
        $this->actingAs($staff)->post(route('admin.suppliers.logins.store', $s), $payload)->assertSessionHasNoErrors();
        $login = User::query()->where('username', 'n-user')->firstOrFail();
        $this->actingAs($staff)->get(route('admin.suppliers.show', $s))->assertOk()->assertSee('n-user')->assertDontSee('Temp-Password-123');

        $other = Supplier::factory()->create();
        $this->actingAs($staff)->post(route('admin.suppliers.logins.toggle', [$other, $login->id]))->assertNotFound();
        $this->actingAs($staff)->post(route('admin.suppliers.logins.toggle', [$s, $login->id]))->assertSessionHasNoErrors();
        $this->assertFalse($login->fresh()->is_active);
        $this->actingAs($this->staff(['orders']))->post(route('admin.suppliers.logins.toggle', [$s, $login->id]))->assertForbidden();
    }

    public function test_staff_see_the_suppliers_date_on_the_purchase_order(): void
    {
        $s = Supplier::factory()->create();
        $login = $this->login($s);
        $po = $this->po($s);
        app(SupplierPortalService::class)->confirmDelivery($po, $login, today()->addDays(9)->toDateString());
        $this->actingAs($this->admin())->get(route('admin.purchases.show', $po))->assertOk()->assertSee(today()->addDays(9)->format('d M Y'));
    }

    public function test_supplier_logins_do_not_appear_among_customers_or_staff(): void
    {
        $login = $this->login();
        $this->assertFalse(User::query()->customers()->whereKey($login->id)->exists());
        $this->assertFalse(User::query()->privileged()->whereKey($login->id)->exists());
        $this->actingAs($this->admin())->get(route('admin.customers.show', $login))->assertNotFound();
        $this->actingAs($this->owner())->get(route('admin.staff.show', $login))->assertNotFound();
    }
}
