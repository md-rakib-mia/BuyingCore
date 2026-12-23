<?php

namespace App\Policies;

use App\Models\QcInspection;
use App\Models\User;

class QcInspectionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('qc');
    }

    public function view(User $user, QcInspection $inspection): bool
    {
        return $user->hasPermission('qc');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('qc');
    }
}
