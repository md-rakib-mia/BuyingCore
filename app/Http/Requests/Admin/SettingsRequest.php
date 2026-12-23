<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Business settings. Owner Admin only (the manage-settings gate maps to the owner-only "settings" permission). */
class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-settings') ?? false;
    }

    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:120'],
            'company_address' => ['nullable', 'string', 'max:500'],
            'company_phone' => ['nullable', 'string', 'max:30'],
            'company_email' => ['nullable', 'email:rfc', 'max:255'],
            'invoice_footer' => ['nullable', 'string', 'max:500'],
            'default_moq' => ['required', 'integer', 'min:1', 'max:1000000'],
            'invoice_due_days' => ['required', 'integer', 'min:0', 'max:365'],
            'two_factor_required' => ['sometimes', 'boolean'],
        ];
    }
}
