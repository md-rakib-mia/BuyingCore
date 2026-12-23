@extends('layouts.admin')

@section('title', $supplier->name)
@section('heading', $supplier->name)

@section('content')
    <div class="mb-3 d-flex flex-wrap gap-2">
        <a href="{{ route('admin.suppliers.index') }}" class="btn btn-sm btn-outline-secondary">Back to suppliers</a>
        @can('update', $supplier)
            <a href="{{ route('admin.suppliers.edit', $supplier) }}" class="btn btn-sm btn-outline-primary">Edit</a>
        @endcan
        @can('create', \App\Models\PurchaseOrder::class)
            @if ($supplier->is_active)
                <a href="{{ route('admin.purchases.create', ['supplier' => $supplier->id]) }}" class="btn btn-sm btn-primary">New purchase order</a>
            @endif
        @endcan
        @can('toggle', $supplier)
            <form method="POST" action="{{ route('admin.suppliers.toggle', $supplier) }}" class="d-inline" data-confirm="{{ $supplier->is_active ? 'Deactivate this supplier?' : 'Activate this supplier?' }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-{{ $supplier->is_active ? 'danger' : 'success' }}">{{ $supplier->is_active ? 'Deactivate' : 'Activate' }}</button>
            </form>
        @endcan
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="bc-card h-100">
                <div class="card-header-bc">Details</div>
                <dl class="p-3 mb-0 small">
                    <dt>Status</dt>
                    <dd>@include('admin._pill', ['text' => $supplier->is_active ? 'Active' : 'Inactive', 'variant' => $supplier->is_active ? 'success' : 'secondary'])</dd>
                    <dt>Type</dt><dd>{{ \App\Models\Supplier::TYPE_LABELS[$supplier->type] ?? $supplier->type }}</dd>
                    <dt>Contact person</dt><dd>{{ $supplier->contact_person ?? '—' }}</dd>
                    <dt>Phone</dt><dd>{{ $supplier->phone ?? '—' }}</dd>
                    <dt>Email</dt><dd>{{ $supplier->email ?? '—' }}</dd>
                    <dt>Address</dt><dd style="white-space: pre-line;">{{ $supplier->address ?? '—' }}</dd>
                    <dt>Payment terms</dt><dd>{{ $supplier->payment_terms ?? '—' }}</dd>
                    <dt>Notes</dt><dd style="white-space: pre-line;" class="mb-0">{{ $supplier->notes ?? '—' }}</dd>
                </dl>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="bc-card h-100">
                <div class="card-header-bc">Recent purchase orders</div>
                <div class="table-responsive">
                    <table class="table table-bc mb-0">
                        <thead><tr><th>PO</th><th>Date</th><th>Status</th><th class="text-end">Total</th><th class="text-end">Paid</th></tr></thead>
                        <tbody>
                            @forelse ($supplier->purchaseOrders as $po)
                                <tr>
                                    <td><a href="{{ route('admin.purchases.show', $po) }}" class="text-decoration-none">{{ $po->po_number }}</a></td>
                                    <td class="text-nowrap">{{ $po->order_date->format('d M Y') }}</td>
                                    <td>{{ ucwords(str_replace('_', ' ', $po->status)) }}</td>
                                    <td class="text-end">@money($po->total)</td>
                                    <td class="text-end">@money($po->amount_paid)</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">No purchase orders yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @if ($supplier->isFactory())
        @php $badge = ['valid' => ['success', 'Certificates valid'], 'expiring' => ['warning', 'Certificate expiring soon'], 'expired' => ['danger', 'Certificates expired'], 'none' => ['secondary', 'No certificate on record']][$compliance]; @endphp
        <div class="row g-3 mt-0">
            <div class="col-lg-5">
                <div class="bc-card h-100">
                    <div class="card-header-bc">Capacity</div>
                    <form method="POST" action="{{ route('admin.suppliers.capacity', $supplier) }}" class="p-3">
                        @csrf
                        <x-field name="lines_count" label="Production lines" :value="$supplier->lines_count" inputmode="numeric" maxlength="10" />
                        <x-field name="workers_count" label="Workers" :value="$supplier->workers_count" inputmode="numeric" maxlength="10" />
                        <x-field name="daily_capacity_pcs" label="Output per day (pcs)" :value="$supplier->daily_capacity_pcs" inputmode="numeric" maxlength="10" help="Used for a rough warning when you assign this factory to an order. Leave empty if unknown." />
                        <button type="submit" class="btn btn-sm btn-primary">Save capacity</button>
                    </form>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="bc-card h-100">
                    <div class="card-header-bc d-flex justify-content-between align-items-center">
                        <span>Compliance certificates</span>
                        @include('admin._pill', ['text' => $badge[1], 'variant' => $badge[0]])
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bc mb-0" style="min-width: 520px;">
                            <thead><tr><th>Type</th><th>Number</th><th>Expires</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                            @forelse ($supplier->certificates as $cert)
                                @php $st = $cert->status(); @endphp
                                <tr>
                                    <td>{{ $cert->type }}</td>
                                    <td>{{ $cert->reference }}</td>
                                    <td class="text-nowrap">{{ $cert->expires_on->format('d M Y') }}</td>
                                    <td>@include('admin._pill', ['text' => ucfirst($st), 'variant' => ['valid' => 'success', 'expiring' => 'warning', 'expired' => 'danger'][$st]])</td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('admin.suppliers.certificates.remove', [$supplier, $cert]) }}" class="d-inline" data-confirm="Remove this certificate record?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-3">No certificates recorded.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    <form method="POST" action="{{ route('admin.suppliers.certificates.add', $supplier) }}" class="p-3 border-top">
                        @csrf
                        <div class="row">
                            <div class="col-md-6">
                                <label for="f-type" class="form-label required">Type</label>
                                <input id="f-type" name="type" list="cert-types" value="{{ old('type') }}" maxlength="60" required class="form-control mb-3 @error('type') is-invalid @enderror">
                                <datalist id="cert-types">@foreach (\App\Models\FactoryCertificate::TYPES as $t)<option value="{{ $t }}">@endforeach</datalist>
                            </div>
                            <div class="col-md-6"><x-field name="reference" label="Certificate number" :required="true" maxlength="80" /></div>
                            <div class="col-md-6"><x-field name="issued_on" label="Issued on" type="date" /></div>
                            <div class="col-md-6"><x-field name="expires_on" label="Expires on" type="date" :required="true" /></div>
                        </div>
                        <x-field name="notes" label="Notes" maxlength="255" />
                        <button type="submit" class="btn btn-sm btn-primary">Add certificate</button>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <div class="bc-card mt-3">
        <div class="card-header-bc">Supplier portal logins</div>
        <p class="small text-muted px-3 pt-3 mb-0">A login lets this supplier see only its own placed purchase orders and give a delivery date. It cannot see payments, notes, customers or any other module.</p>
        <div class="table-responsive">
            <table class="table table-bc mb-0" style="min-width: 520px;">
                <thead><tr><th>Name</th><th>Username</th><th>Last sign-in</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($supplier->logins as $login)
                    <tr>
                        <td>{{ $login->name }}<div class="small text-muted">{{ $login->email }}</div></td>
                        <td>{{ $login->username }}</td>
                        <td class="text-nowrap">{{ $login->last_login_at?->format('d M Y H:i') ?? 'Never' }}</td>
                        <td>@include('admin._pill', ['text' => $login->is_active ? 'Active' : 'Inactive', 'variant' => $login->is_active ? 'success' : 'secondary'])</td>
                        <td class="text-end">
                            <form method="POST" action="{{ route('admin.suppliers.logins.toggle', [$supplier, $login->id]) }}" class="d-inline" data-confirm="{{ $login->is_active ? 'Deactivate this login?' : 'Activate this login?' }}">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-{{ $login->is_active ? 'danger' : 'success' }}">{{ $login->is_active ? 'Deactivate' : 'Activate' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-3">No portal logins yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($supplier->is_active)
            <form method="POST" action="{{ route('admin.suppliers.logins.store', $supplier) }}" class="p-3 border-top" autocomplete="off">
                @csrf
                <div class="row">
                    <div class="col-md-6"><x-field name="name" label="Name" :required="true" maxlength="120" /></div>
                    <div class="col-md-6"><x-field name="email" label="Email" type="email" :required="true" maxlength="255" /></div>
                    <div class="col-md-6"><x-field name="username" label="Username" :required="true" maxlength="40" /></div>
                    <div class="col-md-6"><x-field name="password" label="Temporary password" type="password" :required="true" maxlength="200" help="At least 12 characters. The supplier must change it at first sign-in." autocomplete="new-password" /></div>
                </div>
                <button type="submit" class="btn btn-sm btn-primary">Create login</button>
            </form>
        @endif
    </div>
@endsection
