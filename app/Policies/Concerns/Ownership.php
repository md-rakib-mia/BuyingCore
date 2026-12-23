<?php

namespace App\Policies\Concerns;

use App\Models\User;

trait Ownership
{
    /** True when an active customer owns a record belonging to $customerId. */
    protected function ownsAsCustomer(User $user, int|string|null $customerId): bool
    {
        return $user->isCustomer()
            && $user->is_active
            && $customerId !== null
            && (int) $user->getKey() === (int) $customerId;
    }
}
