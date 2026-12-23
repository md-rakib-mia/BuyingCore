@extends('layouts.admin')

@section('title', 'Cost sheet: '.$style->name)
@section('heading', 'Cost sheet: '.$style->name)

@section('content')
    <div class="mb-3"><a href="{{ route('admin.enquiries.show', $enquiry) }}" class="btn btn-sm btn-outline-secondary">Back to {{ $enquiry->enquiry_number }}</a></div>

    <div class="alert alert-secondary small">
        Internal only. The buyer never sees this sheet, only the price you put on a quotation.
        Price per piece = cost per piece + markup % of cost (rounded to the paisa). This is a markup on cost, not a margin on price: a 25% markup gives a 20% margin on the selling price.
    </div>

    <div class="bc-card mb-3">
        <dl class="row p-3 mb-0 small">
            <dt class="col-sm-3">Style</dt><dd class="col-sm-9">{{ $style->name }} · {{ $style->garmentLabel() }} · {{ number_format($style->quantity) }} pcs</dd>
            <dt class="col-sm-3">Buyer's target price</dt><dd class="col-sm-9">{{ $style->target_price !== null ? \App\Support\Money::format((string) $style->target_price) : '—' }}</dd>
            @if ($costing->exists)
                <dt class="col-sm-3">Saved</dt><dd class="col-sm-9">Cost @money($costing->cost_per_piece) · price @money($costing->price_per_piece) per piece</dd>
            @endif
        </dl>
    </div>

    @if ($bomTotals['total'] > 0)
        <div class="alert alert-info small d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>
                @if ($fromBom)
                    The material lines below were filled from the BOM. <strong>Nothing is saved until you press Save cost sheet.</strong> Check them, add cutting, freight and other costs, then save.
                @else
                    This style has a BOM: material cost <strong>@money(\App\Support\Money::fromMinor($bomTotals['total'])) per piece</strong>.
                @endif
            </span>
            @unless ($fromBom)
                <a href="{{ route('admin.costings.edit', [$style, 'from_bom' => 1]) }}" class="btn btn-sm btn-outline-primary">Fill material lines from BOM</a>
            @endunless
        </div>
    @endif

    <form method="POST" action="{{ route('admin.costings.update', $style) }}">
        @csrf
        @method('PUT')
        @php
            $itemErrors = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'items'))->flatten()->unique()->all();
        @endphp
        @if ($itemErrors !== [])
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($itemErrors as $message)<li>{{ $message }}</li>@endforeach</ul></div>
        @endif

        <div class="bc-card mb-3">
            <div class="card-header-bc">Cost lines (BDT per piece)</div>
            <div class="table-responsive">
                <table class="table table-bc mb-0 align-middle">
                    <thead><tr><th style="width: 230px;">Category</th><th style="min-width: 220px;">Description</th><th style="width: 160px;">Cost per piece</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $i => $row)
                            <tr>
                                <td>
                                    <select name="items[{{ $i }}][category]" class="form-select form-select-sm" aria-label="Category, line {{ $i + 1 }}">
                                        @foreach (\App\Models\Costing::CATEGORIES as $key => $label)
                                            <option value="{{ $key }}" @selected(($row['category'] ?? 'fabric') === $key)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <input type="text" name="items[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" maxlength="150" class="form-control form-control-sm @error('items.'.$i.'.description') is-invalid @enderror" aria-label="Description, line {{ $i + 1 }}">
                                    @error('items.'.$i.'.description')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </td>
                                <td>
                                    <input type="text" inputmode="decimal" name="items[{{ $i }}][cost_per_piece]" value="{{ $row['cost_per_piece'] ?? '' }}" maxlength="20" class="form-control form-control-sm @error('items.'.$i.'.cost_per_piece') is-invalid @enderror" aria-label="Cost per piece, line {{ $i + 1 }}">
                                    @error('items.'.$i.'.cost_per_piece')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 small text-muted">Leave unused rows empty.</div>
        </div>

        <div class="bc-card mb-3">
            <div class="card-header-bc">Markup and factory</div>
            <div class="p-3 row g-3">
                <div class="col-md-4"><x-field name="margin_percent" label="Markup (% on cost)" :value="$costing->exists ? (string) $costing->margin_percent : '10'" :required="true" inputmode="decimal" maxlength="7" help="0 to 100, up to two decimals." /></div>
                <div class="col-md-8">
                    <label for="f-supplier_id" class="form-label">Planned factory</label>
                    <select id="f-supplier_id" name="supplier_id" class="form-select @error('supplier_id') is-invalid @enderror">
                        <option value="">Not decided</option>
                        @foreach ($factories as $factory)
                            <option value="{{ $factory->id }}" @selected((string) old('supplier_id', $costing->supplier_id) === (string) $factory->id)>{{ $factory->name }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-12"><x-field name="notes" label="Internal notes" type="textarea" :value="$costing->notes" rows="2" maxlength="2000" /></div>
            </div>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">Save cost sheet</button>
            <a href="{{ route('admin.enquiries.show', $enquiry) }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
