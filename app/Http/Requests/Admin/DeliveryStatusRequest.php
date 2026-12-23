<?php

namespace App\Http\Requests\Admin;

use App\Models\Delivery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeliveryStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $delivery = $this->route('delivery');

        return $delivery instanceof Delivery ? ($this->user()?->can('update', $delivery) ?? false) : false;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(Delivery::STATUSES)],
            'dispatch_date' => ['nullable', 'date_format:Y-m-d'],
            'expected_delivery_date' => ['nullable', 'date_format:Y-m-d'],
            'actual_delivery_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'remarks' => ['nullable', 'string', 'max:1000', 'required_if:status,'.Delivery::STATUS_DELAYED],
        ];
    }

    public function messages(): array
    {
        return ['remarks.required_if' => 'Explain why the delivery is delayed.'];
    }
}
