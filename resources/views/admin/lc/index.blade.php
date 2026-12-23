@extends('layouts.admin')

@section('title', 'L/Cs')
@section('heading', 'Export L/Cs')

@section('content')
    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.lc.index') }}" class="p-3 row g-2 align-items-end">
            <div class="col-12 col-md-5">
                <label for="q" class="form-label small mb-1">Search</label>
                <input type="text" id="q" name="q" value="{{ $q }}" class="form-control" placeholder="L/C number or buyer" maxlength="60">
            </div>
            <div class="col-12 col-md-3">
                <label for="status" class="form-label small mb-1">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All</option>
                    @foreach (\App\Models\ExportLc::STATUS_LABELS as $key => $label)
                        <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="{{ route('admin.lc.index') }}" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div>

    <div class="bc-card">
        <div class="card-header-bc d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>{{ number_format($lcs->total()) }} {{ \Illuminate\Support\Str::plural('L/C', $lcs->total()) }}</span>
            @can('create', \App\Models\ExportLc::class)
                <a href="{{ route('admin.lc.create') }}" class="btn btn-sm btn-primary">Record L/C</a>
            @endcan
        </div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead><tr><th>L/C number</th><th>Buyer</th><th class="text-end">Amount</th><th>Latest shipment</th><th>Expiry</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($lcs as $lc)
                        <tr>
                            <td class="fw-semibold"><a href="{{ route('admin.lc.show', $lc) }}" class="text-decoration-none">{{ $lc->lc_number }}</a><div class="small text-muted">{{ $lc->kindLabel() }}</div></td>
                            <td>{{ $lc->customer?->name }}</td>
                            <td class="text-end text-nowrap">{{ $lc->currency }} {{ number_format((float) $lc->amount, 2) }}</td>
                            <td class="text-nowrap">{{ $lc->latest_shipment_date->format('d M Y') }}</td>
                            <td class="text-nowrap">{{ $lc->expiry_date->format('d M Y') }}</td>
                            <td>
                                @include('admin._pill', ['text' => $lc->statusLabel(), 'variant' => $lc->isOpen() ? 'success' : 'secondary'])
                                @if ($lc->needsAttention())
                                    @include('admin._pill', ['text' => 'Dates close', 'variant' => 'warning'])
                                @endif
                            </td>
                            <td class="text-end"><a href="{{ route('admin.lc.show', $lc) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No L/Cs found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $lcs->links() }}</div>
    </div>
@endsection
