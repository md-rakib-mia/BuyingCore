@extends('layouts.admin')

@section('title', 'Production')
@section('heading', 'Production')

@section('content')
    <div class="bc-card">
        <div class="card-header-bc">Orders in the production pipeline <span class="text-muted fw-normal small">(Placed, In Production, Ready; earliest requested date first)</span></div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Status</th>
                        <th>Requested</th>
                        <th class="text-end">Ordered</th>
                        <th class="text-end">Produced</th>
                        <th style="min-width: 140px;">Progress</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        @php
                            $ordered = $order->totalQuantity();
                            $made = (int) ($produced[$order->id] ?? 0);
                            $pct = $ordered > 0 ? min(100, intdiv($made * 100, $ordered)) : 0;
                        @endphp
                        <tr>
                            <td>
                                @can('view', $order)
                                    <a href="{{ route('admin.orders.show', $order) }}" class="fw-semibold text-decoration-none">{{ $order->order_number }}</a>
                                @else
                                    <span class="fw-semibold">{{ $order->order_number }}</span>
                                @endcan
                            </td>
                            <td>{{ $order->customer_name }}</td>
                            <td><x-status-badge :status="$order->status" type="order" /></td>
                            <td class="text-nowrap">{{ $order->requested_date?->format('d M Y') }}</td>
                            <td class="text-end">{{ number_format($ordered) }}</td>
                            <td class="text-end">{{ number_format($made) }}</td>
                            <td>
                                <div class="progress bc-progress" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Produced {{ $pct }} percent">
                                    <div class="progress-bar" style="width: {{ $pct }}%;"></div>
                                </div>
                                <div class="small text-muted">{{ $pct }}%</div>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.production.show', $order) }}" class="btn btn-sm btn-primary">Open</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">No orders are waiting for production.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($orders->hasPages())
            <div class="p-3 border-top">{{ $orders->links() }}</div>
        @endif
    </div>
@endsection
