@extends('layouts.admin')

@section('title', 'Products')
@section('heading', 'Products')

@section('content')
    @php
        $activeFilters = array_filter($filters, fn ($v) => $v !== null && $v !== '');
    @endphp

    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.products.index') }}" class="p-3">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label for="flt-q" class="form-label small mb-1">Search</label>
                    <input type="search" id="flt-q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" maxlength="100" placeholder="Name or SKU">
                </div>
                <div class="col-6 col-md-3">
                    <label for="flt-category" class="form-label small mb-1">Category</label>
                    <select id="flt-category" name="category" class="form-select form-select-sm">
                        <option value="">All categories</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) ($filters['category'] ?? '') === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="flt-active" class="form-label small mb-1">Status</label>
                    <select id="flt-active" name="active" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="1" @selected(($filters['active'] ?? null) === '1')>Active</option>
                        <option value="0" @selected(($filters['active'] ?? null) === '0')>Inactive</option>
                    </select>
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill">Filter</button>
                    @if ($activeFilters !== [])
                        <a href="{{ route('admin.products.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
                    @endif
                </div>
            </div>
        </form>
    </div>

    <div class="bc-card">
        <div class="card-header-bc d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>{{ number_format($products->total()) }} {{ \Illuminate\Support\Str::plural('product', $products->total()) }}</span>
            @can('create', \App\Models\Product::class)
                <a href="{{ route('admin.products.create') }}" class="btn btn-sm btn-primary">Add product</a>
            @endcan
        </div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>SKU</th>
                        <th>Category</th>
                        <th class="text-end">Price</th>
                        <th class="text-end">Stock</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr>
                            <td class="fw-semibold">{{ $product->name }}</td>
                            <td>{{ $product->sku }}</td>
                            <td>{{ $product->category?->name }}</td>
                            <td class="text-end text-nowrap">
                                @money($product->unit_price)
                                @if ($product->isOnSale())<span class="bc-price-old">@money($product->original_price)</span>@endif
                            </td>
                            <td class="text-end">{{ number_format($product->stockOnHand()) }}@if (! $product->is_made_to_order && $product->reservedQuantity() > 0)<div class="small text-muted">{{ number_format($product->reservedQuantity()) }} reserved, {{ number_format($product->availableStock()) }} free</div>@endif</td>
                            <td>{{ $product->is_made_to_order ? 'Made to order' : 'Stock only' }}</td>
                            <td>
                                @if ($product->is_active)
                                    <span class="badge text-bg-success">Active</span>
                                @else
                                    <span class="badge text-bg-secondary">Inactive</span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                @can('update', $product)
                                    <a href="{{ route('admin.products.edit', $product) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                @endcan
                                @can('delete', $product)
                                    <form method="POST" action="{{ route('admin.products.destroy', $product) }}" class="d-inline" data-confirm="Delete {{ $product->name }}? Products that appear on orders are deactivated instead.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">No products match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($products->hasPages())
            <div class="p-3 border-top">{{ $products->links() }}</div>
        @endif
    </div>
@endsection
