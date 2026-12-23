@extends('layouts.admin')

@php $editing = $supplier->exists; @endphp

@section('title', $editing ? 'Edit '.$supplier->name : 'New supplier')
@section('heading', $editing ? 'Edit supplier' : 'New supplier')

@section('content')
    <div class="mb-3">
        <a href="{{ $editing ? route('admin.suppliers.show', $supplier) : route('admin.suppliers.index') }}" class="btn btn-sm btn-outline-secondary">Back</a>
    </div>

    <div class="bc-card" style="max-width: 720px;">
        <div class="card-header-bc">Supplier details</div>
        <form method="POST" action="{{ $editing ? route('admin.suppliers.update', $supplier) : route('admin.suppliers.store') }}" class="p-3">
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <x-field name="name" label="Supplier name" :value="$supplier->name" :required="true" maxlength="120" />
            <div class="mb-3">
                <label for="f-type" class="form-label required">Type</label>
                <select id="f-type" name="type" class="form-select @error('type') is-invalid @enderror" required>
                    @foreach (\App\Models\Supplier::TYPE_LABELS as $key => $label)
                        <option value="{{ $key }}" @selected(old('type', $supplier->type ?? 'material') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                <div class="form-text">A factory makes garments and can be assigned to orders. A material supplier sells fabric, trims or packaging.</div>
            </div>
            <div class="row">
                <div class="col-md-6"><x-field name="contact_person" label="Contact person" :value="$supplier->contact_person" maxlength="120" /></div>
                <div class="col-md-6"><x-field name="phone" label="Phone" :value="$supplier->phone" maxlength="30" /></div>
            </div>
            <x-field name="email" label="Email" type="email" :value="$supplier->email" maxlength="150" />
            <x-field name="address" label="Address" type="textarea" :value="$supplier->address" rows="2" maxlength="500" />
            <x-field name="payment_terms" label="Payment terms" :value="$supplier->payment_terms" maxlength="120" help="For example: 30 days after delivery." />
            <x-field name="notes" label="Internal notes" type="textarea" :value="$supplier->notes" rows="3" maxlength="2000" />

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Add supplier' }}</button>
                <a href="{{ route('admin.suppliers.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
