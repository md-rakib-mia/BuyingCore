<?php

namespace Tests;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Database\Seeders\SequenceSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/**
 * Base class for feature tests. Every test starts from a fresh database that already holds
 * the default settings and number-sequence rows, and has small helpers for the four roles.
 *
 * These tests target SQLite (see phpunit.xml). Row locking (lockForUpdate) is a no-op on
 * SQLite, so true concurrency behaviour is NOT covered here; see docs/TESTING.md.
 */
abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([SettingsSeeder::class, SequenceSeeder::class]);
    }

    protected function customer(array $attributes = []): User
    {
        return User::factory()->create($attributes);
    }

    protected function owner(): User
    {
        return User::factory()->ownerAdmin()->create();
    }

    protected function admin(): User
    {
        return User::factory()->admin()->create();
    }

    /** @param array<int, string> $permissions */
    protected function staff(array $permissions = []): User
    {
        return User::factory()->staff($permissions)->create();
    }

    protected function product(array $attributes = []): Product
    {
        return Product::factory()->create($attributes);
    }

    /** Form payload that PlaceOrderRequest accepts. */
    protected function orderPayload(Product $product, int $quantity = 100, array $overrides = []): array
    {
        return array_replace_recursive([
            'customer_name' => 'Test Buyer',
            'delivery_address' => 'House 1, Road 2, Uttara, Dhaka',
            'contact_number' => '01712345678',
            'requested_date' => now()->addDays(30)->toDateString(),
            'items' => [
                ['product_id' => $product->id, 'quantity' => $quantity],
            ],
        ], $overrides);
    }

    /** Places a real order through OrderService. Confirmation e-mail is sent by the controller, not here. */
    protected function placeOrder(?User $customer = null, ?Product $product = null, int $quantity = 100): Order
    {
        $customer ??= $this->customer();
        $product ??= $this->product();

        return app(OrderService::class)->place($customer, $this->orderPayload($product, $quantity), $customer);
    }
}
