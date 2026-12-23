@extends('layouts.app')

@section('title', $product->name)
@section('description', \Illuminate\Support\Str::limit(strip_tags((string) $product->description) ?: 'Available for bulk ordering at BuyingCore.', 150))

@section('content')
@php
    $colors = is_array($product->colors) ? $product->colors : [];
    $sizes = is_array($product->sizes) ? $product->sizes : [];
    $orderable = $product->isOrderable();
@endphp

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb small mb-0">
        <li class="breadcrumb-item"><a href="{{ route('catalog.index') }}">Products</a></li>
        @if ($product->category)
            <li class="breadcrumb-item"><a href="{{ route('catalog.index', ['category' => $product->category->slug]) }}">{{ $product->category->name }}</a></li>
        @endif
        <li class="breadcrumb-item active" aria-current="page">{{ $product->name }}</li>
    </ol>
</nav>

<div class="row g-4 mb-5">
    <div class="col-12 col-md-6">
        <div class="bc-card position-relative overflow-hidden">
            @if ($product->image_url)
                <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="img-fluid w-100">
            @else
                <div class="d-flex align-items-center justify-content-center text-muted" style="aspect-ratio: 4 / 3; background: #e9eef2; font-size: 4rem;" role="img" aria-label="No image available">
                    {{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}
                </div>
            @endif
            @if ($product->badge)
                <span class="badge text-bg-warning bc-badge">{{ $product->badge }}</span>
            @endif
        </div>
    </div>

    <div class="col-12 col-md-6">
        @if ($product->category)
            <div class="small text-muted">{{ $product->category->name }}</div>
        @endif
        <h1 class="h3">{{ $product->name }}</h1>
        <div class="small text-muted mb-3">SKU: {{ $product->sku }}</div>

        <div class="fs-3 mb-3">
            <span class="bc-price">@money($product->unit_price)</span>
            @if ($product->isOnSale())<span class="bc-price-old">@money($product->original_price)</span>@endif
            <span class="fs-6 text-muted">per piece</span>
        </div>

        @if ($product->description)
            <p style="white-space: pre-line;">{{ $product->description }}</p>
        @endif

        <dl class="row small mb-3">
            @if (count($colors) > 0)
                <dt class="col-4 col-sm-3">Colors</dt>
                <dd class="col-8 col-sm-9">{{ implode(', ', $colors) }}</dd>
            @endif
            @if (count($sizes) > 0)
                <dt class="col-4 col-sm-3">Sizes</dt>
                <dd class="col-8 col-sm-9">{{ implode(', ', $sizes) }}</dd>
            @endif
            <dt class="col-4 col-sm-3">Availability</dt>
            <dd class="col-8 col-sm-9">
                @if (! $orderable)
                    <span class="text-danger">Out of stock</span>
                @elseif ($product->is_made_to_order)
                    Made to order
                @else
                    In stock
                @endif
            </dd>
            <dt class="col-4 col-sm-3">Minimum order</dt>
            <dd class="col-8 col-sm-9">{{ number_format($moq) }} pieces</dd>
        </dl>

        @auth
            @if (auth()->user()->isCustomer())
                @if ($orderable)
                    <a href="{{ route('customer.orders.create', ['product' => $product->id]) }}" class="btn btn-primary btn-lg w-100">Order this product</a>
                @endif
            @else
                <p class="small text-muted mb-0">Orders are placed from customer accounts.</p>
            @endif
        @else
            @if ($orderable)
                <div class="d-flex flex-column flex-sm-row gap-2">
                    <a href="{{ route('register') }}" class="btn btn-primary btn-lg">Create an account to order</a>
                    <a href="{{ route('login') }}" class="btn btn-outline-primary btn-lg">Sign in</a>
                </div>
            @endif
        @endauth
    </div>
</div>

@if ($related->isNotEmpty())
    <section aria-labelledby="related-title">
        <h2 class="h5 mb-3" id="related-title">More from this category</h2>
        <div class="row g-3">
            @foreach ($related as $item)
                <div class="col-6 col-md-3">
                    <a href="{{ route('catalog.show', $item->slug) }}" class="text-decoration-none text-body">
                        <div class="bc-card bc-product position-relative">
                            <div class="thumb" @if ($item->image_url) style="background-image: url('{{ $item->image_url }}');" @endif role="img" aria-label="{{ $item->name }}">
                                @unless ($item->image_url)<span aria-hidden="true">{{ mb_strtoupper(mb_substr($item->name, 0, 1)) }}</span>@endunless
                            </div>
                            @if ($item->badge)
                                <span class="badge text-bg-warning bc-badge">{{ $item->badge }}</span>
                            @endif
                            <div class="p-3">
                                <div class="fw-semibold">{{ $item->name }}</div>
                                <div class="mt-1">
                                    <span class="bc-price">@money($item->unit_price)</span>
                                    @if ($item->isOnSale())<span class="bc-price-old">@money($item->original_price)</span>@endif
                                </div>
                            </div>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>
    </section>
@endif
@endsection
