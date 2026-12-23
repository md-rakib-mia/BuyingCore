@extends('layouts.admin')

@php $variant = ['paid' => 'success', 'review' => 'danger', 'failed' => 'secondary', 'cancelled' => 'secondary', 'initiated' => 'warning']; @endphp

@section('title', 'Online payments')
@section('heading', 'Online payments')

@section('content')
    @if ($reviewCount > 0)
        <div class="alert alert-danger">{{ $reviewCount }} online {{ \Illuminate\Support\Str::plural('payment', $reviewCount) }} need review: the gateway took money that could not be applied to the invoice. Check the note, then refund or record it by hand.</div>
    @endif

    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.online-payments.index') }}" class="p-3 row g-2 align-items-end">
            <div class="col-md-4">
                <label for="status" class="form-label small mb-1">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All</option>
                    @foreach (\App\Models\GatewayPayment::LABELS as $k => $label)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2"><button type="submit" class="btn btn-primary">Filter</button><a href="{{ route('admin.online-payments.index') }}" class="btn btn-outline-secondary">Clear</a></div>
        </form>
    </div>

    <div class="bc-card">
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0" style="min-width: 760px;">
                <thead><tr><th>Started</th><th>Gateway</th><th>Invoice</th><th>Customer</th><th class="text-end">Amount</th><th>Status</th><th>Gateway ref</th><th>Note</th></tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td class="text-nowrap">{{ $r->created_at->format('d M Y H:i') }}</td>
                        <td class="text-nowrap">{{ $r->provider === 'aamarpay' ? 'aamarPay' : 'SSLCommerz' }}</td>
                        <td>@if ($r->invoice)<a href="{{ route('admin.invoices.show', $r->invoice) }}" class="text-decoration-none">{{ $r->invoice->invoice_number }}</a>@endif</td>
                        <td>{{ $r->user?->name }}</td>
                        <td class="text-end text-nowrap">@money($r->amount)</td>
                        <td>@include('admin._pill', ['text' => $r->statusLabel(), 'variant' => $variant[$r->status] ?? 'secondary'])</td>
                        <td class="small text-nowrap">{{ $r->tran_id }}@if ($r->val_id)<div class="text-muted">val {{ $r->val_id }}</div>@endif</td>
                        <td class="small">{{ $r->note ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No online payment attempts yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $rows->links() }}</div>
    </div>
@endsection
