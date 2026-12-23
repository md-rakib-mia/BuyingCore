<?php

namespace App\Policies;

use App\Models\PurchaseOrder;
use App\Models\User;

/** All purchasing abilities need the "suppliers" permission; state rules come from the model. */
class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('suppliers');
    }

    public function view(User $user, PurchaseOrder $po): bool
    {
        return $user->hasPermission('suppliers');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('suppliers');
    }

    public function update(User $user, PurchaseOrder $po): bool
    {
        return $user->hasPermission('suppliers') && $po->isDraft();
    }

    public function place(User $user, PurchaseOrder $po): bool
    {
        return $user->hasPermission('suppliers') && $po->isDraft();
    }

    public function receive(User $user, PurchaseOrder $po): bool
    {
        return $user->hasPermission('suppliers') && $po->canReceive();
    }

    /** Paying a supplier is a money action, so it also needs the accounts permission. */
    public function pay(User $user, PurchaseOrder $po): bool
    {
        return $user->hasPermission('suppliers') && $user->hasPermission('accounts') && $po->canPay();
    }

    public function cancel(User $user, PurchaseOrder $po): bool
    {
        return $user->hasPermission('suppliers') && ! $po->isCancelled();
    }
}
