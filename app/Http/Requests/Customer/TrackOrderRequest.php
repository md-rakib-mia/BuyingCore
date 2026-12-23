<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

/** Public tracking lookup by tracking code or order number. Input is whitelisted to safe characters. An empty code just shows the form. */
class TrackOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => trim($this->input('code'))]);
        }
    }

    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'min:3', 'max:60', 'regex:/^[A-Za-z0-9._\/-]+$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'A tracking code or order number contains only letters, digits and . _ / -',
        ];
    }
}
