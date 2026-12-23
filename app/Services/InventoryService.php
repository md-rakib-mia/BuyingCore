<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Delivery;
use App\Models\InventoryMovement;
use App\Models\ProductionEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Stock movement ledger workflow. Stock on hand is the sum of signed movements per product.
 *
 *  - Completed production entries add produced quantity (`production_in`); subsequent edits write
 *    only the signed delta via an atomic locked transaction.
 *  - Dispatching a delivery subtracts delivered quantities (`delivery_out`).
 *  - Manual corrections use `adjustment`.
 */
class InventoryService
{
    public function record(
        int $productId,
        string $type,
        int $quantity,
        ?Model $reference = null,
        ?string $note = null,
        ?User $actor = null,
    ): ?InventoryMovement {
        if ($productId <= 0) {
            throw new InvalidArgumentException('A valid product ID is required to record an inventory movement.');
        }

        $type = trim($type);
        if ($type === '') {
            throw new InvalidArgumentException('Inventory movement type cannot be empty.');
        }

        if ($quantity === 0) {
            return null;
        }

        return InventoryMovement::create([
            'product_id' => $productId,
            'type' => $type,
            'quantity' => $quantity,
            'reference_type' => $reference !== null ? $this->referenceType($reference) : null,
            'reference_id' => $reference?->getKey(),
            'note' => $note !== null ? mb_substr(trim($note), 0, 255) : null,
            'created_by' => $actor?->getKey(),
        ]);
    }

    /** Net quantity currently booked against one record (e.g. a production entry). */
    public function netForReference(Model $reference): int
    {
        return (int) InventoryMovement::query()
            ->where('reference_type', $this->referenceType($reference))
            ->where('reference_id', $reference->getKey())
            ->sum('quantity');
    }

    public function hasMovementsFor(Model $reference): bool
    {
        return InventoryMovement::query()
            ->where('reference_type', $this->referenceType($reference))
            ->where('reference_id', $reference->getKey())
            ->exists();
    }

    /**
     * Batch-check which reference IDs have net outbound/recorded movements (prevents N+1 queries).
     *
     * @param  array<int, int>  $referenceIds
     * @return array<int, bool> Map of reference_id => true
     */
    public function referenceIdsWithMovements(string $referenceType, array $referenceIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $referenceIds), fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $found = InventoryMovement::query()
            ->where('reference_type', $referenceType)
            ->whereIn('reference_id', $ids)
            ->distinct()
            ->pluck('reference_id')
            ->all();

        $map = [];
        foreach ($found as $id) {
            $map[(int) $id] = true;
        }

        return $map;
    }

    public function stockOnHand(int $productId): int
    {
        return (int) InventoryMovement::query()
            ->where('product_id', $productId)
            ->sum('quantity');
    }

    /**
     * Atomically reconcile the ledger against a production entry.
     * Row-locking the ProductionEntry prevents duplicate `production_in` entries under concurrency.
     */
    public function syncProductionEntry(
        ProductionEntry $entry,
        int $productId,
        ?User $actor = null,
        bool $addsStock = true
    ): void {
        DB::transaction(function () use ($entry, $productId, $actor, $addsStock): void {
            /** @var ProductionEntry $locked */
            $locked = ProductionEntry::query()
                ->whereKey($entry->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $desired = $addsStock && $locked->status === ProductionEntry::STATUS_COMPLETED
                ? (int) $locked->produced_quantity
                : 0;

            $delta = $desired - $this->netForReference($locked);

            if ($delta === 0) {
                return;
            }

            $this->record(
                $productId,
                $delta > 0 ? InventoryMovement::TYPE_PRODUCTION_IN : InventoryMovement::TYPE_ADJUSTMENT,
                $delta,
                $locked,
                $delta > 0 ? 'Production completed' : 'Production entry corrected',
                $actor,
            );
        });
    }

    /** Stored value for reference_type matching InventoryMovement::REF_* constants. */
    private function referenceType(Model $reference): string
    {
        return match (true) {
            $reference instanceof Delivery => InventoryMovement::REF_DELIVERY,
            $reference instanceof ProductionEntry => InventoryMovement::REF_PRODUCTION_ENTRY,
            default => Str::snake(class_basename($reference)),
        };
    }
}