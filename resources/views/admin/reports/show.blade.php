@extends('layouts.admin')

@section('title', $title)
@section('heading', $title)

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <a href="{{ route('admin.reports.index') }}" class="btn btn-outline-secondary btn-sm">&larr; All reports</a>
        <div class="d-flex gap-2">
            <a href="{{ request()->fullUrlWithQuery(['format' => 'csv']) }}" class="btn btn-outline-primary btn-sm">Download CSV</a>
            <a href="{{ request()->fullUrlWithQuery(['format' => 'pdf']) }}" class="btn btn-outline-primary btn-sm">Download PDF</a>
        </div>
    </div>

    @if (! empty($meta))
        <div class="bc-card mb-3 p-3 small">
            @foreach ($meta as $label => $value)
                <span class="me-4"><span class="text-muted">{{ $label }}:</span> {{ $value }}</span>
            @endforeach
        </div>
    @endif

    @if ($truncated)
        <div class="alert alert-warning">
            Only the first {{ number_format(\App\Services\ReportService::DISPLAY_LIMIT) }} rows are shown here. Download the CSV to get every row.
        </div>
    @endif

    <div class="bc-card">
        <div class="card-header-bc">{{ number_format(count($rows)) }} {{ count($rows) === 1 ? 'row' : 'rows' }}</div>
        <div class="table-responsive">
            <table class="table table-hover table-sm mb-0 align-middle small">
                <thead>
                    <tr>@foreach ($columns as $column)<th>{{ $column }}</th>@endforeach</tr>
                </thead>
                <tbody>
                @forelse ($rows as $row)
                    <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($columns) }}" class="text-center text-muted py-4">No data for the selected filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
