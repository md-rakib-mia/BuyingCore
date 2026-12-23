@extends('layouts.admin')

@section('title', 'Orders')
@section('heading', 'Orders')

@section('content')
    @php
        $selectedIds = array_map('intval', (array) old('order_ids', []));
        $activeFilters = array_filter($filters, fn ($v) => $v !== null && $v !== '');
    @endphp

    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.orders.index') }}" class="p-3">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label for="flt-q" class="form-label small mb-1">Search</label>
                    <input type="search" id="flt-q" name="q" value="{{ $filters['q'] }}" class="form-control form-control-sm" maxlength="100" placeholder="Order #, customer, phone or invoice #">
                </div>
                <div class="col-6 col-md-2">
                    <label for="flt-status" class="form-label small mb-1">Status</label>
                    <select id="flt-status" name="status" class="form-select form-select-sm">
                        <option value="">All statuses</option>
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="flt-from" class="form-label small mb-1">Placed from</label>
                    <input type="date" id="flt-from" name="from" value="{{ $filters['from'] }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label for="flt-to" class="form-label small mb-1">Placed to</label>
                    <input type="date" id="flt-to" name="to" value="{{ $filters['to'] }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill">Filter</button>
                    @if ($activeFilters !== [])
                        <a href="{{ route('admin.orders.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
                    @endif
                </div>
            </div>
        </form>
    </div>

    <form method="POST" action="{{ route('admin.orders.bulk-status') }}" data-confirm="Apply this status to all selected orders?">
        @csrf

        <div class="bc-card">
            <div class="card-header-bc d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>{{ number_format($orders->total()) }} {{ \Illuminate\Support\Str::plural('order', $orders->total()) }}</span>
                @can('export', \App\Models\Order::class)
                    <a href="{{ route('admin.orders.export', $activeFilters) }}" class="btn btn-sm btn-outline-primary">Export CSV</a>
                @endcan
            </div>

            @can('viewAny', \App\Models\Order::class)
                <div class="p-3 border-bottom bg-light {{ $selectedIds === [] ? 'd-none' : '' }}" data-bulk-bar="orders">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-auto fw-semibold">
                            <span data-bulk-count>{{ count($selectedIds) }}</span> selected
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="bulk-status" class="form-label small mb-1">Move to status</label>
                            <select id="bulk-status" name="status" class="form-select form-select-sm @error('status') is-invalid @enderror" required>
                                <option value="">Choose status</option>
                                @foreach ($statuses as $value => $label)
                                    <option value="{{ $value }}" @selected(old('status') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12 col-md-4">
                            <label for="bulk-reason" class="form-label small mb-1">Reason (required when cancelling)</label>
                            <input type="text" id="bulk-reason" name="reason" value="{{ old('reason') }}" maxlength="500" class="form-control form-control-sm @error('reason') is-invalid @enderror">
                            @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-6 col-md-auto">
                            <button type="submit" class="btn btn-primary btn-sm">Apply to selected</button>
                        </div>
                    </div>
                    @error('order_ids')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                </div>
            @endcan

            <div class="table-responsive">
                <table class="table table-bc table-hover mb-0">
                    <thead>
                        <tr>
                            @can('viewAny', \App\Models\Order::class)
                                <th style="width: 2.5rem;">
                                    <input type="checkbox" class="form-check-input" data-select-all="orders" aria-label="Select all orders on this page">
                                </th>
                            @endcan
                            <th>Order</th>
                            <th>Customer</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Amount</th>
                            <th>Status</th>
                            <th>Placed</th>
                            <th>Requested</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($orders as $order)
                            <tr>
                                @can('viewAny', \App\Models\Order::class)
                                    <td>
                                        <input type="checkbox" class="form-check-input" name="order_ids[]" value="{{ $order->id }}" data-select-item="orders"
                                            aria-label="Select order {{ $order->order_number }}" @checked(in_array($order->id, $selectedIds, true))>
                                    </td>
                                @endcan
                                <td><a href="{{ route('admin.orders.show', $order) }}" class="fw-semibold text-decoration-none">{{ $order->order_number }}</a></td>
                                <td>{{ $order->customer_name }}</td>
                                <td class="text-end">{{ number_format($order->totalQuantity()) }}</td>
                                <td class="text-end">@money($order->totalAmount())</td>
                                <td><x-status-badge :status="$order->status" type="order" /></td>
                                <td class="text-nowrap">{{ $order->placed_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</td>
                                <td class="text-nowrap">{{ $order->requested_date?->format('d M Y') }}</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-sm btn-outline-primary">View</a>
                                    @can('update', $order)
                                        <a href="{{ route('admin.orders.edit', $order) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-muted py-4">No orders match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($orders->hasPages())
                <div class="p-3 border-top">{{ $orders->links() }}</div>
            @endif
        </div>
    </form>
@endsection
