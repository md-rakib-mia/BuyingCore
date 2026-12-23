<?php

namespace App\Policies;

use App\Models\Delivery;
use App\Models\User;
use App\Policies\Concerns\Ownership;

class DeliveryPolicy
{
    use Ownership;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('deliveries');
    }

    /** Also covers the challan download. Ownership is resolved through the parent order. */
    public function view(User $user, Delivery $delivery): bool
    {
        if ($user->hasPermission('deliveries')) {
            return true;
        }

        $delivery->loadMissing('order:id,customer_id');

        return $this->ownsAsCustomer($user, $delivery->order?->customer_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('deliveries');
    }

    public function update(User $user, Delivery $delivery): bool
    {
        return $user->hasPermission('deliveries');
    }
}
