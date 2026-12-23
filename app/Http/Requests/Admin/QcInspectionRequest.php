<?php

namespace App\Http\Requests\Admin;

use App\Models\QcInspection;
use Illuminate\Foundation\Http\FormRequest;

class QcInspectionRequest extends FormRequest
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
            'sample_size' => ['required', 'string', 'max:10'],
            'critical_defects' => ['nullable', 'string', 'max:10'],
            'major_defects' => ['nullable', 'string', 'max:10'],
            'minor_defects' => ['nullable', 'string', 'max:10'],
            'result' => ['required', 'string', 'max:10'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
