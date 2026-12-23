<?php

namespace Database\Factories;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Supplier> */
class SupplierFactory extends Factory
{
    protected $model = Supplier::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Textiles',
            'contact_person' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '01'.fake()->numerify('#########'),
            'address' => fake()->address(),
            'payment_terms' => '30 days after delivery',
            'notes' => null,
            'type' => 'material',
            'is_active' => true,
        ];
    }

    public function factory(): static
    {
        return $this->state(fn () => ['type' => 'factory']);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
