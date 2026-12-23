<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;

class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('suppliers');
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return $user->hasPermission('suppliers');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('suppliers');
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $user->hasPermission('suppliers');
    }

    /** Activate or deactivate. Suppliers are never hard-deleted from the UI. */
    public function toggle(User $user, Supplier $supplier): bool
    {
        return $user->hasPermission('suppliers');
    }
}
