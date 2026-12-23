@extends('layouts.admin')

@section('title', $material->code)
@section('heading', $material->name)

@section('content')
    <div class="mb-3 d-flex flex-wrap gap-2">
        <a href="{{ route('admin.materials.index') }}" class="btn btn-sm btn-outline-secondary">Back to stock</a>
        <a href="{{ route('admin.materials.edit', $material) }}" class="btn btn-sm btn-outline-primary">Edit</a>
        <form method="POST" action="{{ route('admin.materials.toggle', $material) }}" class="d-inline" data-confirm="{{ $material->is_active ? 'Deactivate this material?' : 'Activate this material?' }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-{{ $material->is_active ? 'danger' : 'success' }}">{{ $material->is_active ? 'Deactivate' : 'Activate' }}</button>
        </form>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <div class="bc-card h-100">
                <div class="card-header-bc">Stock</div>
                <dl class="p-3 mb-0 small">
                    <dt>Code</dt><dd>{{ $material->code }}</dd>
                    <dt>Category</dt><dd>{{ \App\Models\Material::CATEGORIES[$material->category] ?? $material->category }}</dd>
                    <dt>On hand</dt><dd class="fs-5 fw-semibold">{{ \App\Models\Material::format($material->on_hand_milli) }} {{ $material->unit }}
                        @if ($material->is_active && $material->isLow()) @include('admin._pill', ['text' => 'Low stock', 'variant' => 'warning']) @endif
                        @unless ($material->is_active) @include('admin._pill', ['text' => 'Inactive', 'variant' => 'secondary']) @endunless</dd>
                    <dt>Reorder level</dt><dd class="mb-0">{{ $material->reorder_level_milli > 0 ? \App\Models\Material::format($material->reorder_level_milli).' '.$material->unit : '—' }}</dd>
                </dl>
            </div>
        </div>
        @if ($material->is_active)
            <div class="col-lg-8">
                <div class="bc-card h-100">
                    <div class="card-header-bc">Record stock movement</div>
                    <div class="p-3">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <form method="POST" action="{{ route('admin.materials.receive', $material) }}" class="border rounded p-2 h-100">
                                    @csrf
                                    <div class="fw-semibold mb-2">Receive</div>
                                    <input name="quantity" inputmode="decimal" maxlength="12" class="form-control form-control-sm mb-2" placeholder="Quantity ({{ $material->unit }})" aria-label="Receive quantity" required>
                                    <input type="date" name="moved_on" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-control form-control-sm mb-2" aria-label="Receive date">
                                    <select name="purchase_order_id" class="form-select form-select-sm mb-2" aria-label="Purchase order">
                                        <option value="">No purchase order</option>
                                        @foreach ($purchaseOrders as $po)<option value="{{ $po->id }}">{{ $po->po_number }}</option>@endforeach
                                    </select>
                                    <input name="note" maxlength="255" class="form-control form-control-sm mb-2" placeholder="Note (optional)" aria-label="Receive note">
                                    <button type="submit" class="btn btn-sm btn-primary">Receive</button>
                                </form>
                            </div>
                            <div class="col-md-6">
                                <form method="POST" action="{{ route('admin.materials.issue', $material) }}" class="border rounded p-2 h-100">
                                    @csrf
                                    <div class="fw-semibold mb-2">Issue to production</div>
                                    <input name="quantity" inputmode="decimal" maxlength="12" class="form-control form-control-sm mb-2" placeholder="Quantity ({{ $material->unit }})" aria-label="Issue quantity" required>
                                    <input type="date" name="moved_on" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-control form-control-sm mb-2" aria-label="Issue date">
                                    <select name="order_id" class="form-select form-select-sm mb-2" aria-label="Order">
                                        <option value="">No order</option>
                                        @foreach ($orders as $o)<option value="{{ $o->id }}">{{ $o->order_number }}</option>@endforeach
                                    </select>
                                    <input name="note" maxlength="255" class="form-control form-control-sm mb-2" placeholder="Note (optional)" aria-label="Issue note">
                                    <button type="submit" class="btn btn-sm btn-primary">Issue</button>
                                </form>
                            </div>
                            <div class="col-12">
                                <form method="POST" action="{{ route('admin.materials.adjust', $material) }}" class="border rounded p-2 row g-2 align-items-end">
                                    @csrf
                                    <div class="col-12 fw-semibold">Adjust (stock count correction)</div>
                                    <div class="col-sm-3"><select name="direction" class="form-select form-select-sm" aria-label="Direction"><option value="add">Add</option><option value="remove">Remove</option></select></div>
                                    <div class="col-sm-3"><input name="quantity" inputmode="decimal" maxlength="12" class="form-control form-control-sm" placeholder="Quantity" aria-label="Adjust quantity" required></div>
                                    <div class="col-sm-4"><input name="note" maxlength="255" class="form-control form-control-sm" placeholder="Reason (required)" aria-label="Adjust reason" required></div>
                                    <div class="col-sm-2"><button type="submit" class="btn btn-sm btn-outline-primary w-100">Adjust</button></div>
                                </form>
                            </div>
                        </div>
                        <p class="small text-muted mt-2 mb-0">Movements cannot be edited or deleted. Stock cannot go below zero.</p>
                    </div>
                </div>
            </div>
        @endif
    </div>

    <div class="bc-card">
        <div class="card-header-bc">Movements</div>
        <div class="table-responsive">
            <table class="table table-bc mb-0" style="min-width: 640px;">
                <thead><tr><th>Date</th><th>Type</th><th class="text-end">Quantity</th><th>Reference</th><th>Note</th><th>By</th></tr></thead>
                <tbody>
                @forelse ($movements as $mv)
                    <tr>
                        <td class="text-nowrap">{{ $mv->moved_on->format('d M Y') }}</td>
                        <td>{{ ucfirst($mv->type) }}</td>
                        <td class="text-end text-nowrap {{ $mv->quantity_milli < 0 ? 'text-danger' : 'text-success' }}">{{ $mv->quantity_milli > 0 ? '+' : '' }}{{ \App\Models\Material::format($mv->quantity_milli) }} {{ $material->unit }}</td>
                        <td>{{ $mv->purchaseOrder?->po_number ?? $mv->order?->order_number ?? '—' }}</td>
                        <td>{{ $mv->note ?? '—' }}</td>
                        <td>{{ $mv->creator?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-3">No movements yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $movements->links() }}</div>
    </div>
@endsection
