@extends('layouts.app')

@section('title', 'My Dashboard')

@section('content')
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
        <div>
            <h1 class="h3 mb-0">Welcome, {{ auth()->user()->name }}</h1>
            <p class="text-muted mb-0">Your orders, invoices and messages in one place.</p>
        </div>
        <a href="{{ route('customer.orders.create') }}" class="btn btn-primary">Place a new order</a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <a href="{{ route('customer.orders.index') }}" class="text-decoration-none text-reset">
                <div class="bc-card bc-stat h-100">
                    <div class="label">Active orders</div>
                    <div class="value">{{ number_format($activeOrders) }}</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('customer.invoices.index') }}" class="text-decoration-none text-reset">
                <div class="bc-card bc-stat h-100">
                    <div class="label">Unpaid invoices</div>
                    <div class="value">{{ number_format($outstandingCount) }}</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('customer.invoices.index') }}" class="text-decoration-none text-reset">
                <div class="bc-card bc-stat h-100">
                    <div class="label">Balance due</div>
                    <div class="value">@money($outstandingBalance)</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('customer.messages.index') }}" class="text-decoration-none text-reset">
                <div class="bc-card bc-stat h-100">
                    <div class="label">Unread messages</div>
                    <div class="value">{{ number_format($unreadMessages) }}</div>
                </div>
            </a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="bc-card">
                <div class="card-header-bc d-flex justify-content-between align-items-center">
                    <span>Recent orders</span>
                    <a href="{{ route('customer.orders.index') }}" class="small">View all</a>
                </div>

                @if ($recentOrders->isEmpty())
                    <div class="p-4 text-center text-muted">
                        <p class="mb-3">You have not placed an order yet.</p>
                        <a href="{{ route('customer.orders.create') }}" class="btn btn-primary btn-sm">Place your first order</a>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-bc mb-0">
                            <thead>
                                <tr>
                                    <th>Order</th>
                                    <th>Placed</th>
                                    <th class="text-end">Qty</th>
                                    <th class="text-end">Total</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($recentOrders as $order)
                                    <tr>
                                        <td><a href="{{ route('customer.orders.show', ['orderNumber' => $order->order_number]) }}" class="fw-semibold">{{ $order->order_number }}</a></td>
                                        <td class="text-nowrap">{{ $order->placed_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</td>
                                        <td class="text-end">{{ number_format($order->totalQuantity()) }}</td>
                                        <td class="text-end text-nowrap">@money($order->totalAmount())</td>
                                        <td><x-status-badge :status="$order->status" type="order" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-lg-4">
            <div class="bc-card">
                <div class="card-header-bc d-flex justify-content-between align-items-center">
                    <span>Unread notifications</span>
                    <a href="{{ route('customer.notifications.index') }}" class="small">View all</a>
                </div>

                @if ($notifications->isEmpty())
                    <div class="p-4 text-center text-muted">You are all caught up.</div>
                @else
                    <ul class="list-group list-group-flush">
                        @foreach ($notifications as $notification)
                            <li class="list-group-item">
                                <div>{{ $notification->data['message'] ?? 'You have a new notification.' }}</div>
                                <div class="small text-muted">{{ $notification->created_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
@endsection
