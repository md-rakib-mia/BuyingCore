<?php

namespace App\Policies;

use App\Models\User;

/**
 * Two areas: customer records (the "customers" permission) and privileged accounts (the
 * "staff" permission, which only the Owner Admin holds).
 */
class UserPolicy
{
    public function viewAnyCustomer(User $user): bool
    {
        return $user->hasPermission('customers');
    }

    public function viewCustomer(User $user, User $target): bool
    {
        return $target->isCustomer() && $user->hasPermission('customers');
    }

    public function viewAnyStaff(User $user): bool
    {
        return $user->hasPermission('staff');
    }

    public function createStaff(User $user): bool
    {
        return $user->hasPermission('staff');
    }

    /**
     * Manage (edit permissions, deactivate, reset password) a staff or admin account.
     * Nobody manages an Owner Admin or their own account through this screen.
     */
    public function manageStaff(User $user, User $target): bool
    {
        return $user->hasPermission('staff')
            && $target->isPrivileged()
            && ! $target->isOwnerAdmin()
            && (int) $user->getKey() !== (int) $target->getKey();
    }

    /** Deactivating a customer account. */
    public function manageCustomer(User $user, User $target): bool
    {
        return $target->isCustomer() && $user->hasPermission('customers');
    }
}
