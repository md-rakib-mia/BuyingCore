<?php

namespace Tests\Feature;

use App\Mail\InvoiceMail;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\Order;
use App\Models\ProductionEntry;
use App\Models\User;
use App\Notifications\InvoiceIssuedNotification;
use App\Notifications\OrderPlacedNotification;
use App\Notifications\OrderStatusNotification;
use App\Services\DeliveryService;
use App\Services\InvoiceService;
use App\Services\MessageService;
use App\Services\Notifier;
use App\Services\OrderService;
use App\Services\ProductionService;
use App\Support\MailOutcome;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Messaging threads, public tracking privacy, customer notifications and honest mail reporting.
 */
class CommunicationTest extends TestCase
{
    // ----- Messaging -----

    public function test_a_customer_message_lands_in_their_own_thread_and_is_encrypted_at_rest(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer)
            ->post(route('customer.messages.store'), ['body' => 'Please call me about my order.'])
            ->assertRedirect(route('customer.messages.index'));

        $message = Message::query()->firstOrFail();
        $this->assertSame($customer->id, $message->customer_id);
        $this->assertTrue($message->from_customer);
        $this->assertNotSame('Please call me about my order.', $message->getRawOriginal('body'));
    }

    public function test_threads_are_private_between_customers(): void
    {
        $alice = $this->customer();
        $bob = $this->customer();
        $messages = app(MessageService::class);
        $messages->sendFromCustomer($alice, 'Alice secret');
        $messages->sendFromCustomer($bob, 'Bob note');

        $this->actingAs($bob)->get(route('customer.messages.index'))
            ->assertOk()->assertSee('Bob note')->assertDontSee('Alice secret');

        $poll = $this->actingAs($bob)->getJson(route('customer.messages.poll'))->assertOk()->json('messages');
        $this->assertCount(1, $poll);
        $this->assertSame('Bob note', $poll[0]['body']);
    }

    public function test_a_customer_cannot_post_into_another_customers_thread_by_forging_an_id(): void
    {
        $alice = $this->customer();
        $bob = $this->customer();

        $this->actingAs($bob)->post(route('customer.messages.store'), ['body' => 'Hi', 'customer_id' => $alice->id]);

        $this->assertSame(0, Message::query()->where('customer_id', $alice->id)->count());
        $this->assertSame(1, Message::query()->where('customer_id', $bob->id)->count());
    }

    public function test_staff_with_the_messages_permission_can_read_and_reply(): void
    {
        $customer = $this->customer();
        app(MessageService::class)->sendFromCustomer($customer, 'Where is my order?');
        $staff = $this->staff(['messages']);

        $this->actingAs($staff)->get(route('admin.messages.show', $customer))->assertOk()->assertSee('Where is my order?');
        $this->post(route('admin.messages.reply', $customer), ['body' => 'It ships Monday.'])->assertSessionHasNoErrors();

        $reply = Message::query()->where('from_customer', false)->firstOrFail();
        $this->assertSame($staff->id, $reply->sender_id);
        $this->assertSame($customer->id, $reply->customer_id);
    }

    public function test_staff_without_the_permission_cannot_reach_threads(): void
    {
        $customer = $this->customer();

        $this->actingAs($this->staff(['orders']))->get(route('admin.messages.show', $customer))->assertForbidden();
        $this->post(route('admin.messages.reply', $customer), ['body' => 'x'])->assertForbidden();
    }

    public function test_a_thread_can_only_be_opened_for_customers_not_staff_accounts(): void
    {
        $this->actingAs($this->owner())->get(route('admin.messages.show', $this->admin()))->assertNotFound();
    }

    public function test_unread_flags_clear_when_each_side_reads(): void
    {
        $customer = $this->customer();
        $messages = app(MessageService::class);
        $messages->sendFromCustomer($customer, 'Question');
        $messages->replyAsStaff($customer, $this->owner(), 'Answer');

        $this->assertSame(1, $messages->unreadForCustomer($customer));
        $this->assertSame(1, Message::query()->unreadByAdmin()->count());

        $this->actingAs($customer)->get(route('customer.messages.index'));
        $this->assertSame(0, $messages->unreadForCustomer($customer));

        $this->actingAs($this->owner())->get(route('admin.messages.show', $customer));
        $this->assertSame(0, Message::query()->unreadByAdmin()->count());
    }

    public function test_polling_returns_only_newer_messages(): void
    {
        $customer = $this->customer();
        $messages = app(MessageService::class);
        $first = $messages->sendFromCustomer($customer, 'one');
        $messages->sendFromCustomer($customer, 'two');

        $json = $this->actingAs($customer)->getJson(route('customer.messages.poll', ['after' => $first->id]))->json('messages');

        $this->assertCount(1, $json);
        $this->assertSame('two', $json[0]['body']);
    }

    public function test_message_bodies_are_validated_and_escaped_when_shown(): void
    {
        $customer = $this->customer();
        $this->actingAs($customer);

        $this->post(route('customer.messages.store'), ['body' => ''])->assertSessionHasErrors('body');
        $this->post(route('customer.messages.store'), ['body' => str_repeat('a', 2001)])->assertSessionHasErrors('body');

        $this->post(route('customer.messages.store'), ['body' => '<script>alert(1)</script>']);
        $html = $this->get(route('customer.messages.index'))->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    // ----- Tracking privacy -----

    private function deliveredOrder(bool $arrived = false): array
    {
        $customer = $this->customer();
        $order = $this->placeOrder($customer)->load('items');
        $admin = $this->admin();

        app(ProductionService::class)->create($order, [
            'order_item_id' => $order->items->first()->id,
            'produced_quantity' => 100,
            'status' => ProductionEntry::STATUS_COMPLETED,
        ], $admin);

        $deliveries = app(DeliveryService::class);
        $delivery = $deliveries->create($order, [
            'items' => [['order_item_id' => $order->items->first()->id, 'quantity' => 100]],
            'courier' => 'Pathao',
            'tracking_code' => 'TRK-7777',
        ], $admin);
        $delivery = $deliveries->updateStatus($delivery, Delivery::STATUS_IN_TRANSIT, $admin);

        if ($arrived) {
            $delivery = $deliveries->updateStatus($delivery->fresh(), Delivery::STATUS_DELIVERED, $admin);
        }

        return [$customer, $order->fresh(), $delivery];
    }

    public function test_guests_see_status_but_never_address_phone_name_or_prices(): void
    {
        [$customer, $order, $delivery] = $this->deliveredOrder();

        foreach (['TRK-7777', $order->order_number, strtolower($order->order_number)] as $term) {
            $html = $this->get(route('tracking.show', ['code' => $term]))->assertOk()->getContent();

            $this->assertStringContainsString($order->order_number, $html);
            $this->assertStringNotContainsString($order->delivery_address, $html);
            $this->assertStringNotContainsString('01712345678', $html);
            $this->assertStringNotContainsString('Test Buyer', $html);
            $this->assertStringNotContainsString('350,000', $html);
            $this->assertStringNotContainsString('3,500', $html);
        }
    }

    public function test_a_cancelled_order_shows_the_cancellation_date_to_guests(): void
    {
        // Regression: a Blade directive glued to a word ("cancelled@if") was not compiled and broke the page.
        $order = $this->placeOrder();
        app(OrderService::class)->cancel($order, $this->admin(), 'Buyer changed plans');

        $this->get(route('tracking.show', ['code' => $order->order_number]))
            ->assertOk()
            ->assertSee('This order was cancelled on', false);
    }

    public function test_an_unknown_code_gets_a_neutral_not_found_message(): void
    {
        $this->get(route('tracking.show', ['code' => 'NOPE-1234']))->assertOk()->assertSee('check the code', false);
    }

    public function test_tracking_input_is_whitelisted(): void
    {
        $this->get(route('tracking.show', ['code' => "x'; DROP TABLE orders;--"]))->assertSessionHasErrors('code');
        $this->get(route('tracking.show', ['code' => 'ab']))->assertSessionHasErrors('code');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_a_pending_dispatch_delivery_is_hidden_from_guests(): void
    {
        $customer = $this->customer();
        $order = $this->placeOrder($customer)->load('items');
        $admin = $this->admin();

        app(ProductionService::class)->create($order, [
            'order_item_id' => $order->items->first()->id,
            'produced_quantity' => 100,
            'status' => ProductionEntry::STATUS_COMPLETED,
        ], $admin);

        app(DeliveryService::class)->create($order, [
            'items' => [['order_item_id' => $order->items->first()->id, 'quantity' => 100]],
            'courier' => 'Own Delivery',
            'tracking_code' => 'TRK-PEND-1',
        ], $admin);

        $this->get(route('tracking.show', ['code' => 'TRK-PEND-1']))->assertOk()->assertDontSee('Own Delivery');
    }

    public function test_tracking_lookups_are_rate_limited(): void
    {
        $limit = (int) config('buyingcore.rate_limits.tracking_lookup_per_minute');

        foreach (range(1, $limit) as $i) {
            $this->get(route('tracking.show', ['code' => 'ABC-'.$i]))->assertOk();
        }

        // Over the limit a browser is sent back with a friendly message instead of a bare 429 page.
        $this->get(route('tracking.show', ['code' => 'ABC-999']))
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    // ----- Notifications -----

    public function test_placing_an_order_notifies_the_customer(): void
    {
        Notification::fake();
        $customer = $this->customer();

        // The confirmation is sent by the controller (the service only places the order).
        $this->actingAs($customer)
            ->post(route('customer.orders.store'), $this->orderPayload($this->product()))
            ->assertRedirect();

        Notification::assertSentTo($customer, OrderPlacedNotification::class);
    }

    public function test_status_changes_notify_the_customer_but_not_other_people(): void
    {
        $customer = $this->customer();
        $other = $this->customer();
        $order = $this->placeOrder($customer);

        Notification::fake();
        app(OrderService::class)->changeStatus($order, Order::STATUS_IN_PRODUCTION, $this->admin());

        Notification::assertSentTo($customer, OrderStatusNotification::class, fn ($n) => $n->toStatus === Order::STATUS_IN_PRODUCTION);
        Notification::assertNotSentTo($other, OrderStatusNotification::class);
    }

    public function test_issuing_an_invoice_notifies_the_customer_but_creating_a_draft_does_not(): void
    {
        [$customer, $order] = $this->deliveredOrder(arrived: true);
        $admin = $this->admin();

        Notification::fake();
        $draft = app(InvoiceService::class)->createDraft($order, [], $admin);
        Notification::assertNothingSent();

        app(InvoiceService::class)->issue($draft, $admin);
        Notification::assertSentTo($customer, InvoiceIssuedNotification::class);
    }

    public function test_a_customer_only_sees_and_marks_their_own_notifications(): void
    {
        $alice = $this->customer();
        $bob = $this->customer();
        app(Notifier::class)->orderPlaced($this->placeOrder($alice));
        $aliceNotice = $alice->notifications()->firstOrFail();

        $this->actingAs($bob)->post(route('customer.notifications.read', ['id' => $aliceNotice->id]))->assertNotFound();
        $this->assertNull($aliceNotice->fresh()->read_at);

        $this->actingAs($alice)->post(route('customer.notifications.read', ['id' => $aliceNotice->id]));
        $this->assertNotNull($aliceNotice->fresh()->read_at);
    }

    public function test_mark_all_read_does_not_touch_other_customers(): void
    {
        $alice = $this->customer();
        $bob = $this->customer();
        app(Notifier::class)->orderPlaced($this->placeOrder($alice));
        app(Notifier::class)->orderPlaced($this->placeOrder($bob));

        $this->actingAs($alice)->post(route('customer.notifications.read-all'));

        $this->assertSame(0, $alice->unreadNotifications()->count());
        $this->assertSame(1, $bob->unreadNotifications()->count());
    }

    // ----- Honest mail reporting -----

    public function test_invoice_email_reports_what_happened_and_never_claims_delivery(): void
    {
        Mail::fake();
        [$customer, $order] = $this->deliveredOrder(arrived: true);
        $admin = $this->admin();
        $invoice = app(InvoiceService::class)->issue(app(InvoiceService::class)->createDraft($order, [], $admin), $admin);

        $response = $this->actingAs($admin)->post(route('admin.invoices.email', $invoice));

        Mail::assertSent(InvoiceMail::class, fn ($mail) => $mail->hasTo($customer->email));
        $message = (string) session('success');
        $this->assertStringContainsString('handed to the mail server', $message);
        $this->assertStringContainsString('not confirmed', $message);
        $this->assertStringNotContainsStringIgnoringCase('delivered to', $message);
        $response->assertRedirect();
    }

    public function test_a_broken_mail_server_does_not_break_the_page(): void
    {
        [$customer, $order] = $this->deliveredOrder(arrived: true);
        $admin = $this->admin();
        $invoice = app(InvoiceService::class)->issue(app(InvoiceService::class)->createDraft($order, [], $admin), $admin);

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

        $this->actingAs($admin)->post(route('admin.invoices.email', $invoice))->assertRedirect();

        $this->assertStringContainsString('could not be sent', (string) session('warning'));
    }

    public function test_the_mail_outcome_wording_never_says_delivered(): void
    {
        foreach (MailOutcome::cases() as $case) {
            $this->assertStringNotContainsStringIgnoringCase('delivered', $case->label());
        }

        $this->assertTrue(MailOutcome::Failed->isProblem());
        $this->assertFalse(MailOutcome::Sent->isProblem());
    }

    public function test_an_unverified_customer_gets_no_invoice_email(): void
    {
        Mail::fake();
        $customer = User::factory()->unverified()->create();
        $order = $this->placeOrder($customer);
        $invoice = Invoice::factory()->issued('1000.00')->create(['order_id' => $order->id, 'customer_id' => $customer->id]);

        $this->actingAs($this->owner())->post(route('admin.invoices.email', $invoice));

        Mail::assertNothingSent();
        $this->assertStringContainsString('not sent', (string) session('warning'));
    }
}
