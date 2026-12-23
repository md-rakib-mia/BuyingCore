<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Notifier;
use Illuminate\Support\Facades\DB;

/**
 * Tells the customer whenever the order status changes, whatever caused it: an admin action,
 * bulk update, or automatic advance from production/delivery progress. The email goes out after the
 * surrounding transaction commits, so a rolled-back change never sends a message.
 */
class OrderObserver
{
    public function updated(Order $order): void
    {
        if (! $order->wasChanged('status') || $order->status === Order::STATUS_PLACED) {
            return;
        }

        $from = (string) $order->getOriginal('status');
        $orderId = $order->getKey();

        DB::afterCommit(function () use ($orderId, $from): void {
            $fresh = Order::query()->with('customer')->find($orderId);

            if ($fresh !== null) {
                app(Notifier::class)->orderStatusChanged($fresh, $from);
            }
        });
    }
}
