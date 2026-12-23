@extends('layouts.app')

@section('title', 'Bulk ordering made simple')
@section('description', 'Order garments and products in bulk, follow your order from production to delivery, and keep every invoice in one place.')

@section('hero')
<section class="bc-hero">
    <div class="container">
        <div class="row align-items-center g-4">
            <div class="col-12 col-lg-7">
                <h1 class="display-5">Bulk orders, handled from first request to final delivery.</h1>
                <p class="lead mb-4">
                    Choose from our catalog, place a bulk order online, and follow it through production and dispatch.
                    Minimum order quantity: {{ number_format($moq) }} pieces.
                </p>
                <div class="d-flex flex-column flex-sm-row gap-2">
                    @guest
                        <a href="{{ route('register') }}" class="btn btn-warning btn-lg">Create a free account</a>
                    @endguest
                    <a href="{{ route('catalog.index') }}" class="btn btn-outline-light btn-lg">Browse products</a>
                </div>
            </div>

            <div class="col-12 col-lg-5">
                <div class="bc-track-box">
                    <h2 class="h5 mb-1">Track an order</h2>
                    <p class="small mb-3" style="color: rgba(255, 255, 255, .85);">Enter your tracking code or order number.</p>
                    <form method="GET" action="{{ route('tracking.show') }}" class="d-flex flex-column flex-sm-row gap-2">
                        <label for="home-track-code" class="visually-hidden">Tracking code or order number</label>
                        <input type="text" id="home-track-code" name="code" class="form-control" placeholder="e.g. BC-2026-00001"
                               minlength="3" maxlength="60" autocomplete="off" required>
                        <button type="submit" class="btn btn-warning text-nowrap">Track</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection

@section('content')
@if ($categories->isNotEmpty())
    <section class="mb-5" aria-labelledby="home-categories">
        <div class="d-flex justify-content-between align-items-end mb-3">
            <h2 class="h4 mb-0" id="home-categories">Shop by category</h2>
            <a href="{{ route('catalog.index') }}" class="small">View all products</a>
        </div>
        <div class="row g-3">
            @foreach ($categories as $category)
                <div class="col-6 col-md-4 col-lg-3">
                    <a href="{{ route('catalog.index', ['category' => $category->slug]) }}" class="text-decoration-none">
                        <div class="bc-card bc-product p-3 h-100">
                            <div class="fw-semibold text-body">{{ $category->name }}</div>
                            <div class="small text-muted">{{ $category->products_count }} {{ \Illuminate\Support\Str::plural('product', $category->products_count) }}</div>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>
    </section>
@endif

<section class="mb-5" aria-labelledby="home-featured">
    <div class="d-flex justify-content-between align-items-end mb-3">
        <h2 class="h4 mb-0" id="home-featured">Featured products</h2>
        <a href="{{ route('catalog.index') }}" class="small">See more</a>
    </div>

    @if ($featured->isEmpty())
        <div class="bc-card p-4 text-center text-muted">Products will appear here soon.</div>
    @else
        <div class="row g-3">
            @foreach ($featured as $product)
                <div class="col-6 col-md-4 col-lg-3">
                    <a href="{{ route('catalog.show', $product->slug) }}" class="text-decoration-none text-body">
                        <div class="bc-card bc-product position-relative">
                            <div class="thumb" @if ($product->image_url) style="background-image: url('{{ $product->image_url }}');" @endif role="img" aria-label="{{ $product->name }}">
                                @unless ($product->image_url)<span aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span>@endunless
                            </div>
                            @if ($product->badge)
                                <span class="badge text-bg-warning bc-badge">{{ $product->badge }}</span>
                            @endif
                            <div class="p-3">
                                @if ($product->category)
                                    <div class="small text-muted">{{ $product->category->name }}</div>
                                @endif
                                <div class="fw-semibold">{{ $product->name }}</div>
                                <div class="mt-1">
                                    <span class="bc-price">@money($product->unit_price)</span>
                                    @if ($product->isOnSale())<span class="bc-price-old">@money($product->original_price)</span>@endif
                                    <span class="small text-muted">/ piece</span>
                                </div>
                            </div>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>
    @endif
</section>

<section class="mb-5" aria-labelledby="home-how">
    <h2 class="h4 mb-3" id="home-how">How it works</h2>
    <div class="row g-3">
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="bc-card p-3 h-100">
                <div class="text-primary fw-bold fs-4">1</div>
                <div class="fw-semibold">Create your account</div>
                <p class="small text-muted mb-0">Register with your email and confirm it with a 6-digit code.</p>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="bc-card p-3 h-100">
                <div class="text-primary fw-bold fs-4">2</div>
                <div class="fw-semibold">Place a bulk order</div>
                <p class="small text-muted mb-0">Pick products, colors and sizes. Each order line needs at least {{ number_format($moq) }} pieces.</p>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="bc-card p-3 h-100">
                <div class="text-primary fw-bold fs-4">3</div>
                <div class="fw-semibold">We produce and invoice</div>
                <p class="small text-muted mb-0">Follow production progress, receive your invoice and pay as agreed.</p>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="bc-card p-3 h-100">
                <div class="text-primary fw-bold fs-4">4</div>
                <div class="fw-semibold">Track delivery</div>
                <p class="small text-muted mb-0">Use your tracking code to see dispatch and delivery status any time.</p>
            </div>
        </div>
    </div>
</section>

@guest
    <section class="bc-card p-4 p-md-5 text-center mb-2">
        <h2 class="h4">Ready to place your first bulk order?</h2>
        <p class="text-muted">Create a free account in a minute and start ordering.</p>
        <div class="d-flex flex-column flex-sm-row gap-2 justify-content-center">
            <a href="{{ route('register') }}" class="btn btn-primary btn-lg">Create account</a>
            <a href="{{ route('login') }}" class="btn btn-outline-primary btn-lg">Sign in</a>
        </div>
    </section>
@endguest
@endsection
