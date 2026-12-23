@extends('layouts.admin')

@php
    $editing = $category->exists;
    $isActive = session()->hasOldInput('name') ? (bool) old('is_active') : (bool) $category->is_active;
@endphp

@section('title', $editing ? 'Edit '.$category->name : 'New category')
@section('heading', $editing ? 'Edit category' : 'New category')

@section('content')
    <div class="mb-3">
        <a href="{{ route('admin.categories.index') }}" class="btn btn-sm btn-outline-secondary">Back to categories</a>
    </div>

    <div class="bc-card" style="max-width: 640px;">
        <div class="card-header-bc">Category details</div>
        <form method="POST" action="{{ $editing ? route('admin.categories.update', $category) : route('admin.categories.store') }}" class="p-3">
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <x-field name="name" label="Name" :value="$category->name" :required="true" maxlength="80" />
            <x-field name="description" label="Description" type="textarea" :value="$category->description" rows="3" maxlength="1000" />
            <x-field name="sort_order" label="Sort order" type="number" :value="$category->sort_order" min="0" max="9999" step="1" help="Lower numbers appear first." />

            <div class="form-check mb-3">
                <input type="checkbox" class="form-check-input" id="f-is_active" name="is_active" value="1" @checked($isActive)>
                <label class="form-check-label" for="f-is_active">Active (visible in the catalogue)</label>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Create category' }}</button>
                <a href="{{ route('admin.categories.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
