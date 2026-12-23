@extends('layouts.admin')

@section('title', 'Delivery '.$delivery->challan_number)
@section('heading', 'Delivery '.$delivery->challan_number)

@section('content')
    @php
        $order = $delivery->order;
        $fmt = fn ($date) => $date ? $date->format('d M Y') : 'Not set';
        $orderCancelled = $order?->isCancelled() ?? false;
        $mapPoints = $mapsKey ? [['lat' => (float) $delivery->latitude, 'lng' => (float) $delivery->longitude, 'label' => $delivery->challan_number]] : [];
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('admin.deliveries.index') }}" class="btn btn-sm btn-outline-secondary">Back to deliveries</a>
            <x-status-badge :status="$delivery->status" type="delivery" />
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.deliveries.challan', $delivery) }}" class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener">Challan</a>
            <a href="{{ route('admin.deliveries.challan.pdf', $delivery) }}" class="btn btn-sm btn-outline-primary">Challan PDF</a>
            @can('update', $delivery)
                @if ($delivery->status !== 'delivered' && ! $orderCancelled)
                    <a href="{{ route('admin.deliveries.edit', $delivery) }}" class="btn btn-sm btn-outline-secondary">Edit details</a>
                @endif
            @endcan
        </div>
    </div>

    @error('delivery')<div class="alert alert-danger">{{ $message }}</div>@enderror

    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="bc-card h-100">
                <div class="card-header-bc">Shipment</div>
                <dl class="row mb-0 p-3">
                    <dt class="col-sm-4">Order</dt>
                    <dd class="col-sm-8">
                        @if ($order)
                            <a href="{{ route('admin.orders.show', $order) }}" class="text-decoration-none">{{ $order->order_number }}</a>
                            <span class="text-muted">({{ $order->customer_name }})</span>
                        @endif
                    </dd>
                    <dt class="col-sm-4">Courier</dt>
                    <dd class="col-sm-8">{{ $delivery->courier }}</dd>
                    <dt class="col-sm-4">Tracking code</dt>
                    <dd class="col-sm-8">{{ $delivery->tracking_code ?: 'Not set' }}</dd>
                    <dt class="col-sm-4">Quantity</dt>
                    <dd class="col-sm-8">{{ number_format($delivery->delivery_quantity) }}</dd>
                    <dt class="col-sm-4">Dispatch date</dt>
                    <dd class="col-sm-8">{{ $fmt($delivery->dispatch_date) }}</dd>
                    <dt class="col-sm-4">Expected delivery</dt>
                    <dd class="col-sm-8">{{ $fmt($delivery->expected_delivery_date) }}</dd>
                    <dt class="col-sm-4">Delivered on</dt>
                    <dd class="col-sm-8">{{ $fmt($delivery->actual_delivery_date) }}</dd>
                    <dt class="col-sm-4">Contact number</dt>
                    <dd class="col-sm-8">{{ $delivery->contact_number }}</dd>
                    <dt class="col-sm-4">Delivery address</dt>
                    <dd class="col-sm-8" style="white-space: pre-line;">{{ $delivery->delivery_address }}</dd>
                    <dt class="col-sm-4">Remarks</dt>
                    <dd class="col-sm-8" style="white-space: pre-line;">{{ $delivery->remarks ?: 'None' }}</dd>
                    <dt class="col-sm-4">Created</dt>
                    <dd class="col-sm-8 mb-0">{{ $delivery->created_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}@if ($delivery->creator) by {{ $delivery->creator->name }}@endif</dd>
                </dl>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="bc-card h-100">
                <div class="card-header-bc">Update status</div>
                <div class="p-3">
                    @can('update', $delivery)
                        @if ($orderCancelled)
                            <p class="text-muted mb-0">The order is cancelled, so this delivery can no longer be updated.</p>
                        @elseif ($nextStatuses === [])
                            <p class="text-muted mb-0">This delivery is {{ $labels[$delivery->status] ?? $delivery->status }}. No further status changes are possible.</p>
                        @else
                            <form method="POST" action="{{ route('admin.deliveries.status', $delivery) }}" data-confirm="Change the status of this delivery?">
                                @csrf
                                <div class="mb-3">
                                    <label for="ds-status" class="form-label required">New status</label>
                                    <select id="ds-status" name="status" required class="form-select @error('status') is-invalid @enderror">
                                        @foreach ($nextStatuses as $next)
                                            <option value="{{ $next }}" @selected(old('status') === $next)>{{ $labels[$next] ?? $next }}</option>
                                        @endforeach
                                    </select>
                                    @error('status')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </div>
                                <div class="row">
                                    <div class="col-sm-6">
                                        <x-field name="dispatch_date" label="Dispatch date" type="date" :value="$delivery->dispatch_date?->format('Y-m-d')" id="ds-dispatch" />
                                    </div>
                                    <div class="col-sm-6">
                                        <x-field name="expected_delivery_date" label="Expected delivery" type="date" :value="$delivery->expected_delivery_date?->format('Y-m-d')" id="ds-expected" />
                                    </div>
                                    <div class="col-sm-6">
                                        <x-field name="actual_delivery_date" label="Delivered on" type="date" id="ds-actual" help="Used when marking as Delivered. Defaults to today." />
                                    </div>
                                </div>
                                <x-field name="remarks" label="Remarks" type="textarea" :value="$delivery->remarks" id="ds-remarks" rows="2" maxlength="1000" help="Required when marking the delivery as Delayed." />
                                <p class="small text-muted">Moving to In Transit, Out for Delivery or Delivered takes the goods out of stock.</p>
                                <button type="submit" class="btn btn-primary">Update status</button>
                            </form>
                        @endif
                    @else
                        <p class="text-muted mb-0">You can view this delivery but not change it.</p>
                    @endcan
                </div>
            </div>
        </div>
    </div>

    <div class="bc-card mb-3">
        <div class="card-header-bc">Items on this delivery</div>
        <div class="table-responsive">
            <table class="table table-bc mb-0">
                <thead><tr><th>Product</th><th>SKU</th><th>Options</th><th class="text-end">Quantity</th></tr></thead>
                <tbody>
                    @foreach ($delivery->items as $line)
                        <tr>
                            <td>{{ $line->orderItem?->product_name }}</td>
                            <td>{{ $line->orderItem?->sku }}</td>
                            <td class="small">
                                @if ($line->orderItem?->variant){{ $line->orderItem->variant }}@endif
                                @if ($line->orderItem?->color) {{ $line->orderItem->color }}@endif
                            </td>
                            <td class="text-end">{{ number_format($line->quantity) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><th colspan="3" class="text-end">Total</th><th class="text-end">{{ number_format($delivery->delivery_quantity) }}</th></tr>
                </tfoot>
            </table>
        </div>
    </div>

    @if ($delivery->hasValidCoordinates())
        <div class="bc-card mb-3">
            <div class="card-header-bc">Delivery location</div>
            <div class="p-3">
                <p class="mb-2">Coordinates: {{ $delivery->latitude }}, {{ $delivery->longitude }}
                    <a href="https://www.google.com/maps?q={{ urlencode($delivery->latitude.','.$delivery->longitude) }}" target="_blank" rel="noopener noreferrer" class="ms-2">Open in Google Maps</a>
                </p>
                @if ($mapsKey)
                    <div id="tracking-map" class="bc-map" data-key="{{ $mapsKey }}" data-points="{{ json_encode($mapPoints) }}"></div>
                    <p id="map-fallback" class="text-muted small mb-0 d-none">The map is not available right now.</p>
                @endif
            </div>
        </div>
    @endif

    @if ($mapsKey)
        @push('scripts')
            <script src="{{ asset('js/tracking-map.js') }}" nonce="{{ $cspNonce }}"></script>
        @endpush
    @endif
@endsection
