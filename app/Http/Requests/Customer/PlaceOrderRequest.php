<?php

namespace App\Http\Requests\Customer;

use App\Models\Order;
use App\Models\Setting;
use App\Services\OrderService;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shape validation for a bulk order. The MOQ check here and the one in OrderService use the same
 * message and the same setting, so the rule holds even if the JavaScript is bypassed. OrderService
 * remains the authority (stock, active products, colours, sizes).
 */
class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Order::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:120'],
            'delivery_address' => ['required', 'string', 'max:1000'],
            'contact_number' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, \Closure $fail) {
                if (! PhoneNumber::isValid((string) $value)) {
                    $fail('Enter a valid Bangladeshi mobile number, for example 01712345678.');
                }
            }],
            'requested_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],

            'items' => ['required', 'array', 'min:1', 'max:'.OrderService::MAX_LINES],
            'items.*' => ['array'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_scalar($value) || filter_var($value, FILTER_VALIDATE_INT) === false) {
                    $fail('Quantity must be a whole number.');

                    return;
                }

                $quantity = (int) $value;

                if ($quantity > OrderService::MAX_QUANTITY) {
                    $fail('Quantity must be at most '.number_format(OrderService::MAX_QUANTITY).'.');
                } elseif ($quantity < Setting::moq()) {
                    $fail(OrderService::moqMessage());
                }
            }],
            'items.*.variant' => ['nullable', 'string', 'max:100'],
            'items.*.color' => ['nullable', 'string', 'max:50'],
            'items.*.sizes' => ['nullable', 'array', 'max:20'],
            'items.*.sizes.*' => ['nullable', 'integer', 'min:0', 'max:'.OrderService::MAX_QUANTITY],
            'items.*.specifications' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one product to your order.',
            'items.min' => 'Add at least one product to your order.',
            'requested_date.after_or_equal' => 'Choose today or a future date.',
            'requested_date.date_format' => 'Enter a valid date.',
        ];
    }

    public function attributes(): array
    {
        return [
            'items.*.quantity' => 'quantity',
            'items.*.product_id' => 'product',
        ];
    }
}
