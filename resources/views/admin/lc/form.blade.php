@extends('layouts.admin')

@php $editing = $lc->exists; @endphp

@section('title', $editing ? 'Edit '.$lc->lc_number : 'Record L/C')
@section('heading', $editing ? 'Edit L/C '.$lc->lc_number : 'Record L/C')

@section('content')
    <div class="mb-3"><a href="{{ $editing ? route('admin.lc.show', $lc) : route('admin.lc.index') }}" class="btn btn-sm btn-outline-secondary">Back</a></div>

    <div class="bc-card" style="max-width: 860px;">
        <div class="card-header-bc">L/C details</div>
        <form method="POST" action="{{ $editing ? route('admin.lc.update', $lc) : route('admin.lc.store') }}" class="p-3">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div class="row">
                <div class="col-12 col-md-6">
                    @if ($editing)
                        <div class="mb-3"><label class="form-label">L/C number</label><input class="form-control" value="{{ $lc->lc_number }}" disabled></div>
                    @else
                        <x-field name="lc_number" label="L/C or contract number" :required="true" maxlength="40" />
                    @endif
                </div>
                <div class="col-12 col-md-6">
                    <label for="f-kind" class="form-label required">Type</label>
                    <select id="f-kind" name="kind" class="form-select mb-3 @error('kind') is-invalid @enderror">
                        @foreach (\App\Models\ExportLc::KIND_LABELS as $k => $label)
                            <option value="{{ $k }}" @selected(old('kind', $lc->kind) === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('kind')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="mb-3">
                <label for="f-customer_id" class="form-label required">Buyer</label>
                @if ($editing)
                    <input class="form-control" value="{{ $lc->customer?->name }}" disabled>
                @else
                    <select id="f-customer_id" name="customer_id" class="form-select @error('customer_id') is-invalid @enderror" required>
                        <option value="">Choose buyer</option>
                        @foreach ($customers as $c)
                            <option value="{{ $c->id }}" @selected((string) old('customer_id', $lc->customer_id) === (string) $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                    @error('customer_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                @endif
            </div>

            <div class="row">
                <div class="col-12 col-md-6"><x-field name="issuing_bank" label="Issuing bank (buyer's bank)" :value="$lc->issuing_bank" :required="true" maxlength="150" /></div>
                <div class="col-12 col-md-6"><x-field name="advising_bank" label="Advising bank" :value="$lc->advising_bank" maxlength="150" /></div>
            </div>

            <div class="row">
                <div class="col-6 col-md-3">
                    <label for="f-currency" class="form-label required">Currency</label>
                    <select id="f-currency" name="currency" class="form-select mb-3 @error('currency') is-invalid @enderror">
                        @foreach (config('buyingcore.currencies') as $code => $c)
                            <option value="{{ $code }}" @selected(old('currency', $lc->currency) === $code)>{{ $code }}</option>
                        @endforeach
                    </select>
                    @error('currency')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-6 col-md-5"><x-field name="amount" label="L/C amount" :value="$lc->amount" :required="true" inputmode="decimal" maxlength="15" /></div>
                <div class="col-12 col-md-4"><x-field name="tolerance_percent" label="Tolerance (+/- %)" :value="$lc->tolerance_percent" inputmode="decimal" maxlength="5" help="Only if the L/C says so, e.g. 5." /></div>
            </div>

            <div class="row">
                <div class="col-12 col-md-4"><x-field name="issue_date" type="date" label="Issue date" :value="$lc->issue_date?->toDateString()" :required="true" /></div>
                <div class="col-12 col-md-4"><x-field name="latest_shipment_date" type="date" label="Latest shipment date" :value="$lc->latest_shipment_date?->toDateString()" :required="true" /></div>
                <div class="col-12 col-md-4"><x-field name="expiry_date" type="date" label="Expiry date" :value="$lc->expiry_date?->toDateString()" :required="true" /></div>
            </div>

            <div class="row">
                <div class="col-12 col-md-6">
                    <label for="f-payment_terms" class="form-label required">Payment terms</label>
                    <select id="f-payment_terms" name="payment_terms" class="form-select mb-3 @error('payment_terms') is-invalid @enderror">
                        <option value="at_sight" @selected(old('payment_terms', $lc->payment_terms) === 'at_sight')>At sight</option>
                        <option value="usance" @selected(old('payment_terms', $lc->payment_terms) === 'usance')>Usance (deferred)</option>
                    </select>
                    @error('payment_terms')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-12 col-md-6"><x-field name="usance_days" label="Usance days" :value="$lc->usance_days" inputmode="numeric" maxlength="3" help="Only for usance, e.g. 90 or 120." /></div>
            </div>

            <x-field name="notes" type="textarea" label="Internal notes" :value="$lc->notes" rows="3" maxlength="2000" />

            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Record L/C' }}</button>
                <a href="{{ $editing ? route('admin.lc.show', $lc) : route('admin.lc.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
