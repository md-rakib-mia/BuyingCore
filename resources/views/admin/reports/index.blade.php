@extends('layouts.admin')

@section('title', 'Reports')
@section('heading', 'Reports')

@section('content')
    <p class="text-muted">Choose a report and an optional date range. The on-screen view and the PDF show up to {{ number_format(\App\Services\ReportService::DISPLAY_LIMIT) }} rows; the CSV export has no row cap. Ranges are limited to {{ config('buyingcore.reports.max_export_range_days') }} days.</p>

    <div class="row g-3">
        @foreach ($types as $key => $label)
            <div class="col-12 col-lg-6">
                <div class="bc-card h-100">
                    <div class="card-header-bc">{{ $label }}</div>
                    <form method="GET" action="{{ route('admin.reports.show', $key) }}" class="p-3">
                        <div class="row g-2">
                            <div class="col-6">
                                <label for="from-{{ $key }}" class="form-label small mb-1">From</label>
                                <input type="date" id="from-{{ $key }}" name="from" class="form-control form-control-sm">
                            </div>
                            <div class="col-6">
                                <label for="to-{{ $key }}" class="form-label small mb-1">To</label>
                                <input type="date" id="to-{{ $key }}" name="to" class="form-control form-control-sm">
                            </div>
                            @if ($key === 'orders')
                                <div class="col-12">
                                    <label for="status-{{ $key }}" class="form-label small mb-1">Order status</label>
                                    <select id="status-{{ $key }}" name="status" class="form-select form-select-sm">
                                        <option value="">All statuses</option>
                                        @foreach ($statuses as $value => $statusLabel)
                                            <option value="{{ $value }}">{{ $statusLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <button type="submit" name="format" value="html" class="btn btn-primary btn-sm">View</button>
                            <button type="submit" name="format" value="csv" class="btn btn-outline-primary btn-sm">CSV</button>
                            <button type="submit" name="format" value="pdf" class="btn btn-outline-primary btn-sm">PDF</button>
                        </div>
                    </form>
                </div>
            </div>
        @endforeach
    </div>
@endsection
