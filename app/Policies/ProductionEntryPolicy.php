<?php

namespace App\Policies;

use App\Models\ProductionEntry;
use App\Models\User;

class ProductionEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('production');
    }

    public function view(User $user, ProductionEntry $entry): bool
    {
        return $user->hasPermission('production');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('production');
    }

    public function update(User $user, ProductionEntry $entry): bool
    {
        return $user->hasPermission('production');
    }

    public function delete(User $user, ProductionEntry $entry): bool
    {
        return $user->hasPermission('production');
    }
}
