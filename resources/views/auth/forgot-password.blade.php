@extends('layouts.app')

@section('title', 'Forgot password')

@section('content')
<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-5">
        <div class="bc-card">
            <div class="card-header-bc">Reset your password</div>
            <div class="p-3 p-md-4">
                <p class="text-muted small">Enter the email address of your account. If it exists, we will email you a link to choose a new password. The link works for 60 minutes.</p>

                <form method="POST" action="{{ route('password.email') }}" novalidate>
                    @csrf

                    <x-field name="email" label="Email address" type="email" :required="true"
                             autocomplete="email" autocapitalize="none" maxlength="255" />

                    <button type="submit" class="btn btn-primary w-100">Email me a reset link</button>
                </form>
            </div>
        </div>

        <p class="text-center mt-3 mb-0 small">
            <a href="{{ route('login') }}">Back to sign in</a>
        </p>
    </div>
</div>
@endsection
