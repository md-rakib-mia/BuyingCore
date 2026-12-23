<?php

namespace App\Http\Requests\Admin;

use App\Models\PurchaseOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PurchasePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $po = $this->route('purchaseOrder');

        return $po instanceof PurchaseOrder ? ($this->user()?->can('pay', $po) ?? false) : false;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', 'max:20', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'method' => ['required', 'string', Rule::in(config('buyingcore.payment_methods'))],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'payment_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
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
