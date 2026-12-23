<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PUT/PATCH). Colours and sizes may arrive as comma-separated text. */
class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Product::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['colors', 'sizes'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $merge[$field] = array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'));
            }
        }

        $merge['is_active'] = $this->boolean('is_active');
        $merge['is_made_to_order'] = $this->boolean('is_made_to_order');

        $this->merge($merge);
    }

    public function rules(): array
    {
        $product = $this->route('product');
        $ignoreId = $product instanceof Product ? $product->getKey() : null;

        return [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'sku' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('products', 'sku')->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'unit_price' => ['required', 'string', 'max:15', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'original_price' => ['nullable', 'string', 'max:15', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'badge' => ['nullable', 'string', Rule::in(Product::BADGES)],
            'colors' => ['nullable', 'array', 'max:20'],
            'colors.*' => ['string', 'max:50'],
            'sizes' => ['nullable', 'array', 'max:20'],
            'sizes.*' => ['string', 'max:20'],
            'is_active' => ['boolean'],
            'is_made_to_order' => ['boolean'],
            // Raster images only (SVG can carry scripts). The file is re-saved under a random name.
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000'],
        ];
    }

    public function messages(): array
    {
        return [
            'unit_price.regex' => 'Enter a price with at most 2 decimals.',
            'original_price.regex' => 'Enter a price with at most 2 decimals.',
            'sku.regex' => 'SKU may contain letters, digits, dot, dash and underscore only.',
            'image.max' => 'The image must be 2 MB or smaller.',
            'image.mimes' => 'Upload a JPG, PNG or WebP image.',
        ];
    }
}
