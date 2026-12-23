@extends('layouts.app')

@section('title', 'Choose a new password')

@section('content')
<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-5">
        <div class="bc-card">
            <div class="card-header-bc">Choose a new password</div>
            <div class="p-3 p-md-4">
                <form method="POST" action="{{ route('password.update') }}" novalidate>
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">

                    <x-field name="email" label="Email address" type="email" :value="$email" :required="true"
                             autocomplete="email" autocapitalize="none" maxlength="255" />

                    <x-field name="password" label="New password" type="password" :required="true"
                             autocomplete="new-password" maxlength="64"
                             help="Customers: at least 8 characters with letters and numbers. Staff and admin accounts: at least 12 characters with upper and lower case letters and numbers." />

                    <x-field name="password_confirmation" label="Confirm new password" type="password" :required="true"
                             autocomplete="new-password" maxlength="64" />

                    <button type="submit" class="btn btn-primary w-100">Change password</button>
                </form>
            </div>
        </div>

        <p class="text-center mt-3 mb-0 small">
            <a href="{{ route('password.request') }}">Request a new link</a>
        </p>
    </div>
</div>
@endsection
