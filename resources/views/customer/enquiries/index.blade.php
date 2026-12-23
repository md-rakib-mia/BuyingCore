@extends('layouts.app')

@php $variant = ['new' => 'secondary', 'in_review' => 'info', 'quoted' => 'primary', 'accepted' => 'success', 'converted' => 'success', 'closed' => 'dark']; @endphp

@section('title', 'My Enquiries')

@section('content')
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
        <h1 class="h3 mb-0">My enquiries</h1>
        <a href="{{ route('customer.enquiries.create') }}" class="btn btn-primary">New enquiry</a>
    </div>

    <p class="text-muted">Need a style that is not in our catalogue? Describe it here and we will send you a quotation.</p>

    <div class="bc-card mb-3 p-3">
        <form method="GET" action="{{ route('customer.enquiries.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-sm-6 col-md-4">
                <label for="status" class="form-label small mb-1">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-sm-6 col-md-auto d-flex gap-2">
                <button type="submit" class="btn btn-primary">Filter</button>
                @if ($status)<a href="{{ route('customer.enquiries.index') }}" class="btn btn-outline-secondary">Clear</a>@endif
            </div>
        </form>
    </div>

    <div class="bc-card">
        @if ($enquiries->isEmpty())
            <div class="p-4 text-center text-muted">
                <p class="mb-3">No enquiries yet.</p>
                <a href="{{ route('customer.enquiries.create') }}" class="btn btn-primary btn-sm">Send an enquiry</a>
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-bc table-hover mb-0">
                    <thead><tr><th>Enquiry</th><th>Title</th><th class="text-end">Styles</th><th>Sent</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($enquiries as $enquiry)
                            <tr>
                                <td class="fw-semibold">{{ $enquiry->enquiry_number }}</td>
                                <td>{{ $enquiry->title }}</td>
                                <td class="text-end">{{ $enquiry->styles_count }}</td>
                                <td class="text-nowrap">{{ $enquiry->created_at->timezone('Asia/Dhaka')->format('d M Y') }}</td>
                                <td>@include('admin._pill', ['text' => $enquiry->statusLabel(), 'variant' => $variant[$enquiry->status] ?? 'secondary'])</td>
                                <td class="text-end"><a href="{{ route('customer.enquiries.show', ['enquiryNumber' => $enquiry->enquiry_number]) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3">{{ $enquiries->links() }}</div>
        @endif
    </div>
@endsection
