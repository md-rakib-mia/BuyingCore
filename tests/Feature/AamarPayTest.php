<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\GatewayPayment;
use App\Models\Invoice;
use App\Models\ProductionEntry;
use App\Services\DeliveryService;
use App\Services\InvoiceService;
use App\Services\OnlinePaymentService;
use App\Services\ProductionService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** aamarPay is always faked here: the real sandbox has never been called from the build environment. */
class AamarPayTest extends TestCase
{
    private function on(): void
    {
        config(['gateway.default' => 'aamarpay', 'gateway.aamarpay.store_id' => 'teststore', 'gateway.aamarpay.signature_key' => 'testkey', 'gateway.aamarpay.sandbox' => true]);
    }

    private function invoice(): Invoice
    {
        $customer = $this->customer();
        $order = $this->placeOrder($customer, $this->product(['unit_price' => '50.00']), 100)->load('items');
        $admin = $this->admin();
        $item = $order->items->first()->id;
        app(ProductionService::class)->create($order, ['order_item_id' => $item, 'produced_quantity' => 100, 'status' => ProductionEntry::STATUS_COMPLETED], $admin);
        $d = app(DeliveryService::class)->create($order, ['items' => [['order_item_id' => $item, 'quantity' => 100]], 'courier' => 'Own Delivery'], $admin);
        app(DeliveryService::class)->updateStatus($d, Delivery::STATUS_IN_TRANSIT, $admin);
        app(DeliveryService::class)->updateStatus($d->fresh(), Delivery::STATUS_DELIVERED, $admin);

        return app(InvoiceService::class)->issue(app(InvoiceService::class)->createDraft($order, [], $admin), $admin);
    }

    private function fresh(): void
    {
        app()->forgetInstance(\Illuminate\Http\Client\Factory::class);
        Http::clearResolvedInstance(\Illuminate\Http\Client\Factory::class);
    }

    private function start(Invoice $inv): GatewayPayment
    {
        $this->fresh();
        Http::fake(['*/index.php' => Http::response(['result' => 'true', 'payment_url' => 'https://sandbox.aamarpay.com/paynow.php?track=abc'], 200)]);
        GatewayPayment::query()->update(['created_at' => now()->subHour()]);
        app(OnlinePaymentService::class)->start($inv, $inv->customer);

        return GatewayPayment::query()->latest('id')->firstOrFail();
    }

    private function search(GatewayPayment $gp, array $o = [], int $status = 200): void
    {
        $this->fresh();
        $body = array_merge(['pg_txnid' => 'AAM1', 'mer_txnid' => $gp->tran_id, 'pay_status' => 'Successful', 'status_code' => '2', 'amount' => '5000.00', 'amount_bdt' => '5000.00', 'currency' => 'BDT', 'currency_merchant' => 'BDT', 'risk_level' => null, 'payment_type' => 'bKash'], $o);
        Http::fake(['*/trxcheck/request.php*' => Http::response($body, $status)]);
    }

    public function test_a_session_opens_and_only_aamarpay_pages_are_accepted(): void
    {
        $this->on();
        $inv = $this->invoice();
        $this->fresh();
        Http::fake(['*/index.php' => Http::response(['result' => 'true', 'payment_url' => 'https://sandbox.aamarpay.com/paynow.php?track=abc'], 200)]);

        $this->actingAs($inv->customer)->post(route('customer.invoices.pay', $inv->invoice_number))->assertRedirect('https://sandbox.aamarpay.com/paynow.php?track=abc');
        $gp = GatewayPayment::query()->firstOrFail();
        $this->assertSame('aamarpay', $gp->provider);
        Http::assertSent(fn ($r) => $r['tran_id'] === $gp->tran_id && $r['amount'] === '5000.00' && $r['currency'] === 'BDT' && $r['type'] === 'json' && $r['success_url'] === route('payments.aamarpay.success') && $r['store_id'] === 'teststore');
        $this->assertLessThanOrEqual(32, strlen($gp->tran_id));

        foreach (['https://evil.example/pay', 'http://sandbox.aamarpay.com/x', 'https://aamarpay.com.evil.example/x'] as $url) {
            GatewayPayment::query()->update(['created_at' => now()->subHour()]);
            $this->fresh();
            Http::fake(['*/index.php' => Http::response(['result' => 'true', 'payment_url' => $url], 200)]);
            $this->actingAs($inv->customer)->post(route('customer.invoices.pay', $inv->invoice_number))->assertSessionHas('error');
        }
        $this->assertSame(0, $inv->fresh()->payments()->count());
    }

    public function test_a_confirmed_payment_is_recorded_once_whatever_the_callback_says(): void
    {
        $this->on();
        $inv = $this->invoice();
        $gp = $this->start($inv);
        $this->search($gp);
        $svc = app(OnlinePaymentService::class);

        $svc->handleCallback('success', ['mer_txnid' => $gp->tran_id, 'tran_id' => $gp->tran_id, 'pay_status' => 'Failed', 'status_code' => '7']);   // the browser's claim means nothing
        $svc->handleCallback('ipn', ['tran_id' => $gp->tran_id, 'status_code' => '2']);
        $svc->handleCallback('success', ['tran_id' => $gp->tran_id]);

        $gp->refresh();
        $this->assertSame(GatewayPayment::PAID, $gp->status);
        $this->assertSame('AAM1', $gp->val_id);
        $this->assertSame(1, $inv->fresh()->payments()->count());
        $this->assertSame('5000.00', (string) $inv->fresh()->amount_paid);
        $this->assertSame('Paid online through aamarPay.', $inv->payments()->first()->notes);
        Http::assertSentCount(1);
    }

    public function test_the_ipn_with_a_json_body_works_and_a_forged_one_changes_nothing(): void
    {
        $this->on();
        $inv = $this->invoice();
        $gp = $this->start($inv);
        $this->search($gp, ['status_code' => '7', 'pay_status' => 'Failed']);   // the provider says it was not paid

        $res = $this->postJson(route('payments.aamarpay.ipn'), ['tran_id' => $gp->tran_id, 'mer_txnid' => $gp->tran_id, 'status_code' => '2', 'pay_status' => 'Successful', 'amount' => '5000.00']);
        $res->assertOk();
        $this->assertSame([], $res->headers->getCookies());
        $this->assertNotSame(GatewayPayment::PAID, $gp->fresh()->status);
        $this->assertSame(0, $inv->fresh()->payments()->count());

        $this->search($gp);
        $this->postJson(route('payments.aamarpay.ipn'), ['tran_id' => $gp->tran_id, 'status_code' => '2'])->assertOk();
        $this->assertSame(GatewayPayment::PAID, $gp->fresh()->status);   // a real late confirmation still settles
    }

    public function test_every_mismatch_goes_to_review_and_records_no_money(): void
    {
        $this->on();
        $inv = $this->invoice();
        $svc = app(OnlinePaymentService::class);

        $cases = [
            'wrong currency' => ['currency' => 'USD'],
            'less paid' => ['amount' => '4999.99', 'amount_bdt' => '4999.99'],
            'more paid' => ['amount' => '5000.01', 'amount_bdt' => '5000.01'],
            'garbage amount' => ['amount' => 'abc', 'amount_bdt' => 'abc'],
            'bdt value differs from amount' => ['amount' => '5000.00', 'amount_bdt' => '1.00'],
            'high risk' => ['risk_level' => '1'],
        ];
        foreach ($cases as $name => $override) {
            $gp = $this->start($inv);
            $this->search($gp, $override);
            $svc->handleCallback('success', ['tran_id' => $gp->tran_id]);
            $this->assertSame(GatewayPayment::REVIEW, $gp->fresh()->status, $name);
            $this->assertSame(0, $inv->fresh()->payments()->count(), $name);
        }
    }

    public function test_a_reply_about_another_transaction_is_treated_as_not_found(): void
    {
        $this->on();
        $inv = $this->invoice();
        $gp = $this->start($inv);
        $this->search($gp, ['mer_txnid' => 'BCOTHER']);
        app(OnlinePaymentService::class)->handleCallback('success', ['tran_id' => $gp->tran_id]);

        $this->assertSame(GatewayPayment::INITIATED, $gp->fresh()->status);
        $this->assertSame(0, $inv->fresh()->payments()->count());
    }

    public function test_pending_unknown_failed_and_unreachable_answers_never_pay(): void
    {
        $this->on();
        $inv = $this->invoice();
        $svc = app(OnlinePaymentService::class);

        // not paid yet / unknown: keep waiting
        $gp = $this->start($inv);
        $this->search($gp, ['status_code' => '0', 'pay_status' => 'Pending']);
        $svc->handleCallback('success', ['tran_id' => $gp->tran_id]);
        $this->assertSame(GatewayPayment::INITIATED, $gp->fresh()->status);

        $this->search($gp, ['mer_txnid' => 'something-else-entirely', 'status_code' => '2']);   // reply not about us: "not found"
        $svc->handleCallback('success', ['tran_id' => $gp->tran_id]);
        $this->assertSame(GatewayPayment::INITIATED, $gp->fresh()->status);

        $this->search($gp, [], 500);
        $svc->handleCallback('success', ['tran_id' => $gp->tran_id]);
        $this->assertSame(GatewayPayment::INITIATED, $gp->fresh()->status);

        // explicit failure code
        $this->search($gp, ['status_code' => '7', 'pay_status' => 'Failed']);
        $svc->handleCallback('success', ['tran_id' => $gp->tran_id]);
        $this->assertSame(GatewayPayment::FAILED, $gp->fresh()->status);

        // statuses that merely look like success
        $gp2 = $this->start($inv);
        $this->search($gp2, ['status_code' => '3', 'pay_status' => 'Successful']);
        $svc->handleCallback('success', ['tran_id' => $gp2->tran_id]);
        $this->search($gp2, ['status_code' => '2', 'pay_status' => 'Expired']);
        $svc->handleCallback('success', ['tran_id' => $gp2->tran_id]);
        $this->assertNotSame(GatewayPayment::PAID, $gp2->fresh()->status);
        $this->assertSame(0, $inv->fresh()->payments()->count());
    }

    public function test_fail_and_cancel_only_label_waiting_attempts_and_a_get_changes_nothing(): void
    {
        $this->on();
        $inv = $this->invoice();
        $gp = $this->start($inv);

        $this->get(route('payments.aamarpay.cancel', ['tran_id' => $gp->tran_id]))->assertStatus(303);
        $this->get(route('payments.aamarpay.fail', ['tran_id' => $gp->tran_id]))->assertStatus(303);
        $this->assertSame(GatewayPayment::INITIATED, $gp->fresh()->status);

        $this->post(route('payments.aamarpay.cancel'), ['tran_id' => $gp->tran_id])->assertStatus(303);
        $this->assertSame(GatewayPayment::CANCELLED, $gp->fresh()->status);
        $this->get(route('payments.aamarpay.success'))->assertStatus(405);
    }

    public function test_reconcile_uses_the_search_service_for_this_provider(): void
    {
        $this->on();
        $inv = $this->invoice();
        $gp = $this->start($inv);
        $gp->forceFill(['created_at' => now()->subMinutes(30)])->save();
        $this->search($gp);

        $r = app(OnlinePaymentService::class)->reconcilePending();

        $this->assertSame(1, $r['settled']);
        $this->assertSame(GatewayPayment::PAID, $gp->fresh()->status);
        $this->assertSame(1, $inv->fresh()->payments()->count());
    }

    public function test_switching_the_active_gateway_does_not_strand_earlier_attempts(): void
    {
        $this->on();
        config(['gateway.sslcommerz.store_id' => 'x', 'gateway.sslcommerz.store_password' => 'y']);
        $inv = $this->invoice();
        $gp = $this->start($inv);   // an aamarPay attempt
        config(['gateway.default' => 'sslcommerz']);   // owner switches provider
        $this->search($gp);

        app(OnlinePaymentService::class)->handleCallback('success', ['tran_id' => $gp->tran_id]);

        $this->assertSame(GatewayPayment::PAID, $gp->fresh()->status);
    }

    public function test_only_the_chosen_gateway_is_offered_and_sandbox_is_hidden_in_production(): void
    {
        $inv = $this->invoice();
        $svc = app(OnlinePaymentService::class);
        $this->assertFalse($svc->canOffer($inv));

        $this->on();
        $this->assertTrue($svc->canOffer($inv));
        config(['gateway.default' => 'sslcommerz']);   // aamarPay credentials exist but SSLCommerz is chosen and has none
        $this->assertFalse($svc->canOffer($inv));

        config(['gateway.default' => 'aamarpay']);
        $this->app['env'] = 'production';
        $this->assertFalse($svc->canOffer($inv));
        config(['gateway.aamarpay.sandbox' => false]);
        $this->assertTrue($svc->canOffer($inv));
    }

    public function test_the_sandbox_check_command_refuses_live_mode_and_runs_against_fakes_in_sandbox(): void
    {
        $this->on();
        config(['gateway.aamarpay.sandbox' => false]);
        $this->artisan('buyingcore:gateway-sandbox-check', ['gateway' => 'aamarpay'])->expectsOutputToContain('Refusing to run')->assertFailed();

        config(['gateway.aamarpay.sandbox' => true]);
        $this->fresh();
        Http::fake([
            '*/index.php' => Http::response(['result' => 'true', 'payment_url' => 'https://sandbox.aamarpay.com/paynow.php?track=zz'], 200),
            '*/trxcheck/request.php*' => Http::response(['error' => 'not found'], 200),
        ]);
        $this->artisan('buyingcore:gateway-sandbox-check', ['gateway' => 'aamarpay'])->expectsOutputToContain('https://sandbox.aamarpay.com/paynow.php?track=zz')->assertSuccessful();
        $this->assertSame(0, GatewayPayment::query()->count(), 'the check must not write to the database');
    }

    public function test_the_doctor_reports_the_active_gateway(): void
    {
        $this->on();
        $this->artisan('buyingcore:doctor')->expectsOutputToContain('aamarPay is in SANDBOX mode')->run();
    }
}
