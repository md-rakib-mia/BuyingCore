<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\ValidatesPhone;
use App\Models\Delivery;
use App\Services\OrderService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST, with item quantities) and update (PUT/PATCH, header fields only). */
class DeliveryRequest extends FormRequest
{
    use ValidatesPhone;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Delivery::class) ?? false;
    }

    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'items' => [$creating ? 'required' : 'prohibited', 'array', 'min:1', 'max:100'],
            'items.*.order_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.OrderService::MAX_QUANTITY],

            'courier' => ['required', 'string', Rule::in(config('buyingcore.courier_options'))],
            'tracking_code' => ['nullable', 'string', 'regex:/^[A-Za-z0-9._\/-]{3,60}$/'],
            'dispatch_date' => ['nullable', 'date_format:Y-m-d'],
            'expected_delivery_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:dispatch_date'],
            'delivery_address' => ['required', 'string', 'max:1000'],
            'contact_number' => ['required', 'string', 'max:30', $this->phoneRule()],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'tracking_code.regex' => 'Tracking code must be 3-60 letters, digits or . _ / -',
            'latitude.required_with' => 'Enter both latitude and longitude, or leave both empty.',
            'longitude.required_with' => 'Enter both latitude and longitude, or leave both empty.',
        ];
    }
}
