<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\User;
use App\Services\Concerns\CleansInput;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Operating expenses (rent, transport, salary, utilities...). An entry is never edited or deleted:
 * a wrong one is voided with a reason and a corrected one is entered. Voided expenses are excluded
 * from every total. Callers must authorize first; this class contains no permission checks.
 */
class ExpenseService
{
    use CleansInput;

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function record(array $data, User $actor): Expense
    {
        $errors = [];

        $category = (string) ($data['category'] ?? '');

        if (! array_key_exists($category, Expense::CATEGORY_LABELS)) {
            $errors['category'] = 'Choose a category.';
        }

        $amount = $this->positiveAmount($data['amount'] ?? null, 'amount', $errors);

        $method = (string) ($data['method'] ?? '');

        if (! in_array($method, config('buyingcore.payment_methods'), true)) {
            $errors['method'] = 'Choose a payment method.';
        }

        $reference = $this->text($data['reference_number'] ?? null, 80);

        if ($method !== '' && $method !== 'cash' && $reference === null) {
            $errors['reference_number'] = 'Enter the reference number for non-cash payments.';
        }

        $description = $this->text($data['description'] ?? null, 255);

        if ($description === null) {
            $errors['description'] = 'Describe what the money was spent on.';
        }

        $date = $this->parseDate($data['expense_date'] ?? today()->toDateString(), 'expense_date', $errors);

        if ($date === null && ! isset($errors['expense_date'])) {
            $errors['expense_date'] = 'Enter the expense date.';
        } elseif ($date !== null && $date->gt(today())) {
            $errors['expense_date'] = 'The expense date cannot be in the future.';
        }

        $supplierId = ! empty($data['supplier_id']) ? (int) $data['supplier_id'] : null;

        if ($supplierId !== null && ! DB::table('suppliers')->where('id', $supplierId)->exists()) {
            $errors['supplier_id'] = 'That supplier does not exist.';
        }

        $orderId = ! empty($data['order_id']) ? (int) $data['order_id'] : null;

        if ($orderId !== null && ! DB::table('orders')->where('id', $orderId)->exists()) {
            $errors['order_id'] = 'That customer order does not exist.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($category, $amount, $method, $reference, $description, $date, $supplierId, $orderId, $actor) {
            $expense = new Expense([
                'expense_date' => $date->toDateString(),
                'category' => $category,
                'amount' => $amount,
                'method' => $method,
                'reference_number' => $reference,
                'description' => $description,
                'supplier_id' => $supplierId,
                'order_id' => $orderId,
            ]);
            $expense->forceFill(['recorded_by' => $actor->id])->save();

            $this->audit->log('expense.recorded', $expense, [
                'category' => $category,
                'amount' => $amount,
                'method' => $method,
            ], $actor);

            return $expense;
        });
    }

    /** @throws ValidationException */
    public function void(Expense $expense, mixed $reason, User $actor): Expense
    {
        $why = $this->text($reason, 255);

        if ($why === null) {
            throw ValidationException::withMessages(['reason' => 'Enter a reason for voiding this expense.']);
        }

        return DB::transaction(function () use ($expense, $why, $actor) {
            $expense = Expense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();

            if ($expense->isVoided()) {
                throw ValidationException::withMessages(['expense' => 'This expense is already voided.']);
            }

            $expense->forceFill([
                'voided_at' => now(),
                'void_reason' => $why,
                'voided_by' => $actor->id,
            ])->save();

            $this->audit->log('expense.voided', $expense, ['category' => $expense->category, 'amount' => (string) $expense->amount, 'reason' => $why], $actor);

            return $expense;
        });
    }
}
