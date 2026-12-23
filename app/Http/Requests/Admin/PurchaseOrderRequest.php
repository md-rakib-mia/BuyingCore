<?php

namespace App\Http\Requests\Admin;

use App\Models\PurchaseOrder;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shape checks only. Business rules (active supplier, positive amounts, totals) are enforced
 * by PurchaseService so they apply to every caller, not just this form.
 */
class PurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $po = $this->route('purchaseOrder');

        return $po instanceof PurchaseOrder
            ? ($this->user()?->can('update', $po) ?? false)
            : ($this->user()?->can('create', PurchaseOrder::class) ?? false);
    }

    /** Rows the user left completely blank are dropped, so an extra empty line is not an error. */
    protected function prepareForValidation(): void
    {
        $items = collect((array) $this->input('items', []))
            ->filter(fn ($row) => is_array($row) && collect($row)->contains(fn ($v) => trim((string) $v) !== '' && $v !== 'pcs'))
            ->values()
            ->all();

        $this->merge(['items' => $items]);
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer'],
            'order_id' => ['nullable', 'integer'],
            'order_date' => ['required', 'date_format:Y-m-d'],
            'expected_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:'.\App\Services\PurchaseService::MAX_ITEMS],
            'items.*' => ['array'],
            'items.*.description' => ['nullable', 'string', 'max:200'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.quantity' => ['nullable', 'string', 'max:12'],
            'items.*.unit_cost' => ['nullable', 'string', 'max:20'],
        ];
    }
}
