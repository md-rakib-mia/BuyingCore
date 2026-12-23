<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 *
 * Order numbers use a "BC-TEST-" prefix so they can never collide with numbers
 * produced by OrderNumberGenerator (BC-YYYY-00001) in the same test.
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'order_number' => 'BC-TEST-'.fake()->unique()->numerify('######'),
            'customer_id' => User::factory(),
            'customer_name' => fake()->name(),
            'delivery_address' => fake()->address(),
            'contact_number' => '01'.fake()->numberBetween(3, 9).fake()->numerify('########'),
            'requested_date' => now()->addDays(30)->toDateString(),
            'status' => Order::STATUS_PLACED,
            'notes' => null,
            'placed_at' => now(),
        ];
    }

    public function status(string $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function cancelled(string $reason = 'Cancelled in test'): static
    {
        return $this->state(fn () => [
            'status' => Order::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'cancel_reason' => $reason,
        ]);
    }

    /** Adds order lines after the order is created. */
    public function withItems(int $count = 1, int $quantity = 100): static
    {
        return $this->afterCreating(function (Order $order) use ($count, $quantity) {
            OrderItem::factory()
                ->count($count)
                ->create(['order_id' => $order->id, 'quantity' => $quantity]);
        });
    }
}
