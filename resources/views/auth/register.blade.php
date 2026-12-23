@extends('layouts.app')

@section('title', 'Create account')

@section('content')
@php
    $countryCodes = [
        '+880' => 'BD (+880)',
        '+1'   => 'US / CA (+1)',
        '+44'  => 'UK (+44)',
        '+49'  => 'DE (+49)',
        '+33'  => 'FR (+33)',
        '+39'  => 'IT (+39)',
        '+34'  => 'ES (+34)',
        '+31'  => 'NL (+31)',
        '+61'  => 'AU (+61)',
        '+971' => 'UAE (+971)',
        '+966' => 'SA (+966)',
        '+91'  => 'IN (+91)',
        '+86'  => 'CN (+86)',
        '+81'  => 'JP (+81)',
        '+82'  => 'KR (+82)',
        '+65'  => 'SG (+65)',
        '+60'  => 'MY (+60)',
        '+90'  => 'TR (+90)',
        ''     => 'Other (type +code)',
    ];
    $selectedCode = old('country_code', '+880');
@endphp

<div class="row justify-content-center">
    <div class="col-12 col-md-9 col-lg-6">
        <div class="bc-card">
            <div class="card-header-bc">Create your buyer account</div>
            <div class="p-3 p-md-4">
                <p class="text-muted small">We will email a 6-digit verification code to confirm your address before your account is activated.</p>

                <form method="POST" action="{{ route('register') }}" novalidate>
                    @csrf

                    <x-field name="name" label="Full name" type="text" :required="true" autocomplete="name" maxlength="120" />

                    <x-field name="email" label="Email address" type="email" :required="true"
                             autocomplete="email" autocapitalize="none" maxlength="255" />

                    <x-field name="username" label="Username" type="text" :required="true"
                             autocomplete="username" autocapitalize="none" maxlength="40"
                             help="3-40 characters: letters, digits, dot, dash or underscore." />

                    {{-- International + BD phone input --}}
                    <div class="mb-3">
                        <label for="f-phone" class="form-label required">Phone / Mobile number</label>
                        <div class="input-group">
                            <select name="country_code" id="f-country-code" class="form-select" style="max-width: 145px;" aria-label="Country calling code">
                                @foreach ($countryCodes as $code => $label)
                                    <option value="{{ $code }}" @selected($selectedCode === $code)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <input id="f-phone"
                                   type="tel"
                                   name="phone"
                                   value="{{ old('phone') }}"
                                   class="form-control @error('phone') is-invalid @enderror"
                                   autocomplete="tel-national"
                                   inputmode="tel"
                                   maxlength="30"
                                   placeholder="e.g. 1712345678 or +14155552671"
                                   required>
                        </div>
                        @error('phone')
                            <div class="invalid-feedback d-block" id="f-phone-error">{{ $message }}</div>
                        @enderror
                        <div class="form-text">Select your country code or enter a full international number starting with <code>+</code>.</div>
                    </div>

                    {{-- Both Password & Confirm Password automatically get the Eye toggle via <x-field> --}}
                    <x-field name="password" label="Password" type="password" :required="true"
                             autocomplete="new-password" maxlength="64"
                             help="At least 8 characters, with letters and numbers." />

                    <x-field name="password_confirmation" label="Confirm password" type="password" :required="true"
                             autocomplete="new-password" maxlength="64" />

                    <div class="form-check mb-3">
                        <input class="form-check-input @error('terms') is-invalid @enderror" type="checkbox" name="terms" id="f-terms" value="1" @checked(old('terms')) required>
                        <label class="form-check-label required" for="f-terms">
                            I have read and accept the <a href="{{ route('terms') }}" target="_blank" rel="noopener">Terms &amp; Conditions</a>
                        </label>
                        @error('terms')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Create account</button>
                </form>
            </div>
        </div>

        <p class="text-center mt-3 mb-0 small">
            Already have an account? <a href="{{ route('login') }}">Sign in</a>
        </p>
    </div>
</div>
@endsection