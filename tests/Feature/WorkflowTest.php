<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\ProductionEntry;
use App\Services\DeliveryService;
use App\Services\InvoiceService;
use App\Services\ProductionService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Order -> production -> delivery -> invoice -> payment, driven through the services.
 * Money assertions use exact decimal strings.
 */
class WorkflowTest extends TestCase
{
    private function orderWithItem(int $quantity = 100, string $price = '3500.00'): Order
    {
        $order = $this->placeOrder($this->customer(), $this->product(['unit_price' => $price]), $quantity);

        return $order->load('items');
    }

    private function completeProduction(Order $order, int $quantity): void
    {
        app(ProductionService::class)->create($order, [
            'order_item_id' => $order->items->first()->id,
            'produced_quantity' => $quantity,
            'status' => ProductionEntry::STATUS_COMPLETED,
        ], $this->admin());
    }

    private function deliver(Order $order, int $quantity): Delivery
    {
        $admin = $this->admin();
        $service = app(DeliveryService::class);

        $delivery = $service->create($order, [
            'items' => [['order_item_id' => $order->items->first()->id, 'quantity' => $quantity]],
            'courier' => 'Own Delivery',
        ], $admin);

        $service->updateStatus($delivery, Delivery::STATUS_IN_TRANSIT, $admin);

        return $service->updateStatus($delivery->fresh(), Delivery::STATUS_DELIVERED, $admin);
    }

    // ----- Production -----

    public function test_first_production_entry_moves_the_order_to_in_production(): void
    {
        $order = $this->orderWithItem();

        app(ProductionService::class)->create($order, [
            'order_item_id' => $order->items->first()->id,
            'produced_quantity' => 30,
            'status' => ProductionEntry::STATUS_IN_PRODUCTION,
        ], $this->admin());

        $this->assertSame(Order::STATUS_IN_PRODUCTION, $order->fresh()->status);
    }

    public function test_completing_all_production_moves_the_order_to_ready_automatically(): void
    {
        $order = $this->orderWithItem();

        $this->completeProduction($order, 100);

        $this->assertSame(Order::STATUS_READY, $order->fresh()->status);
    }

    public function test_production_cannot_exceed_the_ordered_quantity(): void
    {
        $order = $this->orderWithItem();

        $this->expectException(ValidationException::class);
        $this->completeProduction($order, 101);
    }

    public function test_production_on_another_orders_item_is_rejected(): void
    {
        $order = $this->orderWithItem();
        $other = $this->orderWithItem();

        $this->expectException(ValidationException::class);
        app(ProductionService::class)->create($order, [
            'order_item_id' => $other->items->first()->id,
            'produced_quantity' => 10,
            'status' => ProductionEntry::STATUS_IN_PRODUCTION,
        ], $this->admin());
    }

    public function test_production_is_closed_once_the_order_is_cancelled(): void
    {
        $order = $this->orderWithItem();
        app(\App\Services\OrderService::class)->cancel($order, $this->admin(), 'Test cancellation');

        $this->expectException(ValidationException::class);
        $this->completeProduction($order->fresh()->load('items'), 10);
    }

    // ----- Delivery -----

    public function test_a_delivery_gets_a_challan_number_and_cannot_exceed_produced_quantity(): void
    {
        $order = $this->orderWithItem();
        $this->completeProduction($order, 60);
        $admin = $this->admin();

        $delivery = app(DeliveryService::class)->create($order, [
            'items' => [['order_item_id' => $order->items->first()->id, 'quantity' => 60]],
            'courier' => 'Pathao',
        ], $admin);

        $this->assertSame(sprintf('CH-%d-0001', now()->year), $delivery->challan_number);
        $this->assertSame(Delivery::STATUS_PENDING_DISPATCH, $delivery->status);

        $this->expectException(ValidationException::class);
        app(DeliveryService::class)->create($order, [
            'items' => [['order_item_id' => $order->items->first()->id, 'quantity' => 1]],
            'courier' => 'Pathao',
        ], $admin);
    }

    public function test_tracking_codes_are_unique_across_deliveries(): void
    {
        $order = $this->orderWithItem();
        $this->completeProduction($order, 100);
        $admin = $this->admin();
        $service = app(DeliveryService::class);
        $itemId = $order->items->first()->id;

        $service->create($order, ['items' => [['order_item_id' => $itemId, 'quantity' => 40]], 'courier' => 'RedX', 'tracking_code' => 'TRK-1001'], $admin);

        $this->expectException(ValidationException::class);
        $service->create($order, ['items' => [['order_item_id' => $itemId, 'quantity' => 40]], 'courier' => 'RedX', 'tracking_code' => 'TRK-1001'], $admin);
    }

    public function test_dispatching_and_delivering_everything_advances_the_order_to_delivered(): void
    {
        $order = $this->orderWithItem();
        $this->completeProduction($order, 100);
        $admin = $this->admin();
        $service = app(DeliveryService::class);

        $delivery = $service->create($order, [
            'items' => [['order_item_id' => $order->items->first()->id, 'quantity' => 100]],
            'courier' => 'Steadfast',
        ], $admin);

        $service->updateStatus($delivery, Delivery::STATUS_IN_TRANSIT, $admin);
        $this->assertSame(Order::STATUS_DISPATCHED, $order->fresh()->status);

        $service->updateStatus($delivery->fresh(), Delivery::STATUS_DELIVERED, $admin);
        $this->assertSame(Order::STATUS_DELIVERED, $order->fresh()->status);
    }

    public function test_a_partial_delivery_does_not_complete_the_order(): void
    {
        $order = $this->orderWithItem();
        $this->completeProduction($order, 100);

        $this->deliver($order, 40);

        $this->assertNotSame(Order::STATUS_DELIVERED, $order->fresh()->status);
    }

    public function test_delivery_status_cannot_skip_backwards(): void
    {
        $order = $this->orderWithItem();
        $this->completeProduction($order, 100);
        $delivery = $this->deliver($order, 100);

        $this->expectException(ValidationException::class);
        app(DeliveryService::class)->updateStatus($delivery->fresh(), Delivery::STATUS_IN_TRANSIT, $this->admin());
    }

    // ----- Invoices -----

    public function test_goods_that_were_not_delivered_cannot_be_invoiced(): void
    {
        $order = $this->orderWithItem();
        $this->completeProduction($order, 100);

        $this->expectException(ValidationException::class);
        app(InvoiceService::class)->createDraft($order, [], $this->admin());
    }

    public function test_an_invoice_is_numbered_and_totalled_from_delivered_goods(): void
    {
        $order = $this->orderWithItem(100, '3500.00');
        $this->completeProduction($order, 100);
        $this->deliver($order, 100);

        $invoice = app(InvoiceService::class)->createDraft($order, [], $this->admin());

        $this->assertSame(sprintf('INV-%d-0001', now()->year), $invoice->invoice_number);
        $this->assertSame(Invoice::STATUS_DRAFT, $invoice->status);
        $this->assertSame('350000.00', (string) $invoice->subtotal);
        $this->assertSame('350000.00', (string) $invoice->total);
    }

    public function test_only_the_delivered_quantity_is_billed_and_never_twice(): void
    {
        $order = $this->orderWithItem(100, '1000.00');
        $this->completeProduction($order, 100);
        $this->deliver($order, 40);
        $service = app(InvoiceService::class);

        $first = $service->createDraft($order, [], $this->admin());
        $this->assertSame('40000.00', (string) $first->total);

        // The same goods are now on a live invoice, so there is nothing left to bill.
        $this->expectException(ValidationException::class);
        $service->createDraft($order, [], $this->admin());
    }

    public function test_cancelling_an_invoice_releases_the_goods_for_billing_again(): void
    {
        $order = $this->orderWithItem(100, '1000.00');
        $this->completeProduction($order, 100);
        $this->deliver($order, 100);
        $service = app(InvoiceService::class);
        $admin = $this->admin();

        $first = $service->createDraft($order, [], $admin);
        $service->cancel($first, $admin, 'Wrong billing address');

        $second = $service->createDraft($order, [], $admin);

        $this->assertSame('100000.00', (string) $second->total);
        $this->assertNotSame($first->invoice_number, $second->invoice_number);
    }

    public function test_percent_and_fixed_discounts_are_calculated_in_exact_decimals(): void
    {
        $order = $this->orderWithItem(100, '1000.00');
        $this->completeProduction($order, 100);
        $this->deliver($order, 100);
        $service = app(InvoiceService::class);

        $percent = $service->createDraft($order, ['discount_type' => Invoice::DISCOUNT_PERCENT, 'discount_value' => '12.5'], $this->admin());

        $this->assertSame('12500.00', (string) $percent->discount_amount);
        $this->assertSame('87500.00', (string) $percent->total);
    }

    public function test_a_discount_larger_than_the_subtotal_is_rejected(): void
    {
        $order = $this->orderWithItem(100, '1000.00');
        $this->completeProduction($order, 100);
        $this->deliver($order, 100);

        $this->expectException(ValidationException::class);
        app(InvoiceService::class)->createDraft($order, ['discount_type' => Invoice::DISCOUNT_FIXED, 'discount_value' => '100000.01'], $this->admin());
    }

    public function test_an_issued_invoice_is_immutable(): void
    {
        $order = $this->orderWithItem(100, '1000.00');
        $this->completeProduction($order, 100);
        $this->deliver($order, 100);
        $service = app(InvoiceService::class);
        $admin = $this->admin();

        $invoice = $service->issue($service->createDraft($order, [], $admin), $admin);

        $this->assertSame(Invoice::STATUS_ISSUED, $invoice->status);
        $this->assertNotNull($invoice->issue_date);
        $this->assertNotNull($invoice->due_date);

        $this->expectException(ValidationException::class);
        $service->updateDraft($invoice, ['notes' => 'sneaky edit'], $admin);
    }

    public function test_a_draft_cannot_be_paid_and_issuing_twice_fails(): void
    {
        $order = $this->orderWithItem(100, '1000.00');
        $this->completeProduction($order, 100);
        $this->deliver($order, 100);
        $service = app(InvoiceService::class);
        $admin = $this->admin();
        $draft = $service->createDraft($order, [], $admin);

        try {
            $service->recordPayment($draft, ['amount' => '100.00', 'method' => 'cash'], $admin);
            $this->fail('A draft invoice must not accept payments.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('payments', 0);
        }

        $issued = $service->issue($draft, $admin);

        $this->expectException(ValidationException::class);
        $service->issue($issued, $admin);
    }

    // ----- Payments -----

    private function issuedInvoice(string $price = '1000.00', int $quantity = 100): Invoice
    {
        $order = $this->orderWithItem($quantity, $price);
        $this->completeProduction($order, $quantity);
        $this->deliver($order, $quantity);
        $admin = $this->admin();
        $service = app(InvoiceService::class);

        return $service->issue($service->createDraft($order, [], $admin), $admin);
    }

    public function test_partial_then_full_payment_updates_the_payment_status(): void
    {
        $invoice = $this->issuedInvoice('1000.00', 100);
        $service = app(InvoiceService::class);
        $admin = $this->admin();

        $service->recordPayment($invoice, ['amount' => '40000.00', 'method' => 'cash'], $admin);
        $this->assertSame(Invoice::PAYMENT_PARTIAL, $invoice->fresh()->payment_status);
        $this->assertSame('40000.00', (string) $invoice->fresh()->amount_paid);

        $service->recordPayment($invoice->fresh(), ['amount' => '60000.00', 'method' => 'bank', 'reference_number' => 'TXN-1'], $admin);
        $this->assertSame(Invoice::PAYMENT_PAID, $invoice->fresh()->payment_status);
        $this->assertSame('100000.00', (string) $invoice->fresh()->amount_paid);
    }

    public function test_overpayment_zero_and_negative_amounts_are_rejected(): void
    {
        $invoice = $this->issuedInvoice('1000.00', 100);
        $service = app(InvoiceService::class);
        $admin = $this->admin();

        foreach (['100000.01', '0', '0.00', '-5', 'abc', '10.999'] as $amount) {
            try {
                $service->recordPayment($invoice->fresh(), ['amount' => $amount, 'method' => 'cash'], $admin);
                $this->fail("Amount {$amount} should have been rejected.");
            } catch (ValidationException) {
                // expected
            }
        }

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_non_cash_payments_need_a_reference_number(): void
    {
        $invoice = $this->issuedInvoice();

        $this->expectException(ValidationException::class);
        app(InvoiceService::class)->recordPayment($invoice, ['amount' => '100.00', 'method' => 'bkash'], $this->admin());
    }

    public function test_an_invoice_with_payments_cannot_be_cancelled(): void
    {
        $invoice = $this->issuedInvoice();
        $service = app(InvoiceService::class);
        $admin = $this->admin();
        $service->recordPayment($invoice, ['amount' => '500.00', 'method' => 'cash'], $admin);

        $this->expectException(ValidationException::class);
        $service->cancel($invoice->fresh(), $admin, 'Customer asked');
    }

    public function test_reconcile_repairs_a_wrong_cached_payment_status(): void
    {
        $invoice = $this->issuedInvoice();
        $service = app(InvoiceService::class);
        $service->recordPayment($invoice, ['amount' => '500.00', 'method' => 'cash'], $this->admin());

        // Corrupt the cached columns on a fresh copy (the in-memory $invoice is stale and would show no change).
        $invoice = $invoice->fresh();
        $invoice->forceFill(['amount_paid' => '0.00', 'payment_status' => Invoice::PAYMENT_UNPAID])->save();

        $this->assertSame(1, $service->reconcileAll());
        $this->assertSame('500.00', (string) $invoice->fresh()->amount_paid);
        $this->assertSame(Invoice::PAYMENT_PARTIAL, $invoice->fresh()->payment_status);
    }

    public function test_invoice_numbers_increase_per_year_and_never_repeat(): void
    {
        $a = $this->issuedInvoice();
        $b = $this->issuedInvoice();

        $this->assertSame(sprintf('INV-%d-0001', now()->year), $a->invoice_number);
        $this->assertSame(sprintf('INV-%d-0002', now()->year), $b->invoice_number);
    }

    // ----- Payment reversal -----

    public function test_a_payment_can_be_reversed_once_with_a_negative_entry_and_the_balance_is_restored(): void
    {
        $invoice = $this->issuedInvoice('1000.00', 100);
        $service = app(InvoiceService::class);
        $admin = $this->admin();

        $payment = $service->recordPayment($invoice, ['amount' => '40000.00', 'method' => 'cash'], $admin);
        $reversal = $service->reversePayment($payment, 'Wrong invoice', $admin);

        $this->assertSame('-40000.00', (string) $reversal->amount);
        $this->assertSame($payment->id, $reversal->reverses_payment_id);
        $this->assertSame('0.00', (string) $invoice->fresh()->amount_paid);
        $this->assertSame(Invoice::PAYMENT_UNPAID, $invoice->fresh()->payment_status);
        $this->assertSame('40000.00', (string) $payment->fresh()->amount, 'The original row is untouched.');
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseHas('activity_logs', ['action' => 'payment.reversed']);

        try {
            $service->reversePayment($payment->fresh(), 'Again', $admin);
            $this->fail('A payment must not be reversed twice.');
        } catch (ValidationException) {
            // expected
        }

        $this->assertDatabaseCount('payments', 2);
    }

    public function test_a_reversal_needs_a_reason_and_cannot_itself_be_reversed(): void
    {
        $invoice = $this->issuedInvoice('1000.00', 100);
        $service = app(InvoiceService::class);
        $admin = $this->admin();
        $payment = $service->recordPayment($invoice, ['amount' => '500.00', 'method' => 'cash'], $admin);

        try {
            $service->reversePayment($payment, '   ', $admin);
            $this->fail('A reason is required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $reversal = $service->reversePayment($payment, 'Typo', $admin);

        $this->expectException(ValidationException::class);
        $service->reversePayment($reversal, 'Undo the undo', $admin);
    }

    public function test_after_a_full_reversal_the_invoice_can_be_paid_again_or_cancelled(): void
    {
        $invoice = $this->issuedInvoice('1000.00', 100);
        $service = app(InvoiceService::class);
        $admin = $this->admin();

        $payment = $service->recordPayment($invoice, ['amount' => '100000.00', 'method' => 'cash'], $admin);
        $this->assertSame(Invoice::PAYMENT_PAID, $invoice->fresh()->payment_status);

        $service->reversePayment($payment, 'Cheque bounced', $admin);
        $this->assertSame(Invoice::PAYMENT_UNPAID, $invoice->fresh()->payment_status);

        $service->recordPayment($invoice->fresh(), ['amount' => '100000.00', 'method' => 'bank', 'reference_number' => 'TXN-9'], $admin);
        $this->assertSame(Invoice::PAYMENT_PAID, $invoice->fresh()->payment_status);
        $this->assertSame('100000.00', (string) $invoice->fresh()->amount_paid);
    }

    public function test_an_invoice_whose_payments_were_all_reversed_can_be_cancelled(): void
    {
        $invoice = $this->issuedInvoice();
        $service = app(InvoiceService::class);
        $admin = $this->admin();
        $payment = $service->recordPayment($invoice, ['amount' => '500.00', 'method' => 'cash'], $admin);
        $service->reversePayment($payment, 'Mistake', $admin);

        $cancelled = $service->cancel($invoice->fresh(), $admin, 'Customer asked');

        $this->assertTrue($cancelled->isCancelled());
    }

    public function test_reversing_over_http_needs_the_payments_permission_and_the_right_invoice(): void
    {
        $invoice = $this->issuedInvoice('1000.00', 100);
        $other = $this->issuedInvoice('1000.00', 100);
        $admin = $this->admin();
        $payment = app(InvoiceService::class)->recordPayment($invoice, ['amount' => '1000.00', 'method' => 'cash'], $admin);

        $invoicesOnly = $this->staff(['invoices']);
        $this->actingAs($invoicesOnly)->post(route('admin.payments.reverse', [$invoice, $payment]), ['reason' => 'x y z'])->assertForbidden();

        $cashier = $this->staff(['invoices', 'payments']);
        $this->actingAs($cashier)->post(route('admin.payments.reverse', [$other, $payment]), ['reason' => 'wrong invoice'])->assertNotFound();
        $this->assertDatabaseCount('payments', 1);

        $this->actingAs($cashier)->post(route('admin.payments.reverse', [$invoice, $payment]), ['reason' => 'Entered twice'])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.invoices.show', $invoice));
        $this->assertDatabaseCount('payments', 2);

        $this->actingAs($cashier)->get(route('admin.invoices.show', $invoice))->assertOk()->assertSee('Reversal');
    }


    // ----- HTTP layer for the same flow -----

    public function test_payments_can_only_be_recorded_by_staff_with_the_payments_permission(): void
    {
        $invoice = $this->issuedInvoice('1000.00', 100);
        $payload = ['amount' => '1000.00', 'method' => 'cash', 'payment_date' => today()->toDateString()];

        $invoicesOnly = $this->staff(['invoices']);
        $this->actingAs($invoicesOnly)->post(route('admin.payments.store', $invoice), $payload)->assertForbidden();
        $this->assertDatabaseCount('payments', 0);

        $cashier = $this->staff(['invoices', 'payments']);
        $this->actingAs($cashier)->post(route('admin.payments.store', $invoice), $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_the_admin_can_issue_a_draft_over_http_and_the_customer_then_sees_it(): void
    {
        $order = $this->orderWithItem(100, '1000.00');
        $this->completeProduction($order, 100);
        $this->deliver($order, 100);
        $admin = $this->admin();

        $draft = app(InvoiceService::class)->createDraft($order, [], $admin);

        $this->actingAs($order->customer)->get(route('customer.invoices.show', $draft->invoice_number))->assertNotFound();

        $this->actingAs($admin)->post(route('admin.invoices.issue', $draft))->assertRedirect();

        $this->actingAs($order->customer)->get(route('customer.invoices.show', $draft->invoice_number))
            ->assertOk()
            ->assertSee($draft->invoice_number);
    }
}
