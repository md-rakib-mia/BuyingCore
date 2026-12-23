<?php

namespace App\Http\Requests;

use App\Models\Enquiry;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared by the customer portal and the admin panel. Shape checks only: the rules that matter
 * (garment types, quantities, prices) are enforced by EnquiryService for every caller.
 */
class EnquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $enquiry = $this->route('enquiry');

        return $enquiry instanceof Enquiry
            ? ($this->user()?->can('update', $enquiry) ?? false)
            : ($this->user()?->can('create', Enquiry::class) ?? false);
    }

    /** Style rows left completely blank are dropped, so spare rows on the form are not errors. */
    protected function prepareForValidation(): void
    {
        $styles = collect((array) $this->input('styles', []))
            ->filter(fn ($row) => is_array($row) && collect($row)->contains(fn ($v) => trim((string) $v) !== '' && ! in_array($v, ['t_shirt'], true)))
            ->all(); // keys kept, so an error on row 3 is shown on row 3 of the form

        $this->merge(['styles' => $styles]);
    }

    public function rules(): array
    {
        $creating = ! $this->route('enquiry');

        return [
            'customer_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:4000'],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
            'styles' => [$creating ? 'required' : 'nullable', 'array', 'max:'.\App\Services\EnquiryService::MAX_STYLES],
            'styles.*' => ['array'],
            'styles.*.name' => ['nullable', 'string', 'max:150'],
            'styles.*.garment_type' => ['nullable', 'string', 'max:20'],
            'styles.*.description' => ['nullable', 'string', 'max:2000'],
            'styles.*.fabric' => ['nullable', 'string', 'max:200'],
            'styles.*.colors' => ['nullable', 'string', 'max:200'],
            'styles.*.size_range' => ['nullable', 'string', 'max:100'],
            'styles.*.quantity' => ['nullable', 'string', 'max:12'],
            'styles.*.target_price' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return ['styles.required' => 'Add at least one style.'];
    }
}
