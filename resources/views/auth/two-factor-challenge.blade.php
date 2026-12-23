@extends('layouts.app')

@section('title', 'Two-factor code')

@section('content')
<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-5">
        <div class="bc-card">
            <div class="card-header-bc">Two-factor sign-in</div>
            <div class="p-3 p-md-4">
                <p>Open your authenticator app and enter the 6-digit code for BuyingCore. If you lost your phone, enter one of your one-time recovery codes instead.</p>

                <form method="POST" action="{{ route('two-factor.verify') }}" novalidate>
                    @csrf

                    <x-field name="code" label="Code or recovery code" type="text" :required="true"
                             inputmode="text" autocomplete="one-time-code" maxlength="32" autocapitalize="none" autofocus />

                    <button type="submit" class="btn btn-primary w-100">Verify and sign in</button>
                </form>

                <form method="POST" action="{{ route('two-factor.cancel') }}" class="mt-3 text-center">
                    @csrf
                    <button type="submit" class="btn btn-link btn-sm">Cancel and go back</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
