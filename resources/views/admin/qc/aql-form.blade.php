@extends('layouts.admin')

@section('title', 'New AQL inspection')
@section('heading', 'New AQL inspection')

@section('content')
    <div class="mb-3 d-flex flex-wrap gap-2">
        <a href="{{ route('admin.qc.index') }}" class="btn btn-sm btn-outline-secondary">Back to inspections</a>
        <a href="{{ route('admin.qc.create', array_filter(['order' => $order?->id])) }}" class="btn btn-sm btn-outline-secondary">Use the manual form instead</a>
    </div>

    @if ($order === null)
        <div class="bc-card" style="max-width: 560px;">
            <div class="card-header-bc">Step 1: choose the order</div>
            <form method="GET" action="{{ route('admin.qc.aql.create') }}" class="p-3">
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
        @php
            $oldDefects = old('defects');
            $rows = is_array($oldDefects) ? array_values($oldDefects) : [];
            while (count($rows) < 8) { $rows[] = ['severity' => 'major', 'description' => '', 'quantity' => '']; }
        @endphp
        <div class="bc-card" style="max-width: 860px;">
            <div class="card-header-bc">Step 2: AQL inspection of {{ $order->order_number }}</div>
            <form method="POST" action="{{ route('admin.qc.aql.store') }}" class="p-3">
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
                    <div class="col-md-3 mb-3"><x-field name="inspected_on" label="Inspection date" type="date" :value="today()->toDateString()" :required="true" /></div>
                    <div class="col-md-3 mb-3"><x-field name="lot_size" label="Lot size (pcs)" :required="true" inputmode="numeric" maxlength="10" /></div>
                    @foreach (['aql_major' => ['Major AQL', '2.5'], 'aql_minor' => ['Minor AQL', '4.0']] as $name => [$label, $default])
                        <div class="col-md-3 mb-3">
                            <label for="f-{{ $name }}" class="form-label required">{{ $label }}</label>
                            <select id="f-{{ $name }}" name="{{ $name }}" class="form-select @error($name) is-invalid @enderror" required>
                                @foreach (\App\Support\AqlPlan::AQLS as $aql)
                                    <option value="{{ $aql }}" @selected(old($name, $default) === $aql)>{{ $aql }}</option>
                                @endforeach
                            </select>
                            @error($name)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    @endforeach
                </div>
                @error('lot_size')<div class="text-danger small mb-3">{{ $message }}</div>@enderror
                <p class="small text-muted">The sample size and the accept / reject numbers are worked out from the lot size when you save (general inspection level II, normal, single sampling). Critical defects are never accepted.</p>

                <h6 class="mt-3">Defects found</h6>
                @error('defects')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                <div class="table-responsive">
                    <table class="table table-bc mb-2" style="min-width: 560px;">
                        <thead><tr><th style="width: 130px;">Severity</th><th>Defect</th><th style="width: 130px;" class="text-end">Pieces</th></tr></thead>
                        <tbody>
                        @foreach ($rows as $i => $row)
                            <tr>
                                <td>
                                    <select name="defects[{{ $i }}][severity]" class="form-select form-select-sm @error("defects.$i.severity") is-invalid @enderror" aria-label="Severity {{ $i + 1 }}">
                                        @foreach (\App\Models\QcDefect::SEVERITIES as $key => $label)
                                            <option value="{{ $key }}" @selected(($row['severity'] ?? 'major') === $key)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <input type="text" name="defects[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" maxlength="120" class="form-control form-control-sm @error("defects.$i.description") is-invalid @enderror" aria-label="Defect {{ $i + 1 }}" placeholder="e.g. Broken stitch">
                                    @error("defects.$i.description")<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </td>
                                <td>
                                    <input type="text" inputmode="numeric" name="defects[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? '' }}" maxlength="10" class="form-control form-control-sm text-end @error("defects.$i.quantity") is-invalid @enderror" aria-label="Pieces {{ $i + 1 }}">
                                    @error("defects.$i.quantity")<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="small text-muted">Leave unused rows empty. Count each defective piece once, under its most serious defect.</p>

                <x-field name="remarks" label="Remarks" type="textarea" rows="3" maxlength="2000" />

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Save inspection</button>
                    <a href="{{ route('admin.qc.index') }}" class="btn btn-outline-secondary">Cancel</a>
                </div>
                <p class="small text-muted mt-3 mb-0">Saved inspections cannot be edited. Lots under {{ \App\Support\AqlPlan::MIN_LOT }} pieces are not covered by the built-in plans; use the manual form with the plan your buyer gave you.</p>
            </form>
        </div>

        <div class="bc-card mt-3" style="max-width: 860px;">
            <div class="card-header-bc">Built-in plans (level II, normal, single sampling)</div>
            <div class="table-responsive">
                <table class="table table-bc mb-0" style="min-width: 520px;">
                    <thead><tr><th>Lot size</th><th>Letter</th><th class="text-end">AQL 2.5: sample, accept / reject</th><th class="text-end">AQL 4.0: sample, accept / reject</th></tr></thead>
                    <tbody>
                    @php $prev = \App\Support\AqlPlan::MIN_LOT - 1; @endphp
                    @foreach (\App\Support\AqlPlan::letters() as $max => $letter)
                        @php $a = \App\Support\AqlPlan::for($prev + 1, '2.5'); $b = \App\Support\AqlPlan::for($prev + 1, '4.0'); @endphp
                        <tr>
                            <td>{{ number_format($prev + 1) }}{{ $max === PHP_INT_MAX ? ' and above' : ' to '.number_format($max) }}</td>
                            <td>{{ $letter }}</td>
                            <td class="text-end">{{ $a['sample'] }}, {{ $a['accept'] }} / {{ $a['reject'] }}</td>
                            <td class="text-end">{{ $b['sample'] }}, {{ $b['accept'] }} / {{ $b['reject'] }}</td>
                        </tr>
                        @php $prev = $max; @endphp
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
