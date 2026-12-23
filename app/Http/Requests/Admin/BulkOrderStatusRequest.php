<?php

namespace App\Http\Requests\Admin;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Order::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'order_ids' => ['required', 'array', 'min:1', 'max:100'],
            'order_ids.*' => ['integer', 'min:1', 'distinct'],
            'status' => ['required', 'string', Rule::in(Order::STATUSES)],
            'reason' => ['nullable', 'required_if:status,'.Order::STATUS_CANCELLED, 'string', 'min:3', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'order_ids.required' => 'Select at least one order.',
            'order_ids.max' => 'You can update at most 100 orders at once.',
            'reason.required_if' => 'Enter a reason for cancelling the orders.',
        ];
    }
}
