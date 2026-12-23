@extends('layouts.admin')

@section('title', 'Deliveries')
@section('heading', 'Deliveries')

@section('content')
    @php
        $q = $filters['q'] ?? '';
        $statusFilter = $filters['status'] ?? '';
        $delayedOnly = request()->boolean('delayed');
    @endphp

    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.deliveries.index') }}" class="p-3">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label for="flt-q" class="form-label small mb-1">Search</label>
                    <input type="search" id="flt-q" name="q" value="{{ $q }}" maxlength="60" class="form-control form-control-sm" placeholder="Challan #, tracking code or order #">
                </div>
                <div class="col-6 col-md-3">
                    <label for="flt-status" class="form-label small mb-1">Status</label>
                    <select id="flt-status" name="status" class="form-select form-select-sm">
                        <option value="">All statuses</option>
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}" @selected($statusFilter === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" id="flt-delayed" name="delayed" value="1" @checked($delayedOnly)>
                        <label class="form-check-label small" for="flt-delayed">Delayed only</label>
                    </div>
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill">Filter</button>
                    @if ($q !== '' || $statusFilter !== '' || $delayedOnly)
                        <a href="{{ route('admin.deliveries.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
                    @endif
                </div>
            </div>
        </form>
    </div>

    <div class="bc-card">
        <div class="card-header-bc">{{ number_format($deliveries->total()) }} {{ \Illuminate\Support\Str::plural('delivery', $deliveries->total()) }}</div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead>
                    <tr>
                        <th>Challan</th>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Courier</th>
                        <th>Tracking</th>
                        <th class="text-end">Qty</th>
                        <th>Dispatch</th>
                        <th>Expected</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($deliveries as $delivery)
                        <tr>
                            <td><a href="{{ route('admin.deliveries.show', $delivery) }}" class="fw-semibold text-decoration-none">{{ $delivery->challan_number }}</a></td>
                            <td>
                                @if ($delivery->order)
                                    <a href="{{ route('admin.orders.show', $delivery->order) }}" class="text-decoration-none">{{ $delivery->order->order_number }}</a>
                                @endif
                            </td>
                            <td>{{ $delivery->order?->customer_name }}</td>
                            <td>{{ $delivery->courier }}</td>
                            <td>{{ $delivery->tracking_code }}</td>
                            <td class="text-end">{{ number_format($delivery->delivery_quantity) }}</td>
                            <td class="text-nowrap">{{ $delivery->dispatch_date?->format('d M Y') }}</td>
                            <td class="text-nowrap">{{ $delivery->expected_delivery_date?->format('d M Y') }}</td>
                            <td><x-status-badge :status="$delivery->status" type="delivery" /></td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.deliveries.show', $delivery) }}" class="btn btn-sm btn-outline-primary">View</a>
                                <a href="{{ route('admin.deliveries.challan.pdf', $delivery) }}" class="btn btn-sm btn-outline-secondary">Challan</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center text-muted py-4">No deliveries found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($deliveries->hasPages())
            <div class="p-3 border-top">{{ $deliveries->links() }}</div>
        @endif
    </div>
@endsection
