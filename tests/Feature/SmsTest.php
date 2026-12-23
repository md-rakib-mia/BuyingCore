<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Notifier;
use App\Services\SmsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsTest extends TestCase
{
    private function on(array $o = []): void
    {
        config(array_merge(['sms.driver' => 'http', 'sms.url' => 'https://sms.example.test/api', 'sms.api_key' => 'KEY123', 'sms.sender_id' => 'BuyingCore', 'sms.success_match' => '', 'sms.daily_limit_per_user' => 6], $o));
    }

    private function optedIn(array $o = []): User
    {
        $u = $this->customer($o);
        $u->forceFill(['sms_opt_in' => true])->save();

        return $u->fresh();
    }

    public function test_disabled_by_default_sends_nothing(): void
    {
        Http::fake();
        $this->assertSame('skipped', app(SmsService::class)->send($this->optedIn(), 'order_status', 'Hi'));
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('sms_logs')->count());
    }

    public function test_a_message_goes_to_the_gateway_in_the_configured_shape(): void
    {
        $this->on(['sms.to_field' => 'to', 'sms.message_field' => 'msg']);
        Http::fake(['sms.example.test/*' => Http::response('OK', 200)]);
        $u = $this->optedIn(['phone' => '01712345678']);

        $this->assertSame('sent', app(SmsService::class)->send($u, 'order_status', "Order\nshipped"));

        Http::assertSent(function ($req) {
            $b = $req->data();

            return $req->url() === 'https://sms.example.test/api' && $b['to'] === '8801712345678' && $b['msg'] === 'Order shipped'
                && $b['api_key'] === 'KEY123' && $b['senderid'] === 'BuyingCore';
        });
        $this->assertDatabaseHas('sms_logs', ['user_id' => $u->id, 'kind' => 'order_status', 'outcome' => 'sent']);
    }

    public function test_only_opted_in_active_customers_with_a_valid_number_receive_sms(): void
    {
        $this->on();
        Http::fake();
        $svc = app(SmsService::class);

        $notOpted = $this->customer();
        $this->assertSame('skipped', $svc->send($notOpted, 'x', 'Hi'));

        $inactive = $this->optedIn();
        $inactive->forceFill(['is_active' => false])->save();
        $this->assertSame('skipped', $svc->send($inactive->fresh(), 'x', 'Hi'));

        $this->assertSame('skipped', $svc->send($this->admin()->forceFill(['sms_opt_in' => true]), 'x', 'Hi'));   // staff never get customer SMS

        $badPhone = $this->optedIn();
        DB::table('users')->where('id', $badPhone->id)->update(['phone' => encrypt('12345')]);
        $this->assertSame('skipped', $svc->send($badPhone->fresh(), 'x', 'Hi'));
        $this->assertSame('skipped', $svc->send($this->optedIn(), 'x', " \n "));
        Http::assertNothingSent();
    }

    public function test_gateway_failures_are_reported_not_thrown(): void
    {
        $this->on(['sms.success_match' => 'SUBMITTED']);
        Http::fake(['*' => Http::sequence()->push('error', 500)->push('', 200)->push('SMS SUBMITTED', 200)]);
        $svc = app(SmsService::class);

        $this->assertSame('failed', $svc->send($this->optedIn(), 'x', 'Hi'));   // HTTP 500
        $this->assertSame('failed', $svc->send($this->optedIn(), 'x', 'Hi'));   // 200 but not the expected reply
        $this->assertSame('sent', $svc->send($this->optedIn(), 'x', 'Hi'));
    }

    public function test_a_connection_error_is_reported_not_thrown(): void
    {
        $this->on();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('down'));
        $this->assertSame('failed', app(SmsService::class)->send($this->optedIn(), 'x', 'Hi'));
        $this->assertDatabaseHas('sms_logs', ['outcome' => 'failed']);
    }

    public function test_plain_http_gateways_are_refused(): void
    {
        $this->on(['sms.url' => 'http://sms.example.test/api']);
        Http::fake();
        $this->assertSame('failed', app(SmsService::class)->send($this->optedIn(), 'x', 'Hi'));
        Http::assertNothingSent();
    }

    public function test_daily_limit_per_customer(): void
    {
        $this->on(['sms.daily_limit_per_user' => 2]);
        Http::fake(['*' => Http::response('OK', 200)]);
        $u = $this->optedIn();
        $svc = app(SmsService::class);
        $this->assertSame('sent', $svc->send($u, 'x', 'one'));
        $this->assertSame('sent', $svc->send($u, 'x', 'two'));
        $this->assertSame('skipped', $svc->send($u, 'x', 'three'));
        $this->assertSame('sent', $svc->send($this->optedIn(), 'x', 'other customer'));
    }

    public function test_failed_attempts_count_toward_the_daily_limit(): void
    {
        $this->on(['sms.daily_limit_per_user' => 2]);
        Http::fake(['*' => Http::response('', 500)]);
        $u = $this->optedIn();
        $svc = app(SmsService::class);
        $this->assertSame('failed', $svc->send($u, 'x', 'one'));
        $this->assertSame('failed', $svc->send($u, 'x', 'two'));
        $this->assertSame('skipped', $svc->send($u, 'x', 'three'));
        Http::assertSentCount(2);
    }

    public function test_the_log_never_holds_numbers_or_text_and_the_log_driver_sends_no_http(): void
    {
        $this->on(['sms.driver' => 'log']);
        Http::fake();
        $u = $this->optedIn(['phone' => '01712345678']);
        $this->assertSame('sent', app(SmsService::class)->send($u, 'order_status', 'SECRET-TEXT'));
        Http::assertNothingSent();
        $row = json_encode(DB::table('sms_logs')->get());
        $this->assertStringNotContainsString('SECRET-TEXT', $row);
        $this->assertStringNotContainsString('1712345678', $row);
    }

    public function test_an_order_status_change_sends_an_sms_and_a_gateway_outage_does_not_break_it(): void
    {
        $this->on();
        Http::fake(['*' => Http::response('OK', 200)]);
        $u = $this->optedIn();
        $order = $this->placeOrder($u);
        app(Notifier::class)->orderStatusChanged($order, 'pending');
        Http::assertSent(fn ($r) => str_contains($r->data()['message'], $order->order_number));

        Http::fake(fn () => throw new \RuntimeException('boom'));
        app(Notifier::class)->orderStatusChanged($order, 'pending');   // must not throw
        $this->assertTrue(true);
    }

    public function test_the_profile_checkbox_is_the_only_way_to_change_consent(): void
    {
        $this->on();
        $u = $this->customer();
        $payload = ['name' => 'Test Buyer', 'phone' => '01712345678'];

        $this->actingAs($u)->get(route('customer.profile.edit'))->assertOk()->assertSee('SMS updates');
        $this->actingAs($u)->put(route('customer.profile.update'), $payload + ['sms_opt_in' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($u->fresh()->sms_opt_in);
        $this->actingAs($u)->put(route('customer.profile.update'), $payload)->assertSessionHasNoErrors();
        $this->assertFalse($u->fresh()->sms_opt_in);   // unticked means no

        config(['sms.driver' => '']);
        $this->actingAs($u)->get(route('customer.profile.edit'))->assertOk()->assertDontSee('SMS updates');
    }
}
