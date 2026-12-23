<?php

namespace App\Http\Requests\Customer;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

/** Name and phone only. Email, username and role cannot be changed from the profile page. */
class ProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'sms_opt_in' => ['nullable', 'boolean'],
            'phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, \Closure $fail) {
                if (! PhoneNumber::isValid((string) $value)) {
                    $fail('Enter a valid Bangladeshi mobile number, for example 01712345678.');
                }
            }],
        ];
    }
}
