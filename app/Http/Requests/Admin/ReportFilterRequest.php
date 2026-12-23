<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/** Date-range filter for reports and exports. The range is capped so one export cannot exhaust memory. */
class ReportFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-reports') ?? false;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', 'string', 'max:30'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'format' => ['nullable', 'in:html,csv,pdf'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || ! $this->filled('from') || ! $this->filled('to')) {
                    return;
                }

                $days = (int) Carbon::parse($this->input('from'))->diffInDays(Carbon::parse($this->input('to')));
                $max = (int) config('buyingcore.reports.max_export_range_days');

                if ($days > $max) {
                    $validator->errors()->add('to', "Choose a range of at most {$max} days.");
                }
            },
        ];
    }
}
