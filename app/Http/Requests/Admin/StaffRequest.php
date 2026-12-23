<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\ValidatesPhone;
use App\Models\User;
use App\Support\PasswordRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Owner Admin creates an Admin or Staff account. The Owner Admin role cannot be requested:
 * it is not in the allowed list, and UserAdminService refuses it as well.
 */
class StaffRequest extends FormRequest
{
    use ValidatesPhone;

    public function authorize(): bool
    {
        return $this->user()?->can('createStaff', User::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
            'username' => ['required', 'string', 'regex:/^[A-Za-z0-9_.-]{3,40}$/', Rule::unique('users', 'username')],
            'phone' => ['nullable', 'string', 'max:30', $this->phoneRule()],
            'role' => ['required', 'string', Rule::in([User::ROLE_ADMIN, User::ROLE_STAFF])],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(array_diff(User::PERMISSIONS, User::OWNER_ONLY_PERMISSIONS))],
            // Temporary password. The new user is forced to change it at first login.
            'password' => ['required', 'string', 'max:64', 'confirmed', PasswordRules::privileged()],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'An account with this email already exists.',
            'username.unique' => 'This username is already taken.',
            'username.regex' => 'Username must be 3-40 characters: letters, digits, dot, dash or underscore.',
        ];
    }
}
