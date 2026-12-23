<?php

namespace App\Http\Requests\Admin;

use App\Models\Enquiry;
use App\Models\Style;
use Illuminate\Foundation\Http\FormRequest;

class StyleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $style = $this->route('style');
        $enquiry = $this->route('enquiry');

        if ($style instanceof Style) {
            $parent = Enquiry::query()->find($style->enquiry_id);

            return $parent !== null && ($this->user()?->can('update', $parent) ?? false);
        }

        return $enquiry instanceof Enquiry ? ($this->user()?->can('update', $enquiry) ?? false) : false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'garment_type' => ['required', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:2000'],
            'fabric' => ['nullable', 'string', 'max:200'],
            'colors' => ['nullable', 'string', 'max:200'],
            'size_range' => ['nullable', 'string', 'max:100'],
            'quantity' => ['required', 'string', 'max:12'],
            'target_price' => ['nullable', 'string', 'max:20'],
        ];
    }
}
