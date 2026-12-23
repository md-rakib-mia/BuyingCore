<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Notifications\OrderPlacedNotification;
use App\Services\OrderService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrderTest extends TestCase
{
    private const MOQ_MESSAGE = 'Minimum order quantity is 100 pieces. Please order at least 100 pieces to continue.';

    public function test_the_default_moq_is_100(): void
    {
        $this->assertSame(100, Setting::moq());
        $this->assertSame(self::MOQ_MESSAGE, OrderService::moqMessage());
    }

    public function test_an_order_below_the_moq_is_rejected_with_the_exact_message_and_nothing_is_saved(): void
    {
        $customer = $this->customer();
        $product = $this->product();

        $this->actingAs($customer)
            ->post(route('customer.orders.store'), $this->orderPayload($product, 99))
            ->assertSessionHasErrors(['items.0.quantity' => self::MOQ_MESSAGE]);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
    }

    public function test_zero_and_negative_quantities_are_rejected(): void
    {
        $customer = $this->customer();
        $product = $this->product();

        foreach ([0, -5] as $quantity) {
            $this->actingAs($customer)
                ->post(route('customer.orders.store'), $this->orderPayload($product, $quantity))
                ->assertSessionHasErrors('items.0.quantity');
        }

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_exactly_the_moq_is_accepted_and_redirects_to_the_confirmation_slip(): void
    {
        Notification::fake();
        $customer = $this->customer();
        $product = $this->product();

        $response = $this->actingAs($customer)->post(route('customer.orders.store'), $this->orderPayload($product, 100));

        $order = Order::firstOrFail();
        $response->assertRedirect(route('customer.orders.slip', $order->order_number));
        $this->assertSame($customer->id, $order->customer_id);
        $this->assertSame(Order::STATUS_PLACED, $order->status);
        $this->assertEquals(100, $order->items()->sum('quantity'));
    }

    public function test_every_line_must_meet_the_moq_not_just_the_total(): void
    {
        $customer = $this->customer();
        $a = $this->product();
        $b = $this->product();

        $payload = $this->orderPayload($a, 100);
        $payload['items'][] = ['product_id' => $b->id, 'quantity' => 40];

        $this->actingAs($customer)->post(route('customer.orders.store'), $payload)
            ->assertSessionHasErrors(['items.1.quantity' => self::MOQ_MESSAGE]);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_a_changed_moq_setting_changes_the_rule_and_the_message(): void
    {
        Setting::put('default_moq', '250');

        $this->actingAs($this->customer())
            ->post(route('customer.orders.store'), $this->orderPayload($this->product(), 100))
            ->assertSessionHasErrors(['items.0.quantity' => 'Minimum order quantity is 250 pieces. Please order at least 250 pieces to continue.']);
    }

    public function test_the_service_enforces_the_moq_too_not_only_the_form(): void
    {
        $customer = $this->customer();

        $this->expectException(ValidationException::class);

        app(OrderService::class)->place($customer, $this->orderPayload($this->product(), 10), $customer);
    }

    public function test_order_numbers_follow_the_bc_year_sequence_format_and_never_repeat(): void
    {
        $first = $this->placeOrder();
        $second = $this->placeOrder();
        $year = now()->year;

        $this->assertSame(sprintf('BC-%d-00001', $year), $first->order_number);
        $this->assertSame(sprintf('BC-%d-00002', $year), $second->order_number);
    }

    public function test_the_price_comes_from_the_database_not_from_the_request(): void
    {
        $customer = $this->customer();
        $product = $this->product(['unit_price' => '3500.00']);

        $payload = $this->orderPayload($product, 100);
        $payload['items'][0]['unit_price'] = '1.00';
        $payload['items'][0]['product_name'] = 'Hacked name';
        $payload['status'] = Order::STATUS_DELIVERED;
        $payload['order_number'] = 'BC-0000-99999';
        $payload['customer_id'] = $this->customer()->id;

        $this->actingAs($customer)->post(route('customer.orders.store'), $payload);

        $order = Order::with('items')->firstOrFail();
        $item = $order->items->first();

        $this->assertSame('3500.00', (string) $item->unit_price);
        $this->assertSame($product->name, $item->product_name);
        $this->assertSame(Order::STATUS_PLACED, $order->status);
        $this->assertNotSame('BC-0000-99999', $order->order_number);
        $this->assertSame($customer->id, $order->customer_id);
    }

    public function test_inactive_and_unknown_products_cannot_be_ordered(): void
    {
        $customer = $this->customer();
        $inactive = $this->product(['is_active' => false]);

        $this->actingAs($customer)->post(route('customer.orders.store'), $this->orderPayload($inactive, 100))
            ->assertSessionHasErrors('items.0.product_id');

        $payload = $this->orderPayload($this->product(), 100);
        $payload['items'][0]['product_id'] = 999999;
        $this->actingAs($customer)->post(route('customer.orders.store'), $payload)
            ->assertSessionHasErrors('items.0.product_id');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_stock_only_products_cannot_be_ordered_beyond_the_stock_on_hand(): void
    {
        $customer = $this->customer();
        $product = Product::factory()->stockOnly(150)->create();

        $this->actingAs($customer)->post(route('customer.orders.store'), $this->orderPayload($product, 200))
            ->assertSessionHasErrors('items.0.quantity');

        $this->actingAs($customer)->post(route('customer.orders.store'), $this->orderPayload($product, 150))
            ->assertSessionHasNoErrors();
    }

    public function test_the_same_stock_product_on_two_lines_is_checked_as_a_total(): void
    {
        $customer = $this->customer();
        $product = Product::factory()->stockOnly(200)->create();

        $payload = $this->orderPayload($product, 150);
        $payload['items'][1] = ['product_id' => $product->id, 'quantity' => 100];

        $this->actingAs($customer)->post(route('customer.orders.store'), $payload)
            ->assertSessionHasErrors('items.1.quantity');
        $this->assertDatabaseCount('orders', 0);

        // Two lines that together fit the stock are fine.
        $payload['items'][0]['quantity'] = 100;
        $this->actingAs($customer)->post(route('customer.orders.store'), $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_editing_an_order_cannot_move_the_date_into_the_past_but_an_unchanged_old_date_is_kept(): void
    {
        $customer = $this->customer();
        $order = app(OrderService::class)->place($customer, [
            'customer_name' => 'Buyer', 'delivery_address' => 'Dhaka', 'contact_number' => '01712345678',
            'requested_date' => today()->addDays(10)->toDateString(),
            'items' => [['product_id' => $this->product()->id, 'quantity' => 100]],
        ]);
        $admin = $this->admin();
        $service = app(OrderService::class);

        try {
            $service->updateDetails($order, ['requested_date' => today()->subDay()->toDateString()], $admin);
            $this->fail('A past date must be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('requested_date', $e->errors());
        }

        // An old order whose stored date is already past may be edited without touching the date.
        $order->forceFill(['requested_date' => today()->subDays(5)->toDateString()])->save();
        $updated = $service->updateDetails($order->fresh(), ['requested_date' => today()->subDays(5)->toDateString(), 'notes' => 'Call first'], $admin);

        $this->assertSame('Call first', $updated->notes);
        $this->assertSame(today()->subDays(5)->toDateString(), $updated->requested_date->toDateString());
    }

    public function test_size_breakdown_must_add_up_to_the_quantity(): void
    {
        $customer = $this->customer();
        $product = $this->product();

        $payload = $this->orderPayload($product, 100);
        $payload['items'][0]['sizes'] = ['S' => 30, 'M' => 30];

        $this->actingAs($customer)->post(route('customer.orders.store'), $payload)
            ->assertSessionHasErrors('items.0.sizes');

        $payload['items'][0]['sizes'] = ['S' => 50, 'M' => 50];
        $this->actingAs($customer)->post(route('customer.orders.store'), $payload)->assertSessionHasNoErrors();
    }

    public function test_server_side_errors_are_reported_against_the_row_that_was_submitted(): void
    {
        $customer = $this->customer();
        $good = $this->product();
        $bad = $this->product(['is_active' => false]);

        // The customer removed rows 1 and 2 in the browser, so the surviving rows are 0 and 3.
        $payload = $this->orderPayload($good, 100);
        $payload['items'] = [
            0 => ['product_id' => $good->id, 'quantity' => 100],
            3 => ['product_id' => $bad->id, 'quantity' => 100],
        ];

        $this->actingAs($customer)->post(route('customer.orders.store'), $payload)
            ->assertSessionHasErrors('items.3.product_id');
    }

    public function test_placing_an_order_stores_a_database_notification_for_the_customer(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer)->post(route('customer.orders.store'), $this->orderPayload($this->product(), 100));

        $this->assertSame(1, $customer->notifications()->count());
    }

    public function test_the_confirmation_notification_goes_to_the_customer_only(): void
    {
        Notification::fake();
        $customer = $this->customer();
        $other = $this->customer();

        $this->actingAs($customer)->post(route('customer.orders.store'), $this->orderPayload($this->product(), 100));

        Notification::assertSentTo($customer, OrderPlacedNotification::class);
        Notification::assertNotSentTo($other, OrderPlacedNotification::class);
    }

    public function test_the_confirmation_slip_html_and_pdf_open_for_the_owner(): void
    {
        $customer = $this->customer();
        $order = $this->placeOrder($customer);

        $this->actingAs($customer)->get(route('customer.orders.slip', $order->order_number))
            ->assertOk()
            ->assertSee($order->order_number);

        $this->actingAs($customer)->get(route('customer.orders.slip.pdf', $order->order_number))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_customer_can_cancel_their_own_order_while_it_is_still_placed(): void
    {
        $customer = $this->customer();
        $order = $this->placeOrder($customer);

        $this->actingAs($customer)
            ->post(route('customer.orders.cancel', $order->order_number), ['reason' => 'Changed my mind'])
            ->assertRedirect(route('customer.orders.show', $order->order_number));

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame('Changed my mind', $order->fresh()->cancel_reason);
    }

    public function test_a_customer_cannot_cancel_once_production_has_started(): void
    {
        $customer = $this->customer();
        $order = $this->placeOrder($customer);
        $order->forceFill(['status' => Order::STATUS_IN_PRODUCTION])->save();

        $this->actingAs($customer)
            ->post(route('customer.orders.cancel', $order->order_number), ['reason' => 'Too late'])
            ->assertForbidden();

        $this->assertSame(Order::STATUS_IN_PRODUCTION, $order->fresh()->status);
    }

    public function test_status_cannot_skip_steps_or_move_backwards(): void
    {
        $order = $this->placeOrder();
        $admin = $this->admin();
        $service = app(OrderService::class);

        try {
            $service->changeStatus($order, Order::STATUS_DELIVERED, $admin);
            $this->fail('Placed -> Delivered must be rejected.');
        } catch (ValidationException) {
            $this->assertSame(Order::STATUS_PLACED, $order->fresh()->status);
        }

        $service->changeStatus($order, Order::STATUS_IN_PRODUCTION, $admin);

        $this->expectException(ValidationException::class);
        $service->changeStatus($order->fresh(), Order::STATUS_PLACED, $admin);
    }

    public function test_an_order_cannot_be_marked_ready_before_production_is_complete(): void
    {
        $order = $this->placeOrder();
        $admin = $this->admin();
        $service = app(OrderService::class);
        $service->changeStatus($order, Order::STATUS_IN_PRODUCTION, $admin);

        $this->expectException(ValidationException::class);
        $service->changeStatus($order->fresh(), Order::STATUS_READY, $admin);
    }

    public function test_cancelling_requires_a_reason_and_cancelled_is_final(): void
    {
        $order = $this->placeOrder();
        $owner = $this->owner();

        $this->actingAs($owner)->post(route('admin.orders.cancel', $order), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->actingAs($owner)->post(route('admin.orders.cancel', $order), ['reason' => 'Duplicate order'])
            ->assertSessionHasNoErrors();
        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);

        $this->expectException(ValidationException::class);
        app(OrderService::class)->changeStatus($order->fresh(), Order::STATUS_IN_PRODUCTION, $owner);
    }

    public function test_bulk_status_change_reports_failures_per_order_without_blocking_the_others(): void
    {
        $a = $this->placeOrder();
        $b = $this->placeOrder();
        $b->forceFill(['status' => Order::STATUS_DELIVERED])->save();

        $result = app(OrderService::class)->bulkChangeStatus([$a->id, $b->id, 999999], Order::STATUS_IN_PRODUCTION, $this->admin());

        $this->assertSame([$a->id], $result['updated']);
        $this->assertArrayHasKey($b->id, $result['failed']);
        $this->assertArrayHasKey(999999, $result['failed']);
        $this->assertSame(Order::STATUS_IN_PRODUCTION, $a->fresh()->status);
        $this->assertSame(Order::STATUS_DELIVERED, $b->fresh()->status);
    }

    public function test_order_lists_and_forms_open_for_a_customer(): void
    {
        $customer = $this->customer();
        $this->product();
        $order = $this->placeOrder($customer);

        $this->actingAs($customer)->get(route('customer.orders.create'))->assertOk()->assertSee('order-form', false);
        $this->actingAs($customer)->get(route('customer.orders.index'))->assertOk();
        $this->actingAs($customer)->get(route('customer.orders.show', $order->order_number))->assertOk()->assertSee($order->order_number);
        $this->actingAs($customer)->get(route('customer.dashboard'))->assertOk();
    }
}
