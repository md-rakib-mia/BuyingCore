<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OrderItem> */
class OrderItemFactory extends Factory
{
    protected $model = OrderItem::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'product_id' => Product::factory(),
            'sku' => 'SKU-'.fake()->numerify('######'),
            'product_name' => ucwords(fake()->words(3, true)),
            'unit_price' => number_format(fake()->numberBetween(500, 5000), 2, '.', ''),
            'quantity' => 100,
            'variant' => null,
            'color' => 'Black',
            'size_breakdown' => null,
            'specifications' => null,
        ];
    }

    /** Copy the SKU, name and price snapshot from a real product. */
    public function forProduct(Product $product): static
    {
        return $this->state(fn () => [
            'product_id' => $product->id,
            'sku' => $product->sku,
            'product_name' => $product->name,
            'unit_price' => $product->unit_price,
        ]);
    }
}
