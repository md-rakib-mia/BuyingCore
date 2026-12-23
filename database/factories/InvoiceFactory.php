<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 *
 * Totals are written directly and do NOT reconcile with invoice lines. Tests of
 * totals, discounts and numbering must go through the invoice service instead.
 * Invoice numbers use an "INV-TEST-" prefix to avoid colliding with generated ones.
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    public function definition(): array
    {
        return [
            'invoice_number' => 'INV-TEST-'.fake()->unique()->numerify('######'),
            'order_id' => Order::factory(),
            'customer_id' => fn (array $attributes) => Order::findOrFail($attributes['order_id'])->customer_id,
            'status' => Invoice::STATUS_DRAFT,
            'payment_status' => Invoice::PAYMENT_UNPAID,
            'subtotal' => '0.00',
            'discount_type' => Invoice::DISCOUNT_NONE,
            'discount_value' => '0.00',
            'discount_amount' => '0.00',
            'total' => '0.00',
            'amount_paid' => '0.00',
            'billing_address' => fake()->address(),
        ];
    }

    /** Issued, no discount, due in 15 days. */
    public function issued(string $total = '1000.00'): static
    {
        return $this->state(fn () => [
            'status' => Invoice::STATUS_ISSUED,
            'subtotal' => $total,
            'total' => $total,
            'issue_date' => today()->toDateString(),
            'due_date' => today()->addDays(15)->toDateString(),
            'issued_at' => now(),
        ]);
    }

    /** Use together with issued(): due date five days ago. */
    public function overdue(): static
    {
        return $this->state(fn () => ['due_date' => today()->subDays(5)->toDateString()]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => Invoice::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'cancel_reason' => 'Cancelled in test',
        ]);
    }
}
