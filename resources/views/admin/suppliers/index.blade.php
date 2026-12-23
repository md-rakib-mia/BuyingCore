@extends('layouts.admin')

@section('title', 'Suppliers')
@section('heading', 'Suppliers')

@section('content')
    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.suppliers.index') }}" class="p-3 row g-2 align-items-end">
            <div class="col-md-5">
                <label for="q" class="form-label small mb-1">Search</label>
                <input type="text" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="Name or contact person" maxlength="80">
            </div>
            <div class="col-md-3">
                <label for="status" class="form-label small mb-1">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="{{ route('admin.suppliers.index') }}" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div>

    <div class="bc-card">
        <div class="card-header-bc d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>{{ number_format($suppliers->total()) }} {{ \Illuminate\Support\Str::plural('supplier', $suppliers->total()) }}</span>
            @can('create', \App\Models\Supplier::class)
                <a href="{{ route('admin.suppliers.create') }}" class="btn btn-sm btn-primary">Add supplier</a>
            @endcan
        </div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead>
                    <tr><th>Name</th><th>Type</th><th>Contact</th><th>Payment terms</th><th class="text-end">POs</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($suppliers as $supplier)
                        <tr>
                            <td class="fw-semibold"><a href="{{ route('admin.suppliers.show', $supplier) }}" class="text-decoration-none">{{ $supplier->name }}</a></td>
                            <td class="small">{{ \App\Models\Supplier::TYPE_LABELS[$supplier->type] ?? $supplier->type }}</td>
                            <td>{{ $supplier->contact_person ?? '—' }}</td>
                            <td class="small">{{ $supplier->payment_terms ?? '—' }}</td>
                            <td class="text-end">{{ number_format($supplier->purchase_orders_count) }}</td>
                            <td>@include('admin._pill', ['text' => $supplier->is_active ? 'Active' : 'Inactive', 'variant' => $supplier->is_active ? 'success' : 'secondary'])</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.suppliers.show', $supplier) }}" class="btn btn-sm btn-outline-primary">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No suppliers found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $suppliers->links() }}</div>
    </div>
@endsection
