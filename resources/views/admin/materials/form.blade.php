@extends('layouts.admin')

@php $editing = $material->exists; @endphp

@section('title', $editing ? 'Edit '.$material->code : 'Add material')
@section('heading', $editing ? 'Edit material' : 'Add material')

@section('content')
    <div class="mb-3"><a href="{{ $editing ? route('admin.materials.show', $material) : route('admin.materials.index') }}" class="btn btn-sm btn-outline-secondary">Back</a></div>
    <div class="bc-card" style="max-width: 640px;">
        <div class="card-header-bc">Material</div>
        <form method="POST" action="{{ $editing ? route('admin.materials.update', $material) : route('admin.materials.store') }}" class="p-3">
            @csrf
            @if ($editing) @method('PUT') @endif
            <div class="row">
                <div class="col-md-4"><x-field name="code" label="Code" :value="$material->code" :required="true" maxlength="30" /></div>
                <div class="col-md-8"><x-field name="name" label="Name" :value="$material->name" :required="true" maxlength="120" /></div>
                <div class="col-md-6">
                    <label for="f-category" class="form-label required">Category</label>
                    <select id="f-category" name="category" class="form-select mb-3 @error('category') is-invalid @enderror" required>
                        @foreach (\App\Models\Material::CATEGORIES as $k => $label)<option value="{{ $k }}" @selected(old('category', $material->category ?? 'fabric') === $k)>{{ $label }}</option>@endforeach
                    </select>
                    @error('category')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="f-unit" class="form-label required">Unit</label>
                    <select id="f-unit" name="unit" class="form-select mb-3 @error('unit') is-invalid @enderror" required>
                        @foreach (\App\Models\Material::UNITS as $k => $label)<option value="{{ $k }}" @selected(old('unit', $material->unit ?? 'm') === $k)>{{ $label }}</option>@endforeach
                    </select>
                    @error('unit')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            </div>
            <x-field name="reorder_level" label="Reorder level (optional)" :value="$editing && $material->reorder_level_milli > 0 ? \App\Models\Material::plain($material->reorder_level_milli) : null" inputmode="decimal" maxlength="12" help="The material shows as low stock at or below this quantity." />
            <p class="small text-muted">The unit and category cannot be changed once stock has been recorded.</p>
            <div class="d-flex gap-2"><button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Add material' }}</button><a href="{{ route('admin.materials.index') }}" class="btn btn-outline-secondary">Cancel</a></div>
        </form>
    </div>
@endsection
