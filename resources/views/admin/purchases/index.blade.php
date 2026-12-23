@extends('layouts.admin')

@php
    $statusVariant = ['draft' => 'secondary', 'ordered' => 'primary', 'partially_received' => 'info', 'received' => 'success', 'cancelled' => 'dark'];
    $payVariant = ['unpaid' => 'danger', 'partial' => 'warning', 'paid' => 'success'];
@endphp

@section('title', 'Purchase orders')
@section('heading', 'Purchase orders')

@section('content')
    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.purchases.index') }}" class="p-3 row g-2 align-items-end">
            <div class="col-md-3">
                <label for="status" class="form-label small mb-1">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All</option>
                    @foreach (\App\Models\PurchaseOrder::STATUSES as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucwords(str_replace('_', ' ', $status)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="supplier" class="form-label small mb-1">Supplier</label>
                <select id="supplier" name="supplier" class="form-select">
                    <option value="">All suppliers</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected((string) request('supplier') === (string) $supplier->id)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <div class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" id="payment" name="payment" value="unpaid" @checked(request('payment') === 'unpaid')>
                    <label for="payment" class="form-check-label">Only with money still owed</label>
                </div>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="{{ route('admin.purchases.index') }}" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div>

    <div class="bc-card">
        <div class="card-header-bc d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>{{ number_format($purchaseOrders->total()) }} purchase {{ \Illuminate\Support\Str::plural('order', $purchaseOrders->total()) }}</span>
            @can('create', \App\Models\PurchaseOrder::class)
                <a href="{{ route('admin.purchases.create') }}" class="btn btn-sm btn-primary">New purchase order</a>
            @endcan
        </div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead>
                    <tr><th>PO</th><th>Supplier</th><th>Date</th><th>Expected</th><th>Status</th><th>Payment</th><th class="text-end">Total</th><th class="text-end">Balance</th></tr>
                </thead>
                <tbody>
                    @forelse ($purchaseOrders as $po)
                        <tr>
                            <td class="fw-semibold"><a href="{{ route('admin.purchases.show', $po) }}" class="text-decoration-none">{{ $po->po_number }}</a></td>
                            <td>{{ $po->supplier?->name }}</td>
                            <td class="text-nowrap">{{ $po->order_date->format('d M Y') }}</td>
                            <td class="text-nowrap">{{ $po->expected_date?->format('d M Y') ?? '—' }}</td>
                            <td>@include('admin._pill', ['text' => ucwords(str_replace('_', ' ', $po->status)), 'variant' => $statusVariant[$po->status] ?? 'secondary'])</td>
                            <td>@include('admin._pill', ['text' => ucfirst($po->payment_status), 'variant' => $payVariant[$po->payment_status] ?? 'secondary'])</td>
                            <td class="text-end">@money($po->total)</td>
                            <td class="text-end">@money($po->balance())</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">No purchase orders found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $purchaseOrders->links() }}</div>
    </div>
@endsection
