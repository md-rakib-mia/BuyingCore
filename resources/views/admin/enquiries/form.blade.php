@extends('layouts.admin')

@php
    $editing = $enquiry->exists;
    $selected = old('customer_id', $selectedCustomer);
@endphp

@section('title', $editing ? 'Edit '.$enquiry->enquiry_number : 'New enquiry')
@section('heading', $editing ? 'Edit '.$enquiry->enquiry_number : 'New enquiry')

@section('content')
    <div class="mb-3">
        <a href="{{ $editing ? route('admin.enquiries.show', $enquiry) : route('admin.enquiries.index') }}" class="btn btn-sm btn-outline-secondary">Back</a>
    </div>

    <form method="POST" action="{{ $editing ? route('admin.enquiries.update', $enquiry) : route('admin.enquiries.store') }}">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="bc-card mb-3">
            <div class="card-header-bc">Request</div>
            <div class="p-3 row g-3">
                @unless ($editing)
                    <div class="col-md-6">
                        <label for="f-customer_id" class="form-label required">Buyer</label>
                        <select id="f-customer_id" name="customer_id" class="form-select @error('customer_id') is-invalid @enderror" required>
                            <option value="">Choose a buyer</option>
                            @foreach ($customers as $customer)
                                <option value="{{ $customer->id }}" @selected((string) $selected === (string) $customer->id)>{{ $customer->name }} ({{ $customer->email }})</option>
                            @endforeach
                        </select>
                        @error('customer_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                @endunless
                <div class="col-md-6">
                    <x-field name="title" label="Title" :value="$enquiry->title" :required="true" maxlength="150" help="For example: Summer polo programme." />
                </div>
                <div class="col-md-6">
                    <x-field name="target_date" label="Buyer's target delivery date" type="date" :value="$enquiry->target_date?->toDateString()" />
                </div>
                <div class="col-12">
                    <x-field name="description" label="Notes from the buyer" type="textarea" :value="$enquiry->description" rows="3" maxlength="4000" />
                </div>
            </div>
        </div>

        @unless ($editing)
            <div class="bc-card mb-3">
                <div class="card-header-bc">Styles requested</div>
                @include('partials.style-rows', ['styleRows' => $styleRows])
            </div>
        @endunless

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Create enquiry' }}</button>
            <a href="{{ $editing ? route('admin.enquiries.show', $enquiry) : route('admin.enquiries.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
