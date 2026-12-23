<?php

namespace App\Policies;

use App\Models\ExportShipment;
use App\Models\User;

class ExportShipmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('commercial');
    }

    public function view(User $user, ExportShipment $shipment): bool
    {
        return $user->hasPermission('commercial');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('commercial');
    }

    public function update(User $user, ExportShipment $shipment): bool
    {
        return $user->hasPermission('commercial') && $shipment->isDraft();
    }

    public function issue(User $user, ExportShipment $shipment): bool
    {
        return $user->hasPermission('commercial') && $shipment->isDraft();
    }

    public function ship(User $user, ExportShipment $shipment): bool
    {
        return $user->hasPermission('commercial') && ($shipment->isIssued() || $shipment->isShipped());
    }

    public function cancel(User $user, ExportShipment $shipment): bool
    {
        return $user->hasPermission('commercial') && ! $shipment->isCancelled();
    }
}
