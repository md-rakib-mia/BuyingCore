<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductionEntry;
use App\Models\User;
use App\Support\PhoneNumber;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Deliveries, including multiple partial deliveries per order.
 *
 * Eligible quantity for an item = production of that item in COMPLETED entries,
 * minus quantities already allocated to other deliveries (any status). A delivery
 * therefore can never carry more than has been produced and passed quality check.
 *
 * Stock leaves the ledger (delivery_out) the first time a delivery leaves the
 * "pending dispatch" state, exactly once.
 *
 * Lock order is: order, order items, delivery - the same as the production service.
 * Courier APIs are not integrated; courier and tracking code are stored only.
 */
class DeliveryService
{
    private const DISPATCHED = [
        Delivery::STATUS_IN_TRANSIT,
        Delivery::STATUS_OUT_FOR_DELIVERY,
        Delivery::STATUS_DELIVERED,
    ];

    public function __construct(
        private readonly OrderService $orders,
        private readonly InventoryService $inventory,
        private readonly ChallanNumberGenerator $challans,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data  items[] (order_item_id, quantity), courier, tracking_code,
     *                                      dispatch_date, expected_delivery_date, delivery_address,
     *                                      contact_number, latitude, longitude, remarks
     *
     * @throws ValidationException
     */
    public function create(Order $order, array $data, User $actor): Delivery
    {
        return DB::transaction(function () use ($order, $data, $actor) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_DELIVERED], true)) {
                throw ValidationException::withMessages(['order' => "A {$order->statusLabel()} order cannot get new deliveries."]);
            }

            $lines = $this->lockedLines($order, $data['items'] ?? []);

            $fields = $this->validatedFields($data + [
                'delivery_address' => $order->delivery_address,
                'contact_number' => $order->contact_number,
            ], $order, null);

            $delivery = new Delivery($fields + [
                'order_id' => $order->id,
                'challan_number' => $this->challans->next(),
                'delivery_quantity' => array_sum(array_column($lines, 'quantity')),
                'status' => Delivery::STATUS_PENDING_DISPATCH,
            ]);
            try {
                $delivery->forceFill(['created_by' => $actor->id])->save();
            } catch (UniqueConstraintViolationException) {
                // Two requests raced on the same tracking code: report it like any other validation error.
                throw ValidationException::withMessages(['tracking_code' => 'This tracking code is already used by another delivery.']);
            }

            foreach ($lines as $line) {
                $delivery->items()->create([
                    'order_item_id' => $line['item']->id,
                    'quantity' => $line['quantity'],
                ]);
            }

            $this->audit->log('delivery.created', $delivery, [
                'order_id' => $order->id,
                'challan_number' => $delivery->challan_number,
                'quantity' => $delivery->delivery_quantity,
                'courier' => $delivery->courier,
            ], $actor);

            return $delivery->load('items');
        }, 3);
    }

    /**
     * Edit courier, tracking code, dates, address, contact, coordinates and remarks.
     * Quantities cannot be edited: create another delivery instead.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(Delivery $delivery, array $data, User $actor): Delivery
    {
        return DB::transaction(function () use ($delivery, $data, $actor) {
            $order = Order::query()->whereKey($delivery->order_id)->lockForUpdate()->firstOrFail();
            $delivery = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();

            if ($order->status === Order::STATUS_CANCELLED || $delivery->status === Delivery::STATUS_DELIVERED) {
                throw ValidationException::withMessages(['delivery' => 'This delivery can no longer be edited.']);
            }

            $fields = $this->validatedFields($data + [
                'courier' => $delivery->courier,
                'tracking_code' => $delivery->tracking_code,
                'dispatch_date' => $delivery->dispatch_date,
                'expected_delivery_date' => $delivery->expected_delivery_date,
                'delivery_address' => $delivery->delivery_address,
                'contact_number' => $delivery->contact_number,
                'latitude' => $delivery->latitude,
                'longitude' => $delivery->longitude,
                'remarks' => $delivery->remarks,
            ], $order, $delivery);

            if ($delivery->isDispatched()) {
                // The goods have left, so the dispatch date is a recorded fact: it cannot be blanked or moved.
                $fields['dispatch_date'] = $delivery->dispatch_date?->toDateString();
            }

            try {
                $delivery->fill($fields)->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['tracking_code' => 'This tracking code is already used by another delivery.']);
            }

            $this->audit->log('delivery.updated', $delivery, ['fields' => array_keys($data)], $actor);

            return $delivery;
        });
    }

    /**
     * Move a delivery to a new status.
     *
     * @param  array<string, mixed>  $extra  Optional: dispatch_date, expected_delivery_date,
     *                                       actual_delivery_date, remarks
     *
     * @throws ValidationException
     */
    public function updateStatus(Delivery $delivery, string $newStatus, User $actor, array $extra = []): Delivery
    {
        return DB::transaction(function () use ($delivery, $newStatus, $actor, $extra) {
            $order = Order::query()->whereKey($delivery->order_id)->lockForUpdate()->firstOrFail();
            $delivery = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->with('items.orderItem')->firstOrFail();

            if ($order->status === Order::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['status' => 'Deliveries of a cancelled order cannot be updated.']);
            }

            if (! in_array($newStatus, Delivery::STATUSES, true)) {
                throw ValidationException::withMessages(['status' => 'Unknown delivery status.']);
            }

            if (! $delivery->canTransitionTo($newStatus)) {
                throw ValidationException::withMessages([
                    'status' => "A delivery that is {$delivery->statusLabel()} cannot be moved to ".Delivery::LABELS[$newStatus].'.',
                ]);
            }

            $errors = [];
            $dispatching = in_array($newStatus, self::DISPATCHED, true);

            $dispatchDate = $this->parseDate($extra['dispatch_date'] ?? null, 'dispatch_date', $errors)
                ?? ($delivery->dispatch_date ? $delivery->dispatch_date->copy() : null);
            $expected = $this->parseDate($extra['expected_delivery_date'] ?? null, 'expected_delivery_date', $errors)
                ?? ($delivery->expected_delivery_date ? $delivery->expected_delivery_date->copy() : null);
            $actual = null;

            if ($dispatching) {
                // A stored date in the future was only a plan: dispatching now means today,
                // unless the caller supplied an explicit date (which is then validated below).
                if ($dispatchDate === null || (empty($extra['dispatch_date']) && $dispatchDate->gt(today()))) {
                    $dispatchDate = today();
                }

                if ($dispatchDate->gt(today())) {
                    $errors['dispatch_date'] = 'The dispatch date cannot be in the future.';
                }

                if ($order->placed_at !== null && $dispatchDate->lt($order->placed_at->copy()->startOfDay())) {
                    $errors['dispatch_date'] = 'The dispatch date cannot be before the order date.';
                }
            }

            if ($newStatus === Delivery::STATUS_DELIVERED) {
                $actual = $this->parseDate($extra['actual_delivery_date'] ?? null, 'actual_delivery_date', $errors) ?? today();

                if ($actual->gt(today())) {
                    $errors['actual_delivery_date'] = 'The delivery date cannot be in the future.';
                } elseif ($dispatchDate !== null && $actual->lt($dispatchDate)) {
                    $errors['actual_delivery_date'] = 'The delivery date cannot be before the dispatch date.';
                }
            }

            if ($expected !== null && $dispatchDate !== null && $expected->lt($dispatchDate)) {
                $errors['expected_delivery_date'] = 'The expected date cannot be before the dispatch date.';
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $from = $delivery->status;

            $delivery->status = $newStatus;
            $delivery->dispatch_date = $dispatchDate?->toDateString();
            $delivery->expected_delivery_date = $expected?->toDateString();

            if ($actual !== null) {
                $delivery->actual_delivery_date = $actual->toDateString();
            }

            if (array_key_exists('remarks', $extra)) {
                $remarks = trim((string) $extra['remarks']);
                $delivery->remarks = $remarks === '' ? null : mb_substr($remarks, 0, 2000);
            }

            $delivery->save();

            if ($dispatching) {
                $this->recordStockOut($delivery, $actor);
            }

            $this->audit->log('delivery.status_changed', $delivery, [
                'from' => $from,
                'to' => $newStatus,
                'challan_number' => $delivery->challan_number,
            ], $actor);

            $this->orders->syncFromProgress($order, $actor);

            return $delivery;
        });
    }

    /**
     * Pieces of an item that can still be put on a delivery: completed production
     * (never more than ordered) minus everything already allocated to deliveries.
     */
    public function availableToDeliver(OrderItem $item): int
    {
        $eligible = (int) ProductionEntry::query()
            ->where('order_item_id', $item->id)
            ->where('status', ProductionEntry::STATUS_COMPLETED)
            ->sum('produced_quantity');

        $allocated = (int) DeliveryItem::query()->where('order_item_id', $item->id)->sum('quantity');

        return max(0, min($eligible, $item->quantity) - $allocated);
    }

    /**
     * Validate the requested lines and lock the order items they refer to.
     *
     * @return array<int, array{item: OrderItem, quantity: int}>
     */
    private function lockedLines(Order $order, mixed $input): array
    {
        if (! is_array($input) || $input === []) {
            throw ValidationException::withMessages(['items' => 'Choose at least one item and quantity to deliver.']);
        }

        $errors = [];
        $requested = [];

        foreach (array_values($input) as $i => $row) {
            $itemId = (int) ($row['order_item_id'] ?? 0);
            $quantity = filter_var($row['quantity'] ?? null, FILTER_VALIDATE_INT);

            if ($itemId < 1 || isset($requested[$itemId])) {
                $errors["items.$i.order_item_id"] = 'Choose each item once per delivery.';
            } elseif ($quantity === false || $quantity < 1) {
                $errors["items.$i.quantity"] = 'Quantity must be a whole number above zero.';
            } else {
                $requested[$itemId] = ['index' => $i, 'quantity' => $quantity];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $items = OrderItem::query()
            ->where('order_id', $order->id)
            ->whereIn('id', array_keys($requested))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $lines = [];

        foreach ($requested as $itemId => $request) {
            $item = $items[$itemId] ?? null;

            if ($item === null) {
                $errors["items.{$request['index']}.order_item_id"] = 'This item does not belong to the order.';

                continue;
            }

            $available = $this->availableToDeliver($item);

            if ($request['quantity'] > $available) {
                $errors["items.{$request['index']}.quantity"] = "Only {$available} pieces of {$item->product_name} are ready to deliver (completed production minus quantities already on deliveries).";

                continue;
            }

            $lines[] = ['item' => $item, 'quantity' => $request['quantity']];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validatedFields(array $data, Order $order, ?Delivery $existing): array
    {
        $errors = [];

        $courier = (string) ($data['courier'] ?? '');

        if (! in_array($courier, config('buyingcore.courier_options'), true)) {
            $errors['courier'] = 'Choose one of: '.implode(', ', config('buyingcore.courier_options')).'.';
        }

        $tracking = trim((string) ($data['tracking_code'] ?? ''));

        if ($tracking === '') {
            $tracking = null;
        } elseif (! preg_match('/^[A-Za-z0-9._\/-]{3,60}$/', $tracking)) {
            $errors['tracking_code'] = 'Tracking code must be 3-60 letters, digits or . _ / -';
        } elseif (Delivery::query()
            ->where('tracking_code', $tracking)
            ->when($existing !== null, fn ($q) => $q->where('id', '!=', $existing->id))
            ->exists()) {
            $errors['tracking_code'] = 'This tracking code is already used by another delivery.';
        }

        $dispatch = $this->parseDate($data['dispatch_date'] ?? null, 'dispatch_date', $errors);
        $expected = $this->parseDate($data['expected_delivery_date'] ?? null, 'expected_delivery_date', $errors);

        if ($dispatch !== null && $order->placed_at !== null && $dispatch->lt($order->placed_at->copy()->startOfDay())) {
            $errors['dispatch_date'] = 'The dispatch date cannot be before the order date.';
        }

        if ($dispatch !== null && $expected !== null && $expected->lt($dispatch)) {
            $errors['expected_delivery_date'] = 'The expected date cannot be before the dispatch date.';
        }

        $address = trim((string) ($data['delivery_address'] ?? ''));

        if ($address === '' || mb_strlen($address) > 1000) {
            $errors['delivery_address'] = 'Enter the delivery address (up to 1000 characters).';
        }

        $contact = PhoneNumber::normalize($data['contact_number'] ?? null);

        if ($contact === null) {
            $errors['contact_number'] = 'Enter a valid Bangladeshi mobile number, for example 01712345678.';
        }

        $latitude = $data['latitude'] ?? null;
        $longitude = $data['longitude'] ?? null;
        $hasLat = $latitude !== null && $latitude !== '';
        $hasLng = $longitude !== null && $longitude !== '';

        if ($hasLat !== $hasLng) {
            $errors['latitude'] = 'Enter both latitude and longitude, or leave both empty.';
        } elseif ($hasLat) {
            if (! is_numeric($latitude) || abs((float) $latitude) > 90) {
                $errors['latitude'] = 'Latitude must be a number between -90 and 90.';
            }

            if (! is_numeric($longitude) || abs((float) $longitude) > 180) {
                $errors['longitude'] = 'Longitude must be a number between -180 and 180.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $remarks = trim((string) ($data['remarks'] ?? ''));

        return [
            'courier' => $courier,
            'tracking_code' => $tracking,
            'dispatch_date' => $dispatch?->toDateString(),
            'expected_delivery_date' => $expected?->toDateString(),
            'delivery_address' => $address,
            'contact_number' => $contact,
            'latitude' => $hasLat ? number_format((float) $latitude, 7, '.', '') : null,
            'longitude' => $hasLat ? number_format((float) $longitude, 7, '.', '') : null,
            'remarks' => $remarks === '' ? null : mb_substr($remarks, 0, 2000),
        ];
    }

    /** Book the delivered quantities out of stock, once per delivery. */
    private function recordStockOut(Delivery $delivery, User $actor): void
    {
        if ($this->inventory->hasMovementsFor($delivery)) {
            return;
        }

        foreach ($delivery->items as $line) {
            $this->inventory->record(
                (int) $line->orderItem->product_id,
                InventoryMovement::TYPE_DELIVERY_OUT,
                -1 * (int) $line->quantity,
                $delivery,
                "Dispatched on challan {$delivery->challan_number}",
                $actor,
            );
        }
    }

    /** @param  array<string, string>  $errors */
    private function parseDate(mixed $value, string $field, array &$errors): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value->copy()->startOfDay();
        }

        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->startOfDay();
        } catch (Throwable) {
            $errors[$field] = 'Enter a valid date.';

            return null;
        }
    }
}
