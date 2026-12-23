<?php

namespace App\Http\Requests\Admin;

use App\Models\Expense;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Expense::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'expense_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'category' => ['required', 'string', Rule::in(array_keys(Expense::CATEGORY_LABELS))],
            'amount' => ['required', 'string', 'max:20', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'method' => ['required', 'string', Rule::in(config('buyingcore.payment_methods'))],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'description' => ['required', 'string', 'max:255'],
            'supplier_id' => ['nullable', 'integer'],
            'order_id' => ['nullable', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.regex' => 'Enter an amount above zero with at most 2 decimals.',
            'expense_date.before_or_equal' => 'The expense date cannot be in the future.',
        ];
    }
}
