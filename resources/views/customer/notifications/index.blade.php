@extends('layouts.app')

@section('title', 'Notifications')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
        <h1 class="h3 mb-0">Notifications</h1>
        @if ($notifications->isNotEmpty())
            <form method="POST" action="{{ route('customer.notifications.read-all') }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary btn-sm">Mark all as read</button>
            </form>
        @endif
    </div>

    <div class="bc-card">
        @if ($notifications->isEmpty())
            <div class="p-4 text-center text-muted">You have no notifications.</div>
        @else
            <ul class="list-group list-group-flush">
                @foreach ($notifications as $notification)
                    @php
                        $data = is_array($notification->data) ? $notification->data : [];
                        // The notification classes store order_number / invoice_number (no ready-made URL), so the
                        // target link is built from those keys and only when one of them is present.
                        $target = null;
                        if (! empty($data['order_number'])) {
                            $target = route('customer.orders.show', ['orderNumber' => $data['order_number']]);
                        } elseif (! empty($data['quotation_number'])) {
                            $target = route('customer.quotations.show', ['quotationNumber' => $data['quotation_number']]);
                        } elseif (! empty($data['invoice_number'])) {
                            $target = route('customer.invoices.show', ['invoiceNumber' => $data['invoice_number']]);
                        }
                        $unread = $notification->read_at === null;
                    @endphp
                    <li class="list-group-item d-flex flex-column flex-sm-row justify-content-between gap-2 {{ $unread ? 'bg-light' : '' }}">
                        <div>
                            <div class="{{ $unread ? 'fw-semibold' : '' }}">
                                @if ($unread)<span class="badge text-bg-warning me-1">New</span>@endif
                                {{ $data['message'] ?? 'You have a new notification.' }}
                            </div>
                            <div class="small text-muted">{{ $notification->created_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</div>
                        </div>
                        <div class="d-flex gap-2 align-items-start flex-shrink-0">
                            @if ($target)
                                <a href="{{ $target }}" class="btn btn-outline-primary btn-sm">View</a>
                            @endif
                            @if ($unread)
                                <form method="POST" action="{{ route('customer.notifications.read', ['id' => $notification->id]) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-secondary btn-sm">Mark as read</button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    @if ($notifications->hasPages())
        <div class="mt-3">{{ $notifications->links() }}</div>
    @endif
@endsection
