@extends('layouts.admin')

@php
    $editing = $po->exists;
    $oldItems = old('items');
    $rows = is_array($oldItems) ? array_values($oldItems) : $lines->all();
    // Always show a few spare blank rows (blank rows are ignored on save).
    $target = min(\App\Services\PurchaseService::MAX_ITEMS, max(5, count($rows) + 2));
    while (count($rows) < $target) {
        $rows[] = ['description' => '', 'unit' => 'pcs', 'quantity' => '', 'unit_cost' => ''];
    }
    $selectedSupplier = old('supplier_id', $po->supplier_id);
    $selectedOrder = old('order_id', $po->order_id);
@endphp

@section('title', $editing ? 'Edit '.$po->po_number : 'New purchase order')
@section('heading', $editing ? 'Edit '.$po->po_number : 'New purchase order')

@section('content')
    <div class="mb-3">
        <a href="{{ $editing ? route('admin.purchases.show', $po) : route('admin.purchases.index') }}" class="btn btn-sm btn-outline-secondary">Back</a>
    </div>

    @error('items')<div class="alert alert-danger">{{ $message }}</div>@enderror

    <form method="POST" action="{{ $editing ? route('admin.purchases.update', $po) : route('admin.purchases.store') }}">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="bc-card mb-3">
            <div class="card-header-bc">Order details</div>
            <div class="p-3 row g-3">
                <div class="col-md-6">
                    <label for="f-supplier_id" class="form-label required">Supplier</label>
                    <select id="f-supplier_id" name="supplier_id" class="form-select @error('supplier_id') is-invalid @enderror" required>
                        <option value="">Choose a supplier</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) $selectedSupplier === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="f-order_id" class="form-label">For customer order (optional)</label>
                    <select id="f-order_id" name="order_id" class="form-select @error('order_id') is-invalid @enderror">
                        <option value="">Not linked to an order</option>
                        @foreach ($customerOrders as $customerOrder)
                            <option value="{{ $customerOrder->id }}" @selected((string) $selectedOrder === (string) $customerOrder->id)>{{ $customerOrder->order_number }}</option>
                        @endforeach
                    </select>
                    @error('order_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <x-field name="order_date" label="Order date" type="date" :value="$po->order_date?->toDateString()" :required="true" />
                </div>
                <div class="col-md-6">
                    <x-field name="expected_date" label="Expected delivery" type="date" :value="$po->expected_date?->toDateString()" />
                </div>
                <div class="col-12">
                    <x-field name="notes" label="Notes" type="textarea" :value="$po->notes" rows="2" maxlength="2000" />
                </div>
            </div>
        </div>

        <div class="bc-card mb-3">
            <div class="card-header-bc">Materials ordered</div>
            <div class="table-responsive">
                <table class="table table-bc mb-0 align-middle">
                    <thead><tr><th style="min-width: 240px;">Description</th><th style="width: 110px;">Unit</th><th style="width: 130px;">Quantity</th><th style="width: 160px;">Unit cost (BDT)</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $i => $row)
                            <tr>
                                <td>
                                    <input type="text" name="items[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" maxlength="200" class="form-control form-control-sm @error('items.'.$i.'.description') is-invalid @enderror" aria-label="Description, line {{ $i + 1 }}">
                                    @error('items.'.$i.'.description')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </td>
                                <td><input type="text" name="items[{{ $i }}][unit]" value="{{ $row['unit'] ?? 'pcs' }}" maxlength="20" class="form-control form-control-sm" aria-label="Unit, line {{ $i + 1 }}"></td>
                                <td>
                                    <input type="text" inputmode="numeric" name="items[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? '' }}" maxlength="12" class="form-control form-control-sm @error('items.'.$i.'.quantity') is-invalid @enderror" aria-label="Quantity, line {{ $i + 1 }}">
                                    @error('items.'.$i.'.quantity')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </td>
                                <td>
                                    <input type="text" inputmode="decimal" name="items[{{ $i }}][unit_cost]" value="{{ $row['unit_cost'] ?? '' }}" maxlength="20" class="form-control form-control-sm @error('items.'.$i.'.unit_cost') is-invalid @enderror" aria-label="Unit cost, line {{ $i + 1 }}">
                                    @error('items.'.$i.'.unit_cost')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 small text-muted">Leave unused rows empty. The total is calculated when you save. Raw-material stock is not tracked.</div>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Save draft' }}</button>
            <a href="{{ $editing ? route('admin.purchases.show', $po) : route('admin.purchases.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
