<?php

namespace Tests\Feature;

use App\Models\NumberSequence;
use App\Models\PurchaseOrder;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Services\PurchaseService;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

/**
 * Suppliers and purchase orders: totals, numbering, state rules, receiving, paying, permissions.
 */
class PurchaseTest extends TestCase
{
    private function lines(array $override = []): array
    {
        return array_replace_recursive([
            ['description' => 'Cotton fabric', 'unit' => 'kg', 'quantity' => '100', 'unit_cost' => '12.50'],
            ['description' => 'Buttons', 'unit' => 'pcs', 'quantity' => '3', 'unit_cost' => '0.10'],
        ], $override);
    }

    private function draft(?Supplier $supplier = null, array $lines = null): PurchaseOrder
    {
        $supplier ??= Supplier::factory()->create();

        return app(PurchaseService::class)->createDraft([
            'supplier_id' => $supplier->id,
            'order_date' => today()->toDateString(),
            'items' => $lines ?? $this->lines(),
        ], $this->admin());
    }

    private function placed(): PurchaseOrder
    {
        return app(PurchaseService::class)->markOrdered($this->draft(), $this->admin());
    }

    // ----- Drafts and totals -----

    public function test_a_draft_gets_a_number_exact_totals_and_unpaid_status(): void
    {
        $po = $this->draft();

        $this->assertSame(sprintf('PO-%d-0001', now()->year), $po->po_number);
        $this->assertSame(PurchaseOrder::STATUS_DRAFT, $po->status);
        // 100 x 12.50 = 1250.00 and 3 x 0.10 = 0.30
        $this->assertSame('1250.30', (string) $po->total);
        $this->assertSame('0.00', (string) $po->amount_paid);
        $this->assertSame(PurchaseOrder::PAYMENT_UNPAID, $po->payment_status);
        $this->assertSame(2, $po->items()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'purchase_order.created']);
    }

    public function test_po_numbers_continue_from_the_counter(): void
    {
        NumberSequence::query()->where('type', NumberSequence::TYPE_PURCHASE_ORDER)->where('year', now()->year)->update(['last_value' => 7]);

        $this->assertSame(sprintf('PO-%d-0008', now()->year), $this->draft()->po_number);
    }

    public function test_invalid_drafts_are_rejected_with_field_errors(): void
    {
        $service = app(PurchaseService::class);
        $admin = $this->admin();
        $supplier = Supplier::factory()->create();
        $base = ['supplier_id' => $supplier->id, 'order_date' => today()->toDateString()];

        $bad = [
            'no items' => [[], 'items'],
            'zero quantity' => [$this->lines([['quantity' => '0']]), 'items.0.quantity'],
            'fractional quantity' => [$this->lines([['quantity' => '1.5']]), 'items.0.quantity'],
            'negative cost' => [$this->lines([['unit_cost' => '-1']]), 'items.0.unit_cost'],
            'three decimals' => [$this->lines([['unit_cost' => '1.234']]), 'items.0.unit_cost'],
            'blank description' => [$this->lines([['description' => ' ']]), 'items.0.description'],
        ];

        foreach ($bad as $label => [$overrides, $field]) {
            try {
                $service->createDraft(array_merge($base, ['items' => $overrides]), $admin);
                $this->fail("Expected a validation error for: {$label}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors(), $label);
            }
        }

        $this->assertSame(0, PurchaseOrder::query()->count());
    }

    public function test_an_inactive_or_missing_supplier_is_refused(): void
    {
        $service = app(PurchaseService::class);

        foreach ([Supplier::factory()->inactive()->create()->id, 99999] as $supplierId) {
            try {
                $service->createDraft(['supplier_id' => $supplierId, 'order_date' => today()->toDateString(), 'items' => $this->lines()], $this->admin());
                $this->fail('Expected the supplier to be refused.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('supplier_id', $e->errors());
            }
        }
    }

    public function test_a_draft_can_be_edited_but_a_placed_order_cannot(): void
    {
        $service = app(PurchaseService::class);
        $admin = $this->admin();
        $po = $this->draft();

        $service->updateDraft($po, [
            'supplier_id' => $po->supplier_id,
            'order_date' => today()->toDateString(),
            'items' => [['description' => 'Zipper', 'unit' => 'pcs', 'quantity' => '10', 'unit_cost' => '5.00']],
        ], $admin);

        $this->assertSame('50.00', (string) $po->fresh()->total);
        $this->assertSame(1, $po->items()->count());

        $service->markOrdered($po, $admin);

        $this->actingAs($admin)->get(route('admin.purchases.edit', $po))->assertForbidden();
        $this->expectException(ValidationException::class);
        $service->updateDraft($po, ['supplier_id' => $po->supplier_id, 'order_date' => today()->toDateString(), 'items' => $this->lines()], $admin);
    }

    // ----- Receiving -----

    public function test_receiving_goods_moves_the_order_from_ordered_to_partial_to_received(): void
    {
        $service = app(PurchaseService::class);
        $admin = $this->admin();
        $po = $this->placed();
        [$fabric, $buttons] = $po->items->all();

        $po = $service->receive($po, [$fabric->id => '40'], today()->toDateString(), $admin);
        $this->assertSame(PurchaseOrder::STATUS_PARTIAL, $po->status);
        $this->assertSame(40, $fabric->fresh()->received_quantity);
        $this->assertDatabaseHas('purchase_receipts', ['purchase_order_item_id' => $fabric->id, 'quantity' => 40]);

        $po = $service->receive($po, [$fabric->id => '60', $buttons->id => '3'], today()->toDateString(), $admin);
        $this->assertSame(PurchaseOrder::STATUS_RECEIVED, $po->status);
        $this->assertSame(3, $po->receipts()->count());
    }

    public function test_over_receiving_and_empty_receipts_are_refused(): void
    {
        $service = app(PurchaseService::class);
        $po = $this->placed();
        $fabric = $po->items->first();

        foreach ([[$fabric->id => '101'], [$fabric->id => '0'], [999999 => '1'], [$fabric->id => 'abc']] as $quantities) {
            try {
                $service->receive($po, $quantities, today()->toDateString(), $this->admin());
                $this->fail('Expected a validation error.');
            } catch (ValidationException) {
                $this->assertSame(0, $po->receipts()->count());
            }
        }
    }

    public function test_a_draft_cannot_receive_goods(): void
    {
        $service = app(PurchaseService::class);
        $draft = $this->draft();

        $this->expectException(ValidationException::class);
        $service->receive($draft, [$draft->items->first()->id => '1'], today()->toDateString(), $this->admin());
    }

    public function test_receipts_are_append_only(): void
    {
        $po = $this->placed();
        app(PurchaseService::class)->receive($po, [$po->items->first()->id => '5'], today()->toDateString(), $this->admin());
        $receipt = $po->receipts()->first();

        $this->expectException(LogicException::class);
        $receipt->update(['quantity' => 1]);
    }

    // ----- Payments -----

    public function test_supplier_payments_update_the_paid_amount_and_status_exactly(): void
    {
        $service = app(PurchaseService::class);
        $admin = $this->admin();
        $po = $this->placed();

        $service->recordPayment($po, ['amount' => '250.10', 'method' => 'cash', 'payment_date' => today()->toDateString()], $admin);
        $po = $po->fresh();
        $this->assertSame('250.10', (string) $po->amount_paid);
        $this->assertSame(PurchaseOrder::PAYMENT_PARTIAL, $po->payment_status);
        $this->assertSame('1000.20', $po->balance());

        $service->recordPayment($po, ['amount' => '1000.20', 'method' => 'bank', 'reference_number' => 'TRX-1', 'payment_date' => today()->toDateString()], $admin);
        $po = $po->fresh();
        $this->assertSame('1250.30', (string) $po->amount_paid);
        $this->assertSame(PurchaseOrder::PAYMENT_PAID, $po->payment_status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'purchase_payment.recorded']);
    }

    public function test_bad_supplier_payments_are_refused(): void
    {
        $service = app(PurchaseService::class);
        $po = $this->placed();
        $ok = ['amount' => '10.00', 'method' => 'cash', 'payment_date' => today()->toDateString()];

        $bad = [
            'overpay' => ['amount' => '1250.31'],
            'zero' => ['amount' => '0'],
            'bad method' => ['method' => 'gold'],
            'bank without reference' => ['method' => 'bank'],
            'future date' => ['payment_date' => today()->addDay()->toDateString()],
            'before order date' => ['payment_date' => today()->subDays(3)->toDateString()],
        ];

        foreach ($bad as $label => $override) {
            try {
                $service->recordPayment($po, array_merge($ok, $override), $this->admin());
                $this->fail("Expected a validation error for: {$label}");
            } catch (ValidationException) {
                $this->assertSame(0, PurchasePayment::query()->count(), $label);
            }
        }
    }

    public function test_a_draft_cannot_be_paid(): void
    {
        $this->expectException(ValidationException::class);
        app(PurchaseService::class)->recordPayment($this->draft(), ['amount' => '10', 'method' => 'cash', 'payment_date' => today()->toDateString()], $this->admin());
    }

    public function test_supplier_payments_are_append_only(): void
    {
        $po = $this->placed();
        $payment = app(PurchaseService::class)->recordPayment($po, ['amount' => '10.00', 'method' => 'cash', 'payment_date' => today()->toDateString()], $this->admin());

        $this->expectException(LogicException::class);
        $payment->delete();
    }

    // ----- Cancelling -----

    public function test_a_draft_or_untouched_order_can_be_cancelled_with_a_reason(): void
    {
        $service = app(PurchaseService::class);

        $po = $service->cancel($this->placed(), 'Supplier closed', $this->admin());

        $this->assertSame(PurchaseOrder::STATUS_CANCELLED, $po->status);
        $this->assertSame('Supplier closed', $po->cancel_reason);
        $this->assertNotNull($po->cancelled_at);
    }

    public function test_cancelling_needs_a_reason_and_is_blocked_after_receipts_or_payments(): void
    {
        $service = app(PurchaseService::class);
        $admin = $this->admin();

        try {
            $service->cancel($this->draft(), '  ', $admin);
            $this->fail('A reason is required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $paid = $this->placed();
        $service->recordPayment($paid, ['amount' => '10.00', 'method' => 'cash', 'payment_date' => today()->toDateString()], $admin);

        $this->expectException(ValidationException::class);
        $service->cancel($paid, 'Changed our mind', $admin);
    }

    // ----- HTTP and permissions -----

    public function test_the_purchasing_pages_render_and_the_form_creates_a_draft(): void
    {
        $user = $this->staff(['suppliers', 'accounts']);
        $supplier = Supplier::factory()->create();
        $this->actingAs($user);

        $this->get(route('admin.suppliers.index'))->assertOk()->assertSee($supplier->name);
        $this->get(route('admin.suppliers.show', $supplier))->assertOk();
        $this->get(route('admin.suppliers.create'))->assertOk();
        $this->get(route('admin.suppliers.edit', $supplier))->assertOk();
        $this->get(route('admin.purchases.create'))->assertOk();

        $this->post(route('admin.purchases.store'), [
            'supplier_id' => $supplier->id,
            'order_date' => today()->toDateString(),
            'items' => $this->lines() + [2 => ['description' => '', 'unit' => 'pcs', 'quantity' => '', 'unit_cost' => '']],
        ])->assertSessionHasNoErrors();

        $po = PurchaseOrder::query()->firstOrFail();
        $this->assertSame(2, $po->items()->count(), 'the blank third row is ignored');

        $this->get(route('admin.purchases.index'))->assertOk()->assertSee($po->po_number);
        $this->get(route('admin.purchases.show', $po))->assertOk()->assertSee('Place order');
        $this->get(route('admin.purchases.edit', $po))->assertOk();
    }

    public function test_the_form_cannot_set_status_totals_or_number(): void
    {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->staff(['suppliers']))->post(route('admin.purchases.store'), [
            'supplier_id' => $supplier->id,
            'order_date' => today()->toDateString(),
            'status' => 'received',
            'total' => '1.00',
            'po_number' => 'HACKED',
            'amount_paid' => '999.00',
            'items' => $this->lines(),
        ])->assertSessionHasNoErrors();

        $po = PurchaseOrder::query()->firstOrFail();
        $this->assertSame(PurchaseOrder::STATUS_DRAFT, $po->status);
        $this->assertSame('1250.30', (string) $po->total);
        $this->assertNotSame('HACKED', $po->po_number);
        $this->assertSame('0.00', (string) $po->amount_paid);
    }

    public function test_paying_a_supplier_needs_the_accounts_permission_too(): void
    {
        $po = $this->placed();
        $payload = ['amount' => '10.00', 'method' => 'cash', 'payment_date' => today()->toDateString()];

        $this->actingAs($this->staff(['suppliers']))->post(route('admin.purchases.pay', $po), $payload)->assertForbidden();
        $this->assertSame(0, PurchasePayment::query()->count());

        $this->actingAs($this->staff(['suppliers', 'accounts']))->post(route('admin.purchases.pay', $po), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, PurchasePayment::query()->count());
    }

    public function test_only_users_with_the_suppliers_permission_reach_purchasing(): void
    {
        $po = $this->placed();
        $supplier = $po->supplier;

        foreach ([$this->staff(['orders', 'accounts', 'qc']), $this->customer()] as $user) {
            $this->actingAs($user);
            $this->get(route('admin.suppliers.index'))->assertForbidden();
            $this->get(route('admin.suppliers.show', $supplier))->assertForbidden();
            $this->get(route('admin.purchases.index'))->assertForbidden();
            $this->get(route('admin.purchases.show', $po))->assertForbidden();
            $this->post(route('admin.purchases.place', $po))->assertForbidden();
            $this->post(route('admin.purchases.cancel', $po), ['reason' => 'x'])->assertForbidden();
        }

        $this->app['auth']->forgetGuards();
        $this->get(route('admin.purchases.index'))->assertRedirect(route('login'));
    }

    public function test_supplier_contact_details_are_encrypted_at_rest(): void
    {
        $supplier = Supplier::factory()->create(['phone' => '01799998888', 'address' => 'Secret Road 5']);

        $raw = \Illuminate\Support\Facades\DB::table('suppliers')->where('id', $supplier->id)->first();

        $this->assertStringNotContainsString('01799998888', (string) $raw->phone);
        $this->assertStringNotContainsString('Secret Road', (string) $raw->address);
        $this->assertSame('01799998888', $supplier->fresh()->phone);
    }

    public function test_a_supplier_can_be_deactivated_and_old_orders_still_show(): void
    {
        $po = $this->placed();
        $staff = $this->staff(['suppliers']);

        $this->actingAs($staff)->post(route('admin.suppliers.toggle', $po->supplier))->assertSessionHasNoErrors();

        $this->assertFalse($po->supplier->fresh()->is_active);
        $this->get(route('admin.purchases.show', $po))->assertOk();
    }
}
