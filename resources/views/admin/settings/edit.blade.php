@extends('layouts.admin')

@section('title', 'Settings')
@section('heading', 'Business settings')

@section('content')
    <div class="row">
        <div class="col-12 col-lg-8 col-xl-6">
            <form method="POST" action="{{ route('admin.settings.update') }}" class="bc-card p-3 p-md-4">
                @csrf
                @method('PUT')

                <h2 class="h6 text-uppercase text-muted mb-3">Company details (shown on slips, challans and invoices)</h2>
                <x-field name="company_name" label="Company name" :value="$values['company_name']" :required="true" maxlength="120" />
                <x-field name="company_address" label="Address" type="textarea" :value="$values['company_address']" maxlength="500" rows="2" />
                <div class="row">
                    <div class="col-md-6"><x-field name="company_phone" label="Phone" type="tel" :value="$values['company_phone']" maxlength="30" /></div>
                    <div class="col-md-6"><x-field name="company_email" label="Email" type="email" :value="$values['company_email']" maxlength="255" /></div>
                </div>
                <x-field name="invoice_footer" label="Invoice footer note" type="textarea" :value="$values['invoice_footer']" maxlength="500" rows="2" />

                <h2 class="h6 text-uppercase text-muted mt-4 mb-3">Ordering and billing</h2>
                <div class="row">
                    <div class="col-md-6">
                        <x-field name="default_moq" label="Minimum order quantity (pieces)" type="number" :value="$values['default_moq']" :required="true" min="1" max="1000000" inputmode="numeric"
                                 help="Applies to new orders only. Customers see this number in the order form and in the error message." />
                    </div>
                    <div class="col-md-6">
                        <x-field name="invoice_due_days" label="Default invoice due days" type="number" :value="$values['invoice_due_days']" :required="true" min="0" max="365" inputmode="numeric"
                                 help="Used to pre-fill the due date on new invoices." />
                    </div>
                </div>

                <h2 class="h6 text-uppercase text-muted mt-4 mb-3">Security &amp; two-factor sign-in</h2>
                <div class="border rounded p-3 mb-4 bg-body-tertiary">
                    <input type="hidden" name="two_factor_required" value="0">
                    <div class="form-check form-switch mb-1">
                        <input class="form-check-input" type="checkbox" role="switch" id="f-2fa-req" name="two_factor_required" value="1"
                               @checked((bool) old('two_factor_required', $values['two_factor_required'] ?? \App\Models\Setting::twoFactorRequired()))>
                        <label class="form-check-label fw-semibold" for="f-2fa-req">Enable &amp; require two-factor sign-in (2FA) for staff &amp; admin</label>
                    </div>
                    <div class="form-text mb-0">When OFF, 2FA is skipped at login for all accounts. Turn ON anytime to re-enable it.</div>
                </div>

                <button type="submit" class="btn btn-primary">Save settings</button>
            </form>
        </div>
    </div>
@endsection
