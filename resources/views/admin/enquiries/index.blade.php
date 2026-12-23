@extends('layouts.admin')

@php
    $variant = ['new' => 'secondary', 'in_review' => 'info', 'quoted' => 'primary', 'accepted' => 'success', 'converted' => 'success', 'closed' => 'dark'];
@endphp

@section('title', 'Enquiries')
@section('heading', 'Enquiries')

@section('content')
    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.enquiries.index') }}" class="p-3 row g-2 align-items-end">
            <div class="col-md-3">
                <label for="status" class="form-label small mb-1">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All</option>
                    @foreach (\App\Models\Enquiry::LABELS as $key => $label)
                        <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-5">
                <label for="q" class="form-label small mb-1">Search number or title</label>
                <input type="text" id="q" name="q" value="{{ $search }}" maxlength="60" class="form-control">
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="{{ route('admin.enquiries.index') }}" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div>

    <div class="bc-card">
        <div class="card-header-bc d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>{{ number_format($enquiries->total()) }} {{ \Illuminate\Support\Str::plural('enquiry', $enquiries->total()) }}</span>
            <span class="d-flex gap-2">
                <a href="{{ route('admin.quotations.index') }}" class="btn btn-sm btn-outline-secondary">Quotations</a>
                @can('create', \App\Models\Enquiry::class)
                    <a href="{{ route('admin.enquiries.create') }}" class="btn btn-sm btn-primary">New enquiry</a>
                @endcan
            </span>
        </div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead><tr><th>Enquiry</th><th>Buyer</th><th>Title</th><th class="text-end">Styles</th><th>Target date</th><th>Received</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($enquiries as $enquiry)
                        <tr>
                            <td class="fw-semibold"><a href="{{ route('admin.enquiries.show', $enquiry) }}" class="text-decoration-none">{{ $enquiry->enquiry_number }}</a></td>
                            <td>{{ $enquiry->customer?->name }}</td>
                            <td>{{ $enquiry->title }}</td>
                            <td class="text-end">{{ $enquiry->styles_count }}</td>
                            <td class="text-nowrap">{{ $enquiry->target_date?->format('d M Y') ?? '—' }}</td>
                            <td class="text-nowrap">{{ $enquiry->created_at->timezone('Asia/Dhaka')->format('d M Y') }}</td>
                            <td>@include('admin._pill', ['text' => $enquiry->statusLabel(), 'variant' => $variant[$enquiry->status] ?? 'secondary'])</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No enquiries found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $enquiries->links() }}</div>
    </div>
@endsection
