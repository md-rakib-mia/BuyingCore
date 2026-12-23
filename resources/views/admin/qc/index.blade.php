@extends('layouts.admin')

@php $resultVariant = ['passed' => 'success', 'failed' => 'danger', 'hold' => 'warning']; @endphp

@section('title', 'Quality control')
@section('heading', 'Quality control')

@section('content')
    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.qc.index') }}" class="p-3 row g-2 align-items-end">
            <div class="col-md-4">
                <label for="result" class="form-label small mb-1">Result</label>
                <select id="result" name="result" class="form-select">
                    <option value="">All results</option>
                    @foreach (\App\Models\QcInspection::RESULT_LABELS as $key => $label)
                        <option value="{{ $key }}" @selected(request('result') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="{{ route('admin.qc.index') }}" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div>

    <div class="bc-card">
        <div class="card-header-bc d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>{{ number_format($inspections->total()) }} {{ \Illuminate\Support\Str::plural('inspection', $inspections->total()) }}</span>
            @can('create', \App\Models\QcInspection::class)
                <span class="d-flex gap-2">
                    <a href="{{ route('admin.qc.aql.create') }}" class="btn btn-sm btn-primary">New AQL inspection</a>
                    <a href="{{ route('admin.qc.create') }}" class="btn btn-sm btn-outline-primary">Manual inspection</a>
                </span>
            @endcan
        </div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead>
                    <tr><th>Date</th><th>Order</th><th>Type</th><th class="text-end">Sample</th><th class="text-end">Defects (C/M/m)</th><th class="text-end">Defect rate</th><th>Result</th><th>Inspector</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($inspections as $inspection)
                        <tr>
                            <td class="text-nowrap">{{ $inspection->inspected_on->format('d M Y') }}</td>
                            <td>{{ $inspection->order?->order_number }}</td>
                            <td>{{ $inspection->typeLabel() }}</td>
                            <td class="text-end">{{ number_format($inspection->sample_size) }} / {{ number_format($inspection->lot_size) }}</td>
                            <td class="text-end">{{ $inspection->critical_defects }} / {{ $inspection->major_defects }} / {{ $inspection->minor_defects }}</td>
                            <td class="text-end">{{ number_format($inspection->defectRate(), 1) }}%</td>
                            <td>@include('admin._pill', ['text' => $inspection->resultLabel(), 'variant' => $resultVariant[$inspection->result] ?? 'secondary'])</td>
                            <td>{{ $inspection->inspector?->name ?? '—' }}</td>
                            <td class="text-end"><a href="{{ route('admin.qc.show', $inspection) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted py-4">No inspections recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $inspections->links() }}</div>
    </div>
@endsection
