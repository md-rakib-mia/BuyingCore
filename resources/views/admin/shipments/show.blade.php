@extends('layouts.admin')

@section('title', $shipment->invoice_number ?? $shipment->shipment_number)
@section('heading', 'Shipment '.$shipment->shipment_number)

@php
    $cur = $shipment->currency;
    $bdt = $shipment->bdtEquivalent();
    $canShip = $shipment->isIssued() || $shipment->isShipped();
@endphp

@section('content')
    <div class="mb-3 d-flex flex-wrap gap-2">
        <a href="{{ route('admin.lc.show', $lc) }}" class="btn btn-sm btn-outline-secondary">Back to L/C {{ $lc->lc_number }}</a>
        @can('update', $shipment)<a href="{{ route('admin.shipments.edit', $shipment) }}" class="btn btn-sm btn-outline-primary">Edit draft</a>@endcan
    </div>

    @foreach ($errors->get('issue') as $group)
        @foreach ((array) $group as $problem)<div class="alert alert-danger py-2 small">{{ $problem }}</div>@endforeach
    @endforeach

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-7">
            <div class="bc-card h-100">
                <div class="card-header-bc d-flex flex-wrap justify-content-between gap-2">
                    <span>{{ $shipment->invoice_number ?? 'No invoice number yet' }}</span>
                    @include('admin._pill', ['text' => $shipment->statusLabel(), 'variant' => $shipment->badgeClass()])
                </div>
                <dl class="row p-3 mb-0 small">
                    <dt class="col-5 col-md-4">L/C</dt><dd class="col-7 col-md-8">{{ $lc->lc_number }}</dd>
                    <dt class="col-5 col-md-4">Exporter</dt><dd class="col-7 col-md-8">{{ $shipment->exporter_name }}<br>{{ $shipment->exporter_address }}@if ($shipment->erc_number)<br>ERC {{ $shipment->erc_number }}@endif</dd>
                    <dt class="col-5 col-md-4">Consignee</dt><dd class="col-7 col-md-8">{{ $shipment->consignee_name }}<br>{{ $shipment->consignee_address }}</dd>
                    <dt class="col-5 col-md-4">Notify</dt><dd class="col-7 col-md-8">{{ $shipment->notify_party ?? '—' }}</dd>
                    <dt class="col-5 col-md-4">Route</dt><dd class="col-7 col-md-8">{{ $shipment->port_of_loading }} to {{ $shipment->port_of_discharge }}, {{ $shipment->country_of_destination }}</dd>
                    <dt class="col-5 col-md-4">Terms</dt><dd class="col-7 col-md-8">{{ $shipment->incoterm }}, {{ \App\Models\ExportShipment::FREIGHT_TERMS[$shipment->freight_term] ?? $shipment->freight_term }}</dd>
                    <dt class="col-5 col-md-4">Invoice date</dt><dd class="col-7 col-md-8">{{ $shipment->invoice_date?->format('d M Y') ?? 'Set when issued' }}</dd>
                    <dt class="col-5 col-md-4">Buyer PO</dt><dd class="col-7 col-md-8">{{ $shipment->buyer_po_number ?? '—' }}</dd>
                    @if ($shipment->order)<dt class="col-5 col-md-4">Order</dt><dd class="col-7 col-md-8">{{ $shipment->order->order_number }}</dd>@endif
                    @if ($shipment->status_reason)<dt class="col-5 col-md-4">Cancelled because</dt><dd class="col-7 col-md-8">{{ $shipment->status_reason }}</dd>@endif
                </dl>
            </div>
        </div>
        <div class="col-12 col-lg-5">
            <div class="bc-card h-100">
                <div class="card-header-bc">Totals</div>
                <div class="p-3 small">
                    <div class="d-flex justify-content-between"><span>Goods</span><span>{{ $cur }} {{ number_format((float) $shipment->subtotal, 2) }}</span></div>
                    @if ((float) $shipment->freight_amount > 0)<div class="d-flex justify-content-between"><span>Freight</span><span>{{ $cur }} {{ number_format((float) $shipment->freight_amount, 2) }}</span></div>@endif
                    @if ((float) $shipment->insurance_amount > 0)<div class="d-flex justify-content-between"><span>Insurance</span><span>{{ $cur }} {{ number_format((float) $shipment->insurance_amount, 2) }}</span></div>@endif
                    <div class="d-flex justify-content-between fw-bold border-top mt-1 pt-1"><span>Total</span><span>{{ $cur }} {{ number_format((float) $shipment->total, 2) }}</span></div>
                    @if ($bdt)<div class="text-muted mt-2">About BDT {{ number_format((float) $bdt, 2) }} at {{ $shipment->exchange_rate }} (rate saved with this invoice)</div>@endif
                    <hr>
                    <div>{{ number_format($shipment->totalQuantity()) }} pcs &middot; {{ number_format($totals['cartons']) }} cartons</div>
                    <div>Net {{ \App\Models\ExportShipment::kg($totals['net_g']) }} kg &middot; Gross {{ \App\Models\ExportShipment::kg($totals['gross_g']) }} kg &middot; {{ \App\Models\ExportShipment::cbm($totals['cbm_milli']) }} CBM</div>
                </div>
            </div>
        </div>
    </div>

    @foreach ($shipment->warnings() as $w)<div class="alert alert-warning py-2 small">{{ $w }}</div>@endforeach

    @if ($shipment->isDraft())
        <div class="bc-card mb-3">
            <div class="card-header-bc">Ready to issue?</div>
            <div class="p-3">
                @if ($problems === [])
                    <p class="small mb-2 text-success">All checks pass. Issuing allocates the invoice number, locks the invoice and uses up the L/C value.</p>
                    @can('issue', $shipment)
                        <form method="POST" action="{{ route('admin.shipments.issue', $shipment) }}" data-confirm="Issue this invoice? It can no longer be edited.">@csrf
                            <button class="btn btn-success">Issue invoice</button>
                        </form>
                    @endcan
                @else
                    <p class="small mb-1 fw-semibold">Fix these before issuing:</p>
                    <ul class="small mb-0">@foreach ($problems as $p)<li>{{ $p }}</li>@endforeach</ul>
                @endif
            </div>
        </div>
    @endif

    <div class="bc-card mb-3">
        <div class="card-header-bc">Invoice lines</div>
        <div class="table-responsive">
            <table class="table table-bc mb-0" style="min-width: 780px">
                <thead><tr><th>#</th><th>Style</th><th>Description</th><th>Colour</th><th>HS</th><th class="text-end">Qty</th><th class="text-end">Unit price</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                @foreach ($shipment->lines as $l)
                    <tr><td>{{ $l->line_no }}</td><td>{{ $l->style_no }}</td><td>{{ $l->description }}</td><td>{{ $l->color ?: '—' }}</td><td>{{ $l->hs_code ?? '—' }}</td>
                        <td class="text-end">{{ number_format($l->quantity) }}</td><td class="text-end">{{ number_format((float) $l->unit_price, 2) }}</td><td class="text-end">{{ number_format((float) $l->amount, 2) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="bc-card mb-3">
        <div class="card-header-bc">Packing list</div>
        <div class="table-responsive">
            <table class="table table-bc mb-0" style="min-width: 900px">
                <thead><tr><th>Cartons</th><th>Style</th><th>Colour</th><th>Sizes</th><th class="text-end">Pcs/ctn</th><th class="text-end">Ctns</th><th class="text-end">Pcs</th><th class="text-end">Net kg</th><th class="text-end">Gross kg</th><th>Size cm</th></tr></thead>
                <tbody>
                @foreach ($shipment->packingRows as $r)
                    <tr><td class="text-nowrap">{{ $r->carton_from }}-{{ $r->carton_to }}</td><td>{{ $r->style_no }}</td><td>{{ $r->color ?: '—' }}</td><td>{{ $r->sizeText() }}</td>
                        <td class="text-end">{{ $r->pcs_per_carton }}</td><td class="text-end">{{ $r->cartonCount() }}</td><td class="text-end">{{ number_format($r->pieces()) }}</td>
                        <td class="text-end">{{ \App\Models\ExportShipment::kg($r->cartonCount() * $r->net_g_per_carton) }}</td><td class="text-end">{{ \App\Models\ExportShipment::kg($r->cartonCount() * $r->gross_g_per_carton) }}</td>
                        <td class="text-nowrap">{{ $r->length_cm }}x{{ $r->width_cm }}x{{ $r->height_cm }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="bc-card mb-3">
        <div class="card-header-bc">Documents</div>
        <div class="p-3 d-flex flex-wrap gap-2">
            @if ($shipment->isCancelled())
                <span class="text-muted small">Cancelled shipments have no documents.</span>
            @else
                @foreach (\App\Models\ExportShipment::DOCUMENTS as $key => $title)
                    <div class="btn-group btn-group-sm">
                        <a href="{{ route('admin.shipments.document', [$shipment, $key]) }}" target="_blank" rel="noopener" class="btn btn-outline-primary">{{ $title }}</a>
                        <a href="{{ route('admin.shipments.document.pdf', [$shipment, $key]) }}" class="btn btn-outline-secondary">PDF</a>
                    </div>
                @endforeach
            @endif
        </div>
        <div class="px-3 pb-3 small text-muted">The EXP form is issued by your bank and the B/L by the shipping line. These sheets only collect the particulars for them; they are not the official documents.</div>
    </div>

    @if ($canShip)
        @can('ship', $shipment)
            <div class="bc-card mb-3">
                <div class="card-header-bc">Shipping details (booking, B/L, EXP)</div>
                <form method="POST" action="{{ route('admin.shipments.shipping', $shipment) }}" class="p-3">
                    @csrf
                    <div class="row">
                        @if ($shipment->isIssued())
                            <div class="col-12 col-md-4"><x-field name="booking_number" label="Booking number" :value="$shipment->booking_number" maxlength="40" /></div>
                            <div class="col-12 col-md-4"><x-field name="vessel" label="Vessel" :value="$shipment->vessel" maxlength="100" /></div>
                            <div class="col-12 col-md-4"><x-field name="voyage" label="Voyage" :value="$shipment->voyage" maxlength="40" /></div>
                            <div class="col-12 col-md-6"><x-field name="bl_number" label="B/L number" :value="$shipment->bl_number" maxlength="40" /></div>
                            <div class="col-12 col-md-6"><x-field name="bl_date" type="date" label="Shipped on board date" :value="$shipment->bl_date?->toDateString()" /></div>
                        @else
                            <div class="col-12 small mb-2">B/L {{ $shipment->bl_number }} dated {{ $shipment->bl_date?->format('d M Y') }}, vessel {{ $shipment->vessel ?? '—' }}.</div>
                        @endif
                        <div class="col-12 col-md-4"><x-field name="exp_number" label="EXP number (from bank)" :value="$shipment->exp_number" maxlength="40" /></div>
                        <div class="col-12 col-md-4"><x-field name="exp_date" type="date" label="EXP date" :value="$shipment->exp_date?->toDateString()" /></div>
                        <div class="col-12 col-md-4"><x-field name="ad_bank" label="Authorised dealer bank" :value="$shipment->ad_bank" maxlength="150" /></div>
                        <div class="col-12"><x-field name="marks_and_numbers" label="Shipping marks" :value="$shipment->marks_and_numbers" maxlength="200" /></div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-primary" name="action" value="save">Save details</button>
                        @if ($shipment->isIssued())<button class="btn btn-success" name="action" value="ship">Save and mark shipped</button>@endif
                    </div>
                </form>
            </div>
        @endcan
    @endif

    @can('cancel', $shipment)
        <div class="bc-card">
            <div class="card-header-bc">Cancel shipment</div>
            <form method="POST" action="{{ route('admin.shipments.cancel', $shipment) }}" class="p-3" data-confirm="Cancel this shipment? The L/C value is released and the invoice number is not reused.">@csrf
                <label for="cancel-reason" class="form-label">Reason</label>
                <input id="cancel-reason" name="reason" class="form-control mb-2" maxlength="255" required>
                <button class="btn btn-outline-danger">Cancel shipment</button>
            </form>
        </div>
    @endcan
@endsection
