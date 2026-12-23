<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductionEntry;
use App\Models\Setting;
use App\Models\User;
use App\Support\PhoneNumber;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Order placement, edits, status transitions and cancellation.
 * Business rules are enforced here so every entry point (web, admin, assistant, seeders) obeys them.
 */
class OrderService
{
    public const MAX_LINES = 30;

    /** Upper bound for any single quantity; keeps values safely inside unsigned INT & money math. */
    public const MAX_QUANTITY = 1_000_000;

    private const MAX_SIZE_BUCKETS = 50;

    private const PHONE_ERROR = 'Enter a valid phone number with country code (e.g. +14155552671) or a BD mobile number (e.g. 01712345678).';

    public function __construct(
        private readonly OrderNumberGenerator $numbers,
        private readonly InventoryService $inventory,
        private readonly AuditLogger $audit,
    ) {
    }

    public static function moqMessage(?int $moq = null): string
    {
        $moq ??= Setting::moq();

        return "Minimum order quantity is {$moq} pieces. Please order at least {$moq} pieces to continue.";
    }

    /**
     * Place an order for a customer. Unit prices, SKU, and product names are always sourced from DB.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function place(User $customer, array $data, ?User $actor = null, bool $skipMoq = false): Order
    {
        $name = trim((string) ($data['customer_name'] ?? ''));
        $address = trim((string) ($data['delivery_address'] ?? ''));
        $contact = PhoneNumber::normalize(is_scalar($data['contact_number'] ?? null) ? (string) $data['contact_number'] : null);
        $errors = [];

        if ($name === '' || mb_strlen($name) > 120) {
            $errors['customer_name'] = 'Enter the customer name (up to 120 characters).';
        }

        if ($address === '' || mb_strlen($address) > 1000) {
            $errors['delivery_address'] = 'Enter the delivery address (up to 1000 characters).';
        }

        if ($contact === null) {
            $errors['contact_number'] = self::PHONE_ERROR;
        }

        $requested = $this->parseDate($data['requested_date'] ?? null);
        if ($requested === null || $requested->lt(today())) {
            $errors['requested_date'] = 'Choose today or a future date.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // Read before opening the transaction so MySQL REPEATABLE READ snapshot does not pre-date row locks.
        $moq = $skipMoq ? 1 : Setting::moq();

        return DB::transaction(function () use ($customer, $data, $actor, $name, $address, $contact, $requested, $moq): Order {
            $lines = $this->validatedLines($data['items'] ?? [], $moq);

            $order = new Order([
                'customer_id' => $customer->id,
                'customer_name' => $name,
                'delivery_address' => $address,
                'contact_number' => $contact,
                'requested_date' => $requested->toDateString(),
                'notes' => $this->nullableText($data['notes'] ?? null, 2000),
            ]);

            $order->forceFill([
                'order_number' => $this->numbers->next(),
                'status' => Order::STATUS_PLACED,
                'placed_at' => now(),
                'created_by' => ($actor ?? $customer)->id,
            ])->save();

            foreach ($lines as $line) {
                /** @var Product $product */
                $product = $line['product'];

                $order->items()->create([
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'product_name' => $product->name,
                    'unit_price' => $product->unit_price,
                    'quantity' => $line['quantity'],
                    'variant' => $line['variant'],
                    'color' => $line['color'],
                    'size_breakdown' => $line['sizes'],
                    'specifications' => $line['specifications'],
                ]);
            }

            $this->audit->log('order.placed', $order, [
                'order_number' => $order->order_number,
                'lines' => count($lines),
                'total_quantity' => array_sum(array_column($lines, 'quantity')),
            ], $actor ?? $customer);

            return $order->load('items');
        }, 3);
    }

    /**
     * Edit order header details. Order lines remain immutable once placed.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateDetails(Order $order, array $data, User $actor): Order
    {
        return DB::transaction(function () use ($order, $data, $actor): Order {
            $order = $this->lock($order);

            if (in_array($order->status, [Order::STATUS_DELIVERED, Order::STATUS_CANCELLED], true)) {
                throw ValidationException::withMessages(['order' => "A {$order->statusLabel()} order cannot be edited."]);
            }

            $errors = [];
            $changes = [];

            if (array_key_exists('customer_name', $data)) {
                $name = trim((string) $data['customer_name']);
                if ($name === '' || mb_strlen($name) > 120) {
                    $errors['customer_name'] = 'Enter the customer name (up to 120 characters).';
                } else {
                    $changes['customer_name'] = $name;
                }
            }

            if (array_key_exists('delivery_address', $data)) {
                $address = trim((string) $data['delivery_address']);
                if ($address === '' || mb_strlen($address) > 1000) {
                    $errors['delivery_address'] = 'Enter the delivery address (up to 1000 characters).';
                } else {
                    $changes['delivery_address'] = $address;
                }
            }

            if (array_key_exists('contact_number', $data)) {
                $rawPhone = is_scalar($data['contact_number']) ? (string) $data['contact_number'] : null;
                $contact = PhoneNumber::normalize($rawPhone);

                if ($contact === null) {
                    $errors['contact_number'] = self::PHONE_ERROR;
                } else {
                    $changes['contact_number'] = $contact;
                }
            }

            if (array_key_exists('requested_date', $data)) {
                $date = $this->parseDate($data['requested_date']);
                if ($date === null) {
                    $errors['requested_date'] = 'Enter a valid date.';
                } elseif ($date->lt(today()) && $date->toDateString() !== $order->requested_date?->toDateString()) {
                    $errors['requested_date'] = 'Choose today or a future date.';
                } else {
                    $changes['requested_date'] = $date->toDateString();
                }
            }

            if (array_key_exists('notes', $data)) {
                $changes['notes'] = $this->nullableText($data['notes'], 2000);
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $order->fill($changes);

            if ($order->isDirty()) {
                $dirtyFields = array_keys($order->getDirty());
                $order->save();
                $this->audit->log('order.updated', $order, ['fields' => $dirtyFields], $actor);
            }

            return $order;
        });
    }

    /**
     * Move an order to a new status according to the state machine and live progress facts.
     *
     * @throws ValidationException
     */
    public function changeStatus(Order $order, string $newStatus, User $actor, ?string $reason = null): Order
    {
        if (! in_array($newStatus, Order::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => 'Unknown order status.']);
        }

        return DB::transaction(function () use ($order, $newStatus, $actor, $reason): Order {
            $order = $this->lock($order);

            if (! $order->canTransitionTo($newStatus)) {
                throw ValidationException::withMessages([
                    'status' => "An order that is {$order->statusLabel()} cannot be moved to ".Order::LABELS[$newStatus].'.',
                ]);
            }

            if ($newStatus === Order::STATUS_CANCELLED) {
                return $this->performCancellation($order, $actor, $reason);
            }

            $facts = $this->progressFacts($order);

            $allowed = match ($newStatus) {
                Order::STATUS_IN_PRODUCTION => true,
                Order::STATUS_READY => $facts['production_complete'],
                Order::STATUS_DISPATCHED => $facts['production_complete'] && $facts['fully_dispatched'],
                Order::STATUS_DELIVERED => $facts['production_complete'] && $facts['fully_dispatched'] && $facts['delivery_complete'],
                default => false,
            };

            if (! $allowed) {
                throw ValidationException::withMessages(['status' => match ($newStatus) {
                    Order::STATUS_READY => 'Every item must be fully produced and every production entry completed first.',
                    Order::STATUS_DISPATCHED => 'All ordered quantities must be dispatched in deliveries first.',
                    default => 'All deliveries must be marked delivered first.',
                }]);
            }

            $from = $order->status;
            $order->status = $newStatus;
            $order->save();

            $this->audit->log('order.status_changed', $order, ['from' => $from, 'to' => $newStatus], $actor);

            return $order;
        });
    }

    /** @throws ValidationException */
    public function cancel(Order $order, User $actor, string $reason): Order
    {
        return $this->changeStatus($order, Order::STATUS_CANCELLED, $actor, $reason);
    }

    /**
     * Apply one status to multiple orders independently so a single failure does not roll back others.
     *
     * @param  array<int, int|string>  $orderIds
     * @return array{updated: array<int, int>, failed: array<int, string>}
     */
    public function bulkChangeStatus(array $orderIds, string $newStatus, User $actor, ?string $reason = null): array
    {
        if (! in_array($newStatus, Order::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => 'Unknown order status.']);
        }

        $ids = collect($orderIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();

        if ($ids->isEmpty() || $ids->count() > 100) {
            throw ValidationException::withMessages(['orders' => 'Select between 1 and 100 orders.']);
        }

        $result = ['updated' => [], 'failed' => []];

        foreach (Order::query()->whereIn('id', $ids)->orderBy('id')->get() as $order) {
            try {
                $this->changeStatus($order, $newStatus, $actor, $reason);
                $result['updated'][] = $order->id;
            } catch (ValidationException $e) {
                $result['failed'][$order->id] = (string) collect($e->errors())->flatten()->first();
            } catch (Throwable $e) {
                report($e);
                $result['failed'][$order->id] = 'Unexpected error.';
            }
        }

        foreach ($ids->diff(array_merge($result['updated'], array_keys($result['failed']))) as $missing) {
            $result['failed'][$missing] = 'Order not found.';
        }

        return $result;
    }

    /**
     * Advance order status monotonically based on real production and delivery records.
     */
    public function syncFromProgress(Order $order, ?User $actor = null): Order
    {
        return DB::transaction(function () use ($order, $actor): Order {
            $order = $this->lock($order);

            if (in_array($order->status, [Order::STATUS_DELIVERED, Order::STATUS_CANCELLED], true)) {
                return $order;
            }

            $facts = $this->progressFacts($order);
            $reached = [
                Order::STATUS_IN_PRODUCTION => $facts['started'],
                Order::STATUS_READY => $facts['production_complete'],
                Order::STATUS_DISPATCHED => $facts['production_complete'] && $facts['fully_dispatched'],
                Order::STATUS_DELIVERED => $facts['production_complete'] && $facts['fully_dispatched'] && $facts['delivery_complete'],
            ];

            $from = $order->status;
            $position = array_search($order->status, Order::TIMELINE, true);

            while ($position !== false && isset(Order::TIMELINE[$position + 1]) && ($reached[Order::TIMELINE[$position + 1]] ?? false)) {
                $position++;
                $order->status = Order::TIMELINE[$position];
            }

            if ($order->status !== $from) {
                $order->save();
                $this->audit->log('order.status_auto', $order, ['from' => $from, 'to' => $order->status], $actor);
            }

            return $order;
        });
    }

    /**
     * Derive real execution progress from production entries and deliveries (N+1 free).
     *
     * @return array{started: bool, production_complete: bool, fully_dispatched: bool, delivery_complete: bool}
     */
    public function progressFacts(Order $order): array
    {
        $items = $order->items()->get(['id', 'quantity']);

        $entries = ProductionEntry::query()
            ->where('order_id', $order->id)
            ->get(['order_item_id', 'produced_quantity', 'status', 'started_at']);

        $started = $entries->contains(
            fn (ProductionEntry $e) => $e->produced_quantity > 0
                || $e->status !== ProductionEntry::STATUS_QUEUED
                || $e->started_at !== null
        );

        $producedByItem = $entries
            ->groupBy('order_item_id')
            ->map(fn ($group) => (int) $group->sum('produced_quantity'));

        $productionComplete = $items->isNotEmpty()
            && $entries->isNotEmpty()
            && $entries->every(fn (ProductionEntry $e) => $e->status === ProductionEntry::STATUS_COMPLETED)
            && $items->every(fn ($item) => ($producedByItem[$item->id] ?? 0) >= $item->quantity);

        $deliveries = Delivery::query()
            ->where('order_id', $order->id)
            ->with('items:id,delivery_id,order_item_id,quantity')
            ->get(['id', 'status']);

        // Batch-check delayed deliveries in a single query instead of querying per delivery inside the loop.
        $delayedIds = $deliveries
            ->where('status', Delivery::STATUS_DELAYED)
            ->pluck('id')
            ->all();

        $delayedWithMovements = $this->inventory->referenceIdsWithMovements(
            InventoryMovement::REF_DELIVERY,
            $delayedIds
        );

        $dispatchedByItem = [];
        $deliveredByItem = [];

        foreach ($deliveries as $delivery) {
            $left = in_array($delivery->status, [
                Delivery::STATUS_IN_TRANSIT,
                Delivery::STATUS_OUT_FOR_DELIVERY,
                Delivery::STATUS_DELIVERED,
            ], true) || ($delivery->status === Delivery::STATUS_DELAYED && isset($delayedWithMovements[$delivery->id]));

            /** @var DeliveryItem $line */
            foreach ($delivery->items as $line) {
                if ($left) {
                    $dispatchedByItem[$line->order_item_id] = ($dispatchedByItem[$line->order_item_id] ?? 0) + $line->quantity;
                }

                if ($delivery->status === Delivery::STATUS_DELIVERED) {
                    $deliveredByItem[$line->order_item_id] = ($deliveredByItem[$line->order_item_id] ?? 0) + $line->quantity;
                }
            }
        }

        return [
            'started' => $started,
            'production_complete' => $productionComplete,
            'fully_dispatched' => $items->isNotEmpty() && $items->every(fn ($item) => ($dispatchedByItem[$item->id] ?? 0) >= $item->quantity),
            'delivery_complete' => $items->isNotEmpty() && $items->every(fn ($item) => ($deliveredByItem[$item->id] ?? 0) >= $item->quantity),
        ];
    }

    private function performCancellation(Order $order, User $actor, ?string $reason): Order
    {
        $reason = trim((string) $reason);

        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => 'Enter a reason for the cancellation.']);
        }

        if ($order->invoices()->where('status', '!=', Invoice::STATUS_CANCELLED)->exists()) {
            throw ValidationException::withMessages(['status' => 'Cancel the order\'s invoices first.']);
        }

        if ($order->deliveries()->dispatched()->exists()) {
            throw ValidationException::withMessages(['status' => 'An order with dispatched deliveries cannot be cancelled.']);
        }

        $productionStarted = ProductionEntry::query()
            ->where('order_id', $order->id)
            ->where(function ($q) {
                $q->where('produced_quantity', '>', 0)
                    ->orWhere('status', '!=', ProductionEntry::STATUS_QUEUED)
                    ->orWhereNotNull('started_at');
            })
            ->exists();

        if ($productionStarted && ! $actor->isOwnerAdmin()) {
            throw ValidationException::withMessages(['status' => 'Production has started. Only the Owner Admin can cancel this order.']);
        }

        $from = $order->status;

        $order->forceFill([
            'status' => Order::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'cancel_reason' => mb_substr($reason, 0, 255),
        ])->save();

        $this->audit->log('order.cancelled', $order, ['from' => $from, 'production_started' => $productionStarted], $actor);

        return $order;
    }

    /**
     * Validate order lines against live products under row-level locks to prevent overselling.
     *
     * @param  mixed  $items
     * @return array<int, array<string, mixed>>
     */
    private function validatedLines(mixed $items, int $moq): array
    {
        if (! is_array($items) || $items === []) {
            throw ValidationException::withMessages(['items' => 'Add at least one product to your order.']);
        }

        if (count($items) > self::MAX_LINES) {
            throw ValidationException::withMessages(['items' => 'An order can contain at most '.self::MAX_LINES.' lines.']);
        }

        $ids = collect($items)->map(fn ($item) => (int) ($item['product_id'] ?? 0))->filter()->unique()->sort()->values();

        // Lock product rows in ascending ID order to serialise concurrent orders without deadlocks.
        Product::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
        $products = Product::query()->withStock()->whereIn('id', $ids)->get()->keyBy('id');

        $errors = [];
        $lines = [];
        $requestedByProduct = [];

        foreach ($items as $i => $item) {
            if (! is_array($item)) {
                $errors["items.$i.product_id"] = 'Invalid order line.';
                continue;
            }

            $product = $products[(int) ($item['product_id'] ?? 0)] ?? null;

            if ($product === null || ! $product->is_active) {
                $errors["items.$i.product_id"] = 'This product is not available.';
                continue;
            }

            $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);

            if ($quantity === false || $quantity > self::MAX_QUANTITY) {
                $errors["items.$i.quantity"] = 'Quantity must be a whole number, at most '.number_format(self::MAX_QUANTITY).'.';
            } elseif ($quantity < $moq) {
                $errors["items.$i.quantity"] = self::moqMessage($moq);
            } elseif (! $product->is_made_to_order && $quantity > $product->availableStock()) {
                $errors["items.$i.quantity"] = $this->stockMessage($product);
            } elseif (! $product->is_made_to_order) {
                $requestedByProduct[$product->id] = ($requestedByProduct[$product->id] ?? 0) + $quantity;

                if ($requestedByProduct[$product->id] > $product->availableStock()) {
                    $errors["items.$i.quantity"] = $this->stockMessage($product, $requestedByProduct[$product->id]);
                }
            }

            $color = $this->nullableText($item['color'] ?? null, 50);

            if ($color !== null && ! empty($product->colors) && ! in_array($color, $product->colors, true)) {
                $errors["items.$i.color"] = 'Choose one of the available colours.';
            }

            $sizes = null;

            if (! empty($item['sizes']) && is_array($item['sizes'])) {
                if (count($item['sizes']) > self::MAX_SIZE_BUCKETS) {
                    $errors["items.$i.sizes"] = 'Too many size entries on a single line.';
                } else {
                    $sizes = [];

                    foreach ($item['sizes'] as $size => $count) {
                        $size = trim((string) $size);
                        $count = filter_var($count, FILTER_VALIDATE_INT);

                        if ($size === '' || mb_strlen($size) > 30) {
                            $errors["items.$i.sizes"] = 'Invalid size label.';
                        } elseif ($count === false || $count < 0 || $count > self::MAX_QUANTITY) {
                            $errors["items.$i.sizes"] = 'Size quantities must be whole numbers.';
                        } elseif ($count > 0) {
                            if (! empty($product->sizes) && ! in_array($size, array_map('strval', $product->sizes), true)) {
                                $errors["items.$i.sizes"] = "Size {$size} is not available for {$product->name}.";
                            }

                            $sizes[$size] = $count;
                        }
                    }

                    if ($sizes !== [] && ! isset($errors["items.$i.sizes"]) && is_int($quantity) && array_sum($sizes) !== $quantity) {
                        $errors["items.$i.sizes"] = "Size quantities must add up to the order quantity ({$quantity}).";
                    }

                    $sizes = $sizes === [] ? null : $sizes;
                }
            }

            $lines[] = [
                'product' => $product,
                'quantity' => is_int($quantity) ? $quantity : 0,
                'color' => $color,
                'variant' => $this->nullableText($item['variant'] ?? null, 100),
                'sizes' => $sizes,
                'specifications' => $this->nullableText($item['specifications'] ?? null, 2000),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $lines;
    }

    private function stockMessage(Product $product, ?int $totalAsked = null): string
    {
        $free = $product->availableStock();
        $held = $product->reservedQuantity();

        $text = "Only {$free} pieces of {$product->name} are available";
        $text .= $held > 0 ? " ({$held} more are held for other open orders)" : '';
        $text .= $totalAsked !== null ? ", and this order already asks for {$totalAsked} in total." : '.';

        return $text;
    }

    private function lock(Order $order): Order
    {
        return Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    private function nullableText(mixed $value, int $max): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}