@extends('layouts.app')

@section('title', 'New Enquiry')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0">New enquiry</h1>
        <a href="{{ route('customer.enquiries.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>

    <form method="POST" action="{{ route('customer.enquiries.store') }}">
        @csrf
        <div class="bc-card mb-3">
            <div class="card-header-bc">What do you need?</div>
            <div class="p-3 row g-3">
                <div class="col-md-8"><x-field name="title" label="Title" :required="true" maxlength="150" help="For example: Summer polo programme." /></div>
                <div class="col-md-4"><x-field name="target_date" label="Target delivery date" type="date" /></div>
                <div class="col-12"><x-field name="description" label="Anything else we should know" type="textarea" rows="3" maxlength="4000" /></div>
            </div>
        </div>

        <div class="bc-card mb-3">
            <div class="card-header-bc">Styles</div>
            @include('partials.style-rows', ['styleRows' => []])
        </div>

        <button type="submit" class="btn btn-primary">Send enquiry</button>
    </form>
@endsection
