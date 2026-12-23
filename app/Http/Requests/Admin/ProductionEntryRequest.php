<?php

namespace App\Http\Requests\Admin;

use App\Models\ProductionEntry;
use App\Services\OrderService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductionEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ProductionEntry::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'order_item_id' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:500'],
            'produced_quantity' => ['required', 'integer', 'min:0', 'max:'.OrderService::MAX_QUANTITY],
            'status' => ['required', 'string', Rule::in(ProductionEntry::STATUSES)],
            'started_at' => ['nullable', 'date'],
            'finished_at' => ['nullable', 'date'],
            'assigned_to' => ['nullable', 'integer', 'min:1'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
