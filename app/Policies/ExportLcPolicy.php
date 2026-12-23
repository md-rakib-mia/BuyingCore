<?php

namespace App\Policies;

use App\Models\ExportLc;
use App\Models\User;

/** Export L/Cs are staff-only: the "commercial" permission. Customers never see them. */
class ExportLcPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('commercial');
    }

    public function view(User $user, ExportLc $lc): bool
    {
        return $user->hasPermission('commercial');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('commercial');
    }

    public function update(User $user, ExportLc $lc): bool
    {
        return $user->hasPermission('commercial') && $lc->isOpen();
    }

    /** Close, cancel, and add or change Back-to-Back L/Cs. */
    public function manage(User $user, ExportLc $lc): bool
    {
        return $user->hasPermission('commercial') && $lc->isOpen();
    }
}
