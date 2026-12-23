@extends('layouts.admin')

@php
    $editing = $product->exists;
    $oldInput = session()->hasOldInput('sku');
    $isActive = $oldInput ? (bool) old('is_active') : (bool) $product->is_active;
    $isMadeToOrder = $oldInput ? (bool) old('is_made_to_order') : (bool) $product->is_made_to_order;
    $colorsText = implode(', ', (array) ($product->colors ?? []));
    $sizesText = implode(', ', (array) ($product->sizes ?? []));
@endphp

@section('title', $editing ? 'Edit '.$product->name : 'New product')
@section('heading', $editing ? 'Edit product' : 'New product')

@section('content')
    <div class="mb-3">
        <a href="{{ route('admin.products.index') }}" class="btn btn-sm btn-outline-secondary">Back to products</a>
    </div>

    <form method="POST" action="{{ $editing ? route('admin.products.update', $product) : route('admin.products.store') }}" enctype="multipart/form-data">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="row g-3 mb-3">
            <div class="col-lg-8">
                <div class="bc-card h-100">
                    <div class="card-header-bc">Product details</div>
                    <div class="p-3">
                        <div class="row">
                            <div class="col-md-8">
                                <x-field name="name" label="Name" :value="$product->name" :required="true" maxlength="150" />
                            </div>
                            <div class="col-md-4">
                                <x-field name="sku" label="SKU" :value="$product->sku" :required="true" maxlength="50" help="Letters, digits, dot, dash and underscore." />
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="f-category_id" class="form-label required">Category</label>
                            <select id="f-category_id" name="category_id" required class="form-select @error('category_id') is-invalid @enderror">
                                <option value="">Choose a category</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected((string) old('category_id', $product->category_id) === (string) $category->id)>{{ $category->name }}</option>
                                @endforeach
                            </select>
                            @error('category_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <x-field name="description" label="Description" type="textarea" :value="$product->description" rows="5" maxlength="5000" />

                        <div class="row">
                            <div class="col-md-4">
                                <x-field name="unit_price" label="Unit price (BDT)" :value="$product->unit_price" :required="true" inputmode="decimal" maxlength="15" placeholder="0.00" />
                            </div>
                            <div class="col-md-4">
                                <x-field name="original_price" label="Original price (BDT)" :value="$product->original_price" inputmode="decimal" maxlength="15" placeholder="0.00" help="Optional. Shown struck through when higher than the unit price." />
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="f-badge" class="form-label">Badge</label>
                                    <select id="f-badge" name="badge" class="form-select @error('badge') is-invalid @enderror">
                                        <option value="">None</option>
                                        @foreach ($badges as $badge)
                                            <option value="{{ $badge }}" @selected(old('badge', $product->badge) === $badge)>{{ ucfirst($badge) }}</option>
                                        @endforeach
                                    </select>
                                    @error('badge')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <x-field name="colors" label="Colours" :value="$colorsText" help="Separate with commas, for example: Black, Navy, White." />
                            </div>
                            <div class="col-md-6">
                                <x-field name="sizes" label="Sizes" :value="$sizesText" help="Separate with commas, for example: S, M, L, XL." />
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="bc-card mb-3">
                    <div class="card-header-bc">Availability</div>
                    <div class="p-3">
                        <div class="form-check mb-2">
                            <input type="checkbox" class="form-check-input" id="f-is_active" name="is_active" value="1" @checked($isActive)>
                            <label class="form-check-label" for="f-is_active">Active (visible in the catalogue)</label>
                        </div>
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="f-is_made_to_order" name="is_made_to_order" value="1" @checked($isMadeToOrder)>
                            <label class="form-check-label" for="f-is_made_to_order">Made to order</label>
                        </div>
                        <div class="form-text">Made-to-order products can be ordered without stock on hand.</div>
                    </div>
                </div>

                <div class="bc-card">
                    <div class="card-header-bc">Image</div>
                    <div class="p-3">
                        @if ($editing && $product->image_url)
                            <img src="{{ $product->image_url }}" alt="Current image of {{ $product->name }}" class="img-fluid rounded border mb-3" style="max-height: 200px;">
                        @else
                            <div class="d-flex align-items-center justify-content-center rounded border bg-light text-muted mb-3" style="height: 140px;">No image</div>
                        @endif
                        <label for="f-image" class="form-label">{{ $editing && $product->image_url ? 'Replace image' : 'Upload image' }}</label>
                        <input type="file" id="f-image" name="image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="form-control @error('image') is-invalid @enderror">
                        @error('image')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <div class="form-text">JPG, PNG or WebP, up to 2 MB.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 mb-4">
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Create product' }}</button>
            <a href="{{ route('admin.products.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>

    @if ($editing)
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="bc-card h-100">
                    <div class="card-header-bc">Stock adjustment</div>
                    <div class="p-3">
                        <p class="mb-3">Current stock on hand: <strong>{{ number_format($product->stockOnHand()) }}</strong>@if (! $product->is_made_to_order) · reserved by open orders: <strong>{{ number_format($product->reservedQuantity()) }}</strong> · free: <strong>{{ number_format($product->availableStock()) }}</strong>@endif</p>
                        <form method="POST" action="{{ route('admin.products.stock', $product) }}" data-confirm="Apply this stock adjustment?">
                            @csrf
                            <x-field name="quantity" label="Quantity change" type="number" :required="true" step="1" min="-1000000" max="1000000" id="stock-quantity"
                                help="Use a positive number to add stock and a negative number to remove it. Stock cannot go below zero." />
                            <x-field name="note" label="Reason" :required="true" minlength="3" maxlength="200" id="stock-note" help="Recorded in the stock ledger." />
                            <button type="submit" class="btn btn-outline-primary">Adjust stock</button>
                        </form>
                    </div>
                </div>
            </div>

            @can('delete', $product)
                <div class="col-lg-6">
                    <div class="bc-card h-100">
                        <div class="card-header-bc">Remove product</div>
                        <div class="p-3">
                            <p class="text-muted">A product that appears on existing orders is deactivated instead of deleted, so order history stays intact.</p>
                            <form method="POST" action="{{ route('admin.products.destroy', $product) }}" data-confirm="Delete {{ $product->name }}? Products that appear on orders are deactivated instead.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger">Delete product</button>
                            </form>
                        </div>
                    </div>
                </div>
            @endcan
        </div>
    @endif
@endsection
