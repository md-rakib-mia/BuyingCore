<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;
use Throwable;

/**
 * Invoices and payments lifecycle. All monetary values travel as canonical decimal strings (App\Support\Money).
 *
 * Lock ordering (deadlock prevention): Order (draft creation) -> Invoice -> Payment.
 */
class InvoiceService
{
    public function __construct(
        private readonly InvoiceNumberGenerator $numbers,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * Delivered quantities of an order not yet billed on a non-cancelled invoice.
     *
     * @return Collection<int, array{delivery_item: DeliveryItem, quantity: int}>
     */
    public function eligibleLines(Order $order): Collection
    {
        $deliveryItems = DeliveryItem::query()
            ->select('delivery_items.*')
            ->join('deliveries', 'deliveries.id', '=', 'delivery_items.delivery_id')
            ->where('deliveries.order_id', $order->id)
            ->where('deliveries.status', Delivery::STATUS_DELIVERED)
            ->with('orderItem')
            ->orderBy('delivery_items.id')
            ->get();

        if ($deliveryItems->isEmpty()) {
            return collect();
        }

        $invoiced = InvoiceItem::query()
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->whereIn('invoice_items.delivery_item_id', $deliveryItems->pluck('id'))
            ->where('invoices.status', '!=', Invoice::STATUS_CANCELLED)
            ->selectRaw('invoice_items.delivery_item_id, SUM(invoice_items.quantity) as total')
            ->groupBy('invoice_items.delivery_item_id')
            ->pluck('total', 'delivery_item_id');

        return $deliveryItems
            ->map(function (DeliveryItem $deliveryItem) use ($invoiced): ?array {
                $remaining = $deliveryItem->quantity - (int) ($invoiced[$deliveryItem->id] ?? 0);

                return $remaining > 0 ? ['delivery_item' => $deliveryItem, 'quantity' => $remaining] : null;
            })
            ->filter()
            ->values();
    }

    /**
     * Create a draft invoice from delivered, unbilled items on an order.
     * Validates all inputs and computes totals BEFORE allocating an invoice number.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function createDraft(Order $order, array $data, User $actor): Invoice
    {
        return DB::transaction(function () use ($order, $data, $actor): Invoice {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->status === Order::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['order' => 'A cancelled order cannot be invoiced.']);
            }

            $eligible = $this->eligibleLines($order);
            $selected = $data['delivery_item_ids'] ?? null;

            if (is_array($selected) && $selected !== []) {
                $ids = array_values(array_unique(array_map('intval', $selected)));
                $eligibleIds = $eligible->map(fn (array $line) => $line['delivery_item']->id)->all();

                if (in_array(0, $ids, true) || array_diff($ids, $eligibleIds) !== []) {
                    throw ValidationException::withMessages([
                        'delivery_item_ids' => 'Some selected deliveries are not eligible for invoicing.',
                    ]);
                }

                $eligible = $eligible
                    ->filter(fn (array $line) => in_array($line['delivery_item']->id, $ids, true))
                    ->values();
            }

            if ($eligible->isEmpty()) {
                throw ValidationException::withMessages([
                    'delivery_item_ids' => 'There are no delivered, not-yet-invoiced goods on this order.',
                ]);
            }

            $errors = [];

            $billing = trim((string) ($data['billing_address'] ?? ''));
            $billing = $billing === '' ? (string) $order->delivery_address : $billing;

            if (mb_strlen($billing) > 1000) {
                $errors['billing_address'] = 'The billing address is too long (1000 characters at most).';
            }

            $type = (string) ($data['discount_type'] ?? Invoice::DISCOUNT_NONE);
            $value = '0.00';

            if (! in_array($type, [Invoice::DISCOUNT_NONE, Invoice::DISCOUNT_FIXED, Invoice::DISCOUNT_PERCENT], true)) {
                $errors['discount_type'] = 'Choose none, fixed or percent.';
            } elseif ($type !== Invoice::DISCOUNT_NONE) {
                $parsedValue = $this->parseMoneyInput($data['discount_value'] ?? null, 'discount_value', $errors);
                if ($parsedValue !== null) {
                    $value = $parsedValue;
                }
            }

            $dueDate = $this->parseDate($data['due_date'] ?? null, 'due_date', $errors);

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            // Prepare lines and verify totals/discount before allocating the invoice number sequence.
            $preparedLines = [];
            $lineTotals = [];

            try {
                foreach ($eligible as $line) {
                    /** @var DeliveryItem $deliveryItem */
                    $deliveryItem = $line['delivery_item'];
                    $orderItem = $deliveryItem->orderItem;

                    if ($orderItem === null) {
                        throw ValidationException::withMessages([
                            'delivery_item_ids' => 'A selected delivery line is missing its source order item.',
                        ]);
                    }

                    $label = $orderItem->product_name.($orderItem->color ? " ({$orderItem->color})" : '');
                    $lineTotal = Money::mul((string) $orderItem->unit_price, $line['quantity']);
                    $lineTotals[] = $lineTotal;

                    $preparedLines[] = [
                        'order_item_id' => $orderItem->id,
                        'delivery_item_id' => $deliveryItem->id,
                        'description' => mb_substr($label, 0, 200),
                        'sku' => $orderItem->sku,
                        'quantity' => $line['quantity'],
                        'unit_price' => $orderItem->unit_price,
                        'line_total' => $lineTotal,
                    ];
                }

                $subtotal = Money::sum($lineTotals);
            } catch (OverflowException) {
                throw ValidationException::withMessages([
                    'order' => 'The invoice total exceeds the maximum supported amount.',
                ]);
            }

            $discount = $this->discountAmount($subtotal, $type, $value);
            $total = Money::sub($subtotal, $discount);

            $invoice = new Invoice([
                'order_id' => $order->id,
                'customer_id' => $order->customer_id,
                'billing_address' => $billing,
                'discount_type' => $type,
                'discount_value' => $value,
                'due_date' => $dueDate?->toDateString(),
                'notes' => $this->text($data['notes'] ?? null, 2000),
            ]);

            $invoice->forceFill([
                'invoice_number' => $this->numbers->next(),
                'status' => Invoice::STATUS_DRAFT,
                'payment_status' => Invoice::PAYMENT_UNPAID,
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'total' => $total,
                'prepared_by' => $actor->id,
            ])->save();

            $invoice->items()->createMany($preparedLines);

            $this->audit->log('invoice.created', $invoice, [
                'invoice_number' => $invoice->invoice_number,
                'order_id' => $order->id,
                'lines' => count($preparedLines),
                'total' => $total,
            ], $actor);

            return $invoice->load('items');
        }, 3);
    }

    /**
     * Edit a draft invoice (billing address, discount, due date, notes, signatory staff).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function updateDraft(Invoice $invoice, array $data, User $actor): Invoice
    {
        return DB::transaction(function () use ($invoice, $data, $actor): Invoice {
            $invoice = $this->lock($invoice);

            if (! $invoice->isDraft()) {
                throw ValidationException::withMessages([
                    'invoice' => 'Only draft invoices can be edited. Cancel an issued invoice and create a new one instead.',
                ]);
            }

            $errors = [];
            $changes = [];

            if (array_key_exists('billing_address', $data)) {
                $billing = trim((string) $data['billing_address']);

                if ($billing === '' || mb_strlen($billing) > 1000) {
                    $errors['billing_address'] = 'Enter the billing address (up to 1000 characters).';
                } else {
                    $changes['billing_address'] = $billing;
                }
            }

            if (array_key_exists('discount_type', $data) || array_key_exists('discount_value', $data)) {
                $type = (string) ($data['discount_type'] ?? $invoice->discount_type);

                if (! in_array($type, [Invoice::DISCOUNT_NONE, Invoice::DISCOUNT_FIXED, Invoice::DISCOUNT_PERCENT], true)) {
                    $errors['discount_type'] = 'Choose none, fixed or percent.';
                } else {
                    $changes['discount_type'] = $type;
                    if ($type === Invoice::DISCOUNT_NONE) {
                        $changes['discount_value'] = '0.00';
                    } else {
                        $parsed = $this->parseMoneyInput(
                            $data['discount_value'] ?? $invoice->discount_value,
                            'discount_value',
                            $errors
                        );
                        if ($parsed !== null) {
                            $changes['discount_value'] = $parsed;
                        }
                    }
                }
            }

            if (array_key_exists('due_date', $data)) {
                $due = $this->parseDate($data['due_date'], 'due_date', $errors);
                $changes['due_date'] = $due?->toDateString();
            }

            if (array_key_exists('notes', $data)) {
                $changes['notes'] = $this->text($data['notes'], 2000);
            }

            // Batch-verify signatory staff IDs in a single query.
            $signatoryIdsToCheck = [];
            foreach (['checked_by', 'authorized_by'] as $field) {
                if (! array_key_exists($field, $data)) {
                    continue;
                }

                if ($data[$field] === null || $data[$field] === '') {
                    $changes[$field] = null;
                } else {
                    $signatoryIdsToCheck[$field] = (int) $data[$field];
                }
            }

            if ($signatoryIdsToCheck !== []) {
                $validStaffIds = User::query()
                    ->privileged()
                    ->active()
                    ->whereIn('id', array_values($signatoryIdsToCheck))
                    ->pluck('id')
                    ->all();

                foreach ($signatoryIdsToCheck as $field => $staffId) {
                    if (in_array($staffId, $validStaffIds, true)) {
                        $changes[$field] = $staffId;
                    } else {
                        $errors[$field] = 'Choose an active staff member.';
                    }
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            if ($changes === []) {
                return $invoice;
            }

            $invoice->forceFill($changes);
            $this->recalculate($invoice);

            $this->audit->log('invoice.updated', $invoice, ['fields' => array_keys($changes)], $actor);

            return $invoice;
        });
    }

    /** Finalise a draft invoice. Lines and totals are immutable once issued. */
    public function issue(Invoice $invoice, User $actor): Invoice
    {
        return DB::transaction(function () use ($invoice, $actor): Invoice {
            $invoice = $this->lock($invoice);

            if (! $invoice->isDraft()) {
                throw ValidationException::withMessages(['invoice' => 'Only draft invoices can be issued.']);
            }

            if ($invoice->items()->doesntExist()) {
                throw ValidationException::withMessages(['invoice' => 'An invoice needs at least one line.']);
            }

            $this->recalculate($invoice);

            if (! Money::isPositive((string) $invoice->total)) {
                throw ValidationException::withMessages(['invoice' => 'An invoice must have a total above zero.']);
            }

            $issueDate = today();
            $days = max(0, (int) Setting::get('invoice_due_days', config('buyingcore.invoice.default_due_days', 15)));
            $dueDate = $invoice->due_date ?? $issueDate->copy()->addDays($days);

            if ($dueDate->lt($issueDate)) {
                throw ValidationException::withMessages(['due_date' => 'The due date cannot be before the issue date.']);
            }

            $invoice->forceFill([
                'status' => Invoice::STATUS_ISSUED,
                'payment_status' => Invoice::PAYMENT_UNPAID,
                'amount_paid' => '0.00',
                'issue_date' => $issueDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'issued_at' => now(),
                'prepared_by' => $invoice->prepared_by ?? $actor->id,
            ])->save();

            $this->audit->log('invoice.issued', $invoice, [
                'invoice_number' => $invoice->invoice_number,
                'total' => (string) $invoice->total,
            ], $actor);

            return $invoice;
        });
    }

    /**
     * Cancel a draft or an issued invoice with zero net payments.
     */
    public function cancel(Invoice $invoice, User $actor, string $reason): Invoice
    {
        return DB::transaction(function () use ($invoice, $actor, $reason): Invoice {
            $invoice = $this->lock($invoice);
            $reason = trim($reason);

            if ($invoice->isCancelled()) {
                throw ValidationException::withMessages(['invoice' => 'This invoice is already cancelled.']);
            }

            if (mb_strlen($reason) < 3) {
                throw ValidationException::withMessages(['reason' => 'Enter a reason for the cancellation.']);
            }

            if (Money::isPositive($this->paidTotal($invoice))) {
                throw ValidationException::withMessages([
                    'invoice' => 'This invoice has net payments and cannot be cancelled. Reverse the payments first.',
                ]);
            }

            $invoice->forceFill([
                'status' => Invoice::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancel_reason' => mb_substr($reason, 0, 255),
            ])->save();

            $this->audit->log('invoice.cancelled', $invoice, [
                'invoice_number' => $invoice->invoice_number,
            ], $actor);

            return $invoice;
        });
    }

    /**
     * Record a payment against an issued invoice inside a row-locked transaction.
     * Enforces online-payment idempotency by transaction reference to prevent duplicate entries.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function recordPayment(Invoice $invoice, array $data, User $actor, bool $online = false): Payment
    {
        return DB::transaction(function () use ($invoice, $data, $actor, $online): Payment {
            $invoice = $this->lock($invoice);

            if (! $invoice->isIssued()) {
                throw ValidationException::withMessages([
                    'invoice' => 'Payments can only be recorded against issued invoices.',
                ]);
            }

            $errors = [];

            $amount = null;
            $rawAmount = trim((string) ($data['amount'] ?? ''));

            if (! Money::isValidInput($rawAmount) || ! Money::isPositive(Money::normalize($rawAmount))) {
                $errors['amount'] = 'Enter an amount above zero with at most 2 decimals.';
            } else {
                $amount = Money::normalize($rawAmount);
                $balance = Money::sub((string) $invoice->total, $this->paidTotal($invoice));

                if (Money::compare($amount, $balance) === 1) {
                    $errors['amount'] = 'The payment exceeds the outstanding balance of '.Money::format($balance).'.';
                }
            }

            $method = (string) ($data['method'] ?? '');
            $allowed = $online ? ['online'] : (array) config('buyingcore.payment_methods', []);

            if (! in_array($method, $allowed, true)) {
                $errors['method'] = 'Choose a payment method.';
            }

            $reference = $this->text($data['reference_number'] ?? null, 80);

            if ($method !== '' && $method !== 'cash' && $reference === null) {
                $errors['reference_number'] = 'Enter the reference number for non-cash payments.';
            }

            // Idempotency guard: prevent the same online gateway tran_id from being posted twice.
            if ($online && $reference !== null) {
                $duplicateOnline = Payment::query()
                    ->where('invoice_id', $invoice->id)
                    ->where('method', 'online')
                    ->where('reference_number', $reference)
                    ->whereNull('reverses_payment_id')
                    ->exists();

                if ($duplicateOnline) {
                    throw ValidationException::withMessages([
                        'reference_number' => 'This online payment transaction has already been recorded.',
                    ]);
                }
            }

            $paymentDate = $this->parseDate($data['payment_date'] ?? today()->toDateString(), 'payment_date', $errors);

            if ($paymentDate === null && ! isset($errors['payment_date'])) {
                $errors['payment_date'] = 'Enter the payment date.';
            } elseif ($paymentDate !== null) {
                if ($paymentDate->gt(today())) {
                    $errors['payment_date'] = 'The payment date cannot be in the future.';
                } elseif ($invoice->issue_date !== null && $paymentDate->lt($invoice->issue_date)) {
                    $errors['payment_date'] = 'The payment date cannot be before the invoice issue date.';
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $payment = new Payment([
                'invoice_id' => $invoice->id,
                'amount' => $amount,
                'method' => $method,
                'payment_date' => $paymentDate->toDateString(),
                'reference_number' => $reference,
                'notes' => $this->text($data['notes'] ?? null, 1000),
            ]);
            $payment->forceFill(['recorded_by' => $actor->id])->save();

            $paid = $this->paidTotal($invoice);
            $invoice->forceFill([
                'amount_paid' => $paid,
                'payment_status' => $this->paymentStatusFor((string) $invoice->total, $paid),
            ])->save();

            $this->audit->log('payment.recorded', $invoice, [
                'invoice_number' => $invoice->invoice_number,
                'payment_id' => $payment->id,
                'amount' => $amount,
                'method' => $method,
                'payment_status' => $invoice->payment_status,
            ], $actor);

            return $payment;
        });
    }

    /**
     * Reverse a payment by appending a negative ledger entry (never edits/deletes original rows).
     */
    public function reversePayment(
        Payment $payment,
        string $reason,
        User $actor,
        ?Invoice $expectedInvoice = null
    ): Payment {
        if ($expectedInvoice !== null && $payment->invoice_id !== $expectedInvoice->id) {
            throw ValidationException::withMessages([
                'payment' => 'This payment does not belong to the specified invoice.',
            ]);
        }

        return DB::transaction(function () use ($payment, $reason, $actor): Payment {
            // Acquire row locks first in strict order (Invoice -> Payment) before reading state.
            $invoice = Invoice::query()->whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            $reason = $this->text($reason, 500);

            if (! $invoice->isIssued()) {
                throw ValidationException::withMessages([
                    'payment' => 'Payments can only be reversed on an issued invoice.',
                ]);
            }

            if ($payment->isReversal() || ! Money::isPositive((string) $payment->amount)) {
                throw ValidationException::withMessages([
                    'payment' => 'A reversal cannot be reversed. Record the payment again instead.',
                ]);
            }

            if (Payment::query()->where('reverses_payment_id', $payment->id)->exists()) {
                throw ValidationException::withMessages(['payment' => 'This payment has already been reversed.']);
            }

            if ($reason === null || mb_strlen($reason) < 3) {
                throw ValidationException::withMessages(['reason' => 'Enter a reason (at least 3 characters) for the reversal.']);
            }

            $reversal = new Payment([
                'invoice_id' => $invoice->id,
                'amount' => Money::sub('0.00', (string) $payment->amount),
                'method' => $payment->method,
                'payment_date' => today()->toDateString(),
                'reference_number' => 'REV-'.$payment->id,
                'notes' => 'Reversal of payment #'.$payment->id.': '.$reason,
            ]);

            try {
                $reversal->forceFill([
                    'reverses_payment_id' => $payment->id,
                    'recorded_by' => $actor->id,
                ])->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['payment' => 'This payment has already been reversed.']);
            }

            $paid = $this->paidTotal($invoice);
            $invoice->forceFill([
                'amount_paid' => $paid,
                'payment_status' => $this->paymentStatusFor((string) $invoice->total, $paid),
            ])->save();

            $this->audit->log('payment.reversed', $invoice, [
                'invoice_number' => $invoice->invoice_number,
                'payment_id' => $payment->id,
                'reversal_id' => $reversal->id,
                'amount' => (string) $payment->amount,
                'reason' => $reason,
                'payment_status' => $invoice->payment_status,
            ], $actor);

            return $reversal;
        });
    }

    /**
     * Re-derive cached amount_paid and payment_status from the append-only payments ledger.
     */
    public function reconcile(Invoice $invoice): bool
    {
        return DB::transaction(function () use ($invoice): bool {
            $invoice = $this->lock($invoice);

            if ($invoice->isCancelled()) {
                return false;
            }

            $paid = $this->paidTotal($invoice);
            $status = $this->paymentStatusFor((string) $invoice->total, $paid);
            $currentPaid = Money::normalize((string) $invoice->amount_paid);

            if ($currentPaid === $paid && $invoice->payment_status === $status) {
                return false;
            }

            $before = [
                'amount_paid' => $currentPaid,
                'payment_status' => $invoice->payment_status,
            ];

            $invoice->forceFill([
                'amount_paid' => $paid,
                'payment_status' => $status,
            ])->save();

            $this->audit->log('invoice.reconciled', $invoice, [
                'invoice_number' => $invoice->invoice_number,
                'before' => $before,
                'after' => ['amount_paid' => $paid, 'payment_status' => $status],
            ]);

            return true;
        });
    }

    /**
     * Reconcile all issued invoices safely in buffered chunks (prevents MySQL unbuffered query error 2014).
     */
    public function reconcileAll(): int
    {
        $corrected = 0;

        foreach (Invoice::query()->where('status', Invoice::STATUS_ISSUED)->lazyById(200) as $invoice) {
            if ($this->reconcile($invoice)) {
                $corrected++;
            }
        }

        return $corrected;
    }

    /** Sum of recorded payments as a canonical decimal string without hydrating full models. */
    public function paidTotal(Invoice $invoice): string
    {
        return Money::sum($invoice->payments()->pluck('amount'));
    }

    public function paymentStatusFor(string $total, string $paid): string
    {
        if (Money::isPositive($total) && Money::compare($paid, $total) >= 0) {
            return Invoice::PAYMENT_PAID;
        }

        return Money::isPositive($paid) ? Invoice::PAYMENT_PARTIAL : Invoice::PAYMENT_UNPAID;
    }

    /** Recompute subtotal, discount, and total from invoice lines and persist. */
    private function recalculate(Invoice $invoice): void
    {
        try {
            $subtotal = Money::sum($invoice->items()->pluck('line_total'));
        } catch (OverflowException) {
            throw ValidationException::withMessages([
                'invoice' => 'The invoice total exceeds the maximum supported amount.',
            ]);
        }

        $discount = $this->discountAmount($subtotal, (string) $invoice->discount_type, (string) $invoice->discount_value);

        $invoice->forceFill([
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'total' => Money::sub($subtotal, $discount),
        ])->save();
    }

    /** @throws ValidationException */
    private function discountAmount(string $subtotal, string $type, string $value): string
    {
        switch ($type) {
            case Invoice::DISCOUNT_NONE:
                return '0.00';

            case Invoice::DISCOUNT_FIXED:
                if (Money::compare($value, $subtotal) === 1) {
                    throw ValidationException::withMessages([
                        'discount_value' => 'The discount cannot exceed the invoice subtotal ('.Money::format($subtotal).').',
                    ]);
                }

                return $value;

            case Invoice::DISCOUNT_PERCENT:
                if (Money::compare($value, '100.00') === 1) {
                    throw ValidationException::withMessages([
                        'discount_value' => 'A percentage discount cannot be above 100.',
                    ]);
                }

                return Money::percentOf($subtotal, $value);

            default:
                throw ValidationException::withMessages(['discount_type' => 'Choose none, fixed or percent.']);
        }
    }

    /**
     * Parse and collect money input errors without aborting other field validations.
     *
     * @param  array<string, string>  $errors
     */
    private function parseMoneyInput(mixed $value, string $field, array &$errors): ?string
    {
        $raw = trim((string) ($value ?? ''));

        if (! Money::isValidInput($raw)) {
            $errors[$field] = 'Enter a number with at most 2 decimals.';

            return null;
        }

        try {
            return Money::normalize($raw);
        } catch (InvalidArgumentException|OverflowException) {
            $errors[$field] = 'Enter a valid amount.';

            return null;
        }
    }

    private function lock(Invoice $invoice): Invoice
    {
        return Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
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

    private function text(mixed $value, int $max): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}