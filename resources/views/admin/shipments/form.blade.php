@extends('layouts.admin')

@php
    use App\Support\Money;
    $editing = $shipment->exists;
    $cur = $lc->currency;
    $lineRows = $editing ? $shipment->lines->map(fn ($l) => ['style_no' => $l->style_no, 'description' => $l->description, 'color' => $l->color, 'hs_code' => $l->hs_code, 'quantity' => $l->quantity, 'unit_price' => $l->unit_price])->all() : [];
    $packRows = $editing ? $shipment->packingRows->map(fn ($r) => ['carton_from' => $r->carton_from, 'carton_to' => $r->carton_to, 'style_no' => $r->style_no, 'color' => $r->color,
        'sizes' => collect((array) $r->sizes)->map(fn ($q, $s) => $s.':'.$q)->implode(', '), 'pcs_per_carton' => $r->pcs_per_carton,
        'net_kg' => number_format($r->net_g_per_carton / 1000, 3, '.', ''), 'gross_kg' => number_format($r->gross_g_per_carton / 1000, 3, '.', ''),
        'length_cm' => $r->length_cm, 'width_cm' => $r->width_cm, 'height_cm' => $r->height_cm])->all() : [];
    $nLines = max(6, count($lineRows) + 3);
    $nPack = max(6, count($packRows) + 3);
    $v = fn (string $key, $default = null) => old($key, $default);
    $cls = fn (string $key) => $errors->has($key) ? ' is-invalid' : '';
@endphp

@section('title', $editing ? 'Edit '.$shipment->shipment_number : 'New shipment')
@section('heading', $editing ? 'Edit '.$shipment->shipment_number : 'New shipment for L/C '.$lc->lc_number)

@section('content')
    <div class="mb-3"><a href="{{ $editing ? route('admin.shipments.show', $shipment) : route('admin.lc.show', $lc) }}" class="btn btn-sm btn-outline-secondary">Back</a></div>

    <div class="alert alert-info small">
        Amounts are in <strong>{{ $cur }}</strong> (the L/C currency). Line amounts, totals, cartons, weights and CBM are calculated for you.
        Available on this L/C: <strong>{{ $cur }} {{ Money::fromMinor($remaining) }}</strong>.
        Saving a draft does not use up the L/C; issuing the invoice does.
    </div>

    <form method="POST" action="{{ $editing ? route('admin.shipments.update', $shipment) : route('admin.shipments.store', $lc) }}">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="bc-card mb-3">
            <div class="card-header-bc">Parties</div>
            <div class="p-3 row">
                <div class="col-12 col-md-6"><x-field name="exporter_name" label="Exporter" :value="$shipment->exporter_name" :required="true" maxlength="150" /></div>
                <div class="col-12 col-md-6"><x-field name="exporter_address" label="Exporter address" :value="$shipment->exporter_address" :required="true" maxlength="255" /></div>
                <div class="col-12 col-md-6"><x-field name="erc_number" label="Exporter ERC number" :value="$shipment->erc_number" maxlength="40" /></div>
                <div class="col-12 col-md-6"><x-field name="buyer_po_number" label="Buyer PO number" :value="$shipment->buyer_po_number" maxlength="60" /></div>
                <div class="col-12 col-md-6"><x-field name="consignee_name" label="Consignee (buyer)" :value="$shipment->consignee_name" :required="true" maxlength="150" /></div>
                <div class="col-12 col-md-6"><x-field name="consignee_address" label="Consignee address" :value="$shipment->consignee_address" :required="true" maxlength="255" /></div>
                <div class="col-12"><x-field name="notify_party" label="Notify party" :value="$shipment->notify_party" maxlength="255" /></div>
            </div>
        </div>

        <div class="bc-card mb-3">
            <div class="card-header-bc">Shipment terms</div>
            <div class="p-3 row">
                <div class="col-12 col-md-4"><x-field name="country_of_destination" label="Country of destination" :value="$shipment->country_of_destination" :required="true" maxlength="80" /></div>
                <div class="col-12 col-md-4"><x-field name="port_of_loading" label="Port of loading" :value="$shipment->port_of_loading" :required="true" maxlength="100" /></div>
                <div class="col-12 col-md-4"><x-field name="port_of_discharge" label="Port of discharge" :value="$shipment->port_of_discharge" :required="true" maxlength="100" /></div>
                <div class="col-6 col-md-3">
                    <label for="f-incoterm" class="form-label required">Incoterm</label>
                    <select id="f-incoterm" name="incoterm" class="form-select mb-3{{ $cls('incoterm') }}">
                        @foreach (\App\Models\ExportShipment::INCOTERMS as $k => $label)<option value="{{ $k }}" @selected($v('incoterm', $shipment->incoterm) === $k)>{{ $label }}</option>@endforeach
                    </select>
                    @error('incoterm')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-6 col-md-3">
                    <label for="f-freight_term" class="form-label required">Freight</label>
                    <select id="f-freight_term" name="freight_term" class="form-select mb-3{{ $cls('freight_term') }}">
                        @foreach (\App\Models\ExportShipment::FREIGHT_TERMS as $k => $label)<option value="{{ $k }}" @selected($v('freight_term', $shipment->freight_term) === $k)>{{ $label }}</option>@endforeach
                    </select>
                    @error('freight_term')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-6 col-md-3"><x-field name="freight_amount" label="Freight amount ({{ $cur }})" :value="$shipment->freight_amount && (float) $shipment->freight_amount > 0 ? $shipment->freight_amount : ''" inputmode="decimal" maxlength="15" help="CFR and CIF only." /></div>
                <div class="col-6 col-md-3"><x-field name="insurance_amount" label="Insurance ({{ $cur }})" :value="$shipment->insurance_amount && (float) $shipment->insurance_amount > 0 ? $shipment->insurance_amount : ''" inputmode="decimal" maxlength="15" help="CIF only." /></div>
                <div class="col-6 col-md-4"><x-field name="invoice_date" type="date" label="Invoice date" :value="$shipment->invoice_date?->toDateString()" help="Empty = the day it is issued." /></div>
                @if ($cur !== 'BDT')
                    <div class="col-6 col-md-4"><x-field name="exchange_rate" label="BDT per 1 {{ $cur }}" :value="$shipment->exchange_rate" inputmode="decimal" maxlength="9" help="Optional. Stored with the invoice for the BDT equivalent." /></div>
                @endif
                <div class="col-12 col-md-4">
                    <label for="f-order_id" class="form-label">Linked order</label>
                    <select id="f-order_id" name="order_id" class="form-select mb-3{{ $cls('order_id') }}">
                        <option value="">None</option>
                        @foreach ($orders as $o)<option value="{{ $o->id }}" @selected((string) $v('order_id', $shipment->order_id) === (string) $o->id)>{{ $o->order_number }}</option>@endforeach
                    </select>
                    @error('order_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="bc-card mb-3">
            <div class="card-header-bc">Invoice lines <span class="text-muted small">(one row per style and colour; blank rows are ignored)</span></div>
            @error('lines')<div class="px-3 pt-2 text-danger small">{{ $message }}</div>@enderror
            <div class="table-responsive">
                <table class="table table-bc mb-0" style="min-width: 820px">
                    <thead><tr><th>Style no</th><th>Description</th><th>Colour</th><th>HS code</th><th class="text-end">Qty (pcs)</th><th class="text-end">Unit price ({{ $cur }})</th></tr></thead>
                    <tbody>
                    @for ($i = 0; $i < $nLines; $i++)
                        @php $row = $lineRows[$i] ?? []; @endphp
                        <tr>
                            @foreach (['style_no' => 100, 'description' => 220, 'color' => 100, 'hs_code' => 90, 'quantity' => 90, 'unit_price' => 100] as $f => $w)
                                <td>
                                    <input name="lines[{{ $i }}][{{ $f }}]" value="{{ $v("lines.$i.$f", $row[$f] ?? '') }}" aria-label="Line {{ $i + 1 }} {{ $f }}"
                                        class="form-control form-control-sm{{ $cls("lines.$i.$f") }} {{ in_array($f, ['quantity', 'unit_price']) ? 'text-end' : '' }}"
                                        @if (in_array($f, ['quantity', 'unit_price'])) inputmode="decimal" @endif maxlength="{{ $f === 'description' ? 200 : 40 }}" style="min-width: {{ $w }}px">
                                    @error("lines.$i.$f")<div class="invalid-feedback d-block small">{{ $message }}</div>@enderror
                                </td>
                            @endforeach
                        </tr>
                    @endfor
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bc-card mb-3">
            <div class="card-header-bc">Packing list <span class="text-muted small">(each row = a run of identical cartons)</span></div>
            <div class="px-3 pt-2 small text-muted">
                Cartons are numbered from 1 with no gaps. Sizes are optional, like <code>S:5, M:10, L:10</code>; if you give them, they must add up to pieces per carton.
                Weights are kg per carton (up to 3 decimals); size is in whole cm.
            </div>
            @error('packing')<div class="px-3 pt-2 text-danger small">{{ $message }}</div>@enderror
            <div class="table-responsive">
                <table class="table table-bc mb-0" style="min-width: 1150px">
                    <thead><tr><th>From ctn</th><th>To ctn</th><th>Style no</th><th>Colour</th><th>Sizes</th><th>Pcs/ctn</th><th>Net kg</th><th>Gross kg</th><th>L cm</th><th>W cm</th><th>H cm</th></tr></thead>
                    <tbody>
                    @for ($i = 0; $i < $nPack; $i++)
                        @php $row = $packRows[$i] ?? []; @endphp
                        <tr>
                            @foreach (['carton_from' => 70, 'carton_to' => 70, 'style_no' => 100, 'color' => 100, 'sizes' => 170, 'pcs_per_carton' => 70, 'net_kg' => 80, 'gross_kg' => 80, 'length_cm' => 65, 'width_cm' => 65, 'height_cm' => 65] as $f => $w)
                                <td>
                                    <input name="packing[{{ $i }}][{{ $f }}]" value="{{ $v("packing.$i.$f", $row[$f] ?? '') }}" aria-label="Packing row {{ $i + 1 }} {{ $f }}"
                                        class="form-control form-control-sm{{ $cls("packing.$i.$f") }}" maxlength="80" style="min-width: {{ $w }}px"
                                        @if ($f !== 'style_no' && $f !== 'color' && $f !== 'sizes') inputmode="decimal" @endif>
                                    @error("packing.$i.$f")<div class="invalid-feedback d-block small">{{ $message }}</div>@enderror
                                </td>
                            @endforeach
                        </tr>
                    @endfor
                    </tbody>
                </table>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-4">
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Save draft' : 'Save as draft' }}</button>
            <a href="{{ $editing ? route('admin.shipments.show', $shipment) : route('admin.lc.show', $lc) }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
