@if ($products->isEmpty())
    <div class="bc-card p-5 text-center">
        <p class="mb-2 text-muted">No products match your search or category filter.</p>
        <a href="{{ route('catalog.index') }}" data-catalog-ajax class="btn btn-sm btn-outline-primary">Show all products</a>
    </div>
@else
    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="small text-muted mb-0">
            Showing {{ $products->firstItem() }}–{{ $products->lastItem() }} of {{ $products->total() }}
            {{ \Illuminate\Support\Str::plural('product', $products->total()) }}
            @if (! empty($selectedCategory))
                in <strong>{{ $selectedCategory->name }}</strong>
            @endif
        </p>
    </div>

    <div class="row g-3">
        @foreach ($products as $product)
            <div class="col-6 col-md-4">
                <a href="{{ route('catalog.show', $product->slug) }}" class="text-decoration-none text-body d-block h-100">
                    <div class="bc-card bc-product position-relative h-100">
                        <div class="thumb overflow-hidden d-flex align-items-center justify-content-center">
                            @if ($product->image_url)
                                <img src="{{ $product->image_url }}"
                                     alt="{{ $product->name }}"
                                     loading="lazy"
                                     class="w-100 h-100 object-fit-cover">
                            @else
                                <span aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span>
                            @endif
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
                                @if ($product->isOnSale())
                                    <span class="bc-price-old">@money($product->original_price)</span>
                                @endif
                                <span class="small text-muted">/ piece</span>
                            </div>
                            @unless ($product->isOrderable())
                                <div class="small text-danger mt-1">Out of stock</div>
                            @endunless
                        </div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    <div class="mt-4 d-flex justify-content-center">
        {{ $products->links() }}
    </div>
@endif