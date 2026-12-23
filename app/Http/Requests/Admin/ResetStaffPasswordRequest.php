<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Support\PasswordRules;
use Illuminate\Foundation\Http\FormRequest;

class ResetStaffPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('user');

        return $target instanceof User ? ($this->user()?->can('manageStaff', $target) ?? false) : false;
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'max:64', 'confirmed', PasswordRules::privileged()],
        ];
    }
}
