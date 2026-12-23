<table class="meta" style="margin-top:8px">
    <tr><td>Invoice no. / date</td><td><strong>{{ $shipment->invoice_number ?? 'DRAFT (not issued)' }}</strong>{{ $shipment->invoice_date ? ' / '.$shipment->invoice_date->format('d M Y') : '' }}</td></tr>
    <tr><td>L/C or contract</td><td>{{ $lc->lc_number }} ({{ $lc->kindLabel() }}), {{ $lc->issuing_bank }}</td></tr>
    @if($shipment->buyer_po_number)<tr><td>Buyer PO</td><td>{{ $shipment->buyer_po_number }}</td></tr>@endif
    <tr><td>Exporter</td><td>{{ $shipment->exporter_name }}, {{ $shipment->exporter_address }}@if($shipment->erc_number) (ERC {{ $shipment->erc_number }})@endif</td></tr>
    <tr><td>Consignee</td><td>{{ $shipment->consignee_name }}, {{ $shipment->consignee_address }}</td></tr>
    @if($shipment->notify_party)<tr><td>Notify party</td><td>{{ $shipment->notify_party }}</td></tr>@endif
    <tr><td>Port of loading</td><td>{{ $shipment->port_of_loading }}</td></tr>
    <tr><td>Port of discharge</td><td>{{ $shipment->port_of_discharge }}, {{ $shipment->country_of_destination }}</td></tr>
    <tr><td>Terms</td><td>{{ $shipment->incoterm }}, {{ \App\Models\ExportShipment::FREIGHT_TERMS[$shipment->freight_term] ?? '' }}; payment {{ $lc->payment_terms === 'usance' ? 'usance '.$lc->usance_days.' days' : 'at sight' }}</td></tr>
</table>
@if($isDraft)<p><span class="stamp">DRAFT</span> <span class="muted">Not issued. Not valid as a commercial document.</span></p>@endif
