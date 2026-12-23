@extends('documents.layout')

@section('title', 'Commercial Invoice '.($shipment->invoice_number ?? $shipment->shipment_number))
@section('doc_title', 'Commercial Invoice')
@section('doc_subtitle')<div class="muted">{{ $shipment->invoice_number ?? $shipment->shipment_number }}</div>@endsection

@section('content')
@include('documents._export-parties')

<h2>Goods</h2>
<div class="tw"><table class="grid">
    <thead><tr><th>#</th><th>Style</th><th>Description</th><th>Colour</th><th>HS code</th><th class="num">Qty (pcs)</th><th class="num">Unit price ({{ $shipment->currency }})</th><th class="num">Amount ({{ $shipment->currency }})</th></tr></thead>
    <tbody>
    @foreach($lines as $l)
        <tr><td>{{ $l->line_no }}</td><td>{{ $l->style_no }}</td><td>{{ $l->description }}</td><td>{{ $l->color }}</td><td>{{ $l->hs_code }}</td>
            <td class="num">{{ number_format($l->quantity) }}</td><td class="num">{{ number_format((float) $l->unit_price, 2) }}</td><td class="num">{{ number_format((float) $l->amount, 2) }}</td></tr>
    @endforeach
    </tbody>
</table></div>
<table class="totals">
    <tr><td>Total quantity</td><td class="num">{{ number_format($totalQuantity) }} pcs</td></tr>
    <tr><td>Goods value</td><td class="num">{{ $cur($shipment->subtotal) }}</td></tr>
    @if((float) $shipment->freight_amount > 0)<tr><td>Freight</td><td class="num">{{ $cur($shipment->freight_amount) }}</td></tr>@endif
    @if((float) $shipment->insurance_amount > 0)<tr><td>Insurance</td><td class="num">{{ $cur($shipment->insurance_amount) }}</td></tr>@endif
    <tr class="final"><td>Total {{ $shipment->incoterm }}</td><td class="num">{{ $cur($shipment->total) }}</td></tr>
</table>
<p><strong>Amount in words:</strong> {{ $amountInWords }}</p>
@if($shipment->bdtEquivalent())<p class="muted">BDT equivalent at {{ $shipment->exchange_rate }}: BDT {{ number_format((float) $shipment->bdtEquivalent(), 2) }}</p>@endif
<p class="muted">Cartons: {{ number_format($totals['cartons']) }} &middot; Net weight {{ \App\Models\ExportShipment::kg($totals['net_g']) }} kg &middot; Gross weight {{ \App\Models\ExportShipment::kg($totals['gross_g']) }} kg &middot; {{ \App\Models\ExportShipment::cbm($totals['cbm_milli']) }} CBM</p>

<table class="sign"><tr><td><div class="line">Authorised signature, {{ $shipment->exporter_name }}</div></td></tr></table>
@endsection
