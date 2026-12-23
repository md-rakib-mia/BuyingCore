{{--
    One product line of the bulk order form (public/js/order-form.js).
    Used for <template id="line-template"> ($index = '__INDEX__', $line = []) and to re-render old() lines.
    Expects: $index (string|int), $products (Collection<Product>), $line (array), $selectedId (int|null, template/first line only).
--}}
@php
    $text = fn (string $key): string => is_scalar($line[$key] ?? null) ? (string) $line[$key] : '';
    $productId = $text('product_id') !== '' ? $text('product_id') : (string) ($selectedId ?? '');
    $lineProduct = $productId !== '' ? $products->firstWhere('id', (int) $productId) : null;
    $lineSizes = $lineProduct ? array_map('strval', $lineProduct->sizes ?? []) : [];
    $sizeValues = is_array($line['sizes'] ?? null) ? $line['sizes'] : [];
    $err = fn (string $field): ?string => $errors->first("items.{$index}.{$field}") ?: null;
@endphp
<div class="bc-line mb-3" data-index="{{ $index }}">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <strong>Product</strong>
        <button type="button" class="btn btn-outline-danger btn-sm" data-remove-line>Remove</button>
    </div>

    <div class="row g-3">
        <div class="col-12 col-md-6">
            <label for="line-{{ $index }}-product" class="form-label required">Product</label>
            <select id="line-{{ $index }}-product" name="items[{{ $index }}][product_id]" data-field="product"
                    class="form-select {{ $err('product_id') ? 'is-invalid' : '' }}" required>
                <option value="">Choose a product</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}"
                            data-price="{{ $product->unit_price }}"
                            data-colors="{{ json_encode(array_values($product->colors ?? [])) }}"
                            data-sizes="{{ json_encode(array_map('strval', array_values($product->sizes ?? []))) }}"
                            data-stock="{{ $product->availableStock() }}"
                            data-made="{{ $product->is_made_to_order ? '1' : '0' }}"
                            @selected($productId === (string) $product->id)>
                        {{ $product->name }} ({{ $product->sku }}) - @money($product->unit_price)
                    </option>
                @endforeach
            </select>
            @if ($err('product_id'))<div class="invalid-feedback d-block">{{ $err('product_id') }}</div>@endif
            <div class="form-text" data-field="hint"></div>
        </div>

        <div class="col-6 col-md-3">
            <label for="line-{{ $index }}-color" class="form-label">Colour</label>
            <select id="line-{{ $index }}-color" name="items[{{ $index }}][color]" data-field="color"
                    data-selected="{{ $text('color') }}"
                    class="form-select {{ $err('color') ? 'is-invalid' : '' }}">
                <option value="">Choose colour</option>
            </select>
            @if ($err('color'))<div class="invalid-feedback d-block">{{ $err('color') }}</div>@endif
        </div>

        <div class="col-6 col-md-3">
            <label for="line-{{ $index }}-quantity" class="form-label required">Quantity</label>
            <input id="line-{{ $index }}-quantity" type="number" min="1" step="1" inputmode="numeric"
                   name="items[{{ $index }}][quantity]" value="{{ $text('quantity') }}" data-field="quantity"
                   class="form-control {{ $err('quantity') ? 'is-invalid' : '' }}" required>
            @if ($err('quantity'))<div class="invalid-feedback d-block">{{ $err('quantity') }}</div>@endif
        </div>

        <div class="col-12 col-md-6">
            <label for="line-{{ $index }}-variant" class="form-label">Variant (optional)</label>
            <input id="line-{{ $index }}-variant" type="text" maxlength="100"
                   name="items[{{ $index }}][variant]" value="{{ $text('variant') }}"
                   class="form-control {{ $err('variant') ? 'is-invalid' : '' }}">
            @if ($err('variant'))<div class="invalid-feedback d-block">{{ $err('variant') }}</div>@endif
        </div>

        <div class="col-12 col-md-6">
            <label for="line-{{ $index }}-specifications" class="form-label">Specifications (optional)</label>
            <textarea id="line-{{ $index }}-specifications" rows="1" maxlength="2000"
                      name="items[{{ $index }}][specifications]"
                      class="form-control {{ $err('specifications') ? 'is-invalid' : '' }}">{{ $text('specifications') }}</textarea>
            @if ($err('specifications'))<div class="invalid-feedback d-block">{{ $err('specifications') }}</div>@endif
        </div>

        <div class="col-12 {{ $lineSizes === [] ? 'd-none' : '' }}" data-sizes-wrap>
            <div class="form-label mb-1">Size breakdown (optional, must add up to the quantity)</div>
            <div class="row g-2" data-field="sizes">
                @foreach ($lineSizes as $size)
                    <div class="col-4 col-md-2">
                        <label class="form-label small mb-0">{{ $size }}</label>
                        <input type="number" min="0" step="1" class="form-control form-control-sm"
                               name="items[{{ $index }}][sizes][{{ $size }}]" data-size="{{ $size }}"
                               value="{{ is_scalar($sizeValues[$size] ?? null) ? $sizeValues[$size] : '' }}">
                    </div>
                @endforeach
            </div>
            @if ($err('sizes'))<div class="invalid-feedback d-block">{{ $err('sizes') }}</div>@endif
        </div>
    </div>

    <div class="text-end mt-3 small text-muted">Line total: <strong data-field="line-total">BDT 0.00</strong></div>
</div>
