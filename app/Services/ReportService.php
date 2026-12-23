<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductionEntry;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Report definitions. Each report is: title, column headings, and a lazy row generator that reads in
 * batches of 500 so a large CSV export never loads everything into memory. Access is checked by the
 * "reports" permission at the controller; exports contain no phone numbers or addresses.
 */
class ReportService
{
    public const TYPES = [
        'orders' => 'Orders',
        'production' => 'Production',
        'deliveries' => 'Deliveries',
        'invoices' => 'Invoices',
        'payments' => 'Payments',
        'customers' => 'Customers',
        'sales' => 'Monthly sales summary',
    ];

    /** Rows shown in an HTML/PDF report; CSV has no cap. */
    public const DISPLAY_LIMIT = 2000;

    private const BATCH = 500;

    /**
     * @param  array{from?: ?string, to?: ?string, status?: ?string, customer_id?: ?int|string}  $filters
     * @return array{title: string, columns: array<int, string>, rows: \Generator<int, array<int, string|int|null>>}
     */
    public function build(string $type, array $filters): array
    {
        return match ($type) {
            'orders' => $this->orders($filters),
            'production' => $this->production($filters),
            'deliveries' => $this->deliveries($filters),
            'invoices' => $this->invoices($filters),
            'payments' => $this->payments($filters),
            'customers' => $this->customers($filters),
            'sales' => $this->sales($filters),
            default => throw new \InvalidArgumentException('Unknown report type.'),
        };
    }

    /** Human-readable filter summary for report headers. @return array<string, string> */
    public function describeFilters(array $filters): array
    {
        $out = [];

        if (! empty($filters['from']) || ! empty($filters['to'])) {
            $out['Period'] = ($filters['from'] ?? 'start').' to '.($filters['to'] ?? 'today');
        }

        if (! empty($filters['status'])) {
            $out['Status'] = (string) $filters['status'];
        }

        return $out;
    }

    // ----- Definitions -----

    private function orders(array $f): array
    {
        $query = Order::query()->with('items')
            ->when($f['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s))
            ->when($f['customer_id'] ?? null, fn (Builder $q, $id) => $q->where('customer_id', (int) $id));
        $this->between($query, 'placed_at', $f);

        return $this->report('Orders', ['Order #', 'Placed', 'Customer', 'Status', 'Quantity', 'Amount (BDT)'], $query, fn (Order $o) => [
            $o->order_number, $o->placed_at?->format('Y-m-d'), $o->customer_name, $o->statusLabel(), $o->totalQuantity(), $o->totalAmount(),
        ]);
    }

    private function production(array $f): array
    {
        $query = ProductionEntry::query()->with(['order:id,order_number', 'orderItem:id,product_name,quantity', 'assignee:id,name'])
            ->when($f['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s));
        $this->between($query, 'created_at', $f);

        return $this->report('Production', ['Order #', 'Item', 'Status', 'Produced', 'Ordered', 'Assigned to', 'Started', 'Finished'], $query, fn (ProductionEntry $e) => [
            $e->order?->order_number, $e->orderItem?->product_name, $e->status, $e->produced_quantity, $e->orderItem?->quantity,
            $e->assignee?->name, $e->started_at?->format('Y-m-d H:i'), $e->finished_at?->format('Y-m-d H:i'),
        ]);
    }

    private function deliveries(array $f): array
    {
        $query = Delivery::query()->with('order:id,order_number')
            ->when($f['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s));
        $this->between($query, 'created_at', $f);

        return $this->report('Deliveries', ['Challan #', 'Order #', 'Courier', 'Tracking code', 'Status', 'Quantity', 'Dispatched', 'Expected', 'Delivered'], $query, fn (Delivery $d) => [
            $d->challan_number, $d->order?->order_number, $d->courier, $d->tracking_code, $d->status, $d->delivery_quantity,
            $d->dispatch_date?->format('Y-m-d'), $d->expected_delivery_date?->format('Y-m-d'), $d->actual_delivery_date?->format('Y-m-d'),
        ]);
    }

    private function invoices(array $f): array
    {
        $query = Invoice::query()->with(['order:id,order_number', 'customer:id,name'])
            ->when($f['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s))
            ->when($f['customer_id'] ?? null, fn (Builder $q, $id) => $q->where('customer_id', (int) $id));
        $this->between($query, 'issue_date', $f);

        return $this->report('Invoices', ['Invoice #', 'Order #', 'Customer', 'Issued', 'Due', 'Status', 'Payment', 'Total (BDT)', 'Paid (BDT)', 'Balance (BDT)'], $query, fn (Invoice $i) => [
            $i->invoice_number, $i->order?->order_number, $i->customer?->name, $i->issue_date?->format('Y-m-d'), $i->due_date?->format('Y-m-d'),
            $i->status, $i->payment_status, $i->total, $i->amount_paid, $i->isCancelled() ? '0.00' : $i->balance(),
        ]);
    }

    private function payments(array $f): array
    {
        $query = Payment::query()->with(['invoice:id,invoice_number', 'recorder:id,name']);
        $this->between($query, 'payment_date', $f);

        return $this->report('Payments', ['Date', 'Invoice #', 'Method', 'Reference', 'Amount (BDT)', 'Recorded by'], $query, fn (Payment $p) => [
            $p->payment_date?->format('Y-m-d'), $p->invoice?->invoice_number, $p->method, $p->reference_number, $p->amount, $p->recorder?->name,
        ]);
    }

    private function customers(array $f): array
    {
        $query = User::query()->customers()->withCount('orders')->withMax('orders', 'placed_at');
        $this->between($query, 'created_at', $f);

        return $this->report('Customers', ['Name', 'Email', 'Registered', 'Verified', 'Active', 'Orders', 'Last order'], $query, fn (User $u) => [
            $u->name, $u->email, $u->created_at?->format('Y-m-d'), $u->email_verified_at ? 'yes' : 'no', $u->is_active ? 'yes' : 'no',
            $u->orders_count, $u->orders_max_placed_at ? Carbon::parse($u->orders_max_placed_at)->format('Y-m-d') : null,
        ]);
    }

    /** Invoiced vs received per calendar month, summed with exact integer-paisa arithmetic. */
    private function sales(array $f): array
    {
        $months = [];

        $invoices = Invoice::query()->where('status', Invoice::STATUS_ISSUED);
        $this->between($invoices, 'issue_date', $f);

        foreach ($this->batches($invoices) as $invoice) {
            $key = $invoice->issue_date?->format('Y-m') ?? 'unknown';
            $months[$key] ??= ['invoices' => 0, 'invoiced' => '0.00', 'received' => '0.00'];
            $months[$key]['invoices']++;
            $months[$key]['invoiced'] = Money::add($months[$key]['invoiced'], $invoice->total);
        }

        $payments = Payment::query();
        $this->between($payments, 'payment_date', $f);

        foreach ($this->batches($payments) as $payment) {
            $key = $payment->payment_date?->format('Y-m') ?? 'unknown';
            $months[$key] ??= ['invoices' => 0, 'invoiced' => '0.00', 'received' => '0.00'];
            $months[$key]['received'] = Money::add($months[$key]['received'], $payment->amount);
        }

        ksort($months);

        $rows = (function () use ($months) {
            foreach ($months as $month => $m) {
                yield [$month, $m['invoices'], $m['invoiced'], $m['received']];
            }
        })();

        return ['title' => 'Monthly sales summary', 'columns' => ['Month', 'Invoices issued', 'Invoiced (BDT)', 'Payments received (BDT)'], 'rows' => $rows];
    }

    // ----- Helpers -----

    /**
     * @param  array<int, string>  $columns
     * @return array{title: string, columns: array<int, string>, rows: \Generator}
     */
    private function report(string $title, array $columns, Builder $query, callable $map): array
    {
        $rows = (function () use ($query, $map) {
            foreach ($this->batches($query) as $model) {
                yield $map($model);
            }
        })();

        return ['title' => $title, 'columns' => $columns, 'rows' => $rows];
    }

    /** Reads a query in id order, 500 rows at a time (keeps relations eager-loaded, uses constant memory). */
    private function batches(Builder $query): \Generator
    {
        $table = $query->getModel()->getTable();
        $lastId = 0;

        do {
            $batch = (clone $query)->where("{$table}.id", '>', $lastId)->orderBy("{$table}.id")->limit(self::BATCH)->get();

            foreach ($batch as $model) {
                yield $model;
            }

            $lastId = $batch->last()?->getKey();
        } while ($batch->count() === self::BATCH);
    }

    /** @param  array<string, mixed>  $f */
    private function between(Builder $query, string $column, array $f): void
    {
        if (! empty($f['from'])) {
            $query->whereDate($column, '>=', $f['from']);
        }

        if (! empty($f['to'])) {
            $query->whereDate($column, '<=', $f['to']);
        }
    }
}
