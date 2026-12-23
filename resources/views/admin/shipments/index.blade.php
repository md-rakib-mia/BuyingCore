@extends('layouts.admin')

@section('title', 'Shipments')
@section('heading', 'Export shipments')

@section('content')
    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.shipments.index') }}" class="p-3 row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label for="status" class="form-label small mb-1">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All</option>
                    @foreach (\App\Models\ExportShipment::STATUS_LABELS as $key => $label)
                        <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="{{ route('admin.shipments.index') }}" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div>

    <div class="bc-card">
        <div class="card-header-bc">{{ number_format($shipments->total()) }} {{ \Illuminate\Support\Str::plural('shipment', $shipments->total()) }}
            <span class="text-muted small ms-2">Start a new one from an open L/C.</span></div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead><tr><th>Shipment</th><th>Invoice</th><th>L/C</th><th>Buyer</th><th class="text-end">Total</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($shipments as $s)
                        <tr>
                            <td class="fw-semibold">{{ $s->shipment_number }}</td>
                            <td>{{ $s->invoice_number ?? '—' }}</td>
                            <td>{{ $s->exportLc?->lc_number }}</td>
                            <td>{{ $s->customer?->name }}</td>
                            <td class="text-end text-nowrap">{{ $s->currency }} {{ number_format((float) $s->total, 2) }}</td>
                            <td>@include('admin._pill', ['text' => $s->statusLabel(), 'variant' => $s->badgeClass()])</td>
                            <td class="text-end"><a href="{{ route('admin.shipments.show', $s) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No shipments yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $shipments->links() }}</div>
    </div>
@endsection
