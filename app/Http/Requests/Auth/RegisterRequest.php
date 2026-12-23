<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\ValidatesPhone;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Public customer registration (domestic & international buyers).
 * Only whitelisted fields are accepted; role is never read from user input.
 */
class RegisterRequest extends FormRequest
{
    use ValidatesPhone;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->mergePhoneWithCountryCode();

        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }

        if (is_string($this->input('username'))) {
            $this->merge(['username' => trim($this->input('username'))]);
        }

        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
            'username' => ['required', 'string', 'regex:/^[A-Za-z0-9_.-]{3,40}$/', Rule::unique('users', 'username')],
            'country_code' => ['nullable', 'string', 'max:8'],
            'phone' => ['required', 'string', 'max:30', $this->phoneRule()],
            'password' => ['required', 'string', 'max:64', 'confirmed', Password::defaults()],
            'terms' => ['accepted'],
        ];
    }

    /**
     * Return the validated phone number normalised to E.164.
     */
    public function normalizedPhone(): string
    {
        return (string) PhoneNumber::normalize((string) $this->validated('phone'));
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'This email address cannot be used. If you already have an account, please log in or reset your password.',
            'username.unique' => 'This username is already taken.',
            'username.regex' => 'Username must be 3-40 characters: letters, digits, dot, dash or underscore.',
            'terms.accepted' => 'You must accept the terms to create an account.',
        ];
    }
}