<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('products');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('products');
    }

    public function update(User $user, Product $product): bool
    {
        return $user->hasPermission('products');
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->hasPermission('products');
    }
}
