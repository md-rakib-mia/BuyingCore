<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\ValidatesPhone;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;

/** Order header edit. Lines are not editable (see OrderService::updateDetails). */
class UpdateOrderRequest extends FormRequest
{
    use ValidatesPhone;

    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order ? ($this->user()?->can('update', $order) ?? false) : false;
    }

    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:120'],
            'delivery_address' => ['required', 'string', 'max:1000'],
            'contact_number' => ['required', 'string', 'max:30', $this->phoneRule()],
            'requested_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
