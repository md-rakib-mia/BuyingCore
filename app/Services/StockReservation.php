<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Stock already claimed by open orders.
 *
 *   available = stock_on_hand (ledger) - reserved
 *
 * Open orders (placed, in_production, ready, dispatched) reserve their ordered quantities until
 * the delivery's net stock-out is booked in `inventory_movements`. Cancelled or delivered orders
 * reserve nothing.
 */
class StockReservation
{
    /** Strict identifier pattern: either positional `?` or `column` / `table.column`. */
    private const COLUMN_PATTERN = '/^(\?|[a-zA-Z_][a-zA-Z0-9_]*(\.[a-zA-Z_][a-zA-Z0-9_]*)?)$/';

    /** @return array<int, string> */
    private static function openStatuses(): array
    {
        return [
            Order::STATUS_PLACED,
            Order::STATUS_IN_PRODUCTION,
            Order::STATUS_READY,
            Order::STATUS_DISPATCHED,
        ];
    }

    private static function statusList(): string
    {
        return "'".implode("','", self::openStatuses())."'";
    }

    /**
     * Scalar SQL subquery returning pieces claimed by open orders and not yet booked out.
     * Validates $productColumn strictly to prevent SQL injection.
     */
    public static function reservedSql(string $productColumn = 'products.id'): string
    {
        if (preg_match(self::COLUMN_PATTERN, $productColumn) !== 1) {
            throw new InvalidArgumentException("Invalid SQL column reference: {$productColumn}");
        }

        $statuses = self::statusList();
        $deliveryRef = InventoryMovement::REF_DELIVERY;

        // Using net SUM(m.quantity) < 0 ensures reversed/cancelled delivery movements do not falsely
        // release reserved stock. Keeps exactly 3 occurrences of $productColumn for bound queries.
        return "(
            (select coalesce(sum(oi.quantity), 0)
             from order_items oi
             join orders o on o.id = oi.order_id
             where oi.product_id = {$productColumn}
               and o.status in ({$statuses}))
            -
            (select coalesce(sum(di.quantity), 0)
             from delivery_items di
             join deliveries d on d.id = di.delivery_id
             join order_items oi2 on oi2.id = di.order_item_id
             join orders o2 on o2.id = oi2.order_id
             where oi2.product_id = {$productColumn}
               and o2.status in ({$statuses})
               and (select coalesce(sum(m.quantity), 0)
                    from inventory_movements m
                    where m.reference_type = '{$deliveryRef}'
                      and m.reference_id = d.id
                      and m.product_id = {$productColumn}) < 0)
        )";
    }

    /** Reserved pieces of a single product, read fresh from the database. */
    public function reserved(int $productId): int
    {
        $row = DB::selectOne('select '.self::reservedSql('?').' as r', array_fill(0, 3, $productId));

        return max(0, (int) ($row->r ?? 0));
    }
}