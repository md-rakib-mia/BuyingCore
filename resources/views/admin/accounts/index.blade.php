@extends('layouts.admin')

@php
    $net = $summary['net_cash'];
    $accrual = $summary['accrual_result'];
    $negative = fn ($v) => \App\Support\Money::compare($v, '0.00') < 0;
@endphp

@section('title', 'Accounts')
@section('heading', 'Accounts summary')

@section('content')
    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.accounts.index') }}" class="p-3 row g-2 align-items-end">
            <div class="col-md-3">
                <label for="from" class="form-label small mb-1">From</label>
                <input type="date" id="from" name="from" value="{{ $from }}" class="form-control">
            </div>
            <div class="col-md-3">
                <label for="to" class="form-label small mb-1">To</label>
                <input type="date" id="to" name="to" value="{{ $to }}" class="form-control">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Show</button>
                <a href="{{ route('admin.accounts.index') }}" class="btn btn-outline-secondary">This month</a>
            </div>
        </form>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="bc-card h-100">
                <div class="card-header-bc">Money in (cash basis)</div>
                <div class="p-3">
                    <div class="fs-4 fw-semibold">@money($summary['money_in'])</div>
                    <div class="small text-muted">Customer payments received, {{ $from }} to {{ $to }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="bc-card h-100">
                <div class="card-header-bc">Money out (cash basis)</div>
                <div class="p-3">
                    <div class="fs-4 fw-semibold">@money($summary['money_out'])</div>
                    <div class="small text-muted">Supplier payments @money($summary['supplier_paid']) + expenses @money($summary['expenses'])</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="bc-card h-100">
                <div class="card-header-bc">Net cash</div>
                <div class="p-3">
                    <div class="fs-4 fw-semibold {{ $negative($net) ? 'text-danger' : 'text-success' }}">@money($net)</div>
                    <div class="small text-muted">{{ $negative($net) ? 'More went out than came in.' : 'More came in than went out.' }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="bc-card h-100">
                <div class="card-header-bc">Profit and loss (accrual view)</div>
                <dl class="row p-3 mb-0">
                    <dt class="col-7">Invoiced (issued invoices)</dt><dd class="col-5 text-end">@money($summary['invoiced'])</dd>
                    <dt class="col-7">Purchase orders placed</dt><dd class="col-5 text-end">@money($summary['purchased'])</dd>
                    <dt class="col-7">Expenses</dt><dd class="col-5 text-end">@money($summary['expenses'])</dd>
                    <dt class="col-7">Result</dt><dd class="col-5 text-end fw-semibold {{ $negative($accrual) ? 'text-danger' : 'text-success' }}">@money($accrual)</dd>
                </dl>
                <div class="px-3 pb-3 small text-muted">Invoiced minus purchases and expenses in the period. Salary is only counted if you record it as an expense. This is a management view, not a tax return.</div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="bc-card h-100">
                <div class="card-header-bc">Owed right now</div>
                <dl class="row p-3 mb-0">
                    <dt class="col-7">Customers owe us (receivable)</dt><dd class="col-5 text-end fw-semibold">@money($summary['receivable'])</dd>
                    <dt class="col-7">We owe suppliers (payable)</dt><dd class="col-5 text-end fw-semibold">@money($summary['payable'])</dd>
                </dl>
                <div class="px-3 pb-3 small text-muted">As of today, across all dates: issued invoices not fully paid, and placed purchase orders not fully paid.</div>
            </div>
        </div>
    </div>

    <div class="bc-card">
        <div class="card-header-bc">Expenses by category</div>
        <div class="table-responsive">
            <table class="table table-bc mb-0">
                <thead><tr><th>Category</th><th class="text-end">Total</th></tr></thead>
                <tbody>
                    @foreach ($summary['expenses_by_category'] as $row)
                        <tr><td>{{ $row['label'] }}</td><td class="text-end">@money($row['total'])</td></tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th>All categories</th><th class="text-end">@money($summary['expenses'])</th></tr></tfoot>
            </table>
        </div>
    </div>
@endsection
