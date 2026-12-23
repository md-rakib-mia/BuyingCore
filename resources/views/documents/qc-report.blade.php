@extends('documents.layout')

@section('title', 'QC report '.$order?->order_number)
@section('doc_title', 'Inspection Report (AQL)')
@section('doc_subtitle')
    <div class="muted">{{ $order?->order_number }} · {{ $inspection->typeLabel() }}</div>
@endsection

@section('content')
<h2>Inspection</h2>
<table class="meta">
    <tr><td>Order</td><td>{{ $order?->order_number }}</td></tr>
    <tr><td>Inspection type</td><td>{{ $inspection->typeLabel() }}</td></tr>
    <tr><td>Date</td><td>{{ $inspection->inspected_on->format('d M Y') }}</td></tr>
    <tr><td>Product line</td><td>{{ $inspection->orderItem?->product_name ?? 'Whole order' }}</td></tr>
    <tr><td>Inspector</td><td>{{ $inspection->inspector?->name ?? '-' }}</td></tr>
</table>

<h2>Sampling plan</h2>
<table class="meta">
    <tr><td>Lot size</td><td>{{ number_format($inspection->lot_size) }} pcs</td></tr>
    <tr><td>Standard</td><td>ANSI/ASQ Z1.4 (ISO 2859-1), general inspection level II, normal, single sampling, code letter {{ $inspection->code_letter }}</td></tr>
    <tr><td>Sample size</td><td>{{ number_format($inspection->sample_size) }} pcs</td></tr>
</table>

<div class="tw">
<table class="grid">
    <thead><tr><th>Class</th><th class="num">AQL</th><th class="num">Accept (Ac)</th><th class="num">Reject (Re)</th><th class="num">Found</th><th>Result</th></tr></thead>
    <tbody>
        <tr><td>Critical</td><td class="num">0</td><td class="num">0</td><td class="num">1</td><td class="num">{{ $inspection->critical_defects }}</td><td>{{ $inspection->critical_defects === 0 ? 'Within limit' : 'Over limit' }}</td></tr>
        <tr><td>Major</td><td class="num">{{ number_format((float) $inspection->aql_major, 1) }}</td><td class="num">{{ $inspection->accept_major }}</td><td class="num">{{ $inspection->accept_major + 1 }}</td><td class="num">{{ $inspection->major_defects }}</td><td>{{ $inspection->major_defects <= $inspection->accept_major ? 'Within limit' : 'Over limit' }}</td></tr>
        <tr><td>Minor</td><td class="num">{{ number_format((float) $inspection->aql_minor, 1) }}</td><td class="num">{{ $inspection->accept_minor }}</td><td class="num">{{ $inspection->accept_minor + 1 }}</td><td class="num">{{ $inspection->minor_defects }}</td><td>{{ $inspection->minor_defects <= $inspection->accept_minor ? 'Within limit' : 'Over limit' }}</td></tr>
    </tbody>
</table>
</div>

<table class="totals">
    <tr class="final"><td>Verdict</td><td class="num">{{ strtoupper($inspection->resultLabel()) }}</td></tr>
</table>

<h2>Defects found</h2>
<div class="tw">
<table class="grid">
    <thead><tr><th>#</th><th>Severity</th><th>Defect</th><th class="num">Pieces</th></tr></thead>
    <tbody>
    @forelse($defects as $i => $d)
        <tr><td>{{ $i + 1 }}</td><td>{{ \App\Models\QcDefect::SEVERITIES[$d->severity] ?? $d->severity }}</td><td>{{ $d->description }}</td><td class="num">{{ number_format($d->quantity) }}</td></tr>
    @empty
        <tr><td colspan="4">No defects found in the sample.</td></tr>
    @endforelse
    </tbody>
</table>
</div>

@if($inspection->remarks)
    <h2>Remarks</h2>
    <p>{!! nl2br(e($inspection->remarks)) !!}</p>
@endif

<table class="sign">
    <tr>
        <td><div class="line">Inspector</div></td>
        <td><div class="line">Factory representative</div></td>
        <td><div class="line">Approved by</div></td>
    </tr>
</table>
@endsection
