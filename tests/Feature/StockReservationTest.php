<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductionEntry;
use App\Services\DeliveryService;
use App\Services\OrderService;
use App\Services\ProductionService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Stock-only products: open orders reserve stock, and stock leaves the ledger once at dispatch.
 * (Row locks that make this safe under parallel requests cannot be shown on SQLite; see
 * tests/mysql/concurrency_check.php.)
 */
class StockReservationTest extends TestCase
{
    private function stockProduct(int $stock): Product
    {
        return Product::factory()->stockOnly($stock)->create(['unit_price' => '500.00']);
    }

    private function reload(Product $product): Product
    {
        return Product::query()->withStock()->findOrFail($product->id);
    }

    private function complete(Order $order, int $quantity): void
    {
        $order->load('items');
        app(ProductionService::class)->create($order, [
            'order_item_id' => $order->items->first()->id,
            'produced_quantity' => $quantity,
            'status' => ProductionEntry::STATUS_COMPLETED,
        ], $this->admin());
    }

    private function dispatchAll(Order $order, int $quantity): void
    {
        $order->load('items');
        $admin = $this->admin();
        $service = app(DeliveryService::class);
        $delivery = $service->create($order, [
            'items' => [['order_item_id' => $order->items->first()->id, 'quantity' => $quantity]],
            'courier' => 'Own Delivery',
        ], $admin);
        $service->updateStatus($delivery, Delivery::STATUS_IN_TRANSIT, $admin);
    }

    public function test_an_open_order_reserves_stock_and_a_later_order_cannot_take_it(): void
    {
        $product = $this->stockProduct(200);

        $this->placeOrder(null, $product, 100);
        $this->placeOrder(null, $product, 100);

        $fresh = $this->reload($product);
        $this->assertSame(200, $fresh->stockOnHand());
        $this->assertSame(200, $fresh->reservedQuantity());
        $this->assertSame(0, $fresh->availableStock());
        $this->assertFalse($fresh->isOrderable());

        try {
            $this->placeOrder(null, $product, 100);
            $this->fail('The third order must be refused: all stock is reserved.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('held for other open orders', $e->errors()['items.0.quantity'][0]);
        }

        $this->assertSame(2, Order::query()->count());
    }

    public function test_cancelling_an_order_releases_its_reservation(): void
    {
        $product = $this->stockProduct(100);
        $order = $this->placeOrder(null, $product, 100);
        $this->assertSame(0, $this->reload($product)->availableStock());

        app(OrderService::class)->cancel($order, $this->admin(), 'Buyer changed mind');

        $this->assertSame(100, $this->reload($product)->availableStock());
        $this->placeOrder(null, $product, 100);
        $this->assertSame(2, Order::query()->count());
    }

    public function test_completing_production_of_a_stock_item_adds_no_stock_and_dispatch_takes_it_out_once(): void
    {
        $product = $this->stockProduct(200);
        $order = $this->placeOrder(null, $product, 100);

        $this->complete($order, 100);
        $afterPacking = $this->reload($product);
        $this->assertSame(200, $afterPacking->stockOnHand(), 'Packing existing stock must not create new stock.');
        $this->assertSame(100, $afterPacking->reservedQuantity());
        $this->assertSame(100, $afterPacking->availableStock());

        $this->dispatchAll($order->fresh(), 100);

        $afterDispatch = $this->reload($product);
        $this->assertSame(100, $afterDispatch->stockOnHand(), 'Dispatch takes the pieces out of stock.');
        $this->assertSame(0, $afterDispatch->reservedQuantity(), 'Booked-out pieces are no longer reserved (no double count).');
        $this->assertSame(100, $afterDispatch->availableStock());
    }

    public function test_made_to_order_products_never_reserve_and_still_add_stock_when_produced(): void
    {
        $product = $this->product();
        $order = $this->placeOrder(null, $product, 100);

        $this->assertSame(0, $this->reload($product)->reservedQuantity());
        $this->assertTrue($this->reload($product)->isOrderable());

        $this->complete($order, 100);
        $this->assertSame(100, $this->reload($product)->stockOnHand());
    }

    public function test_a_partial_dispatch_keeps_only_the_rest_reserved(): void
    {
        $product = $this->stockProduct(300);
        $order = $this->placeOrder(null, $product, 150);
        $this->complete($order, 150);

        $this->dispatchAll($order->fresh(), 100);

        $fresh = $this->reload($product);
        $this->assertSame(200, $fresh->stockOnHand());
        $this->assertSame(50, $fresh->reservedQuantity());
        $this->assertSame(150, $fresh->availableStock());
    }

    public function test_the_order_form_offers_only_the_free_quantity(): void
    {
        $product = $this->stockProduct(250);
        $this->placeOrder(null, $product, 100);

        $this->actingAs($this->customer())->get(route('customer.orders.create'))
            ->assertOk()
            ->assertSee('data-stock="150"', false);
    }
}
