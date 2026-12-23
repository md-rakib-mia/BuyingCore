<?php

namespace App\Policies;

use App\Models\Enquiry;
use App\Models\User;
use App\Policies\Concerns\Ownership;

/**
 * Staff (merchandising permission) work on every enquiry. A customer sees and creates only their own,
 * and cannot see cost sheets or internal sample comments, which no customer-facing page loads.
 */
class EnquiryPolicy
{
    use Ownership;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('merchandising');
    }

    public function view(User $user, Enquiry $enquiry): bool
    {
        return $user->hasPermission('merchandising') || $this->ownsAsCustomer($user, $enquiry->customer_id);
    }

    /** Staff enter one for a buyer; an active customer submits their own. */
    public function create(User $user): bool
    {
        return $user->hasPermission('merchandising') || ($user->isCustomer() && $user->is_active);
    }

    /** Edit the request and its styles. */
    public function update(User $user, Enquiry $enquiry): bool
    {
        return $user->hasPermission('merchandising') && $enquiry->isEditable();
    }

    /** Costing, samples, quotations, conversion: all staff-side merchandising work. */
    public function manage(User $user, Enquiry $enquiry): bool
    {
        return $user->hasPermission('merchandising');
    }

    /** Close (staff) or withdraw (the buyer, for their own). */
    public function close(User $user, Enquiry $enquiry): bool
    {
        if (in_array($enquiry->status, [Enquiry::STATUS_CONVERTED, Enquiry::STATUS_CLOSED], true)) {
            return false;
        }

        return $user->hasPermission('merchandising') || $this->ownsAsCustomer($user, $enquiry->customer_id);
    }
}
