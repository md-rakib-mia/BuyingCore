@extends('layouts.app')

@section('title', 'Products')
@section('description', 'Browse the BuyingCore catalog of garments and products available for bulk ordering.')

@section('content')
@php
    $q = $filters['q'] ?? '';
    $selectedSlug = $filters['category'] ?? '';
    $selectedBadge = $filters['badge'] ?? '';
    $selectedSort = $filters['sort'] ?? 'newest';
    $sorts = [
        'newest' => 'Newest first',
        'price_asc' => 'Price: low to high',
        'price_desc' => 'Price: high to low',
        'name' => 'Name A-Z',
    ];
    $hasFilters = $q !== '' || $selectedSlug !== '' || $selectedBadge !== '' || $selectedSort !== 'newest';
@endphp

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">Products</h1>
</div>

<div class="row g-4">
    {{-- Sticky Category Sidebar (AJAX-enabled, no full page reload) --}}
    <aside class="col-12 col-lg-3" aria-label="Product categories">
        <div class="bc-card position-sticky" style="top: 1rem;">
            <div class="card-header-bc">Categories</div>
            <div class="list-group list-group-flush">
                <a href="{{ route('catalog.index', array_filter(['q' => $q, 'badge' => $selectedBadge, 'sort' => $selectedSort !== 'newest' ? $selectedSort : null])) }}"
                   data-catalog-ajax
                   data-catalog-category=""
                   aria-current="{{ $selectedSlug === '' ? 'page' : 'false' }}"
                   class="list-group-item list-group-item-action {{ $selectedSlug === '' ? 'active' : '' }}">
                    All products
                </a>
                @foreach ($categories as $category)
                    <a href="{{ route('catalog.index', array_filter(['category' => $category->slug, 'q' => $q, 'badge' => $selectedBadge, 'sort' => $selectedSort !== 'newest' ? $selectedSort : null])) }}"
                       data-catalog-ajax
                       data-catalog-category="{{ $category->slug }}"
                       aria-current="{{ $selectedSlug === $category->slug ? 'page' : 'false' }}"
                       class="list-group-item list-group-item-action {{ $selectedSlug === $category->slug ? 'active' : '' }}">
                        {{ $category->name }}
                    </a>
                @endforeach
            </div>
        </div>
    </aside>

    {{-- Main Catalog Column --}}
    <div class="col-12 col-lg-9">
        <form id="catalog-filter-form" method="GET" action="{{ route('catalog.index') }}" class="bc-card p-3 mb-4">
            <div class="row g-2">
                <div class="col-12 col-md-4">
                    <label for="cat-q" class="form-label small mb-1">Search</label>
                    <input type="search" id="cat-q" name="q" value="{{ $q }}" class="form-control" maxlength="100" placeholder="Name or SKU">
                </div>
                <div class="col-6 col-md-2">
                    <label for="cat-category" class="form-label small mb-1">Category</label>
                    <select id="cat-category" name="category" class="form-select">
                        <option value="">All</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->slug }}" @selected($selectedSlug === $category->slug)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="cat-badge" class="form-label small mb-1">Tag</label>
                    <select id="cat-badge" name="badge" class="form-select">
                        <option value="">Any</option>
                        @foreach ($badges as $badge)
                            <option value="{{ $badge }}" @selected($selectedBadge === $badge)>{{ ucfirst($badge) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2">
                    <label for="cat-sort" class="form-label small mb-1">Sort by</label>
                    <select id="cat-sort" name="sort" class="form-select">
                        @foreach ($sorts as $value => $label)
                            <option value="{{ $value }}" @selected($selectedSort === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">Filter</button>
                    @if ($hasFilters)
                        <a href="{{ route('catalog.index') }}" data-catalog-ajax class="btn btn-outline-secondary">Clear</a>
                    @endif
                </div>
            </div>
        </form>

        {{-- Dynamic Product Section (swapped via AJAX without touching header/sidebar) --}}
        <div id="catalog-results" aria-live="polite">
            @include('catalog._results')
        </div>
    </div>
</div>
@endsection