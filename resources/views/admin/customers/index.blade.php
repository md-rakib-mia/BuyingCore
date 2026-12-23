@extends('layouts.admin')

@section('title', 'Customers')
@section('heading', 'Customers')

@section('content')
    @php
        $activeFilters = array_filter($filters, fn ($v) => $v !== null && $v !== '');
    @endphp

    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.customers.index') }}" class="p-3">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-6">
                    <label for="flt-q" class="form-label small mb-1">Search</label>
                    <input type="search" id="flt-q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" maxlength="100" placeholder="Name, email, username or exact phone number">
                </div>
                <div class="col-6 col-md-3">
                    <label for="flt-active" class="form-label small mb-1">Account</label>
                    <select id="flt-active" name="active" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="1" @selected(($filters['active'] ?? null) === '1')>Active</option>
                        <option value="0" @selected(($filters['active'] ?? null) === '0')>Deactivated</option>
                    </select>
                </div>
                <div class="col-6 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill">Filter</button>
                    @if ($activeFilters !== [])
                        <a href="{{ route('admin.customers.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
                    @endif
                </div>
            </div>
        </form>
    </div>

    <div class="bc-card">
        <div class="card-header-bc">{{ number_format($customers->total()) }} {{ \Illuminate\Support\Str::plural('customer', $customers->total()) }}</div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Username</th>
                        <th class="text-end">Orders</th>
                        <th>Joined</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($customers as $customer)
                        <tr>
                            <td><a href="{{ route('admin.customers.show', $customer) }}" class="fw-semibold text-decoration-none">{{ $customer->name }}</a></td>
                            <td>{{ $customer->email }}</td>
                            <td>{{ $customer->username }}</td>
                            <td class="text-end">{{ number_format($customer->orders_count) }}</td>
                            <td class="text-nowrap">{{ $customer->created_at?->timezone('Asia/Dhaka')->format('d M Y') }}</td>
                            <td>
                                @if ($customer->is_active)
                                    <span class="badge text-bg-success">Active</span>
                                @else
                                    <span class="badge text-bg-secondary">Deactivated</span>
                                @endif
                            </td>
                            <td class="text-end"><a href="{{ route('admin.customers.show', $customer) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No customers match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($customers->hasPages())
            <div class="p-3 border-top">{{ $customers->links() }}</div>
        @endif
    </div>
@endsection
