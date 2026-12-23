@extends('layouts.admin')

@section('title', 'Record expense')
@section('heading', 'Record expense')

@section('content')
    <div class="mb-3">
        <a href="{{ route('admin.expenses.index') }}" class="btn btn-sm btn-outline-secondary">Back to expenses</a>
    </div>

    <div class="bc-card" style="max-width: 720px;">
        <div class="card-header-bc">Expense details</div>
        <form method="POST" action="{{ route('admin.expenses.store') }}" class="p-3">
            @csrf

            <div class="row">
                <div class="col-md-6"><x-field name="expense_date" label="Date" type="date" :value="today()->toDateString()" :required="true" /></div>
                <div class="col-md-6">
                    <label for="f-category" class="form-label required">Category</label>
                    <select id="f-category" name="category" class="form-select @error('category') is-invalid @enderror" required>
                        @foreach (\App\Models\Expense::CATEGORY_LABELS as $key => $label)
                            <option value="{{ $key }}" @selected(old('category', 'other') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('category')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            </div>

            <x-field name="description" label="What was it for?" :required="true" maxlength="255" />

            <div class="row">
                <div class="col-md-4"><x-field name="amount" label="Amount (BDT)" :required="true" inputmode="decimal" maxlength="20" /></div>
                <div class="col-md-4">
                    <label for="f-method" class="form-label required">Method</label>
                    <select id="f-method" name="method" class="form-select @error('method') is-invalid @enderror" required>
                        @foreach (\App\Models\Payment::METHOD_LABELS as $key => $label)
                            <option value="{{ $key }}" @selected(old('method', 'cash') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('method')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4"><x-field name="reference_number" label="Reference" maxlength="80" help="Required unless paid in cash." /></div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="f-supplier_id" class="form-label">Supplier (optional)</label>
                    <select id="f-supplier_id" name="supplier_id" class="form-select @error('supplier_id') is-invalid @enderror">
                        <option value="">None</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6 mb-3">
                    <label for="f-order_id" class="form-label">Customer order (optional)</label>
                    <select id="f-order_id" name="order_id" class="form-select @error('order_id') is-invalid @enderror">
                        <option value="">None</option>
                        @foreach ($customerOrders as $customerOrder)
                            <option value="{{ $customerOrder->id }}" @selected((string) old('order_id') === (string) $customerOrder->id)>{{ $customerOrder->order_number }}</option>
                        @endforeach
                    </select>
                    @error('order_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Save expense</button>
                <a href="{{ route('admin.expenses.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
            <p class="small text-muted mt-3 mb-0">Entries cannot be edited or deleted. A wrong entry is voided with a reason and entered again.</p>
        </form>
    </div>
@endsection
