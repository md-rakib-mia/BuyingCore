@extends('layouts.admin')

@section('title', $customer->name)
@section('heading', 'Customer: '.$customer->name)

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('admin.customers.index') }}" class="btn btn-sm btn-outline-secondary">Back to customers</a>
            @if ($customer->is_active)
                <span class="badge text-bg-success">Active</span>
            @else
                <span class="badge text-bg-secondary">Deactivated</span>
            @endif
        </div>
        @can('manageCustomer', $customer)
            <form method="POST" action="{{ route('admin.customers.toggle', $customer) }}"
                data-confirm="{{ $customer->is_active ? 'Deactivate this customer account? They will be signed out and unable to log in.' : 'Activate this customer account?' }}">
                @csrf
                <button type="submit" class="btn btn-sm {{ $customer->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                    {{ $customer->is_active ? 'Deactivate account' : 'Activate account' }}
                </button>
            </form>
        @endcan
    </div>

    @error('account')<div class="alert alert-danger">{{ $message }}</div>@enderror

    <div class="bc-card mb-3">
        <div class="card-header-bc">Account</div>
        <dl class="row mb-0 p-3">
            <dt class="col-sm-3">Name</dt>
            <dd class="col-sm-9">{{ $customer->name }}</dd>
            <dt class="col-sm-3">Email</dt>
            <dd class="col-sm-9">
                {{ $customer->email }}
                @if ($customer->email_verified_at)
                    <span class="badge text-bg-light border ms-1">Verified</span>
                @else
                    <span class="badge text-bg-warning text-dark ms-1">Not verified</span>
                @endif
            </dd>
            <dt class="col-sm-3">Username</dt>
            <dd class="col-sm-9">{{ $customer->username }}</dd>
            <dt class="col-sm-3">Phone</dt>
            <dd class="col-sm-9">{{ $customer->phone ?: 'Not provided' }}</dd>
            <dt class="col-sm-3">Joined</dt>
            <dd class="col-sm-9">{{ $customer->created_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</dd>
            <dt class="col-sm-3">Last sign-in</dt>
            <dd class="col-sm-9 mb-0">{{ $customer->last_login_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') ?? 'Never' }}</dd>
        </dl>
    </div>

    <div class="bc-card mb-3">
        <div class="card-header-bc">Orders</div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead>
                    <tr><th>Order</th><th>Placed</th><th class="text-end">Qty</th><th class="text-end">Amount</th><th>Status</th></tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr>
                            <td>
                                @can('view', $order)
                                    <a href="{{ route('admin.orders.show', $order) }}" class="fw-semibold text-decoration-none">{{ $order->order_number }}</a>
                                @else
                                    {{ $order->order_number }}
                                @endcan
                            </td>
                            <td class="text-nowrap">{{ $order->placed_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</td>
                            <td class="text-end">{{ number_format($order->totalQuantity()) }}</td>
                            <td class="text-end text-nowrap">@money($order->totalAmount())</td>
                            <td><x-status-badge :status="$order->status" type="order" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">This customer has not placed any orders.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($orders->hasPages())
            <div class="p-3 border-top">{{ $orders->links() }}</div>
        @endif
    </div>

    <div class="bc-card">
        <div class="card-header-bc">Recent invoices</div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead>
                    <tr><th>Invoice</th><th>Due</th><th class="text-end">Total</th><th class="text-end">Balance</th><th>Status</th></tr>
                </thead>
                <tbody>
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td>
                                @can('viewAny', \App\Models\Invoice::class)
                                    <a href="{{ route('admin.invoices.show', $invoice) }}" class="fw-semibold text-decoration-none">{{ $invoice->invoice_number }}</a>
                                @else
                                    {{ $invoice->invoice_number }}
                                @endcan
                            </td>
                            <td class="text-nowrap">{{ $invoice->due_date?->format('d M Y') ?? '-' }}</td>
                            <td class="text-end text-nowrap">@money($invoice->total)</td>
                            <td class="text-end text-nowrap">@money($invoice->balance())</td>
                            <td>
                                @if ($invoice->isCancelled())
                                    <x-status-badge status="cancelled" type="invoice" />
                                @else
                                    <x-status-badge :status="$invoice->isOverdue() ? 'overdue' : $invoice->payment_status" type="payment" />
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">No issued invoices for this customer.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
