<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\PurchasePayment;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * A simple accounts summary. This is management bookkeeping, NOT a general ledger or tax return:
 * no double entry, no VAT/AIT, no depreciation, no bank reconciliation.
 *
 * Period figures (cash basis): money in = customer payments dated in the period; money out =
 * supplier payments + non-void expenses dated in the period; net cash = in - out.
 * Period figures (accrual view): invoiced = issued invoices with an issue date in the period;
 * costs = POs placed in the period (not cancelled/draft) + non-void expenses in the period.
 * Position figures (as of now, not period-bound): receivable = issued invoices not fully paid;
 * payable = placed POs not fully paid.
 *
 * Date columns are compared with whereDate (same as the reports), which is also correct when a driver stores
 * dates with a time part.
 *
 * Sums are done in PHP with Money::add so they are exact (SQL SUM can return floats on some drivers).
 */
class AccountsService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(CarbonInterface $from, CarbonInterface $to): array
    {
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        $collections = $this->sum(Payment::query()->whereDate('payment_date', '>=', $fromDate)->whereDate('payment_date', '<=', $toDate)->pluck('amount'));
        $supplierPaid = $this->sum(PurchasePayment::query()->whereDate('payment_date', '>=', $fromDate)->whereDate('payment_date', '<=', $toDate)->pluck('amount'));

        $expenses = Expense::query()->active()->whereDate('expense_date', '>=', $fromDate)->whereDate('expense_date', '<=', $toDate)->get(['category', 'amount']);
        $expenseTotal = $this->sum($expenses->pluck('amount'));

        $byCategory = [];
        foreach (Expense::CATEGORY_LABELS as $key => $label) {
            $byCategory[$key] = [
                'label' => $label,
                'total' => $this->sum($expenses->where('category', $key)->pluck('amount')),
            ];
        }

        $moneyOut = Money::add($supplierPaid, $expenseTotal);

        $invoiced = $this->sum(Invoice::query()
            ->where('status', Invoice::STATUS_ISSUED)
            ->whereDate('issue_date', '>=', $fromDate)->whereDate('issue_date', '<=', $toDate)
            ->pluck('total'));

        $purchased = $this->sum(PurchaseOrder::query()
            ->whereIn('status', [PurchaseOrder::STATUS_ORDERED, PurchaseOrder::STATUS_PARTIAL, PurchaseOrder::STATUS_RECEIVED])
            ->whereDate('order_date', '>=', $fromDate)->whereDate('order_date', '<=', $toDate)
            ->pluck('total'));

        $costs = Money::add($purchased, $expenseTotal);

        return [
            'from' => $fromDate,
            'to' => $toDate,
            'money_in' => $collections,
            'supplier_paid' => $supplierPaid,
            'expenses' => $expenseTotal,
            'money_out' => $moneyOut,
            'net_cash' => Money::sub($collections, $moneyOut),
            'expenses_by_category' => $byCategory,
            'invoiced' => $invoiced,
            'purchased' => $purchased,
            'costs' => $costs,
            'accrual_result' => Money::sub($invoiced, $costs),
            'receivable' => $this->receivable(),
            'payable' => $this->payable(),
        ];
    }

    /** Issued invoices not yet fully paid: sum of (total - amount_paid). */
    public function receivable(): string
    {
        return $this->outstanding(Invoice::query()->where('status', Invoice::STATUS_ISSUED)->get(['total', 'amount_paid']));
    }

    /** Placed purchase orders not yet fully paid. */
    public function payable(): string
    {
        return $this->outstanding(PurchaseOrder::query()
            ->whereIn('status', [PurchaseOrder::STATUS_ORDERED, PurchaseOrder::STATUS_PARTIAL, PurchaseOrder::STATUS_RECEIVED])
            ->get(['total', 'amount_paid']));
    }

    /** @param  Collection<int, mixed>  $rows */
    private function outstanding(Collection $rows): string
    {
        return $rows->reduce(
            fn (string $carry, $row) => Money::add($carry, Money::sub((string) $row->total, (string) $row->amount_paid)),
            '0.00'
        );
    }

    /** @param  Collection<int, mixed>  $amounts */
    private function sum(Collection $amounts): string
    {
        return $amounts->reduce(fn (string $carry, $amount) => Money::add($carry, (string) $amount), '0.00');
    }
}
