<?php

namespace App\Services;

use App\Models\DeliveryItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductionEntry;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Production entries allocate produced quantity to one order item.
 *
 * Rules:
 *  - the sum of produced_quantity over all entries of an item may not exceed its ordered quantity;
 *  - a completed entry must have produced something and books stock (see InventoryService);
 *  - a completed entry's quantity may not drop below what has already been dispatched;
 *  - progress_percent is calculated here, never taken from the request.
 *
 * Locks are always taken in the order: order, order item, entry - the same order the
 * delivery service uses - so concurrent requests cannot deadlock each other.
 */
class ProductionService
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly InventoryService $inventory,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data  order_item_id, description, assigned_to, started_at,
     *                                      finished_at, produced_quantity, status, remarks
     *
     * @throws ValidationException
     */
    public function create(Order $order, array $data, User $actor): ProductionEntry
    {
        return DB::transaction(function () use ($order, $data, $actor) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($order);

            $item = $this->lockedItem($order, (int) ($data['order_item_id'] ?? 0));
            $values = $this->normalize($data, $item, null);

            $entry = new ProductionEntry($values + ['order_id' => $order->id, 'order_item_id' => $item->id]);
            $entry->forceFill(['created_by' => $actor->id])->save();

            $this->finish($entry, $item, $order, $actor, 'production.created');

            return $entry;
        });
    }

    /**
     * The order item of an existing entry cannot be changed.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(ProductionEntry $entry, array $data, User $actor): ProductionEntry
    {
        return DB::transaction(function () use ($entry, $data, $actor) {
            $order = Order::query()->whereKey($entry->order_id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($order);

            $item = $this->lockedItem($order, (int) $entry->order_item_id);
            $entry = ProductionEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            $values = $this->normalize($data + [
                'description' => $entry->description,
                'assigned_to' => $entry->assigned_to,
                'started_at' => $entry->started_at,
                'finished_at' => $entry->finished_at,
                'produced_quantity' => $entry->produced_quantity,
                'status' => $entry->status,
                'remarks' => $entry->remarks,
            ], $item, $entry);

            $entry->fill($values)->save();

            $this->finish($entry, $item, $order, $actor, 'production.updated');

            return $entry;
        });
    }

    /**
     * Remove an entry that never produced anything (nothing booked in the stock ledger).
     * Needed because an order only becomes Ready when every entry is completed.
     *
     * @throws ValidationException
     */
    public function delete(ProductionEntry $entry, User $actor): void
    {
        DB::transaction(function () use ($entry, $actor) {
            $order = Order::query()->whereKey($entry->order_id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($order);

            $entry = ProductionEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if ($entry->produced_quantity > 0
                || $entry->status === ProductionEntry::STATUS_COMPLETED
                || $this->inventory->hasMovementsFor($entry)) {
                throw ValidationException::withMessages([
                    'entry' => 'Only entries with no produced quantity can be removed.',
                ]);
            }

            $removed = ['entry_id' => $entry->id, 'order_item_id' => $entry->order_item_id, 'status' => $entry->status];
            $entry->delete();

            $this->audit->log('production.deleted', $order, $removed, $actor);
            $this->orders->syncFromProgress($order, $actor);
        });
    }

    /** Progress of one entry: 100 when completed, otherwise produced / ordered, capped at 100. */
    public static function progressPercent(int $produced, int $ordered, string $status): int
    {
        if ($status === ProductionEntry::STATUS_COMPLETED) {
            return 100;
        }

        if ($ordered <= 0 || $produced <= 0) {
            return 0;
        }

        return min(100, intdiv($produced * 100, $ordered));
    }

    /** Overall progress of an order item across all its entries, capped at 100. */
    public function itemProgress(OrderItem $item): int
    {
        $produced = (int) ProductionEntry::query()->where('order_item_id', $item->id)->sum('produced_quantity');

        return $item->quantity > 0 ? min(100, intdiv($produced * 100, $item->quantity)) : 0;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data, OrderItem $item, ?ProductionEntry $existing): array
    {
        $errors = [];

        $status = (string) ($data['status'] ?? ProductionEntry::STATUS_QUEUED);

        if (! in_array($status, ProductionEntry::STATUSES, true)) {
            $errors['status'] = 'Choose a valid production status.';
        }

        $produced = filter_var($data['produced_quantity'] ?? 0, FILTER_VALIDATE_INT);

        if ($produced === false || $produced < 0) {
            $errors['produced_quantity'] = 'Produced quantity must be a whole number, zero or more.';
            $produced = 0;
        }

        $otherProduced = (int) ProductionEntry::query()
            ->where('order_item_id', $item->id)
            ->when($existing !== null, fn ($q) => $q->where('id', '!=', $existing->id))
            ->sum('produced_quantity');

        if (! isset($errors['produced_quantity']) && $otherProduced + $produced > $item->quantity) {
            $errors['produced_quantity'] = "Production for {$item->product_name} cannot exceed the ordered quantity ({$item->quantity}). Already allocated in other entries: {$otherProduced}.";
        }

        if ($status === ProductionEntry::STATUS_COMPLETED && $produced < 1 && ! isset($errors['produced_quantity'])) {
            $errors['produced_quantity'] = 'A completed entry must have a produced quantity above zero.';
        }

        $assignedTo = $data['assigned_to'] ?? null;

        if ($assignedTo !== null && $assignedTo !== '') {
            $unchanged = $existing !== null && (int) $existing->assigned_to === (int) $assignedTo;
            $assignable = $unchanged || User::query()->privileged()->active()->whereKey((int) $assignedTo)->exists();

            if (! $assignable) {
                $errors['assigned_to'] = 'Choose an active staff member.';
            }
        }

        $startedAt = $this->parseDateTime($data['started_at'] ?? null, 'started_at', $errors);
        $finishedAt = $this->parseDateTime($data['finished_at'] ?? null, 'finished_at', $errors);

        if ($status !== ProductionEntry::STATUS_QUEUED && $startedAt === null && ! isset($errors['started_at'])) {
            $startedAt = now();
        }

        if ($status === ProductionEntry::STATUS_COMPLETED && $finishedAt === null && ! isset($errors['finished_at'])) {
            $finishedAt = now();
        }

        if ($finishedAt !== null && $startedAt === null && ! isset($errors['started_at'])) {
            $errors['started_at'] = 'Enter a start time before a finish time.';
        }

        if ($startedAt !== null && $finishedAt !== null && $finishedAt->lt($startedAt)) {
            $errors['finished_at'] = 'The finish time cannot be earlier than the start time.';
        }

        // Completed goods already dispatched cannot be taken back.
        if (! isset($errors['produced_quantity']) && ! isset($errors['status'])) {
            $completedOthers = (int) ProductionEntry::query()
                ->where('order_item_id', $item->id)
                ->where('status', ProductionEntry::STATUS_COMPLETED)
                ->when($existing !== null, fn ($q) => $q->where('id', '!=', $existing->id))
                ->sum('produced_quantity');

            $eligibleAfter = $completedOthers + ($status === ProductionEntry::STATUS_COMPLETED ? $produced : 0);
            $allocated = (int) DeliveryItem::query()->where('order_item_id', $item->id)->sum('quantity');

            if ($eligibleAfter < $allocated) {
                $errors['produced_quantity'] = "{$allocated} pieces of this item are already allocated to deliveries, so completed production cannot drop below that.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'description' => $this->text($data['description'] ?? null, 255),
            'assigned_to' => ($assignedTo === null || $assignedTo === '') ? null : (int) $assignedTo,
            'started_at' => $startedAt,
            'finished_at' => $finishedAt,
            'produced_quantity' => $produced,
            'status' => $status,
            'progress_percent' => self::progressPercent($produced, $item->quantity, $status),
            'remarks' => $this->text($data['remarks'] ?? null, 2000),
        ];
    }

    private function finish(ProductionEntry $entry, OrderItem $item, Order $order, User $actor, string $action): void
    {
        $this->inventory->syncProductionEntry($entry, (int) $item->product_id, $actor, (bool) ($item->product?->is_made_to_order ?? true));

        $this->audit->log($action, $entry, [
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'status' => $entry->status,
            'produced_quantity' => $entry->produced_quantity,
        ], $actor);

        $this->orders->syncFromProgress($order, $actor);
    }

    private function assertOpen(Order $order): void
    {
        if (! in_array($order->status, [Order::STATUS_PLACED, Order::STATUS_IN_PRODUCTION], true)) {
            throw ValidationException::withMessages([
                'order' => "Production can only be changed while the order is Placed or In Production. This order is {$order->statusLabel()}.",
            ]);
        }
    }

    private function lockedItem(Order $order, int $itemId): OrderItem
    {
        $item = OrderItem::query()
            ->where('order_id', $order->id)
            ->whereKey($itemId)
            ->lockForUpdate()
            ->first();

        if ($item === null) {
            throw ValidationException::withMessages(['order_item_id' => 'Choose an item that belongs to this order.']);
        }

        return $item;
    }

    /** @param  array<string, string>  $errors */
    private function parseDateTime(mixed $value, string $field, array &$errors): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value;
        }

        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (Throwable) {
            $errors[$field] = 'Enter a valid date and time.';

            return null;
        }
    }

    private function text(mixed $value, int $max): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
