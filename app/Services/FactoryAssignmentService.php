<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assigns or clears the manufacturing factory for an order.
 * Only active suppliers of type "factory" qualify. Callers must authorize first.
 */
class FactoryAssignmentService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly FactoryComplianceService $compliance
    ) {
    }

    /**
     * Non-blocking compliance/capacity warnings for the factory currently on the order.
     *
     * @return array<int, string>
     */
    public function warnings(Order $order): array
    {
        if ($order->factory_id === null) {
            return [];
        }

        $factory = $order->relationLoaded('assignedFactory')
            ? $order->getRelation('assignedFactory')
            : Supplier::query()->find($order->factory_id);

        return $factory instanceof Supplier ? $this->compliance->warningsFor($factory, $order) : [];
    }

    /**
     * Assign (or unassign when $factoryId is null) a factory atomically.
     *
     * @throws ValidationException
     */
    public function assign(Order $order, ?int $factoryId, User $actor): Order
    {
        return DB::transaction(function () use ($order, $factoryId, $actor): Order {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedOrder->status, [Order::STATUS_DELIVERED, Order::STATUS_CANCELLED], true)) {
                throw ValidationException::withMessages([
                    'factory_id' => "The factory of a {$lockedOrder->statusLabel()} order cannot be changed.",
                ]);
            }

            $factory = null;
            if ($factoryId !== null) {
                $factory = Supplier::query()->whereKey($factoryId)->sharedLock()->first();

                if ($factory === null) {
                    throw ValidationException::withMessages([
                        'factory_id' => 'Selected factory was not found.',
                    ]);
                }

                if (! $factory->isFactory()) {
                    throw ValidationException::withMessages([
                        'factory_id' => 'Selected supplier is not configured as a factory. Update its supplier type to "Factory" first.',
                    ]);
                }

                if (! $factory->is_active) {
                    throw ValidationException::withMessages([
                        'factory_id' => 'Selected factory is currently inactive. Activate it before assigning.',
                    ]);
                }
            }

            $before = $lockedOrder->factory_id;

            if ($before !== $factoryId) {
                $lockedOrder->forceFill(['factory_id' => $factoryId])->save();

                $this->audit->log('order.factory_assigned', $lockedOrder, [
                    'order_number' => $lockedOrder->order_number,
                    'from' => $before,
                    'to' => $factoryId,
                ], $actor);
            }

            // Attach already-loaded factory so warnings() does not run an extra query.
            $lockedOrder->setRelation('assignedFactory', $factory);

            return $lockedOrder;
        });
    }
}