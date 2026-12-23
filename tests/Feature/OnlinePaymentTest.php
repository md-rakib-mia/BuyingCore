<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\GatewayPayment;
use App\Models\Invoice;
use App\Models\ProductionEntry;
use App\Models\User;
use App\Services\DeliveryService;
use App\Services\InvoiceService;
use App\Services\OnlinePaymentService;
use App\Services\ProductionService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** SSLCommerz is always faked here: nothing in this class talks to the real gateway. */
class OnlinePaymentTest extends TestCase
{
    private function gatewayOn(): void
    {
        config(['gateway.sslcommerz.store_id' => 'teststore', 'gateway.sslcommerz.store_password' => 'testpass', 'gateway.sslcommerz.sandbox' => true]);
    }

    /** An issued invoice for $qty x $price, owned by a fresh customer. */
    private function invoice(int $qty = 100, string $price = '50.00'): Invoice
    {
        $customer = $this->customer();
        $order = $this->placeOrder($customer, $this->product(['unit_price' => $price]), $qty)->load('items');
        $admin = $this->admin();
        app(ProductionService::class)->create($order, ['order_item_id' => $order->items->first()->id, 'produced_quantity' => $qty, 'status' => ProductionEntry::STATUS_COMPLETED], $admin);
        $d = app(DeliveryService::class)->create($order, ['items' => [['order_item_id' => $order->items->first()->id, 'quantity' => $qty]], 'courier' => 'Own Delivery'], $admin);
        app(DeliveryService::class)->updateStatus($d, Delivery::STATUS_IN_TRANSIT, $admin);
        app(DeliveryService::class)->updateStatus($d->fresh(), Delivery::STATUS_DELIVERED, $admin);
        $draft = app(InvoiceService::class)->createDraft($order, [], $admin);

        return app(InvoiceService::class)->issue($draft, $admin);
    }

    private function freshHttp(): void
    {
        app()->forgetInstance(\Illuminate\Http\Client\Factory::class);
        Http::clearResolvedInstance(\Illuminate\Http\Client\Factory::class);
    }

    private function sessionOk(): void
    {
        $this->freshHttp();   // Http::fake() stubs accumulate and the first match wins
        Http::fake(['*/gwprocess/v4/api.php' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/abc', 'sessionkey' => 'k'], 200)]);
    }

    private function start(Invoice $invoice): GatewayPayment
    {
        $this->sessionOk();
        // Earlier attempts in a test are treated as old, so the one-open-attempt rule does not get in the way.
        GatewayPayment::query()->update(['created_at' => now()->subHour()]);
        app(OnlinePaymentService::class)->start($invoice, $invoice->customer);

        return GatewayPayment::query()->latest('id')->firstOrFail();
    }

    private function validReply(GatewayPayment $gp, array $o = []): array
    {
        return array_merge(['status' => 'VALID', 'tran_id' => $gp->tran_id, 'val_id' => 'V1', 'amount' => (string) $gp->amount, 'currency_type' => 'BDT', 'currency_amount' => (string) $gp->amount, 'risk_level' => '0', 'card_type' => 'VISA'], $o);
    }

    private function validateWith(array $reply): void
    {
        $this->freshHttp();
        Http::fake(['*/validator/api/validationserverAPI.php*' => Http::response($reply, 200)]);
    }

    public function test_offered_only_when_configured_and_within_gateway_limits(): void
    {
        $svc = app(OnlinePaymentService::class);
        $inv = $this->invoice(100, '50.00');   // 5000.00
        $this->assertFalse($svc->canOffer($inv));   // gateway off

        $this->gatewayOn();
        $this->assertTrue($svc->canOffer($inv));
        $this->assertFalse($svc->canOffer($this->invoice(100, '0.09')));          // 9.00, under the 10.00 minimum
        $this->assertTrue($svc->canOffer($this->invoice(100, '0.10')));          // 10.00, exactly the minimum
        $this->assertTrue($svc->canOffer($this->invoice(100, '5000.00')));      // 500,000.00, exactly the maximum
        $this->assertFalse($svc->canOffer($this->invoice(100, '5000.01')));
    }

    public function test_starting_records_an_attempt_for_the_full_balance_and_redirects_to_the_gateway(): void
    {
        $this->gatewayOn();
        $this->sessionOk();
        $inv = $this->invoice();

        $this->actingAs($inv->customer)->post(route('customer.invoices.pay', $inv->invoice_number))->assertRedirect('https://sandbox.sslcommerz.com/EasyCheckOut/abc');

        $gp = GatewayPayment::query()->firstOrFail();
        $this->assertSame('5000.00', (string) $gp->amount);
        $this->assertSame(GatewayPayment::INITIATED, $gp->status);
        $this->assertMatchesRegularExpression('/^BC\d{6}[A-F0-9]{20}$/', $gp->tran_id);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/gwprocess/v4/api.php') && $r['total_amount'] === '5000.00' && $r['currency'] === 'BDT' && $r['tran_id'] === $gp->tran_id
            && $r['ipn_url'] === route('payments.sslcommerz.ipn') && $r['success_url'] === route('payments.sslcommerz.success'));
    }

    public function test_a_gateway_that_refuses_or_points_elsewhere_fails_safely(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();

        Http::fake(['*' => Http::response(['status' => 'FAILED', 'failedreason' => 'x'], 200)]);
        $this->actingAs($inv->customer)->post(route('customer.invoices.pay', $inv->invoice_number))->assertSessionHas('error');
        $this->assertSame(GatewayPayment::FAILED, GatewayPayment::query()->latest('id')->first()->status);

        foreach (['https://evil.example/pay', 'http://sandbox.sslcommerz.com/x', 'https://sslcommerz.com.evil.example/x'] as $url) {
            Http::fake(['*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => $url], 200)]);
            $this->actingAs($inv->customer)->post(route('customer.invoices.pay', $inv->invoice_number))->assertSessionHas('error');
        }
        $this->assertSame(0, $inv->fresh()->payments()->count());
    }

    public function test_only_the_owner_of_an_issued_invoice_can_start(): void
    {
        $this->gatewayOn();
        $this->sessionOk();
        $inv = $this->invoice();

        $this->actingAs($this->customer())->post(route('customer.invoices.pay', $inv->invoice_number))->assertNotFound();
        $this->actingAs($this->admin())->post(route('customer.invoices.pay', $inv->invoice_number))->assertForbidden();
        $this->assertSame(0, GatewayPayment::query()->count());

        config(['gateway.sslcommerz.store_id' => '']);
        $this->actingAs($inv->customer)->post(route('customer.invoices.pay', $inv->invoice_number))->assertSessionHasErrors('invoice');
    }

    public function test_a_validated_payment_is_recorded_once_even_if_callbacks_repeat(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $gp = $this->start($inv);
        $this->validateWith($this->validReply($gp));
        $svc = app(OnlinePaymentService::class);

        $svc->handleCallback('success', ['tran_id' => $gp->tran_id, 'val_id' => 'V1', 'status' => 'VALID']);
        $svc->handleCallback('ipn', ['tran_id' => $gp->tran_id, 'val_id' => 'V1', 'status' => 'VALID']);
        $svc->handleCallback('success', ['tran_id' => $gp->tran_id, 'val_id' => 'V1']);

        $gp->refresh();
        $inv->refresh();
        $this->assertSame(GatewayPayment::PAID, $gp->status);
        $this->assertNotNull($gp->payment_id);
        $this->assertSame(1, $inv->payments()->count());
        $this->assertSame('5000.00', (string) $inv->amount_paid);
        $this->assertSame(Invoice::PAYMENT_PAID, $inv->payment_status);
        $this->assertSame('online', $inv->payments()->first()->method);
        $this->assertSame($gp->tran_id, $inv->payments()->first()->reference_number);
        Http::assertSentCount(1);   // one validation call only: the repeated callbacks do not ask the gateway again
    }

    public function test_forged_or_unconfirmed_callbacks_record_nothing(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $gp = $this->start($inv);
        $svc = app(OnlinePaymentService::class);

        $cases = [
            ['status' => 'INVALID_TRANSACTION'],
            ['status' => 'VALID', 'tran_id' => 'BC000000OTHER'],
            ['status' => 'VALID', 'currency_type' => 'USD'],
            ['status' => 'VALID', 'currency_amount' => '4999.99', 'amount' => '4999.99'],
            ['status' => 'VALID', 'currency_amount' => '5000.01', 'amount' => '5000.01'],
            ['status' => 'VALID', 'currency_amount' => 'abc'],
            ['status' => 'VALID', 'risk_level' => '1'],
        ];
        foreach ($cases as $i => $override) {
            $gp = $this->start($inv);   // a fresh attempt each time, so earlier outcomes do not hide this one
            $this->validateWith($this->validReply($gp, $override));
            $svc->handleCallback('success', ['tran_id' => $gp->tran_id, 'val_id' => 'V'.$i]);
            $this->assertNotSame(GatewayPayment::PAID, $gp->fresh()->status, "case {$i} was accepted");
            $this->assertSame(0, $inv->fresh()->payments()->count(), "case {$i} recorded money");
        }
        $this->assertSame(GatewayPayment::FAILED, GatewayPayment::query()->where('val_id', 'V0')->first()->status);
        $this->assertSame(GatewayPayment::REVIEW, GatewayPayment::query()->where('val_id', 'V3')->first()->status);
        $this->assertSame(GatewayPayment::REVIEW, GatewayPayment::query()->where('val_id', 'V6')->first()->status);
    }

    public function test_a_browser_post_without_a_val_id_or_with_fail_cancel_never_touches_the_invoice(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $svc = app(OnlinePaymentService::class);

        $gp = $this->start($inv);
        $svc->handleCallback('success', ['tran_id' => $gp->tran_id, 'status' => 'VALID']);   // no val_id: cannot be validated
        $this->assertSame(GatewayPayment::FAILED, $gp->fresh()->status);

        $gp = $this->start($inv);
        $svc->handleCallback('cancel', ['tran_id' => $gp->tran_id]);
        $this->assertSame(GatewayPayment::CANCELLED, $gp->fresh()->status);

        $gp = $this->start($inv);
        $svc->handleCallback('ipn', ['tran_id' => $gp->tran_id, 'status' => 'FAILED', 'val_id' => 'V']);
        $this->assertSame(GatewayPayment::FAILED, $gp->fresh()->status);
        $this->assertNull($svc->handleCallback('success', ['tran_id' => 'nope', 'val_id' => 'V']));
        $this->assertNull($svc->handleCallback('success', ['tran_id' => ['x'], 'val_id' => 'V']));
        $this->assertSame(0, $inv->fresh()->payments()->count());
    }

    public function test_a_late_valid_ipn_still_settles_an_attempt_the_customer_cancelled(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $gp = $this->start($inv);
        $svc = app(OnlinePaymentService::class);
        $svc->handleCallback('cancel', ['tran_id' => $gp->tran_id]);
        $this->validateWith($this->validReply($gp));
        $svc->handleCallback('ipn', ['tran_id' => $gp->tran_id, 'val_id' => 'V1', 'status' => 'VALID']);

        $this->assertSame(GatewayPayment::PAID, $gp->fresh()->status);
        $this->assertSame('5000.00', (string) $inv->fresh()->amount_paid);
    }

    public function test_an_unreachable_validation_service_leaves_the_attempt_waiting(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $gp = $this->start($inv);
        $this->freshHttp();
        Http::fake(['*/validator/*' => Http::response('', 500)]);
        app(OnlinePaymentService::class)->handleCallback('success', ['tran_id' => $gp->tran_id, 'val_id' => 'V1']);
        $this->assertSame(GatewayPayment::INITIATED, $gp->fresh()->status);

        $this->validateWith($this->validReply($gp));   // the IPN arrives later and settles it
        app(OnlinePaymentService::class)->handleCallback('ipn', ['tran_id' => $gp->tran_id, 'val_id' => 'V1', 'status' => 'VALID']);
        $this->assertSame(GatewayPayment::PAID, $gp->fresh()->status);
    }

    public function test_money_that_cannot_be_applied_goes_to_review_not_to_the_invoice(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $gp = $this->start($inv);
        // Staff record a cash payment for the full amount while the customer is still on the gateway page.
        app(InvoiceService::class)->recordPayment($inv->fresh(), ['amount' => '5000.00', 'method' => 'cash', 'payment_date' => today()->toDateString()], $this->admin());

        $this->validateWith($this->validReply($gp));
        app(OnlinePaymentService::class)->handleCallback('ipn', ['tran_id' => $gp->tran_id, 'val_id' => 'V1', 'status' => 'VALID']);

        $gp->refresh();
        $this->assertSame(GatewayPayment::REVIEW, $gp->status);
        $this->assertStringContainsString('Money was taken', (string) $gp->note);
        $this->assertSame(1, $inv->fresh()->payments()->count());   // only the cash payment
        $this->assertSame('5000.00', (string) $inv->fresh()->amount_paid);
        $this->assertDatabaseHas('activity_logs', ['action' => 'payment.online_review']);
    }

    public function test_a_second_callback_holding_a_stale_copy_cannot_pay_twice(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $gp = $this->start($inv);
        $stale = GatewayPayment::query()->findOrFail($gp->id);   // what a racing request read before the other one finished
        $this->validateWith($this->validReply($gp));
        app(OnlinePaymentService::class)->handleCallback('ipn', ['tran_id' => $gp->tran_id, 'val_id' => 'V1', 'status' => 'VALID']);

        $settle = new \ReflectionMethod(OnlinePaymentService::class, 'settle');
        $settle->invoke(app(OnlinePaymentService::class), $stale, $this->validReply($gp));

        $this->assertSame(1, $inv->fresh()->payments()->count());
        $this->assertSame(GatewayPayment::PAID, $gp->fresh()->status);   // a paid attempt is never rewritten
        $this->assertSame('5000.00', (string) $inv->fresh()->amount_paid);
    }

    public function test_a_second_attempt_is_refused_while_one_is_open(): void
    {
        $this->gatewayOn();
        $this->sessionOk();
        $inv = $this->invoice();

        $this->actingAs($inv->customer)->post(route('customer.invoices.pay', $inv->invoice_number))->assertRedirect();
        $this->actingAs($inv->customer)->post(route('customer.invoices.pay', $inv->invoice_number))->assertSessionHasErrors('invoice');
        $this->assertSame(1, GatewayPayment::query()->count());

        $this->travel(11)->minutes();   // an abandoned attempt stops blocking
        $this->sessionOk();
        $this->actingAs($inv->customer)->post(route('customer.invoices.pay', $inv->invoice_number))->assertRedirect();
        $this->assertSame(2, GatewayPayment::query()->count());
    }

    public function test_sandbox_credentials_are_never_offered_on_a_production_site(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $svc = app(OnlinePaymentService::class);
        $this->assertTrue($svc->canOffer($inv));

        $this->app['env'] = 'production';
        $this->assertFalse($svc->canOffer($inv));
        config(['gateway.sslcommerz.sandbox' => false]);
        $this->assertTrue($svc->canOffer($inv));
    }

    private function lookup(array $body, int $status = 200): void
    {
        $this->freshHttp();
        Http::fake([
            '*/merchantTransIDvalidationAPI.php*' => Http::response($body, $status),
            '*/validationserverAPI.php*' => Http::response($this->lastValid ?? [], 200),
        ]);
    }

    private ?array $lastValid = null;

    private function oldAttempt(Invoice $inv, int $minutes = 30): GatewayPayment
    {
        $gp = $this->start($inv);
        $gp->forceFill(['created_at' => now()->subMinutes($minutes)])->save();

        return $gp;
    }

    public function test_reconcile_settles_an_attempt_whose_callbacks_never_arrived(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $gp = $this->oldAttempt($inv);
        $this->lastValid = $this->validReply($gp);
        $this->lookup(['APIConnect' => 'DONE', 'no_of_trans_found' => 1, 'element' => [['status' => 'VALID', 'tran_id' => $gp->tran_id, 'val_id' => 'V9']]]);

        $r = app(OnlinePaymentService::class)->reconcilePending();

        $this->assertSame(1, $r['settled']);
        $this->assertSame(GatewayPayment::PAID, $gp->fresh()->status);
        $this->assertSame(1, $inv->fresh()->payments()->count());
        $again = app(OnlinePaymentService::class)->reconcilePending();   // nothing left to do, nothing doubled
        $this->assertSame(0, $again['checked']);
        $this->assertSame(1, $inv->fresh()->payments()->count());
    }

    public function test_reconcile_trusts_the_validation_service_not_the_lookup(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $gp = $this->oldAttempt($inv);
        $this->lastValid = $this->validReply($gp, ['currency_amount' => '1.00', 'amount' => '1.00']);   // lookup claims VALID, validation disagrees on the amount
        $this->lookup(['no_of_trans_found' => 1, 'element' => [['status' => 'VALID', 'val_id' => 'V9']]]);

        app(OnlinePaymentService::class)->reconcilePending();

        $this->assertSame(GatewayPayment::REVIEW, $gp->fresh()->status);
        $this->assertSame(0, $inv->fresh()->payments()->count());
    }

    public function test_reconcile_leaves_recent_attempts_alone_and_backs_off(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $recent = $this->start($inv);   // just created
        $this->lookup(['no_of_trans_found' => 0, 'element' => []]);
        $svc = app(OnlinePaymentService::class);
        $this->assertSame(0, $svc->reconcilePending()['checked']);

        $recent->forceFill(['created_at' => now()->subMinutes(15)])->save();
        $this->assertSame(1, $svc->reconcilePending()['checked']);
        $this->assertSame(0, $svc->reconcilePending()['checked'], 'checked again straight away');
        $this->travel(21)->minutes();   // second wait is 20 minutes
        $this->assertSame(1, $svc->reconcilePending()['checked']);
        $this->assertSame(GatewayPayment::INITIATED, $recent->fresh()->status);   // still waiting: the customer may be paying
    }

    public function test_reconcile_expires_old_attempts_the_gateway_has_no_payment_for(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $gp = $this->oldAttempt($inv, 25 * 60);
        $this->lookup(['no_of_trans_found' => 0, 'element' => []]);

        $r = app(OnlinePaymentService::class)->reconcilePending();

        $this->assertSame(1, $r['expired']);
        $this->assertSame(GatewayPayment::FAILED, $gp->fresh()->status);
        $this->assertSame(0, $inv->fresh()->payments()->count());
    }

    public function test_reconcile_gives_up_after_the_bounded_number_of_unanswered_checks(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $gp = $this->oldAttempt($inv);
        $this->lookup([], 500);
        $svc = app(OnlinePaymentService::class);

        for ($i = 0; $i < OnlinePaymentService::RECONCILE_MAX_CHECKS; $i++) {
            $this->travel(3)->hours();
            $gp->forceFill(['created_at' => now()->subMinutes(30)])->save();
            $svc->reconcilePending();
        }

        $gp->refresh();
        $this->assertSame(GatewayPayment::REVIEW, $gp->status);
        $this->assertStringContainsString('could not be asked', (string) $gp->note);
        $this->assertSame(0, $inv->fresh()->payments()->count());
    }

    public function test_the_reconcile_command_runs_and_is_scheduled(): void
    {
        $this->artisan('buyingcore:reconcile-online-payments')->expectsOutputToContain('Checked 0')->assertSuccessful();
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($e) => $e->command);
        $this->assertTrue($events->contains(fn ($c) => str_contains($c, 'buyingcore:reconcile-online-payments')));
    }

    public function test_staff_cannot_record_the_online_method_by_hand(): void
    {
        $inv = $this->invoice();
        $this->actingAs($this->staff(['payments', 'invoices']))->post(route('admin.payments.store', $inv), ['amount' => '10.00', 'method' => 'online', 'payment_date' => today()->toDateString(), 'reference_number' => 'x'])
            ->assertSessionHasErrors('method');
        $this->assertSame(0, $inv->fresh()->payments()->count());
    }

    public function test_callback_routes_work_without_csrf_or_session_and_redirect_with_a_get(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $gp = $this->start($inv);
        $this->validateWith($this->validReply($gp));

        $res = $this->post(route('payments.sslcommerz.success'), ['tran_id' => $gp->tran_id, 'val_id' => 'V1', 'status' => 'VALID']);
        $res->assertStatus(303)->assertRedirect(route('customer.invoices.index', ['tx' => $gp->tran_id]));
        $this->assertSame([], $res->headers->getCookies(), 'the callback must not set a session cookie');
        $this->assertSame(GatewayPayment::PAID, $gp->fresh()->status);

        $this->post(route('payments.sslcommerz.ipn'), ['tran_id' => 'unknown'])->assertOk()->assertSee('OK');
        $this->post(route('payments.sslcommerz.fail'), [])->assertStatus(303)->assertRedirect(route('customer.invoices.index'));
        $this->get(route('payments.sslcommerz.success'))->assertStatus(405);
    }

    public function test_the_customer_sees_the_result_only_for_their_own_attempt(): void
    {
        $this->gatewayOn();
        $inv = $this->invoice();
        $gp = $this->start($inv);
        $this->validateWith($this->validReply($gp));
        app(OnlinePaymentService::class)->handleCallback('success', ['tran_id' => $gp->tran_id, 'val_id' => 'V1']);

        $this->actingAs($inv->customer)->get(route('customer.invoices.index', ['tx' => $gp->tran_id]))->assertOk()->assertSee('Payment received');
        $this->actingAs($this->customer())->get(route('customer.invoices.index', ['tx' => $gp->tran_id]))->assertOk()->assertDontSee('Payment received');
    }

    public function test_pay_button_shows_only_when_payable_and_admin_list_needs_the_payments_permission(): void
    {
        $inv = $this->invoice();
        $this->actingAs($inv->customer)->get(route('customer.invoices.index'))->assertOk()->assertDontSee('Pay online');
        $this->gatewayOn();
        $this->actingAs($inv->customer)->get(route('customer.invoices.index'))->assertOk()->assertSee('Pay online');

        $this->actingAs($this->staff(['payments']))->get(route('admin.online-payments.index'))->assertOk();
        $this->actingAs($this->staff(['invoices']))->get(route('admin.online-payments.index'))->assertForbidden();
        $this->actingAs($inv->customer)->get(route('admin.online-payments.index'))->assertForbidden();
    }
}
