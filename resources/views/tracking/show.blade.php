@extends('layouts.app')

@section('title', 'Track your order')
@section('description', 'Check the progress of your BuyingCore order with your tracking code or order number.')

@section('content')
<div class="row justify-content-center">
    <div class="col-12 col-lg-9">
        <h1 class="h3 mb-3">Track your order</h1>

        <form method="GET" action="{{ route('tracking.show') }}" class="bc-card p-3 mb-4">
            <label for="track-code" class="form-label">Tracking code or order number</label>
            <div class="d-flex flex-column flex-sm-row gap-2">
                <input type="text" id="track-code" name="code" value="{{ $term ?? '' }}" class="form-control"
                       placeholder="e.g. BC-2026-00001" minlength="3" maxlength="60" autocomplete="off" required>
                <button type="submit" class="btn btn-primary text-nowrap">Track</button>
            </div>
            <div class="form-text">Letters, digits and . _ / - only. You will find the code in your order confirmation or delivery message.</div>
        </form>

        @if (! $searched)
            <div class="bc-card p-4 text-center text-muted">
                Enter a tracking code or an order number above to see the latest status.
            </div>
        @elseif (! $found)
            <div class="bc-card p-4 text-center">
                <p class="fw-semibold mb-1">We could not find "{{ $term }}".</p>
                <p class="text-muted mb-0">Please check the code and try again. A tracking code appears once your order is dispatched; before that, use your order number.</p>
            </div>
        @else
            @php
                $deliverySteps = ['Dispatched', 'On the way', 'Out for delivery', 'Delivered'];
                $placedAt = $order->placed_at?->timezone('Asia/Dhaka');
                $cancelledAt = $order->cancelled_at?->timezone('Asia/Dhaka');
                $mapPoints = $cards->filter(fn ($c) => $c['map'] !== null)
                    ->map(fn ($c) => ['lat' => $c['map']['lat'], 'lng' => $c['map']['lng'], 'label' => (string) ($c['delivery']->tracking_code ?? $c['delivery']->challan_number)])
                    ->values()->all();
            @endphp

            <div class="bc-card mb-4">
                <div class="card-header-bc d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>Order {{ $order->order_number }}</span>
                    <x-status-badge :status="$order->status" type="order" />
                </div>
                <div class="p-3 p-md-4">
                    @if ($placedAt)
                        <p class="small text-muted">Placed on {{ $placedAt->format('d M Y, h:i A') }}</p>
                    @endif

                    @if ($order->status === \App\Models\Order::STATUS_CANCELLED)
                        <div class="alert alert-danger mb-0" role="alert">
                            This order was cancelled{{ $cancelledAt ? ' on '.$cancelledAt->format('d M Y, h:i A') : '' }}.
                        </div>
                    @else
                        <ol class="bc-timeline" aria-label="Order progress">
                            @foreach (\App\Models\Order::TIMELINE as $index => $status)
                                <li class="{{ $orderStep !== false && $index <= $orderStep ? 'done' : '' }} {{ $orderStep !== false && $index === $orderStep ? 'current' : '' }}"
                                    @if ($orderStep !== false && $index === $orderStep) aria-current="step" @endif>
                                    {{ \App\Models\Order::LABELS[$status] }}
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            </div>

            @if ($cards->isEmpty())
                <div class="bc-card p-4 text-center text-muted">
                    No shipment has been dispatched for this order yet. This page updates as soon as one is.
                </div>
            @else
                <h2 class="h5 mb-3">{{ \Illuminate\Support\Str::plural('Shipment', $cards->count()) }}</h2>

                @foreach ($cards as $card)
                    @php($delivery = $card['delivery'])
                    <div class="bc-card mb-3">
                        <div class="card-header-bc d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span>
                                {{ $delivery->courier }}
                                @if ($delivery->tracking_code)
                                    <span class="text-muted fw-normal">| Code {{ $delivery->tracking_code }}</span>
                                @endif
                            </span>
                            <x-status-badge :status="$delivery->status" type="delivery" />
                        </div>
                        <div class="p-3 p-md-4">
                            @if ($card['step'] !== null)
                                <ol class="bc-timeline mb-4" aria-label="Delivery progress">
                                    @foreach ($deliverySteps as $index => $label)
                                        <li class="{{ $index <= $card['step'] ? 'done' : '' }} {{ $index === $card['step'] ? 'current' : '' }}"
                                            @if ($index === $card['step']) aria-current="step" @endif>{{ $label }}</li>
                                    @endforeach
                                </ol>
                            @endif

                            <div class="row g-3">
                                <div class="col-6 col-md-3">
                                    <div class="bc-stat p-0">
                                        <div class="label">Quantity</div>
                                        <div class="value fs-5">{{ number_format($delivery->delivery_quantity) }} pcs</div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="bc-stat p-0">
                                        <div class="label">Dispatched</div>
                                        <div class="value fs-5">{{ $delivery->dispatch_date ? $delivery->dispatch_date->format('d M Y') : 'Not yet' }}</div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="bc-stat p-0">
                                        <div class="label">Expected</div>
                                        <div class="value fs-5">{{ $delivery->expected_delivery_date ? $delivery->expected_delivery_date->format('d M Y') : 'To be confirmed' }}</div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="bc-stat p-0">
                                        <div class="label">Delivered</div>
                                        <div class="value fs-5">{{ $delivery->actual_delivery_date ? $delivery->actual_delivery_date->format('d M Y') : '-' }}</div>
                                    </div>
                                </div>
                            </div>

                            @if ($delivery->status === \App\Models\Delivery::STATUS_DELAYED)
                                <div class="alert alert-warning mt-3 mb-0" role="alert">This shipment is delayed. We will update the status as soon as it moves again.</div>
                            @endif
                        </div>
                    </div>
                @endforeach

                @if ($mapsKey && count($mapPoints) > 0)
                    <div class="bc-card mb-3">
                        <div class="card-header-bc">Delivery location</div>
                        <div class="p-3">
                            <div id="tracking-map" class="bc-map" data-key="{{ $mapsKey }}" data-points="{{ json_encode($mapPoints) }}"></div>
                            <p id="map-fallback" class="text-muted small mb-0 d-none">The map is not available right now. The status above is up to date.</p>
                        </div>
                    </div>
                @endif
            @endif
        @endif
    </div>
</div>

@if (($found ?? false) && ($mapsKey ?? null))
    @push('scripts')
        <script src="{{ asset('js/tracking-map.js') }}" nonce="{{ $cspNonce }}"></script>
    @endpush
@endif
@endsection
