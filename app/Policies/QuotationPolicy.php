<?php

namespace App\Policies;

use App\Models\Quotation;
use App\Models\User;
use App\Policies\Concerns\Ownership;

class QuotationPolicy
{
    use Ownership;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('merchandising');
    }

    /** Staff see all; a customer sees their own, and never a draft. */
    public function view(User $user, Quotation $quotation): bool
    {
        if ($user->hasPermission('merchandising')) {
            return true;
        }

        return $this->ownsAsCustomer($user, $quotation->customer_id) && ! $quotation->isDraft();
    }

    public function update(User $user, Quotation $quotation): bool
    {
        return $user->hasPermission('merchandising') && $quotation->isDraft();
    }

    public function send(User $user, Quotation $quotation): bool
    {
        return $user->hasPermission('merchandising') && $quotation->isDraft();
    }

    /** The buyer answers their own quotation while it is waiting and not expired. */
    public function decide(User $user, Quotation $quotation): bool
    {
        return $this->ownsAsCustomer($user, $quotation->customer_id) && $quotation->canDecide();
    }

    /** Staff record an answer received outside the portal. */
    public function decideOnBehalf(User $user, Quotation $quotation): bool
    {
        return $user->hasPermission('merchandising') && $quotation->canDecide();
    }

    /** Needs the orders permission too: it creates an order. */
    public function convert(User $user, Quotation $quotation): bool
    {
        return $user->hasPermission('merchandising') && $user->hasPermission('orders') && $quotation->canConvert();
    }
}
