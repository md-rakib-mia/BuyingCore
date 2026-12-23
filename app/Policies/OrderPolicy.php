<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use App\Policies\Concerns\Ownership;

class OrderPolicy
{
    use Ownership;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('orders');
    }

    /** Covers the order detail page, confirmation slip (HTML/PDF), and timeline. */
    public function view(User $user, Order $order): bool
    {
        return $this->ownsAsCustomer($user, $order->customer_id) || $user->hasPermission('orders');
    }

    /** Customers place their own orders; authorised staff may place orders on a customer's behalf. */
    public function create(User $user): bool
    {
        return ($user->isCustomer() && $user->is_active) || $user->hasPermission('orders');
    }

    public function update(User $user, Order $order): bool
    {
        return $user->hasPermission('orders') && ! $order->isCancelled();
    }

    /** Assign or change manufacturing factory while the order is still open. */
    public function assignFactory(User $user, Order $order): bool
    {
        return $user->hasPermission('orders')
            && ! in_array($order->status, [Order::STATUS_DELIVERED, Order::STATUS_CANCELLED], true);
    }

    public function changeStatus(User $user, Order $order): bool
    {
        return $user->hasPermission('orders');
    }

    public function cancel(User $user, Order $order): bool
    {
        return $user->hasPermission('orders');
    }

    /** Customers may self-cancel only while the order is still in "Placed" state. */
    public function cancelOwn(User $user, Order $order): bool
    {
        return $this->ownsAsCustomer($user, $order->customer_id)
            && $order->status === Order::STATUS_PLACED;
    }

    public function export(User $user): bool
    {
        return $user->hasPermission('orders');
    }
}