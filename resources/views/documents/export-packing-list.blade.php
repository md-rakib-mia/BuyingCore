@extends('documents.layout')

@section('title', 'Packing List '.($shipment->invoice_number ?? $shipment->shipment_number))
@section('doc_title', 'Packing List')
@section('doc_subtitle')<div class="muted">Invoice {{ $shipment->invoice_number ?? $shipment->shipment_number }}</div>@endsection

@section('content')
@include('documents._export-parties')

<h2>Packing details</h2>
<div class="tw"><table class="grid" style="font-size:10px">
    <thead><tr><th>Carton nos.</th><th>Style</th><th>Colour</th><th>Sizes</th><th class="num">Pcs/ctn</th><th class="num">Ctns</th><th class="num">Pcs</th><th class="num">Net kg</th><th class="num">Gross kg</th><th>Carton size (cm)</th></tr></thead>
    <tbody>
    @foreach($rows as $r)
        <tr><td>{{ $r->carton_from }}-{{ $r->carton_to }}</td><td>{{ $r->style_no }}</td><td>{{ $r->color }}</td><td>{{ $r->sizeText() }}</td>
            <td class="num">{{ $r->pcs_per_carton }}</td><td class="num">{{ $r->cartonCount() }}</td><td class="num">{{ number_format($r->pieces()) }}</td>
            <td class="num">{{ \App\Models\ExportShipment::kg($r->cartonCount() * $r->net_g_per_carton) }}</td><td class="num">{{ \App\Models\ExportShipment::kg($r->cartonCount() * $r->gross_g_per_carton) }}</td>
            <td>{{ $r->length_cm }} x {{ $r->width_cm }} x {{ $r->height_cm }}</td></tr>
    @endforeach
    <tr style="font-weight:bold"><td colspan="5">Total</td><td class="num">{{ number_format($totals['cartons']) }}</td><td class="num">{{ number_format($totals['pieces']) }}</td>
        <td class="num">{{ \App\Models\ExportShipment::kg($totals['net_g']) }}</td><td class="num">{{ \App\Models\ExportShipment::kg($totals['gross_g']) }}</td><td>{{ \App\Models\ExportShipment::cbm($totals['cbm_milli']) }} CBM</td></tr>
    </tbody>
</table></div>
@if($shipment->marks_and_numbers)<p><strong>Shipping marks:</strong> {{ $shipment->marks_and_numbers }}</p>@endif
<table class="sign"><tr><td><div class="line">Authorised signature, {{ $shipment->exporter_name }}</div></td></tr></table>
@endsection
