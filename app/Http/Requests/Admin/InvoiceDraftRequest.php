<?php

namespace App\Http\Requests\Admin;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and edit (PUT/PATCH) a draft invoice. Totals are always computed server-side. */
class InvoiceDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Invoice::class) ?? false;
    }

    public function rules(): array
    {
        return [
            // Only meaningful when creating: which delivered lines to bill. Empty = all eligible.
            'delivery_item_ids' => ['nullable', 'array', 'max:200'],
            'delivery_item_ids.*' => ['integer', 'min:1', 'distinct'],

            'billing_address' => ['nullable', 'string', 'max:1000'],
            'discount_type' => ['nullable', 'string', Rule::in([Invoice::DISCOUNT_NONE, Invoice::DISCOUNT_FIXED, Invoice::DISCOUNT_PERCENT])],
            'discount_value' => ['nullable', 'string', 'max:20', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'checked_by' => ['nullable', 'integer', 'min:1'],
            'authorized_by' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return ['discount_value.regex' => 'Enter a number with at most 2 decimals.'];
    }
}
