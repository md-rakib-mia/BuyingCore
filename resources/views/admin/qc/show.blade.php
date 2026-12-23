@extends('layouts.admin')

@php $resultVariant = ['passed' => 'success', 'failed' => 'danger', 'hold' => 'warning']; @endphp

@section('title', 'Inspection '.$inspection->order?->order_number)
@section('heading', 'QC inspection')

@section('content')
    <div class="mb-3">
        <a href="{{ route('admin.qc.index') }}" class="btn btn-sm btn-outline-secondary">Back to inspections</a>
    </div>

    <div class="mb-3 d-flex flex-wrap gap-2">
        @if ($inspection->isAql())
            <a href="{{ route('admin.qc.report', $inspection) }}" target="_blank" class="btn btn-sm btn-outline-primary">Print report</a>
            <a href="{{ route('admin.qc.report.pdf', $inspection) }}" class="btn btn-sm btn-outline-primary">Download PDF</a>
        @endif
    </div>

    <div class="bc-card" style="max-width: 720px;">
        <div class="card-header-bc d-flex justify-content-between align-items-center">
            <span>{{ $inspection->order?->order_number }} · {{ $inspection->typeLabel() }}</span>
            @include('admin._pill', ['text' => $inspection->resultLabel(), 'variant' => $resultVariant[$inspection->result] ?? 'secondary'])
        </div>
        <dl class="row p-3 mb-0">
            <dt class="col-sm-4">Date</dt><dd class="col-sm-8">{{ $inspection->inspected_on->format('d M Y') }}</dd>
            <dt class="col-sm-4">Product line</dt><dd class="col-sm-8">{{ $inspection->orderItem?->product_name ?? 'Whole order' }}</dd>
            <dt class="col-sm-4">Lot size</dt><dd class="col-sm-8">{{ number_format($inspection->lot_size) }}</dd>
            <dt class="col-sm-4">Sample size</dt><dd class="col-sm-8">{{ number_format($inspection->sample_size) }}</dd>
            <dt class="col-sm-4">Critical defects</dt><dd class="col-sm-8">{{ $inspection->critical_defects }}</dd>
            <dt class="col-sm-4">Major defects</dt><dd class="col-sm-8">{{ $inspection->major_defects }}</dd>
            <dt class="col-sm-4">Minor defects</dt><dd class="col-sm-8">{{ $inspection->minor_defects }}</dd>
            @if ($inspection->isAql())
                <dt class="col-sm-4">AQL plan</dt>
                <dd class="col-sm-8">Level II, code letter {{ $inspection->code_letter }}. Major AQL {{ number_format((float) $inspection->aql_major, 1) }}: accept {{ $inspection->accept_major }}, reject {{ $inspection->accept_major + 1 }}. Minor AQL {{ number_format((float) $inspection->aql_minor, 1) }}: accept {{ $inspection->accept_minor }}, reject {{ $inspection->accept_minor + 1 }}. Critical: accept 0.</dd>
            @endif
            <dt class="col-sm-4">Defect rate</dt><dd class="col-sm-8">{{ number_format($inspection->defectRate(), 1) }}% of the sample</dd>
            <dt class="col-sm-4">Inspector</dt><dd class="col-sm-8">{{ $inspection->inspector?->name ?? '—' }}</dd>
            @if ($inspection->defects->isNotEmpty())
                <dt class="col-sm-4">Defect list</dt>
                <dd class="col-sm-8">
                    @foreach ($inspection->defects as $d)
                        <div>{{ \App\Models\QcDefect::SEVERITIES[$d->severity] ?? $d->severity }}: {{ $d->description }} ({{ number_format($d->quantity) }})</div>
                    @endforeach
                </dd>
            @endif
            <dt class="col-sm-4">Remarks</dt><dd class="col-sm-8 mb-0" style="white-space: pre-line;">{{ $inspection->remarks ?? '—' }}</dd>
        </dl>
    </div>
@endsection
