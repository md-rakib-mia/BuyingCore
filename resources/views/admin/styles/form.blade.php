@extends('layouts.admin')

@section('title', 'Edit style')
@section('heading', 'Edit style: '.$style->name)

@section('content')
    <div class="mb-3"><a href="{{ route('admin.enquiries.show', $enquiry) }}" class="btn btn-sm btn-outline-secondary">Back to {{ $enquiry->enquiry_number }}</a></div>

    <form method="POST" action="{{ route('admin.styles.update', $style) }}" class="bc-card">
        @csrf
        @method('PUT')
        <div class="card-header-bc">Style details</div>
        <div class="p-3 row g-3">
            <div class="col-md-6"><x-field name="name" label="Style name" :value="$style->name" :required="true" maxlength="150" /></div>
            <div class="col-md-6">
                <label for="f-garment_type" class="form-label required">Garment</label>
                <select id="f-garment_type" name="garment_type" class="form-select @error('garment_type') is-invalid @enderror" required>
                    @foreach (\App\Models\Style::GARMENT_TYPES as $key => $label)
                        <option value="{{ $key }}" @selected(old('garment_type', $style->garment_type) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('garment_type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-4"><x-field name="quantity" label="Quantity (pcs)" :value="$style->quantity" :required="true" inputmode="numeric" maxlength="12" /></div>
            <div class="col-md-4"><x-field name="target_price" label="Buyer's target price / pc (BDT)" :value="$style->target_price" inputmode="decimal" maxlength="20" /></div>
            <div class="col-md-4"><x-field name="size_range" label="Sizes" :value="$style->size_range" maxlength="100" /></div>
            <div class="col-md-6"><x-field name="fabric" label="Fabric" :value="$style->fabric" maxlength="200" /></div>
            <div class="col-md-6"><x-field name="colors" label="Colours" :value="$style->colors" maxlength="200" /></div>
            <div class="col-12"><x-field name="description" label="Description" type="textarea" :value="$style->description" rows="3" maxlength="2000" /></div>
        </div>
        <div class="p-3 pt-0 d-flex gap-2">
            <button type="submit" class="btn btn-primary">Save style</button>
            <a href="{{ route('admin.enquiries.show', $enquiry) }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
