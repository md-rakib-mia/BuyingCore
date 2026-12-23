<?php

namespace App\Http\Requests\Admin;

use App\Models\QcInspection;
use Illuminate\Foundation\Http\FormRequest;

class AqlInspectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', QcInspection::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'order' => ['required', 'integer', 'min:1'],
            'order_item_id' => ['nullable', 'integer'],
            'inspection_type' => ['required', 'string', 'max:20'],
            'inspected_on' => ['required', 'date_format:Y-m-d'],
            'lot_size' => ['required', 'string', 'max:10'],
            'aql_major' => ['required', 'string', 'max:4'],
            'aql_minor' => ['required', 'string', 'max:4'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'defects' => ['nullable', 'array', 'max:60'],
            'defects.*' => ['nullable', 'array'],
            'defects.*.severity' => ['nullable', 'string', 'max:10'],
            'defects.*.description' => ['nullable', 'string', 'max:120'],
            'defects.*.quantity' => ['nullable', 'string', 'max:10'],
        ];
    }
}
