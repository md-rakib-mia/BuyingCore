@extends('documents.layout')

@section('title', 'EXP data sheet '.($shipment->invoice_number ?? $shipment->shipment_number))
@section('doc_title', 'EXP form data sheet')
@section('doc_subtitle')<div class="muted">Particulars for the authorised dealer bank. The EXP form itself is issued by the bank.</div>@endsection

@section('content')
<table class="meta" style="margin-top:8px">
    <tr><td>Exporter</td><td>{{ $shipment->exporter_name }}, {{ $shipment->exporter_address }}</td></tr>
    <tr><td>ERC number</td><td>{{ $shipment->erc_number ?? '—' }}</td></tr>
    <tr><td>Buyer</td><td>{{ $shipment->consignee_name }}, {{ $shipment->consignee_address }}</td></tr>
    <tr><td>Country of destination</td><td>{{ $shipment->country_of_destination }}</td></tr>
    <tr><td>Invoice no. / date</td><td>{{ $shipment->invoice_number ?? 'DRAFT' }}{{ $shipment->invoice_date ? ' / '.$shipment->invoice_date->format('d M Y') : '' }}</td></tr>
    <tr><td>L/C or contract no. / date</td><td>{{ $lc->lc_number }} / {{ $lc->issue_date->format('d M Y') }}</td></tr>
    <tr><td>Issuing bank</td><td>{{ $lc->issuing_bank }}</td></tr>
    <tr><td>Invoice value</td><td><strong>{{ $cur($shipment->total) }}</strong> ({{ $shipment->incoterm }})</td></tr>
    @if($shipment->bdtEquivalent())<tr><td>BDT equivalent</td><td>BDT {{ number_format((float) $shipment->bdtEquivalent(), 2) }} at {{ $shipment->exchange_rate }}</td></tr>@endif
    <tr><td>Quantity</td><td>{{ number_format($totalQuantity) }} pcs in {{ number_format($totals['cartons']) }} cartons</td></tr>
    <tr><td>Net / gross weight</td><td>{{ \App\Models\ExportShipment::kg($totals['net_g']) }} kg / {{ \App\Models\ExportShipment::kg($totals['gross_g']) }} kg</td></tr>
    <tr><td>Volume</td><td>{{ \App\Models\ExportShipment::cbm($totals['cbm_milli']) }} CBM</td></tr>
    <tr><td>Port of loading / discharge</td><td>{{ $shipment->port_of_loading }} / {{ $shipment->port_of_discharge }}</td></tr>
    <tr><td>Authorised dealer bank</td><td>{{ $shipment->ad_bank ?? '—' }}</td></tr>
    <tr><td>EXP number / date</td><td>{{ $shipment->exp_number ?? 'Not yet issued' }}{{ $shipment->exp_date ? ' / '.$shipment->exp_date->format('d M Y') : '' }}</td></tr>
</table>
@if($isDraft)<p><span class="stamp">DRAFT</span></p>@endif
<h2>Goods</h2>
<div class="tw"><table class="grid">
    <thead><tr><th>Description</th><th>HS code</th><th class="num">Qty</th><th class="num">Amount ({{ $shipment->currency }})</th></tr></thead>
    <tbody>
    @foreach($lines as $l)
        <tr><td>{{ $l->style_no }} {{ $l->description }} {{ $l->color }}</td><td>{{ $l->hs_code }}</td><td class="num">{{ number_format($l->quantity) }}</td><td class="num">{{ number_format((float) $l->amount, 2) }}</td></tr>
    @endforeach
    </tbody>
</table></div>
@endsection
