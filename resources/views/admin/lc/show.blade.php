@extends('layouts.admin')

@section('title', 'L/C '.$lc->lc_number)
@section('heading', 'L/C '.$lc->lc_number)

@php
    use App\Support\Money;
    $limit = $lc->limitMinor();
    $remaining = max(0, $limit - $invoiced);
    $pct = $limit > 0 ? min(100, (int) floor($invoiced * 100 / $limit)) : 0;
    $cur = $lc->currency;
@endphp

@section('content')
    <div class="mb-3 d-flex flex-wrap gap-2">
        <a href="{{ route('admin.lc.index') }}" class="btn btn-sm btn-outline-secondary">Back</a>
        @can('update', $lc)<a href="{{ route('admin.lc.edit', $lc) }}" class="btn btn-sm btn-outline-primary">Edit</a>@endcan
        @if ($lc->isOpen())
            @can('create', \App\Models\ExportShipment::class)<a href="{{ route('admin.shipments.create', $lc) }}" class="btn btn-sm btn-primary">New shipment / invoice</a>@endcan
        @endif
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-7">
            <div class="bc-card h-100">
                <div class="card-header-bc d-flex flex-wrap justify-content-between gap-2">
                    <span>{{ $lc->kindLabel() }}</span>
                    @include('admin._pill', ['text' => $lc->statusLabel(), 'variant' => $lc->isOpen() ? 'success' : 'secondary'])
                </div>
                <dl class="row p-3 mb-0 small">
                    <dt class="col-5 col-md-4">Buyer</dt><dd class="col-7 col-md-8">{{ $lc->customer?->name }}</dd>
                    <dt class="col-5 col-md-4">Issuing bank</dt><dd class="col-7 col-md-8">{{ $lc->issuing_bank }}</dd>
                    <dt class="col-5 col-md-4">Advising bank</dt><dd class="col-7 col-md-8">{{ $lc->advising_bank ?? '—' }}</dd>
                    <dt class="col-5 col-md-4">Amount</dt><dd class="col-7 col-md-8">{{ $cur }} {{ number_format((float) $lc->amount, 2) }} @if ((float) $lc->tolerance_percent > 0)<span class="text-muted">(+/- {{ rtrim(rtrim(number_format((float) $lc->tolerance_percent, 2), '0'), '.') }}%)</span>@endif</dd>
                    <dt class="col-5 col-md-4">Issued</dt><dd class="col-7 col-md-8">{{ $lc->issue_date->format('d M Y') }}</dd>
                    <dt class="col-5 col-md-4">Latest shipment</dt><dd class="col-7 col-md-8">{{ $lc->latest_shipment_date->format('d M Y') }} <span class="text-muted">({{ $lc->daysToLatestShipment() }} days)</span></dd>
                    <dt class="col-5 col-md-4">Expiry</dt><dd class="col-7 col-md-8">{{ $lc->expiry_date->format('d M Y') }} <span class="text-muted">({{ $lc->daysToExpiry() }} days)</span></dd>
                    <dt class="col-5 col-md-4">Payment</dt><dd class="col-7 col-md-8">{{ $lc->payment_terms === 'usance' ? 'Usance '.$lc->usance_days.' days' : 'At sight' }}</dd>
                    @if ($lc->status_reason)<dt class="col-5 col-md-4">Reason</dt><dd class="col-7 col-md-8">{{ $lc->status_reason }}</dd>@endif
                    @if ($lc->notes)<dt class="col-5 col-md-4">Notes</dt><dd class="col-7 col-md-8">{!! nl2br(e($lc->notes)) !!}</dd>@endif
                </dl>
            </div>
        </div>
        <div class="col-12 col-lg-5">
            <div class="bc-card h-100">
                <div class="card-header-bc">Use of this L/C</div>
                <div class="p-3 small">
                    <div class="d-flex justify-content-between"><span>Invoiced (issued + shipped)</span><strong>{{ $cur }} {{ Money::fromMinor($invoiced) }}</strong></div>
                    <div class="progress my-2" style="height:8px" role="progressbar" aria-label="Invoiced share" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width: {{ $pct }}%"></div></div>
                    <div class="d-flex justify-content-between"><span>Still available (with tolerance)</span><strong>{{ $cur }} {{ Money::fromMinor($remaining) }}</strong></div>
                    <hr>
                    <div class="d-flex justify-content-between"><span>Back-to-Back L/Cs (not cancelled)</span><strong>{{ $cur }} {{ Money::fromMinor($b2b) }}</strong></div>
                    <div class="text-muted mt-2">Draft invoices do not use up the L/C until they are issued.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="bc-card mb-3">
        <div class="card-header-bc">Shipments</div>
        <div class="table-responsive">
            <table class="table table-bc mb-0">
                <thead><tr><th>Shipment</th><th>Invoice</th><th class="text-end">Total</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($lc->shipments as $s)
                        <tr>
                            <td>{{ $s->shipment_number }}</td><td>{{ $s->invoice_number ?? '—' }}</td>
                            <td class="text-end text-nowrap">{{ $s->currency }} {{ number_format((float) $s->total, 2) }}</td>
                            <td>@include('admin._pill', ['text' => $s->statusLabel(), 'variant' => $s->badgeClass()])</td>
                            <td class="text-end"><a href="{{ route('admin.shipments.show', $s) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-3">No shipments yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="bc-card mb-3">
        <div class="card-header-bc">Back-to-Back L/Cs</div>
        <div class="table-responsive">
            <table class="table table-bc mb-0">
                <thead><tr><th>L/C number</th><th>Supplier</th><th>Purpose</th><th class="text-end">Amount</th><th>Expiry</th><th>Maturity</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($lc->backToBackLcs as $b)
                        <tr>
                            <td class="fw-semibold">{{ $b->lc_number }}</td>
                            <td>{{ $b->supplier?->name }}</td>
                            <td>{{ \App\Models\BackToBackLc::PURPOSE_LABELS[$b->purpose] ?? $b->purpose }}</td>
                            <td class="text-end text-nowrap">{{ $b->currency }} {{ number_format((float) $b->amount, 2) }}</td>
                            <td class="text-nowrap">{{ $b->expiry_date->format('d M Y') }}</td>
                            <td class="text-nowrap">{{ $b->maturity_date?->format('d M Y') ?? '—' }}</td>
                            <td>@include('admin._pill', ['text' => \App\Models\BackToBackLc::STATUS_LABELS[$b->status] ?? $b->status, 'variant' => $b->status === 'open' ? 'success' : 'secondary'])</td>
                            <td class="text-end text-nowrap">
                                @if ($b->status === 'open')
                                    @can('manage', $lc)
                                        <form data-confirm="Mark this Back-to-Back L/C as settled today?" method="POST" action="{{ route('admin.b2b.settle', $b) }}" class="d-inline">@csrf
                                            <button class="btn btn-sm btn-outline-success">Settle</button>
                                        </form>
                                        <form data-confirm="Cancel this Back-to-Back L/C? Its value is released." method="POST" action="{{ route('admin.b2b.cancel', $b) }}" class="d-inline">@csrf
                                            <input type="hidden" name="reason" value="Cancelled by staff">
                                            <button class="btn btn-sm btn-outline-danger">Cancel</button>
                                        </form>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-3">None recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @can('manage', $lc)
            <form method="POST" action="{{ route('admin.b2b.store', $lc) }}" class="p-3 border-top">
                @csrf
                <div class="fw-semibold mb-2">Add a Back-to-Back L/C ({{ $cur }})</div>
                <div class="row g-2">
                    <div class="col-12 col-md-4"><x-field name="lc_number" label="L/C number" :required="true" maxlength="40" id="b2b-number" /></div>
                    <div class="col-12 col-md-4">
                        <label for="b2b-supplier" class="form-label required">Supplier</label>
                        <select id="b2b-supplier" name="supplier_id" class="form-select mb-3 @error('supplier_id') is-invalid @enderror" required>
                            <option value="">Choose supplier</option>
                            @foreach ($suppliers as $sp)<option value="{{ $sp->id }}" @selected((string) old('supplier_id') === (string) $sp->id)>{{ $sp->name }}</option>@endforeach
                        </select>
                        @error('supplier_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="b2b-purpose" class="form-label required">Purpose</label>
                        <select id="b2b-purpose" name="purpose" class="form-select mb-3">
                            @foreach (\App\Models\BackToBackLc::PURPOSE_LABELS as $k => $label)<option value="{{ $k }}" @selected(old('purpose') === $k)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-4"><x-field name="issuing_bank" label="Our bank" :required="true" maxlength="150" id="b2b-bank" /></div>
                    <div class="col-12 col-md-4"><x-field name="amount" label="Amount" :required="true" inputmode="decimal" maxlength="15" id="b2b-amount" /></div>
                    <div class="col-12 col-md-4"><x-field name="issue_date" type="date" label="Issue date" :required="true" id="b2b-issue" /></div>
                    <div class="col-12 col-md-4"><x-field name="expiry_date" type="date" label="Expiry date" :required="true" id="b2b-expiry" /></div>
                    <div class="col-12 col-md-4"><x-field name="maturity_date" type="date" label="Maturity date" id="b2b-maturity" /></div>
                </div>
                <button type="submit" class="btn btn-primary">Add Back-to-Back L/C</button>
            </form>
        @endcan
    </div>

    @can('manage', $lc)
        <div class="bc-card">
            <div class="card-header-bc">Close or cancel</div>
            <div class="p-3 row g-3">
                <form data-confirm="Close this L/C? No more shipments can be added." method="POST" action="{{ route('admin.lc.close', $lc) }}" class="col-12 col-md-6">@csrf
                    <label for="close-reason" class="form-label">Close this L/C (fully used or expired)</label>
                    <input id="close-reason" name="reason" class="form-control mb-2" maxlength="255" placeholder="Reason (optional)">
                    <button class="btn btn-outline-secondary">Close L/C</button>
                </form>
                <form data-confirm="Cancel this L/C? This cannot be undone." method="POST" action="{{ route('admin.lc.cancel', $lc) }}" class="col-12 col-md-6">@csrf
                    <label for="cancel-reason" class="form-label">Cancel this L/C (only with no active shipments or Back-to-Back L/Cs)</label>
                    <input id="cancel-reason" name="reason" class="form-control mb-2" maxlength="255" placeholder="Reason (required)" required>
                    <button class="btn btn-outline-danger">Cancel L/C</button>
                </form>
            </div>
        </div>
    @endcan
@endsection
