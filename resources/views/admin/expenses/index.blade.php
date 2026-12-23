@extends('layouts.admin')

@section('title', 'Expenses')
@section('heading', 'Expenses')

@section('content')
    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.expenses.index') }}" class="p-3 row g-2 align-items-end">
            <div class="col-md-4">
                <label for="category" class="form-label small mb-1">Category</label>
                <select id="category" name="category" class="form-select">
                    <option value="">All categories</option>
                    @foreach (\App\Models\Expense::CATEGORY_LABELS as $key => $label)
                        <option value="{{ $key }}" @selected(request('category') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <div class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" id="hide_voided" name="hide_voided" value="1" @checked(request()->boolean('hide_voided'))>
                    <label for="hide_voided" class="form-check-label">Hide voided entries</label>
                </div>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="{{ route('admin.expenses.index') }}" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div>

    <div class="bc-card">
        <div class="card-header-bc d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>{{ number_format($expenses->total()) }} {{ \Illuminate\Support\Str::plural('entry', $expenses->total()) }}</span>
            @can('create', \App\Models\Expense::class)
                <a href="{{ route('admin.expenses.create') }}" class="btn btn-sm btn-primary">Record expense</a>
            @endcan
        </div>
        <div class="table-responsive">
            <table class="table table-bc mb-0">
                <thead>
                    <tr><th>Date</th><th>Category</th><th>Description</th><th>Method</th><th class="text-end">Amount</th><th>Recorded by</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($expenses as $expense)
                        <tr class="{{ $expense->isVoided() ? 'text-muted' : '' }}">
                            <td class="text-nowrap">{{ $expense->expense_date->format('d M Y') }}</td>
                            <td>{{ $expense->categoryLabel() }}</td>
                            <td>
                                <span class="{{ $expense->isVoided() ? 'text-decoration-line-through' : '' }}">{{ $expense->description }}</span>
                                @if ($expense->order)<div class="small">Order {{ $expense->order->order_number }}</div>@endif
                                @if ($expense->supplier)<div class="small">Supplier: {{ $expense->supplier->name }}</div>@endif
                                @if ($expense->isVoided())<div class="small text-danger">Voided: {{ $expense->void_reason }}</div>@endif
                            </td>
                            <td>{{ \App\Models\Payment::METHOD_LABELS[$expense->method] ?? $expense->method }}@if ($expense->reference_number)<div class="small">{{ $expense->reference_number }}</div>@endif</td>
                            <td class="text-end {{ $expense->isVoided() ? 'text-decoration-line-through' : '' }}">@money($expense->amount)</td>
                            <td>{{ $expense->recorder?->name ?? '—' }}</td>
                            <td class="text-end" style="min-width: 220px;">
                                @can('void', $expense)
                                    <form method="POST" action="{{ route('admin.expenses.void', $expense) }}" class="d-flex gap-1" data-confirm="Void this expense? It will stop counting in all totals.">
                                        @csrf
                                        <input type="text" name="reason" class="form-control form-control-sm" placeholder="Reason" maxlength="255" required aria-label="Reason for voiding">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Void</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No expenses recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $expenses->links() }}</div>
    </div>
@endsection
