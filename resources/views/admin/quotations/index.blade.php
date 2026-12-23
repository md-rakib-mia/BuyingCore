@extends('layouts.admin')

@php $qVariant = ['draft' => 'secondary', 'sent' => 'primary', 'accepted' => 'success', 'rejected' => 'danger']; @endphp

@section('title', 'Quotations')
@section('heading', 'Quotations')

@section('content')
    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.quotations.index') }}" class="p-3 row g-2 align-items-end">
            <div class="col-md-3">
                <label for="status" class="form-label small mb-1">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All</option>
                    @foreach (\App\Models\Quotation::LABELS as $key => $label)
                        <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="{{ route('admin.quotations.index') }}" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div>

    <div class="bc-card">
        <div class="card-header-bc d-flex justify-content-between align-items-center">
            <span>{{ number_format($quotations->total()) }} {{ \Illuminate\Support\Str::plural('quotation', $quotations->total()) }}</span>
            <a href="{{ route('admin.enquiries.index') }}" class="btn btn-sm btn-outline-secondary">Enquiries</a>
        </div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead><tr><th>Quotation</th><th>Enquiry</th><th>Buyer</th><th>Valid until</th><th class="text-end">Total</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($quotations as $quotation)
                        <tr>
                            <td class="fw-semibold"><a href="{{ route('admin.quotations.show', $quotation) }}" class="text-decoration-none">{{ $quotation->quotation_number }}</a></td>
                            <td>{{ $quotation->enquiry?->enquiry_number }}</td>
                            <td>{{ $quotation->customer?->name }}</td>
                            <td class="text-nowrap">{{ $quotation->valid_until->format('d M Y') }}</td>
                            <td class="text-end">@money($quotation->total)</td>
                            <td>@include('admin._pill', ['text' => $quotation->statusLabel(), 'variant' => $quotation->isExpired() ? 'warning' : ($qVariant[$quotation->status] ?? 'secondary')])</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">No quotations found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $quotations->links() }}</div>
    </div>
@endsection
