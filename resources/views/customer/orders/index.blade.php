@extends('layouts.app')

@section('title', 'My Orders')

@section('content')
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
        <h1 class="h3 mb-0">My orders</h1>
        <a href="{{ route('customer.orders.create') }}" class="btn btn-primary">Place a new order</a>
    </div>

    <div class="bc-card mb-3 p-3">
        <form method="GET" action="{{ route('customer.orders.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-sm-6 col-md-4">
                <label for="status" class="form-label small mb-1">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-sm-6 col-md-auto d-flex gap-2">
                <button type="submit" class="btn btn-primary">Filter</button>
                @if ($status)
                    <a href="{{ route('customer.orders.index') }}" class="btn btn-outline-secondary">Clear</a>
                @endif
            </div>
        </form>
    </div>

    <div class="bc-card">
        @if ($orders->isEmpty())
            <div class="p-4 text-center text-muted">
                <p class="mb-3">No orders found.</p>
                <a href="{{ route('customer.orders.create') }}" class="btn btn-primary btn-sm">Place an order</a>
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-bc table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Placed</th>
                            <th>Requested for</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Total</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td class="fw-semibold">{{ $order->order_number }}</td>
                                <td class="text-nowrap">{{ $order->placed_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</td>
                                <td class="text-nowrap">{{ $order->requested_date?->format('d M Y') }}</td>
                                <td class="text-end">{{ number_format($order->totalQuantity()) }}</td>
                                <td class="text-end text-nowrap">@money($order->totalAmount())</td>
                                <td><x-status-badge :status="$order->status" type="order" /></td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('customer.orders.show', ['orderNumber' => $order->order_number]) }}" class="btn btn-outline-primary btn-sm">View</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if ($orders->hasPages())
        <div class="mt-3">{{ $orders->links() }}</div>
    @endif
@endsection
