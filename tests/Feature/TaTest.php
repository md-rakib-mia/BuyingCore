<?php

namespace Tests\Feature;

use App\Mail\TaDigestMail;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\TaMilestone;
use App\Models\User;
use App\Services\TaService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TaTest extends TestCase
{
    private function ta(): TaService
    {
        return app(TaService::class);
    }

    private function milestone(Order $order, string $planned, array $extra = []): TaMilestone
    {
        $m = new TaMilestone(['name' => $extra['name'] ?? 'Cutting', 'planned_date' => $planned, 'responsible_id' => $extra['responsible_id'] ?? null, 'notes' => null]);
        $m->forceFill(['order_id' => $order->id] + array_diff_key($extra, array_flip(['name', 'responsible_id'])))->save();

        return $m;
    }

    // ------------------------------------------------------------ generating

    public function test_the_template_is_dated_backwards_from_the_delivery_date(): void
    {
        $order = $this->placeOrder();
        $target = today()->addDays(60);

        $made = $this->ta()->generate($order, $target->toDateString(), $this->admin());

        $this->assertCount(count(config('buyingcore.ta.template')), $made);
        $byName = collect($made)->keyBy('name');
        $this->assertSame($target->toDateString(), $byName['Ex-factory / dispatch']->planned_date->toDateString());
        $this->assertSame($target->copy()->subDays(45)->toDateString(), $byName['Yarn / fabric booking']->planned_date->toDateString());
        $this->assertSame($target->copy()->subDays(18)->toDateString(), $byName['Cutting']->planned_date->toDateString());
        $this->assertDatabaseHas('activity_logs', ['action' => 'ta.generated', 'entity_id' => $order->id]);
    }

    public function test_generation_rejects_a_past_date_a_missing_date_and_a_second_calendar(): void
    {
        $order = $this->placeOrder();
        $admin = $this->admin();

        foreach ([today()->subDay()->toDateString(), '', 'not-a-date'] as $bad) {
            try {
                $this->ta()->generate($order, $bad, $admin);
                $this->fail("accepted [{$bad}]");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('target_date', $e->errors());
            }
        }

        $this->ta()->generate($order, today()->addDays(50)->toDateString(), $admin);
        $this->expectException(ValidationException::class);
        $this->ta()->generate($order, today()->addDays(50)->toDateString(), $admin);
    }

    public function test_a_cancelled_or_delivered_order_is_read_only(): void
    {
        $admin = $this->admin();

        foreach ([Order::STATUS_CANCELLED, Order::STATUS_DELIVERED] as $status) {
            $order = $this->placeOrder();
            $m = $this->milestone($order, today()->addDays(5)->toDateString());
            $order->forceFill(['status' => $status])->save();

            foreach ([
                fn () => $this->ta()->generate($this->placeOrderWithStatus($status), today()->addDays(9)->toDateString(), $admin),
                fn () => $this->ta()->add($order, ['name' => 'X', 'planned_date' => today()->toDateString()], $admin),
                fn () => $this->ta()->complete($m, null, $admin),
                fn () => $this->ta()->update($m, ['name' => 'Y', 'planned_date' => today()->toDateString()], $admin),
                fn () => $this->ta()->delete($m, $admin),
            ] as $attempt) {
                try {
                    $attempt();
                    $this->fail("changed a {$status} order");
                } catch (ValidationException $e) {
                    $this->assertStringContainsString('read-only', implode(' ', array_merge(...array_values($e->errors()))));
                }
            }
        }
    }

    private function placeOrderWithStatus(string $status): Order
    {
        $order = $this->placeOrder();
        $order->forceFill(['status' => $status])->save();

        return $order;
    }

    // ------------------------------------------------------------ editing

    public function test_completing_records_the_date_the_user_and_the_variance(): void
    {
        $order = $this->placeOrder();
        $admin = $this->admin();
        $m = $this->milestone($order, today()->subDays(3)->toDateString());

        $done = $this->ta()->complete($m, today()->toDateString(), $admin);

        $this->assertTrue($done->isDone());
        $this->assertSame($admin->id, $done->completed_by);
        $this->assertSame(3, $done->varianceDays());
        $log = ActivityLog::query()->where('action', 'ta.completed')->latest('id')->first();
        $this->assertSame(3, $log->metadata['variance_days']);
    }

    public function test_completing_rejects_the_future_and_double_completion(): void
    {
        $order = $this->placeOrder();
        $admin = $this->admin();
        $m = $this->milestone($order, today()->addDays(3)->toDateString());

        try {
            $this->ta()->complete($m, today()->addDay()->toDateString(), $admin);
            $this->fail('accepted a future completion date');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('completed_on', $e->errors());
        }

        $this->ta()->complete($m, null, $admin);
        $this->expectException(ValidationException::class);
        $this->ta()->complete($m, null, $admin);
    }

    public function test_reopening_clears_the_completion_and_the_last_alert(): void
    {
        $order = $this->placeOrder();
        $admin = $this->admin();
        $m = $this->milestone($order, today()->subDay()->toDateString(), ['last_alerted_on' => today()->toDateString()]);
        $this->ta()->complete($m, null, $admin);

        $reopened = $this->ta()->reopen($m, $admin);

        $this->assertFalse($reopened->isDone());
        $this->assertNull($reopened->completed_by);
        $this->assertNull($reopened->last_alerted_on);
    }

    public function test_moving_a_date_or_the_owner_makes_it_alertable_again(): void
    {
        $order = $this->placeOrder();
        $admin = $this->admin();
        $m = $this->milestone($order, today()->subDay()->toDateString(), ['last_alerted_on' => today()->toDateString()]);

        $this->ta()->update($m, ['name' => 'Cutting', 'planned_date' => today()->subDay()->toDateString(), 'notes' => 'only a note'], $admin);
        $this->assertNotNull($m->fresh()->last_alerted_on);

        $this->ta()->update($m, ['name' => 'Cutting', 'planned_date' => today()->addDays(10)->toDateString()], $admin);
        $this->assertNull($m->fresh()->last_alerted_on);
    }

    public function test_the_responsible_person_must_be_an_active_team_member(): void
    {
        $order = $this->placeOrder();
        $admin = $this->admin();
        $inactive = User::factory()->staff(['orders'])->create(['is_active' => false]);

        foreach ([$this->customer()->id, $inactive->id, 999999] as $bad) {
            try {
                $this->ta()->add($order, ['name' => 'X', 'planned_date' => today()->toDateString(), 'responsible_id' => $bad], $admin);
                $this->fail("accepted responsible {$bad}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('responsible_id', $e->errors());
            }
        }
    }

    public function test_add_requires_a_name_and_date_and_respects_the_cap(): void
    {
        $order = $this->placeOrder();
        $admin = $this->admin();

        try {
            $this->ta()->add($order, ['name' => '  ', 'planned_date' => ''], $admin);
            $this->fail('accepted an empty milestone');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('name', $e->errors());
            $this->assertArrayHasKey('planned_date', $e->errors());
        }

        config(['buyingcore.ta.max_milestones_per_order' => 2]);
        $this->ta()->add($order, ['name' => 'A', 'planned_date' => today()->toDateString()], $admin);
        $this->ta()->add($order, ['name' => 'B', 'planned_date' => today()->toDateString()], $admin);
        $this->expectException(ValidationException::class);
        $this->ta()->add($order, ['name' => 'C', 'planned_date' => today()->toDateString()], $admin);
    }

    public function test_deleting_removes_the_milestone_and_is_audited(): void
    {
        $order = $this->placeOrder();
        $m = $this->milestone($order, today()->toDateString());

        $this->ta()->delete($m, $this->admin());

        $this->assertDatabaseMissing('ta_milestones', ['id' => $m->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'ta.deleted']);
    }

    // ------------------------------------------------------------ pages and access

    public function test_the_overview_lists_overdue_first_and_filters_work(): void
    {
        $order = $this->placeOrder();
        $this->milestone($order, today()->subDays(4)->toDateString(), ['name' => 'Late thing']);
        $this->milestone($order, today()->addDay()->toDateString(), ['name' => 'Soon thing']);
        $this->milestone($order, today()->addDays(30)->toDateString(), ['name' => 'Far thing']);
        $admin = $this->admin();

        $all = $this->actingAs($admin)->get(route('admin.ta.index'))->assertOk();
        $all->assertSeeInOrder(['Overdue', 'Late thing', 'Due soon', 'Soon thing', 'Upcoming', 'Far thing']);
        $all->assertSee('4 days overdue');

        $this->actingAs($admin)->get(route('admin.ta.index', ['show' => 'overdue']))
            ->assertSee('Late thing')->assertDontSee('Soon thing')->assertDontSee('Far thing');
        $this->actingAs($admin)->get(route('admin.ta.index', ['show' => 'soon']))
            ->assertSee('Soon thing')->assertDontSee('Late thing');
    }

    public function test_mine_shows_only_my_milestones(): void
    {
        $order = $this->placeOrder();
        $admin = $this->admin();
        $other = $this->staff(['orders']);
        $this->milestone($order, today()->addDays(5)->toDateString(), ['name' => 'Mine one', 'responsible_id' => $admin->id]);
        $this->milestone($order, today()->addDays(5)->toDateString(), ['name' => 'Theirs one', 'responsible_id' => $other->id]);

        $this->actingAs($admin)->get(route('admin.ta.index', ['mine' => 1]))
            ->assertSee('Mine one')->assertDontSee('Theirs one');
    }

    public function test_milestones_of_delivered_and_cancelled_orders_leave_the_overview(): void
    {
        $live = $this->placeOrder();
        $gone = $this->placeOrder();
        $gone->forceFill(['status' => Order::STATUS_CANCELLED])->save();
        $this->milestone($live, today()->subDay()->toDateString(), ['name' => 'Live milestone']);
        $this->milestone($gone, today()->subDay()->toDateString(), ['name' => 'Cancelled milestone']);

        $this->actingAs($this->admin())->get(route('admin.ta.index'))
            ->assertSee('Live milestone')->assertDontSee('Cancelled milestone');
    }

    public function test_the_overview_lists_live_orders_that_have_no_calendar(): void
    {
        $bare = $this->placeOrder();
        $covered = $this->placeOrder();
        $this->milestone($covered, today()->addDays(5)->toDateString());

        $html = $this->actingAs($this->admin())->get(route('admin.ta.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Live orders without a T&amp;A calendar', $html);
        $this->assertStringContainsString($bare->order_number, $html);
    }

    public function test_the_order_page_shows_the_panel_and_creates_a_calendar_through_the_form(): void
    {
        $order = $this->placeOrder();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertOk()->assertSee('Create T&amp;A calendar', false);

        $this->actingAs($admin)->post(route('admin.ta.generate', $order), ['target_date' => today()->addDays(60)->toDateString()])
            ->assertRedirect(route('admin.orders.show', $order).'#ta');

        $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertOk()->assertSee('Ex-factory / dispatch')->assertSee('0 of 9 done');
    }

    public function test_the_panel_is_built_for_small_screens(): void
    {
        $order = $this->placeOrder();
        $this->ta()->generate($order, today()->addDays(60)->toDateString(), $this->admin());

        $html = $this->actingAs($this->admin())->get(route('admin.orders.show', $order))->getContent();
        $panel = substr($html, (int) strpos($html, 'id="ta"'));

        $this->assertStringNotContainsString('<table', $panel, 'the T&A panel must be a wrapping list, not a table');
        $this->assertStringContainsString('bc-touch', $panel);
        $this->assertStringContainsString('col-12', $panel);
        $this->assertStringContainsString('name="viewport"', $html);
    }

    public function test_the_mark_done_form_from_the_overview_returns_to_the_overview(): void
    {
        $order = $this->placeOrder();
        $m = $this->milestone($order, today()->subDay()->toDateString());

        $this->actingAs($this->admin())
            ->post(route('admin.ta.complete', $m), ['from' => 'overview', 'show' => 'overdue', 'completed_on' => today()->toDateString()])
            ->assertRedirect(route('admin.ta.index', ['show' => 'overdue']));
        $this->assertTrue($m->fresh()->isDone());
    }

    public function test_validation_errors_come_back_to_the_form(): void
    {
        $order = $this->placeOrder();

        $this->actingAs($this->admin())->post(route('admin.ta.store', $order), ['name' => '', 'planned_date' => 'x'])
            ->assertSessionHasErrors(['name', 'planned_date']);
        $this->actingAs($this->admin())->post(route('admin.ta.generate', $order), ['target_date' => today()->subDay()->toDateString()])
            ->assertSessionHasErrors('target_date');
    }

    public function test_only_people_with_the_orders_permission_can_use_it(): void
    {
        $order = $this->placeOrder();
        $m = $this->milestone($order, today()->toDateString());
        $outsider = $this->staff(['invoices']);
        $customer = $order->customer;

        foreach ([$outsider, $customer] as $user) {
            $this->actingAs($user)->get(route('admin.ta.index'))->assertStatus($user->isCustomer() ? 403 : 403);
            $this->actingAs($user)->post(route('admin.ta.complete', $m))->assertForbidden();
            $this->actingAs($user)->post(route('admin.ta.generate', $order), ['target_date' => today()->addDays(9)->toDateString()])->assertForbidden();
            $this->actingAs($user)->delete(route('admin.ta.destroy', $m))->assertForbidden();
        }

        $this->assertFalse($m->fresh()->isDone());
        $this->actingAs($this->staff(['orders']))->get(route('admin.ta.index'))->assertOk();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('admin.ta.index'))->assertRedirect();
    }

    public function test_the_dashboard_counts_overdue_milestones(): void
    {
        $order = $this->placeOrder();
        $this->milestone($order, today()->subDay()->toDateString());
        $this->milestone($order, today()->subDays(2)->toDateString());
        $this->milestone($order, today()->addDays(9)->toDateString());

        $this->actingAs($this->admin())->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Overdue T&amp;A milestones', false);
        $this->assertSame(2, TaMilestone::query()->overdue()->onLiveOrders()->count());
    }

    // ------------------------------------------------------------ alerts

    public function test_alerts_send_one_digest_per_person_and_never_to_customers(): void
    {
        Mail::fake();
        $order = $this->placeOrder();
        $a = $this->staff(['orders']);
        $b = $this->staff(['orders']);
        $this->milestone($order, today()->subDays(2)->toDateString(), ['name' => 'Cutting', 'responsible_id' => $a->id]);
        $this->milestone($order, today()->subDay()->toDateString(), ['name' => 'Sewing start', 'responsible_id' => $a->id]);
        $this->milestone($order, today()->addDay()->toDateString(), ['name' => 'Packing', 'responsible_id' => $b->id]);

        $this->artisan('buyingcore:ta-alerts')->assertSuccessful();

        Mail::assertSent(TaDigestMail::class, 2);
        Mail::assertSent(TaDigestMail::class, fn ($m) => $m->hasTo($a->email) && count($m->items) === 2);
        Mail::assertSent(TaDigestMail::class, fn ($m) => $m->hasTo($b->email) && count($m->items) === 1);
        Mail::assertNotSent(TaDigestMail::class, fn ($m) => $m->hasTo($order->customer->email));
    }

    public function test_the_digest_contains_order_numbers_but_no_customer_details(): void
    {
        $order = $this->placeOrder();
        $mail = new TaDigestMail('Rakib', [['order' => $order->order_number, 'name' => 'Cutting', 'planned' => '01 Jan 2027', 'late' => 2]]);

        $html = $mail->render();

        $this->assertStringContainsString($order->order_number, $html);
        $this->assertStringContainsString('2 day(s) overdue', $html);
        $this->assertStringNotContainsString($order->customer_name, $html);
        $this->assertStringNotContainsString($order->delivery_address, $html);
    }

    public function test_alerts_are_not_repeated_the_same_day_but_overdue_ones_repeat_later(): void
    {
        Mail::fake();
        config(['buyingcore.ta.repeat_days' => 3]);
        $order = $this->placeOrder();
        $u = $this->staff(['orders']);
        $m = $this->milestone($order, today()->subDays(2)->toDateString(), ['responsible_id' => $u->id]);

        $this->artisan('buyingcore:ta-alerts');
        $this->artisan('buyingcore:ta-alerts');
        Mail::assertSent(TaDigestMail::class, 1);

        $m->forceFill(['last_alerted_on' => today()->subDays(3)])->save();
        $this->artisan('buyingcore:ta-alerts');
        Mail::assertSent(TaDigestMail::class, 2);
    }

    public function test_a_due_soon_milestone_is_announced_only_once(): void
    {
        Mail::fake();
        $order = $this->placeOrder();
        $u = $this->staff(['orders']);
        $m = $this->milestone($order, today()->addDay()->toDateString(), ['responsible_id' => $u->id]);

        $this->artisan('buyingcore:ta-alerts');
        $this->artisan('buyingcore:ta-alerts');
        // Even if the last alert was long ago, a milestone that is not yet overdue is not repeated.
        $m->forceFill(['last_alerted_on' => today()->subDays(10)])->save();
        $this->artisan('buyingcore:ta-alerts');

        Mail::assertSent(TaDigestMail::class, 1);
    }

    public function test_alerts_skip_done_far_future_cancelled_and_delivered_milestones(): void
    {
        Mail::fake();
        $u = $this->staff(['orders']);
        $live = $this->placeOrder();
        $this->milestone($live, today()->subDay()->toDateString(), ['responsible_id' => $u->id, 'completed_on' => today()->toDateString()]);
        $this->milestone($live, today()->addDays(20)->toDateString(), ['responsible_id' => $u->id]);

        foreach ([Order::STATUS_CANCELLED, Order::STATUS_DELIVERED] as $status) {
            $o = $this->placeOrderWithStatus($status);
            $this->milestone($o, today()->subDays(5)->toDateString(), ['responsible_id' => $u->id]);
        }

        $this->artisan('buyingcore:ta-alerts')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_recipient_falls_back_to_the_order_creator_then_to_owner_admins(): void
    {
        Mail::fake();
        $owner = $this->owner();
        $creator = $this->staff(['orders']);

        $byCreator = $this->placeOrder();
        $byCreator->forceFill(['created_by' => $creator->id])->save();
        $this->milestone($byCreator, today()->subDay()->toDateString());

        $orphan = $this->placeOrder();
        $orphan->forceFill(['created_by' => null])->save();
        $this->milestone($orphan, today()->subDay()->toDateString());

        $this->artisan('buyingcore:ta-alerts');

        Mail::assertSent(TaDigestMail::class, fn ($m) => $m->hasTo($creator->email));
        Mail::assertSent(TaDigestMail::class, fn ($m) => $m->hasTo($owner->email));
    }

    public function test_an_inactive_responsible_person_is_skipped_in_favour_of_the_fallback(): void
    {
        Mail::fake();
        $owner = $this->owner();
        $gone = User::factory()->staff(['orders'])->create(['is_active' => false]);
        $order = $this->placeOrder();
        $order->forceFill(['created_by' => null])->save();
        $this->milestone($order, today()->subDay()->toDateString(), ['responsible_id' => $gone->id]);

        $this->artisan('buyingcore:ta-alerts');

        Mail::assertNotSent(TaDigestMail::class, fn ($m) => $m->hasTo($gone->email));
        Mail::assertSent(TaDigestMail::class, fn ($m) => $m->hasTo($owner->email));
    }

    public function test_a_mail_failure_is_reported_and_retried_instead_of_marking_it_alerted(): void
    {
        $order = $this->placeOrder();
        $u = $this->staff(['orders']);
        $m = $this->milestone($order, today()->subDay()->toDateString(), ['responsible_id' => $u->id]);

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

        $this->artisan('buyingcore:ta-alerts')->assertFailed();

        $this->assertNull($m->fresh()->last_alerted_on);
    }

    public function test_the_alert_job_is_scheduled_every_morning(): void
    {
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'buyingcore:ta-alerts'));

        $this->assertNotNull($event);
        $this->assertSame('0 8 * * *', $event->expression);
    }
}
