@extends('layouts.app')

@section('title', $po->po_number)

@section('content')
    <div class="mb-3"><a href="{{ route('supplier.dashboard') }}" class="btn btn-sm btn-outline-secondary">Back to orders</a></div>

    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap justify-content-between gap-2">
            <strong>{{ $po->po_number }}</strong>
            <span class="badge text-bg-secondary">{{ ucwords(str_replace('_', ' ', $po->status)) }}</span>
        </div>
        <dl class="row p-3 mb-0">
            <dt class="col-sm-4">Supplier</dt><dd class="col-sm-8">{{ $supplier->name }}</dd>
            <dt class="col-sm-4">Order date</dt><dd class="col-sm-8">{{ $po->order_date->format('d M Y') }}</dd>
            <dt class="col-sm-4">Expected by</dt><dd class="col-sm-8">{{ $po->expected_date?->format('d M Y') ?? '—' }}</dd>
            <dt class="col-sm-4">Your delivery date</dt>
            <dd class="col-sm-8 mb-0">{{ $po->promised_date?->format('d M Y') ?? 'Not given yet' }}
                @if ($po->supplier_confirmed_at)<span class="text-muted small">(saved {{ $po->supplier_confirmed_at->format('d M Y H:i') }})</span>@endif
            </dd>
        </dl>
    </div>

    <div class="card mb-3">
        <div class="card-header">Items</div>
        <div class="table-responsive">
            <table class="table mb-0 align-middle" style="min-width: 560px;">
                <thead><tr><th>#</th><th>Item</th><th>Unit</th><th class="text-end">Ordered</th><th class="text-end">Received</th><th class="text-end">Unit price</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                @foreach ($po->items as $item)
                    <tr>
                        <td>{{ $loop->iteration }}</td><td>{{ $item->description }}</td><td>{{ $item->unit }}</td>
                        <td class="text-end">{{ number_format($item->quantity) }}</td>
                        <td class="text-end">{{ number_format($item->received_quantity) }}</td>
                        <td class="text-end text-nowrap">{{ number_format((float) $item->unit_cost, 2) }}</td>
                        <td class="text-end text-nowrap">{{ number_format((float) $item->line_total, 2) }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr><th colspan="6" class="text-end">Total (BDT)</th><th class="text-end text-nowrap">{{ number_format((float) $po->total, 2) }}</th></tr></tfoot>
            </table>
        </div>
    </div>

    @if ($po->canReceive())
        <div class="card" style="max-width: 520px;">
            <div class="card-header">Confirm your delivery date</div>
            <form method="POST" action="{{ route('supplier.orders.confirm', $po->id) }}" class="p-3">
                @csrf
                <label for="promised_date" class="form-label">When will you deliver?</label>
                <input type="date" id="promised_date" name="promised_date" value="{{ old('promised_date', $po->promised_date?->toDateString()) }}" min="{{ today()->toDateString() }}" max="{{ today()->addDays(365)->toDateString() }}" required class="form-control mb-2 @error('promised_date') is-invalid @enderror">
                @error('promised_date')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                <button type="submit" class="btn btn-primary">Save delivery date</button>
                <div class="form-text">You can change it until the goods are fully received.</div>
            </form>
        </div>
    @endif
@endsection
