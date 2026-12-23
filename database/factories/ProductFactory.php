<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $name = ucwords(fake()->unique()->words(3, true));

        return [
            'category_id' => Category::factory(),
            'sku' => 'SKU-'.fake()->unique()->numerify('######'),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('####'),
            'description' => fake()->sentence(12),
            'image_path' => null,
            'unit_price' => number_format(fake()->numberBetween(500, 5000), 2, '.', ''),
            'original_price' => null,
            'badge' => null,
            'colors' => ['Black', 'White', 'Navy'],
            'sizes' => ['S', 'M', 'L', 'XL'],
            'is_active' => true,
            'is_made_to_order' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    /** Original price 20% above the current price, badge "sale". */
    public function onSale(): static
    {
        return $this->state(fn (array $attributes) => [
            'original_price' => Money::add($attributes['unit_price'], Money::percentOf($attributes['unit_price'], '20')),
            'badge' => 'sale',
        ]);
    }

    /**
     * Not made-to-order: orderable only while stock on hand is positive.
     * With a quantity, an opening "adjustment" movement is written to the stock ledger.
     */
    public function stockOnly(int $quantity = 0): static
    {
        return $this->state(fn () => ['is_made_to_order' => false])
            ->afterCreating(function (Product $product) use ($quantity) {
                if ($quantity > 0) {
                    InventoryMovement::create([
                        'product_id' => $product->id,
                        'type' => InventoryMovement::TYPE_ADJUSTMENT,
                        'quantity' => $quantity,
                        'note' => 'Factory opening stock',
                    ]);
                }
            });
    }
}
