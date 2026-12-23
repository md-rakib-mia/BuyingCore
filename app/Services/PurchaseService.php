<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchasePayment;
use App\Models\PurchaseReceipt;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Concerns\CleansInput;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

/**
 * Purchase orders to suppliers: draft, place, receive goods, pay, cancel.
 *
 * Policy (also in docs/ASSUMPTIONS.md):
 *  - Items are free-text materials (fabric, trims, packaging), not catalogue products. Raw-material
 *    stock is NOT tracked; receiving only records what arrived against what was ordered.
 *  - Lines and prices change only while the PO is a draft. total = sum of line totals (no tax/discount).
 *  - Receipts and payments are append-only. Over-receiving and over-paying are refused.
 *  - A PO can be cancelled while a draft, or after placing it only if nothing was received or paid.
 *  - Payments to suppliers are recorded for bookkeeping; this system moves no money.
 *
 * Callers must authorize first; this class contains no permission checks.
 */
class PurchaseService
{
    use CleansInput;

    public const MAX_ITEMS = 50;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PurchaseOrderNumberGenerator $numbers,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data  supplier_id, order_id?, order_date, expected_date?, notes?, items[]
     *
     * @throws ValidationException
     */
    public function createDraft(array $data, User $actor): PurchaseOrder
    {
        $clean = $this->validateDraft($data);

        return DB::transaction(function () use ($clean, $actor) {
            $po = new PurchaseOrder([
                'supplier_id' => $clean['supplier_id'],
                'order_id' => $clean['order_id'],
                'order_date' => $clean['order_date'],
                'expected_date' => $clean['expected_date'],
                'notes' => $clean['notes'],
            ]);
            $po->forceFill([
                'po_number' => $this->numbers->next(),
                'status' => PurchaseOrder::STATUS_DRAFT,
                'subtotal' => $clean['total'],
                'total' => $clean['total'],
                'amount_paid' => '0.00',
                'payment_status' => PurchaseOrder::PAYMENT_UNPAID,
                'created_by' => $actor->id,
            ])->save();

            $this->writeItems($po, $clean['items']);

            $this->audit->log('purchase_order.created', $po, [
                'po_number' => $po->po_number,
                'supplier_id' => $po->supplier_id,
                'total' => $clean['total'],
            ], $actor);

            return $po;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function updateDraft(PurchaseOrder $po, array $data, User $actor): PurchaseOrder
    {
        $clean = $this->validateDraft($data);

        return DB::transaction(function () use ($po, $clean, $actor) {
            $po = $this->lock($po);

            if (! $po->isDraft()) {
                throw ValidationException::withMessages(['purchase_order' => 'Only a draft purchase order can be edited.']);
            }

            $po->fill([
                'supplier_id' => $clean['supplier_id'],
                'order_id' => $clean['order_id'],
                'order_date' => $clean['order_date'],
                'expected_date' => $clean['expected_date'],
                'notes' => $clean['notes'],
            ]);
            $po->forceFill(['subtotal' => $clean['total'], 'total' => $clean['total']])->save();

            $po->items()->delete();
            $this->writeItems($po, $clean['items']);

            $this->audit->log('purchase_order.updated', $po, [
                'po_number' => $po->po_number,
                'total' => $clean['total'],
            ], $actor);

            return $po;
        });
    }

    /** @throws ValidationException */
    public function markOrdered(PurchaseOrder $po, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $actor) {
            $po = $this->lock($po);

            if (! $po->isDraft()) {
                throw ValidationException::withMessages(['purchase_order' => 'Only a draft purchase order can be placed.']);
            }

            if (! $po->items()->exists()) {
                throw ValidationException::withMessages(['purchase_order' => 'Add at least one item before placing the order.']);
            }

            $supplier = Supplier::query()->find($po->supplier_id);

            if ($supplier === null || ! $supplier->is_active) {
                throw ValidationException::withMessages(['supplier_id' => 'The supplier is inactive. Choose an active supplier first.']);
            }

            $po->forceFill(['status' => PurchaseOrder::STATUS_ORDERED])->save();

            $this->audit->log('purchase_order.placed', $po, ['po_number' => $po->po_number], $actor);

            return $po;
        });
    }

    /**
     * Record goods that arrived.
     *
     * @param  array<int|string, mixed>  $quantities  purchase_order_item_id => quantity received now
     *
     * @throws ValidationException
     */
    public function receive(PurchaseOrder $po, array $quantities, mixed $receivedOn, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $quantities, $receivedOn, $actor) {
            $po = $this->lock($po);

            if (! $po->canReceive()) {
                throw ValidationException::withMessages(['purchase_order' => 'Goods can only be received against a placed purchase order that is not complete.']);
            }

            $errors = [];
            $date = $this->parseDate($receivedOn ?? today()->toDateString(), 'received_on', $errors);

            if ($date === null && ! isset($errors['received_on'])) {
                $errors['received_on'] = 'Enter the date the goods arrived.';
            } elseif ($date !== null) {
                if ($date->gt(today())) {
                    $errors['received_on'] = 'The received date cannot be in the future.';
                } elseif ($po->order_date !== null && $date->lt($po->order_date)) {
                    $errors['received_on'] = 'The received date cannot be before the order date.';
                }
            }

            $items = PurchaseOrderItem::query()->where('purchase_order_id', $po->id)->lockForUpdate()->get()->keyBy('id');
            $toReceive = [];

            foreach ($quantities as $itemId => $raw) {
                $key = "quantities.{$itemId}";
                $item = $items->get((int) $itemId);

                if ($item === null) {
                    $errors[$key] = 'That line does not belong to this purchase order.';

                    continue;
                }

                $qty = $this->nonNegativeInt($raw, $key, $errors);

                if ($qty === null) {
                    continue;
                }

                if ($qty > $item->outstanding()) {
                    $errors[$key] = 'Only '.number_format($item->outstanding()).' of '.$item->description.' are still outstanding.';

                    continue;
                }

                if ($qty > 0) {
                    $toReceive[(int) $itemId] = $qty;
                }
            }

            if ($toReceive === [] && $errors === []) {
                $errors['quantities'] = 'Enter a received quantity for at least one line.';
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            foreach ($toReceive as $itemId => $qty) {
                $item = $items->get($itemId);

                $receipt = new PurchaseReceipt([
                    'purchase_order_id' => $po->id,
                    'purchase_order_item_id' => $item->id,
                    'quantity' => $qty,
                    'received_on' => $date->toDateString(),
                ]);
                $receipt->forceFill(['received_by' => $actor->id])->save();

                $item->forceFill(['received_quantity' => $item->received_quantity + $qty])->save();
            }

            $complete = $items->every(fn (PurchaseOrderItem $item) => $item->outstanding() === 0);
            $po->forceFill(['status' => $complete ? PurchaseOrder::STATUS_RECEIVED : PurchaseOrder::STATUS_PARTIAL])->save();

            $this->audit->log('purchase_order.received', $po, [
                'po_number' => $po->po_number,
                'lines' => count($toReceive),
                'units' => array_sum($toReceive),
                'status' => $po->status,
            ], $actor);

            return $po;
        });
    }

    /**
     * @param  array<string, mixed>  $data  amount, method, payment_date, reference_number?, notes?
     *
     * @throws ValidationException
     */
    public function recordPayment(PurchaseOrder $po, array $data, User $actor): PurchasePayment
    {
        return DB::transaction(function () use ($po, $data, $actor) {
            $po = $this->lock($po);

            if (! $po->canPay()) {
                throw ValidationException::withMessages(['purchase_order' => 'Payments can only be recorded against a placed purchase order.']);
            }

            $errors = [];
            $amount = $this->positiveAmount($data['amount'] ?? null, 'amount', $errors);

            if ($amount !== null) {
                $balance = Money::sub((string) $po->total, $this->paidTotal($po));

                if (Money::compare($amount, $balance) === 1) {
                    $errors['amount'] = 'The payment exceeds the outstanding balance of '.Money::format($balance).'.';
                }
            }

            $method = (string) ($data['method'] ?? '');

            if (! in_array($method, config('buyingcore.payment_methods'), true)) {
                $errors['method'] = 'Choose a payment method.';
            }

            $reference = $this->text($data['reference_number'] ?? null, 80);

            if ($method !== '' && $method !== 'cash' && $reference === null) {
                $errors['reference_number'] = 'Enter the reference number for non-cash payments.';
            }

            $date = $this->parseDate($data['payment_date'] ?? today()->toDateString(), 'payment_date', $errors);

            if ($date === null && ! isset($errors['payment_date'])) {
                $errors['payment_date'] = 'Enter the payment date.';
            } elseif ($date !== null) {
                if ($date->gt(today())) {
                    $errors['payment_date'] = 'The payment date cannot be in the future.';
                } elseif ($po->order_date !== null && $date->lt($po->order_date)) {
                    $errors['payment_date'] = 'The payment date cannot be before the order date.';
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $payment = new PurchasePayment([
                'purchase_order_id' => $po->id,
                'amount' => $amount,
                'method' => $method,
                'payment_date' => $date->toDateString(),
                'reference_number' => $reference,
                'notes' => $this->text($data['notes'] ?? null, 1000),
            ]);
            $payment->forceFill(['recorded_by' => $actor->id])->save();

            $paid = $this->paidTotal($po);
            $po->forceFill([
                'amount_paid' => $paid,
                'payment_status' => $this->paymentStatusFor((string) $po->total, $paid),
            ])->save();

            $this->audit->log('purchase_payment.recorded', $po, [
                'po_number' => $po->po_number,
                'payment_id' => $payment->id,
                'amount' => $amount,
                'method' => $method,
                'payment_status' => $po->payment_status,
            ], $actor);

            return $payment;
        });
    }

    /** @throws ValidationException */
    public function cancel(PurchaseOrder $po, mixed $reason, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $reason, $actor) {
            $po = $this->lock($po);

            $why = $this->text($reason, 255);

            if ($why === null) {
                throw ValidationException::withMessages(['reason' => 'Enter a reason for cancelling.']);
            }

            if ($po->isCancelled()) {
                throw ValidationException::withMessages(['purchase_order' => 'This purchase order is already cancelled.']);
            }

            if ($po->receipts()->exists() || $po->payments()->exists()) {
                throw ValidationException::withMessages(['purchase_order' => 'A purchase order with received goods or payments cannot be cancelled.']);
            }

            $po->forceFill([
                'status' => PurchaseOrder::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancel_reason' => $why,
            ])->save();

            $this->audit->log('purchase_order.cancelled', $po, ['po_number' => $po->po_number, 'reason' => $why], $actor);

            return $po;
        });
    }

    public function paidTotal(PurchaseOrder $po): string
    {
        return $po->payments()->get()->reduce(
            fn (string $carry, PurchasePayment $payment) => Money::add($carry, (string) $payment->amount),
            '0.00'
        );
    }

    public function paymentStatusFor(string $total, string $paid): string
    {
        if (Money::isPositive($total) && Money::compare($paid, $total) >= 0) {
            return PurchaseOrder::PAYMENT_PAID;
        }

        return Money::isPositive($paid) ? PurchaseOrder::PAYMENT_PARTIAL : PurchaseOrder::PAYMENT_UNPAID;
    }

    // ----- Internals -----

    /**
     * @param  array<string, mixed>  $data
     * @return array{supplier_id:int, order_id:?int, order_date:string, expected_date:?string, notes:?string, items:array<int, array<string, mixed>>, total:string}
     */
    private function validateDraft(array $data): array
    {
        $errors = [];

        $supplierId = (int) ($data['supplier_id'] ?? 0);
        $supplier = $supplierId > 0 ? Supplier::query()->find($supplierId) : null;

        if ($supplier === null || ! $supplier->is_active) {
            $errors['supplier_id'] = 'Choose an active supplier.';
        }

        $orderId = null;

        if (! empty($data['order_id'])) {
            $orderId = (int) $data['order_id'];

            if (! DB::table('orders')->where('id', $orderId)->exists()) {
                $errors['order_id'] = 'That customer order does not exist.';
            }
        }

        $orderDate = $this->parseDate($data['order_date'] ?? today()->toDateString(), 'order_date', $errors);

        if ($orderDate === null && ! isset($errors['order_date'])) {
            $errors['order_date'] = 'Enter the order date.';
        }

        $expected = $this->parseDate($data['expected_date'] ?? null, 'expected_date', $errors);

        if ($expected !== null && $orderDate !== null && $expected->lt($orderDate)) {
            $errors['expected_date'] = 'The expected date cannot be before the order date.';
        }

        $rawItems = array_values(array_filter((array) ($data['items'] ?? []), 'is_array'));

        if ($rawItems === []) {
            $errors['items'] = 'Add at least one item.';
        } elseif (count($rawItems) > self::MAX_ITEMS) {
            $errors['items'] = 'A purchase order can have at most '.self::MAX_ITEMS.' lines.';
        }

        $items = [];
        $total = '0.00';

        foreach ($rawItems as $i => $row) {
            $description = $this->text($row['description'] ?? null, 200);

            if ($description === null) {
                $errors["items.{$i}.description"] = 'Describe the material.';
            }

            $qty = $this->positiveInt($row['quantity'] ?? null, "items.{$i}.quantity", $errors);
            $cost = $this->positiveAmount($row['unit_cost'] ?? null, "items.{$i}.unit_cost", $errors, 'unit cost');
            $unit = $this->text($row['unit'] ?? null, 20) ?? 'pcs';

            if ($description === null || $qty === null || $cost === null) {
                continue;
            }

            try {
                $line = Money::mul($cost, $qty);
                $total = Money::add($total, $line);
            } catch (InvalidArgumentException|OverflowException) {
                $errors["items.{$i}.unit_cost"] = 'This line total is too large.';

                continue;
            }

            $items[] = ['description' => $description, 'unit' => $unit, 'quantity' => $qty, 'unit_cost' => $cost, 'line_total' => $line];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'supplier_id' => $supplierId,
            'order_id' => $orderId,
            'order_date' => $orderDate->toDateString(),
            'expected_date' => $expected?->toDateString(),
            'notes' => $this->text($data['notes'] ?? null, 2000),
            'items' => $items,
            'total' => $total,
        ];
    }

    /** @param  array<int, array<string, mixed>>  $items */
    private function writeItems(PurchaseOrder $po, array $items): void
    {
        foreach ($items as $row) {
            $item = new PurchaseOrderItem($row);
            $item->forceFill(['purchase_order_id' => $po->id, 'received_quantity' => 0])->save();
        }
    }

    private function lock(PurchaseOrder $po): PurchaseOrder
    {
        return PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
    }
}
