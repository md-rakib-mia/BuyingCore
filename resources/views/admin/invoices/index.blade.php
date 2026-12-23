@extends('layouts.admin')

@section('title', 'Invoices')
@section('heading', 'Invoices')

@section('content')
    @php
        $activeFilters = array_filter($filters, fn ($v) => $v !== null && $v !== '' && $v !== false && $v !== '0' && $v !== 0);
        $overdueOnly = (bool) ($filters['overdue'] ?? false);
    @endphp

    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.invoices.index') }}" class="p-3">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label for="flt-q" class="form-label small mb-1">Search</label>
                    <input type="search" id="flt-q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" maxlength="60" placeholder="Invoice #, order # or customer">
                </div>
                <div class="col-6 col-md-2">
                    <label for="flt-status" class="form-label small mb-1">Invoice status</label>
                    <select id="flt-status" name="status" class="form-select form-select-sm">
                        <option value="">All</option>
                        @foreach (['draft' => 'Draft', 'issued' => 'Issued', 'cancelled' => 'Cancelled'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="flt-pay" class="form-label small mb-1">Payment</label>
                    <select id="flt-pay" name="payment_status" class="form-select form-select-sm">
                        <option value="">All</option>
                        @foreach (['unpaid' => 'Unpaid', 'partial' => 'Partially paid', 'paid' => 'Paid'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['payment_status'] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <div class="form-check mb-1">
                        <input type="checkbox" class="form-check-input" id="flt-overdue" name="overdue" value="1" @checked($overdueOnly)>
                        <label class="form-check-label small" for="flt-overdue">Overdue only</label>
                    </div>
                </div>
                <div class="col-6 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill">Filter</button>
                    @if ($activeFilters !== [])
                        <a href="{{ route('admin.invoices.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
                    @endif
                </div>
            </div>
        </form>
    </div>

    <div class="bc-card">
        <div class="card-header-bc">{{ number_format($invoices->total()) }} {{ \Illuminate\Support\Str::plural('invoice', $invoices->total()) }}</div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Due</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Balance</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td><a href="{{ route('admin.invoices.show', $invoice) }}" class="fw-semibold text-decoration-none">{{ $invoice->invoice_number }}</a></td>
                            <td>{{ $invoice->order?->order_number }}</td>
                            <td>{{ $invoice->customer?->name }}</td>
                            <td class="text-nowrap">{{ $invoice->due_date?->format('d M Y') ?? '-' }}</td>
                            <td class="text-end text-nowrap">@money($invoice->total)</td>
                            <td class="text-end text-nowrap">@money($invoice->amount_paid)</td>
                            <td class="text-end text-nowrap">@money($invoice->balance())</td>
                            <td class="text-nowrap">
                                @if ($invoice->isIssued())
                                    <x-status-badge status="issued" type="invoice" />
                                    <x-status-badge :status="$invoice->isOverdue() ? 'overdue' : $invoice->payment_status" type="payment" />
                                @else
                                    <x-status-badge :status="$invoice->status" type="invoice" />
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.invoices.show', $invoice) }}" class="btn btn-sm btn-outline-primary">View</a>
                                @can('update', $invoice)
                                    <a href="{{ route('admin.invoices.edit', $invoice) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted py-4">No invoices match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($invoices->hasPages())
            <div class="p-3 border-top">{{ $invoices->links() }}</div>
        @endif
    </div>
@endsection
