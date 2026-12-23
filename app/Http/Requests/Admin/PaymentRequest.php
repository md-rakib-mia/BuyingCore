<?php

namespace App\Http\Requests\Admin;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('invoice');

        return $invoice instanceof Invoice ? ($this->user()?->can('recordPayment', $invoice) ?? false) : false;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', 'max:20', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'method' => ['required', 'string', Rule::in(config('buyingcore.payment_methods'))],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'payment_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.regex' => 'Enter an amount above zero with at most 2 decimals.',
            'payment_date.before_or_equal' => 'The payment date cannot be in the future.',
        ];
    }
}
