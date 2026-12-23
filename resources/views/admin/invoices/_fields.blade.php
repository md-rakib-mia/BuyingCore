{{-- Shared draft-invoice fields. Expects: $invoice (Invoice|null), $dueDefault (Y-m-d|null), $staff (only when editing). --}}
@php
    $currentType = old('discount_type', $invoice?->discount_type ?? \App\Models\Invoice::DISCOUNT_NONE);
    $currentValue = $invoice && $invoice->discount_type !== \App\Models\Invoice::DISCOUNT_NONE ? $invoice->discount_value : null;
    $discountLabels = [
        \App\Models\Invoice::DISCOUNT_NONE => 'No discount',
        \App\Models\Invoice::DISCOUNT_FIXED => 'Fixed amount (BDT)',
        \App\Models\Invoice::DISCOUNT_PERCENT => 'Percentage of subtotal',
    ];
@endphp

<x-field name="billing_address" label="Billing address" type="textarea" :value="$invoice?->billing_address" :required="$invoice !== null" rows="3" maxlength="1000"
    :help="$invoice ? null : 'Leave empty to use the delivery address of the order.'" />

<div class="row">
    <div class="col-md-4">
        <div class="mb-3">
            <label for="f-discount_type" class="form-label">Discount</label>
            <select id="f-discount_type" name="discount_type" class="form-select @error('discount_type') is-invalid @enderror">
                @foreach ($discountLabels as $value => $label)
                    <option value="{{ $value }}" @selected($currentType === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('discount_type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
    </div>
    <div class="col-md-4">
        <x-field name="discount_value" label="Discount value" :value="$currentValue" inputmode="decimal" maxlength="20" placeholder="0.00"
            help="Amount in BDT for a fixed discount, or 0 to 100 for a percentage. Ignored when there is no discount." />
    </div>
    <div class="col-md-4">
        <x-field name="due_date" label="Due date" type="date" :value="$invoice ? $invoice->due_date?->format('Y-m-d') : $dueDefault"
            help="If left empty, the due date is set when the invoice is issued." />
    </div>
</div>

@if ($invoice)
    <div class="row">
        <div class="col-md-6">
            <div class="mb-3">
                <label for="f-checked_by" class="form-label">Checked by</label>
                <select id="f-checked_by" name="checked_by" class="form-select @error('checked_by') is-invalid @enderror">
                    <option value="">Not set</option>
                    @foreach ($staff as $person)
                        <option value="{{ $person->id }}" @selected((string) old('checked_by', $invoice->checked_by) === (string) $person->id)>{{ $person->name }}</option>
                    @endforeach
                </select>
                @error('checked_by')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="col-md-6">
            <div class="mb-3">
                <label for="f-authorized_by" class="form-label">Authorized by</label>
                <select id="f-authorized_by" name="authorized_by" class="form-select @error('authorized_by') is-invalid @enderror">
                    <option value="">Not set</option>
                    @foreach ($staff as $person)
                        <option value="{{ $person->id }}" @selected((string) old('authorized_by', $invoice->authorized_by) === (string) $person->id)>{{ $person->name }}</option>
                    @endforeach
                </select>
                @error('authorized_by')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>
@endif

<x-field name="notes" label="Notes" type="textarea" :value="$invoice?->notes" rows="3" maxlength="2000" help="Printed on the invoice." />
