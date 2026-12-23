<?php

namespace App\Http\Requests\Admin;

use App\Models\Enquiry;
use App\Models\Quotation;
use Illuminate\Foundation\Http\FormRequest;

/** Shape checks only; QuotationService validates styles, quantities and prices. */
class QuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quotation = $this->route('quotation');
        $enquiry = $this->route('enquiry');

        if ($quotation instanceof Quotation) {
            return $this->user()?->can('update', $quotation) ?? false;
        }

        return $enquiry instanceof Enquiry ? ($this->user()?->can('manage', $enquiry) ?? false) : false;
    }

    public function rules(): array
    {
        return [
            'valid_until' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:'.\App\Services\EnquiryService::MAX_STYLES],
            'items.*' => ['array'],
            'items.*.style_id' => ['required', 'integer'],
            'items.*.quantity' => ['nullable', 'string', 'max:12'],
            'items.*.unit_price' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** A line without "include" ticked is dropped. */
    protected function prepareForValidation(): void
    {
        $items = collect((array) $this->input('items', []))
            ->filter(fn ($row) => is_array($row) && ! empty($row['include']))
            ->map(fn ($row) => collect($row)->except('include')->all())
            ->values()
            ->all();

        $this->merge(['items' => $items]);
    }
}
