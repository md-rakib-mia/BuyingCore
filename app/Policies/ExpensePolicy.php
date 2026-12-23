<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('accounts');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('accounts');
    }

    public function void(User $user, Expense $expense): bool
    {
        return $user->hasPermission('accounts') && ! $expense->isVoided();
    }
}
