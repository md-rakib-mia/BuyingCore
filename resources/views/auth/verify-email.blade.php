@extends('layouts.app')

@section('title', 'Verify your email')

@section('content')
<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-5">
        <div class="bc-card">
            <div class="card-header-bc">Verify your email</div>
            <div class="p-3 p-md-4">
                <p>
                    We sent a 6-digit code to <strong>{{ $maskedEmail }}</strong>.
                    Enter it below to activate your account. Please check your spam folder too.
                </p>

                <form method="POST" action="{{ route('verification.verify') }}" novalidate>
                    @csrf

                    <x-field name="code" label="Verification code" type="text" :required="true"
                             inputmode="numeric" autocomplete="one-time-code" maxlength="6"
                             pattern="[0-9]{6}" autofocus />

                    <button type="submit" class="btn btn-primary w-100">Verify and continue</button>
                </form>

                <hr class="my-4">

                <p class="small text-muted mb-2">Did not get a code? Sending a new one makes older codes stop working.</p>
                <form method="POST" action="{{ route('verification.resend') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-primary btn-sm">Resend code</button>
                </form>
            </div>
        </div>

        <p class="text-center mt-3 mb-0 small">
            <a href="{{ route('login') }}">Back to sign in</a>
        </p>
    </div>
</div>
@endsection
