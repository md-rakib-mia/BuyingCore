<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Reason is mandatory for every cancellation, by an admin or by the customer. */
class CancelOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null; // Which policy ability applies (cancel / cancelOwn) is decided in the controller.
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:500']];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Please tell us why the order is being cancelled.'];
    }
}
