@extends('layouts.admin')

@php
    $editing = $quotation->exists;
    $oldItems = old('items');
@endphp

@section('title', $editing ? 'Edit '.$quotation->quotation_number : 'New quotation')
@section('heading', ($editing ? 'Edit '.$quotation->quotation_number : 'New quotation').' for '.$enquiry->enquiry_number)

@section('content')
    <div class="mb-3">
        <a href="{{ $editing ? route('admin.quotations.show', $quotation) : route('admin.enquiries.show', $enquiry) }}" class="btn btn-sm btn-outline-secondary">Back</a>
    </div>

    @php
        // Errors are keyed by line position (blank lines are dropped first), so list them together.
        $lineErrors = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'items'))->flatten()->unique()->all();
    @endphp
    @if ($lineErrors !== [] || $errors->has('enquiry'))
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach (array_merge($lineErrors, $errors->get('enquiry')) as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $editing ? route('admin.quotations.update', $quotation) : route('admin.quotations.store', $enquiry) }}">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="bc-card mb-3">
            <div class="card-header-bc">Offer</div>
            <div class="p-3 row g-3">
                <div class="col-md-4"><x-field name="valid_until" label="Valid until" type="date" :value="$quotation->valid_until?->toDateString()" :required="true" /></div>
                <div class="col-md-8"><x-field name="notes" label="Terms and notes shown to the buyer" type="textarea" :value="$quotation->notes" rows="2" maxlength="2000" /></div>
            </div>
        </div>

        <div class="bc-card mb-3">
            <div class="card-header-bc">Styles quoted</div>
            <div class="table-responsive">
                <table class="table table-bc mb-0 align-middle">
                    <thead>
                        <tr><th style="width: 70px;">Include</th><th>Style</th><th style="width: 130px;">Quantity</th><th style="width: 160px;">Price / pc (BDT)</th><th>Reference (internal)</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($enquiry->styles as $style)
                            @php
                                $id = $style->id;
                                $line = $existing[$id] ?? null;
                                $price = (string) ($style->costing?->price_per_piece ?? '');
                                $include = is_array($oldItems)
                                    ? ! empty($oldItems[$id]['include'])
                                    : ($editing ? $line !== null : $style->costing !== null);
                                $qty = is_array($oldItems) ? ($oldItems[$id]['quantity'] ?? '') : ($line?->quantity ?? '');
                                $unit = is_array($oldItems) ? ($oldItems[$id]['unit_price'] ?? '') : ($line?->unit_price ?? '');
                            @endphp
                            <tr>
                                <td class="text-center">
                                    <input type="hidden" name="items[{{ $id }}][style_id]" value="{{ $id }}">
                                    <input type="checkbox" class="form-check-input" name="items[{{ $id }}][include]" value="1" @checked($include) aria-label="Include {{ $style->name }}">
                                </td>
                                <td>{{ $style->name }}<div class="small text-muted">{{ $style->garmentLabel() }}</div></td>
                                <td>
                                    <input type="text" inputmode="numeric" name="items[{{ $id }}][quantity]" value="{{ $qty }}" maxlength="12" placeholder="{{ $style->quantity }}" class="form-control form-control-sm" aria-label="Quantity for {{ $style->name }}">
                                </td>
                                <td>
                                    <input type="text" inputmode="decimal" name="items[{{ $id }}][unit_price]" value="{{ $unit }}" maxlength="20" placeholder="{{ $price !== '' ? $price : 'required' }}" class="form-control form-control-sm" aria-label="Price per piece for {{ $style->name }}">
                                </td>
                                <td class="small text-muted">
                                    Target {{ $style->target_price !== null ? \App\Support\Money::format((string) $style->target_price) : '—' }}
                                    · {{ $style->costing ? 'cost sheet price '.\App\Support\Money::format($price) : 'no cost sheet' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 small text-muted">Leave quantity or price empty to use the style's quantity and its cost-sheet price. Quantities and prices are checked when you save.</div>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Save draft' }}</button>
            <a href="{{ $editing ? route('admin.quotations.show', $quotation) : route('admin.enquiries.show', $enquiry) }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
