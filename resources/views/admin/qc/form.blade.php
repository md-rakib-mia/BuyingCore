@extends('layouts.admin')

@section('title', 'New inspection')
@section('heading', 'New QC inspection')

@section('content')
    <div class="mb-3">
        <a href="{{ route('admin.qc.index') }}" class="btn btn-sm btn-outline-secondary">Back to inspections</a>
    </div>

    @if ($order === null)
        <div class="bc-card" style="max-width: 560px;">
            <div class="card-header-bc">Step 1: choose the order</div>
            <form method="GET" action="{{ route('admin.qc.create') }}" class="p-3">
                <label for="order" class="form-label required">Order</label>
                <select id="order" name="order" class="form-select mb-3" required>
                    <option value="">Choose an order</option>
                    @foreach ($orders as $candidate)
                        <option value="{{ $candidate->id }}">{{ $candidate->order_number }} ({{ ucwords(str_replace('_', ' ', $candidate->status)) }})</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary">Continue</button>
            </form>
        </div>
    @else
        <div class="bc-card" style="max-width: 820px;">
            <div class="card-header-bc">Step 2: inspection of {{ $order->order_number }}</div>
            <form method="POST" action="{{ route('admin.qc.store') }}" class="p-3">
                @csrf
                <input type="hidden" name="order" value="{{ $order->id }}">
                @error('order')<div class="text-danger small mb-2">{{ $message }}</div>@enderror

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="f-inspection_type" class="form-label required">Inspection type</label>
                        <select id="f-inspection_type" name="inspection_type" class="form-select @error('inspection_type') is-invalid @enderror" required>
                            @foreach (\App\Models\QcInspection::TYPE_LABELS as $key => $label)
                                <option value="{{ $key }}" @selected(old('inspection_type', 'final') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('inspection_type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="f-order_item_id" class="form-label">Product line (optional)</label>
                        <select id="f-order_item_id" name="order_item_id" class="form-select @error('order_item_id') is-invalid @enderror">
                            <option value="">Whole order</option>
                            @foreach ($order->items as $item)
                                <option value="{{ $item->id }}" @selected((string) old('order_item_id') === (string) $item->id)>{{ $item->product_name ?? ('Line '.$loop->iteration) }} ({{ number_format($item->quantity) }})</option>
                            @endforeach
                        </select>
                        @error('order_item_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4"><x-field name="inspected_on" label="Inspection date" type="date" :value="today()->toDateString()" :required="true" /></div>
                    <div class="col-md-4"><x-field name="lot_size" label="Lot size (pcs)" :required="true" inputmode="numeric" maxlength="10" /></div>
                    <div class="col-md-4"><x-field name="sample_size" label="Sample size (pcs)" :required="true" inputmode="numeric" maxlength="10" /></div>
                </div>

                <div class="row">
                    <div class="col-md-4"><x-field name="critical_defects" label="Critical defects" :value="'0'" inputmode="numeric" maxlength="10" /></div>
                    <div class="col-md-4"><x-field name="major_defects" label="Major defects" :value="'0'" inputmode="numeric" maxlength="10" /></div>
                    <div class="col-md-4"><x-field name="minor_defects" label="Minor defects" :value="'0'" inputmode="numeric" maxlength="10" /></div>
                </div>

                <div class="mb-3">
                    <label for="f-result" class="form-label required">Result</label>
                    <select id="f-result" name="result" class="form-select @error('result') is-invalid @enderror" required>
                        @foreach (\App\Models\QcInspection::RESULT_LABELS as $key => $label)
                            <option value="{{ $key }}" @selected(old('result', 'passed') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('result')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    <div class="form-text">A lot with any critical defect cannot be recorded as passed.</div>
                </div>

                <x-field name="remarks" label="Remarks" type="textarea" rows="3" maxlength="2000" />

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Save inspection</button>
                    <a href="{{ route('admin.qc.index') }}" class="btn btn-outline-secondary">Cancel</a>
                </div>
                <p class="small text-muted mt-3 mb-0">Saved inspections cannot be edited. If something was recorded wrongly, record a new inspection and explain in the remarks.</p>
            </form>
        </div>
    @endif
@endsection
