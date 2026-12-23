@extends('layouts.app')

@php $variant = ['ordered' => 'primary', 'partially_received' => 'warning', 'received' => 'success', 'cancelled' => 'secondary']; @endphp

@section('title', 'My purchase orders')

@section('content')
    <h1 class="h4 mb-1">Purchase orders</h1>
    <p class="text-muted">{{ $supplier->name }}. Orders placed with you by the buying house.</p>

    <form method="GET" action="{{ route('supplier.dashboard') }}" class="row g-2 mb-3">
        <div class="col-sm-4 col-md-3">
            <label for="status" class="form-label small mb-1">Status</label>
            <select id="status" name="status" class="form-select">
                <option value="">All</option>
                @foreach (['ordered' => 'Ordered', 'partially_received' => 'Partly received', 'received' => 'Received', 'cancelled' => 'Cancelled'] as $k => $label)
                    <option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto d-flex align-items-end gap-2">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="{{ route('supplier.dashboard') }}" class="btn btn-outline-secondary">Clear</a>
        </div>
    </form>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle" style="min-width: 640px;">
                <thead><tr><th>PO</th><th>Date</th><th>Expected</th><th>Your delivery date</th><th>Status</th><th class="text-end">Total</th><th></th></tr></thead>
                <tbody>
                @forelse ($orders as $po)
                    <tr>
                        <td class="fw-semibold">{{ $po->po_number }}</td>
                        <td class="text-nowrap">{{ $po->order_date->format('d M Y') }}</td>
                        <td class="text-nowrap">{{ $po->expected_date?->format('d M Y') ?? '—' }}</td>
                        <td class="text-nowrap">{{ $po->promised_date?->format('d M Y') ?? 'Not given' }}</td>
                        <td><span class="badge text-bg-{{ $variant[$po->status] ?? 'secondary' }}">{{ ucwords(str_replace('_', ' ', $po->status)) }}</span></td>
                        <td class="text-end text-nowrap">BDT {{ number_format((float) $po->total, 2) }}</td>
                        <td class="text-end"><a href="{{ route('supplier.orders.show', $po->id) }}" class="btn btn-sm btn-outline-primary">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No purchase orders yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $orders->links() }}</div>
    </div>
@endsection
