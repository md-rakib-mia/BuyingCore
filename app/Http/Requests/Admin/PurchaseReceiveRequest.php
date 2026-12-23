<?php

namespace App\Http\Requests\Admin;

use App\Models\PurchaseOrder;
use Illuminate\Foundation\Http\FormRequest;

class PurchaseReceiveRequest extends FormRequest
{
    public function authorize(): bool
    {
        $po = $this->route('purchaseOrder');

        return $po instanceof PurchaseOrder ? ($this->user()?->can('receive', $po) ?? false) : false;
    }

    public function rules(): array
    {
        return [
            'received_on' => ['required', 'date_format:Y-m-d'],
            'quantities' => ['required', 'array', 'max:100'],
            'quantities.*' => ['nullable', 'string', 'max:12'],
        ];
    }
}
