@extends('layouts.app')

@section('title', 'Place an Order')

@section('content')
    @php
        $oldItems = old('items');
        $oldItems = is_array($oldItems) ? array_filter($oldItems, 'is_array') : [];
        $nextIndex = $oldItems === [] ? 1 : max(array_map('intval', array_keys($oldItems))) + 1;
    @endphp

    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
        <div>
            <h1 class="h3 mb-0">Place a bulk order</h1>
            <p class="text-muted mb-0">Minimum order quantity: {{ number_format($moq) }} pieces per product line.</p>
        </div>
        <a href="{{ route('customer.orders.index') }}" class="btn btn-outline-secondary">Back to my orders</a>
    </div>

    @if ($products->isEmpty())
        <div class="bc-card p-4 text-center text-muted">
            No products are available to order right now. Please check back soon or
            <a href="{{ route('customer.messages.index') }}">message us</a>.
        </div>
    @else
        <form id="order-form" method="POST" action="{{ route('customer.orders.store') }}"
              data-moq="{{ $moq }}" data-moq-message="{{ $moqMessage }}">
            @csrf

            <div class="bc-card mb-4">
                <div class="card-header-bc">Products</div>
                <div class="p-3">
                    @error('items')
                        <div class="alert alert-danger py-2">{{ $message }}</div>
                    @enderror

                    <div id="order-lines" data-next-index="{{ $nextIndex }}">
                        @if ($oldItems !== [])
                            @foreach ($oldItems as $i => $item)
                                @include('customer.orders._line', ['index' => $i, 'line' => $item, 'products' => $products, 'selectedId' => null])
                            @endforeach
                        @else
                            @include('customer.orders._line', ['index' => 0, 'line' => [], 'products' => $products, 'selectedId' => $selectedId])
                        @endif
                    </div>

                    <button type="button" id="add-line" class="btn btn-outline-primary btn-sm">Add another product</button>
                </div>
                <div class="card-footer bg-white d-flex flex-wrap justify-content-between gap-2">
                    <div>Total quantity: <strong id="total-qty">0</strong></div>
                    <div>Estimated total: <strong id="total-amount">BDT 0.00</strong></div>
                </div>
            </div>

            <div class="bc-card mb-4">
                <div class="card-header-bc">Delivery details</div>
                <div class="p-3">
                    <div class="row">
                        <div class="col-md-6">
                            <x-field name="customer_name" label="Customer / company name" :value="$user->name" :required="true" maxlength="120" />
                        </div>
                        <div class="col-md-6">
                            <x-field name="contact_number" label="Contact number" type="tel" :value="$user->phone" :required="true" maxlength="30" help="Bangladeshi mobile number, for example 01712345678." />
                        </div>
                    </div>
                    <x-field name="delivery_address" label="Delivery address" type="textarea" :required="true" rows="3" maxlength="1000" />
                    <div class="row">
                        <div class="col-md-6">
                            <x-field name="requested_date" label="Requested delivery date" type="date" :required="true" min="{{ today()->toDateString() }}" />
                        </div>
                    </div>
                    <x-field name="notes" label="Notes (optional)" type="textarea" rows="3" maxlength="2000" />
                </div>
            </div>

            <div class="d-flex flex-column flex-sm-row gap-2 align-items-sm-center">
                <button type="submit" class="btn btn-primary btn-lg">Place order</button>
                <span class="small text-muted">By placing an order you agree to our <a href="{{ route('terms') }}" target="_blank" rel="noopener">Terms &amp; Conditions</a>.</span>
            </div>

            <template id="line-template">@include('customer.orders._line', ['index' => '__INDEX__', 'line' => [], 'products' => $products, 'selectedId' => null])</template>
        </form>

        <div class="modal fade" id="moq-modal" tabindex="-1" aria-labelledby="moq-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title h5" id="moq-modal-title">Minimum order quantity</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" id="moq-modal-text">{{ $moqMessage }}</div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('js/order-form.js') }}" nonce="{{ $cspNonce }}"></script>
@endpush
