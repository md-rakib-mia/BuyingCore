<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\NumberSequence;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * Housekeeping commands and the scheduler entries.
 */
class CommandsTest extends TestCase
{
    public function test_ensure_sequences_creates_missing_rows_without_resetting_counters(): void
    {
        $year = now()->year;
        NumberSequence::query()->where('type', NumberSequence::TYPE_ORDER)->where('year', $year)->update(['last_value' => 41]);
        NumberSequence::query()->where('year', $year + 1)->delete();

        $this->artisan('buyingcore:ensure-sequences')->assertSuccessful();

        $this->assertSame(41, (int) NumberSequence::query()->where('type', NumberSequence::TYPE_ORDER)->where('year', $year)->value('last_value'));
        $this->assertSame(8, NumberSequence::query()->where('year', $year + 1)->count());
    }

    public function test_the_next_order_number_continues_from_the_counter(): void
    {
        NumberSequence::query()->where('type', NumberSequence::TYPE_ORDER)->where('year', now()->year)->update(['last_value' => 41]);

        $order = $this->placeOrder();

        $this->assertSame(sprintf('BC-%d-00042', now()->year), $order->order_number);
    }

    public function test_purge_otp_removes_only_long_expired_codes(): void
    {
        $user = User::factory()->unverified()->create();
        $make = fn (string $expires) => OtpCode::query()->create([
            'user_id' => $user->id,
            'purpose' => 'registration',
            'code_hash' => str_repeat('a', 64),
            'attempts' => 0,
            'last_sent_at' => now()->subDays(3),
            'expires_at' => $expires,
        ]);

        $old = $make(now()->subDays(2)->toDateTimeString());
        $recent = $make(now()->subHour()->toDateTimeString());
        $live = $make(now()->addMinutes(5)->toDateTimeString());

        $this->artisan('buyingcore:purge-otp')->assertSuccessful();

        $this->assertDatabaseMissing('otp_codes', ['id' => $old->id]);
        $this->assertDatabaseHas('otp_codes', ['id' => $recent->id]);
        $this->assertDatabaseHas('otp_codes', ['id' => $live->id]);
    }

    public function test_purge_unverified_removes_only_old_unverified_customers_without_records(): void
    {
        $stale = User::factory()->unverified()->create(['created_at' => now()->subDays(10)]);
        $fresh = User::factory()->unverified()->create(['created_at' => now()->subDay()]);
        $verified = User::factory()->create(['created_at' => now()->subDays(30)]);
        $withOrder = User::factory()->unverified()->create(['created_at' => now()->subDays(30)]);
        $this->placeOrder($withOrder);
        $staff = User::factory()->staff(['orders'])->unverified()->create(['created_at' => now()->subDays(30)]);

        $this->artisan('buyingcore:purge-unverified', ['--days' => 7])->assertSuccessful();

        $this->assertDatabaseMissing('users', ['id' => $stale->id]);
        foreach ([$fresh, $verified, $withOrder, $staff] as $kept) {
            $this->assertDatabaseHas('users', ['id' => $kept->id]);
        }
    }

    public function test_reconcile_invoices_runs_and_reports(): void
    {
        $order = $this->placeOrder();
        Invoice::factory()->issued('1000.00')->create(['order_id' => $order->id, 'customer_id' => $order->customer_id]);

        $this->artisan('buyingcore:reconcile-invoices')->expectsOutputToContain('consistent')->assertSuccessful();
    }

    public function test_doctor_prints_a_report_and_never_prints_secrets(): void
    {
        $this->artisan('buyingcore:doctor')
            ->doesntExpectOutputToContain((string) config('app.key'))
            ->doesntExpectOutputToContain((string) config('buyingcore.blind_index_key'))
            ->expectsOutputToContain('APP_KEY');
    }

    public function test_the_scheduler_has_the_four_housekeeping_jobs(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->command)->implode("\n");

        foreach (['buyingcore:ensure-sequences', 'buyingcore:reconcile-invoices', 'buyingcore:purge-otp', 'buyingcore:purge-unverified'] as $name) {
            $this->assertStringContainsString($name, $commands);
        }
    }

    public function test_the_test_mail_command_reports_the_honest_outcome(): void
    {
        $this->artisan('buyingcore:test-mail', ['to' => 'someone@example.com'])->assertSuccessful();
    }
}
