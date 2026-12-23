<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FollowUpTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-follow-ups') ?? false;
    }

    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', Rule::exists('orders', 'id')],
            'title' => ['required', 'string', 'max:150'],
            'details' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'assigned_to' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'string', Rule::in(['open', 'done'])],
        ];
    }
}
