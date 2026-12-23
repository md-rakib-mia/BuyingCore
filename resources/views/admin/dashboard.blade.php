@extends('layouts.admin')

@section('title', 'Dashboard')
@section('heading', 'Dashboard')

@push('head')
    {{-- Loaded in <head> on purpose: public/js/app.js builds the charts immediately when it runs (end of <body>),
         so Chart.js must already exist. A script pushed to the "scripts" stack would load after app.js. --}}
    @if ($can['orders'])
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" nonce="{{ $cspNonce }}"></script>
    @endif
@endpush

@section('content')
    @php
        if ($can['orders']) {
            $perDayConfig = [
                'type' => 'line',
                'data' => [
                    'labels' => $chart['labels'],
                    'datasets' => [[
                        'label' => 'Orders placed',
                        'data' => $chart['orders'],
                        'borderColor' => '#0b5d6b',
                        'backgroundColor' => 'rgba(11, 93, 107, 0.15)',
                        'fill' => true,
                        'tension' => 0.3,
                    ]],
                ],
                'options' => [
                    'responsive' => true,
                    'maintainAspectRatio' => false,
                    'plugins' => ['legend' => ['display' => false]],
                    'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
                ],
            ];

            $statusConfig = [
                'type' => 'bar',
                'data' => [
                    'labels' => $chart['statusLabels'],
                    'datasets' => [[
                        'label' => 'Orders',
                        'data' => $chart['statusCounts'],
                        'backgroundColor' => ['#6c757d', '#0dcaf0', '#0b5d6b', '#e8a33d', '#198754', '#dc3545'],
                    ]],
                ],
                'options' => [
                    'responsive' => true,
                    'maintainAspectRatio' => false,
                    'plugins' => ['legend' => ['display' => false]],
                    'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
                ],
            ];
        }
    @endphp

    <div class="row g-3 mb-3">
        @if ($can['orders'])
            <div class="col-6 col-lg-3">
                <a href="{{ route('admin.orders.index') }}" class="text-decoration-none text-reset">
                    <div class="bc-card bc-stat h-100">
                        <div class="label">Orders today</div>
                        <div class="value">{{ $ordersToday }}</div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="{{ route('admin.orders.index', ['status' => 'placed']) }}" class="text-decoration-none text-reset">
                    <div class="bc-card bc-stat h-100">
                        <div class="label">Awaiting production</div>
                        <div class="value">{{ (int) ($byStatus['placed'] ?? 0) }}</div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="{{ route('admin.orders.index', ['status' => 'in_production']) }}" class="text-decoration-none text-reset">
                    <div class="bc-card bc-stat h-100">
                        <div class="label">In production</div>
                        <div class="value">{{ (int) ($byStatus['in_production'] ?? 0) }}</div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="{{ route('admin.orders.index', ['status' => 'ready']) }}" class="text-decoration-none text-reset">
                    <div class="bc-card bc-stat h-100">
                        <div class="label">Ready to dispatch</div>
                        <div class="value">{{ (int) ($byStatus['ready'] ?? 0) }}</div>
                    </div>
                </a>
            </div>
        @endif

        @if ($can['deliveries'])
            <div class="col-6 col-lg-3">
                <a href="{{ route('admin.deliveries.index', ['delayed' => 1]) }}" class="text-decoration-none text-reset">
                    <div class="bc-card bc-stat h-100">
                        <div class="label">Delayed deliveries</div>
                        <div class="value {{ $delayedCount > 0 ? 'text-danger' : '' }}">{{ $delayedCount }}</div>
                    </div>
                </a>
            </div>
        @endif

        @if ($can['invoices'])
            <div class="col-6 col-lg-3">
                <a href="{{ route('admin.invoices.index') }}" class="text-decoration-none text-reset">
                    <div class="bc-card bc-stat h-100">
                        <div class="label">Outstanding ({{ $outstandingCount }} invoices)</div>
                        <div class="value">@money($outstandingBalance)</div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="{{ route('admin.invoices.index') }}" class="text-decoration-none text-reset">
                    <div class="bc-card bc-stat h-100">
                        <div class="label">Overdue invoices</div>
                        <div class="value {{ $overdueCount > 0 ? 'text-danger' : '' }}">{{ $overdueCount }}</div>
                    </div>
                </a>
            </div>
        @endif

        @if ($can['payments'])
            <div class="col-6 col-lg-3">
                <div class="bc-card bc-stat h-100">
                    <div class="label">Received, last 30 days</div>
                    <div class="value">@money($received30)</div>
                </div>
            </div>
        @endif

        @if ($can['messages'])
            <div class="col-6 col-lg-3">
                <a href="{{ route('admin.messages.index') }}" class="text-decoration-none text-reset">
                    <div class="bc-card bc-stat h-100">
                        <div class="label">Unread messages</div>
                        <div class="value">{{ $unreadMessages }}</div>
                    </div>
                </a>
            </div>
        @endif

        @if ($can['orders'])
            <div class="col-6 col-lg-3">
                <a href="{{ route('admin.ta.index', ['show' => 'overdue']) }}" class="text-decoration-none text-reset">
                    <div class="bc-card bc-stat h-100">
                        <div class="label">Overdue T&amp;A milestones</div>
                        <div class="value {{ $overdueTa > 0 ? 'text-danger' : '' }}">{{ $overdueTa }}</div>
                    </div>
                </a>
            </div>
        @endif

        @if ($can['followups'])
            <div class="col-6 col-lg-3">
                <a href="{{ route('admin.followups.index') }}" class="text-decoration-none text-reset">
                    <div class="bc-card bc-stat h-100">
                        <div class="label">Follow-ups due in 7 days</div>
                        <div class="value">{{ $dueTasks }}</div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="{{ route('admin.followups.index') }}" class="text-decoration-none text-reset">
                    <div class="bc-card bc-stat h-100">
                        <div class="label">Overdue follow-ups</div>
                        <div class="value {{ $overdueTasks > 0 ? 'text-danger' : '' }}">{{ $overdueTasks }}</div>
                    </div>
                </a>
            </div>
        @endif
    </div>

    @if ($can['orders'])
        <div class="row g-3 mb-3">
            <div class="col-lg-7">
                <div class="bc-card h-100">
                    <div class="card-header-bc">Orders placed, last 14 days</div>
                    <div class="p-3" style="height: 280px;">
                        <canvas data-chart="{{ json_encode($perDayConfig) }}" role="img" aria-label="Orders placed per day over the last 14 days"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="bc-card h-100">
                    <div class="card-header-bc">Orders by status</div>
                    <div class="p-3" style="height: 280px;">
                        <canvas data-chart="{{ json_encode($statusConfig) }}" role="img" aria-label="Number of orders in each status"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="bc-card">
            <div class="card-header-bc d-flex justify-content-between align-items-center">
                <span>Recent orders</span>
                <a href="{{ route('admin.orders.index') }}" class="btn btn-sm btn-outline-primary">All orders</a>
            </div>
            <div class="table-responsive">
                <table class="table table-bc table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Customer</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Amount</th>
                            <th>Status</th>
                            <th>Placed</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recentOrders as $order)
                            <tr>
                                <td><a href="{{ route('admin.orders.show', $order) }}" class="fw-semibold text-decoration-none">{{ $order->order_number }}</a></td>
                                <td>{{ $order->customer_name }}</td>
                                <td class="text-end">{{ number_format($order->totalQuantity()) }}</td>
                                <td class="text-end">@money($order->totalAmount())</td>
                                <td><x-status-badge :status="$order->status" type="order" /></td>
                                <td class="text-nowrap">{{ $order->placed_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No orders yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if (! in_array(true, $can, true))
        <div class="bc-card p-4 text-muted">You have no modules assigned yet. Ask an administrator to grant you access.</div>
    @endif
@endsection
