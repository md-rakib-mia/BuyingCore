@extends('documents.layout')

@section('title', 'B/L particulars '.($shipment->invoice_number ?? $shipment->shipment_number))
@section('doc_title', 'Bill of Lading particulars')
@section('doc_subtitle')<div class="muted">For the freight forwarder or shipping line. The B/L is issued by the carrier.</div>@endsection

@section('content')
<table class="meta" style="margin-top:8px">
    <tr><td>Shipper</td><td>{{ $shipment->exporter_name }}, {{ $shipment->exporter_address }}</td></tr>
    <tr><td>Consignee</td><td>{{ $shipment->consignee_name }}, {{ $shipment->consignee_address }}</td></tr>
    <tr><td>Notify party</td><td>{{ $shipment->notify_party ?? '—' }}</td></tr>
    <tr><td>Port of loading</td><td>{{ $shipment->port_of_loading }}</td></tr>
    <tr><td>Port of discharge</td><td>{{ $shipment->port_of_discharge }}</td></tr>
    <tr><td>Freight</td><td>{{ strtoupper($shipment->freight_term) }} ({{ $shipment->incoterm }})</td></tr>
    <tr><td>Booking no.</td><td>{{ $shipment->booking_number ?? '—' }}</td></tr>
    <tr><td>Vessel / voyage</td><td>{{ $shipment->vessel ?? '—' }} {{ $shipment->voyage }}</td></tr>
    <tr><td>B/L no. / date</td><td>{{ $shipment->bl_number ?? 'Not yet issued' }}{{ $shipment->bl_date ? ' / '.$shipment->bl_date->format('d M Y') : '' }}</td></tr>
    <tr><td>L/C no.</td><td>{{ $lc->lc_number }}, latest shipment {{ $lc->latest_shipment_date->format('d M Y') }}</td></tr>
    <tr><td>Shipping marks</td><td>{{ $shipment->marks_and_numbers ?? '—' }}</td></tr>
    <tr><td>Packages</td><td>{{ number_format($totals['cartons']) }} cartons, {{ number_format($totals['pieces']) }} pcs</td></tr>
    <tr><td>Gross weight</td><td>{{ \App\Models\ExportShipment::kg($totals['gross_g']) }} kg</td></tr>
    <tr><td>Measurement</td><td>{{ \App\Models\ExportShipment::cbm($totals['cbm_milli']) }} CBM</td></tr>
    <tr><td>Description of goods</td><td>@foreach($lines->pluck('description')->unique() as $d){{ $d }}@if(! $loop->last); @endif @endforeach (invoice {{ $shipment->invoice_number ?? 'draft' }})</td></tr>
</table>
@if($isDraft)<p><span class="stamp">DRAFT</span></p>@endif
@endsection
