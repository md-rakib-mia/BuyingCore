@extends('layouts.app')

@section('title', 'Change password')

@section('content')
@php
    $privileged = auth()->user()->isPrivileged();
    $passwordHelp = $privileged
        ? 'At least 12 characters, with upper and lower case letters and numbers.'
        : 'At least 8 characters, with letters and numbers.';
@endphp
<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-5">
        <div class="bc-card">
            <div class="card-header-bc">Change your password</div>
            <div class="p-3 p-md-4">
                @if ($forced)
                    <div class="alert alert-warning" role="alert">
                        You must choose a new password before you can continue.
                    </div>
                @endif

                <form method="POST" action="{{ route('password.force.update') }}" novalidate>
                    @csrf
                    @method('PUT')

                    <x-field name="current_password" label="Current password" type="password" :required="true"
                             autocomplete="current-password" maxlength="64" />

                    <x-field name="password" label="New password" type="password" :required="true"
                             autocomplete="new-password" maxlength="64"
                             :help="$passwordHelp" />

                    <x-field name="password_confirmation" label="Confirm new password" type="password" :required="true"
                             autocomplete="new-password" maxlength="64" />

                    <button type="submit" class="btn btn-primary w-100">Change password</button>
                </form>
            </div>
        </div>

        @unless ($forced)
            <p class="text-center mt-3 mb-0 small">
                <a href="{{ auth()->user()->homeUrl() }}">Cancel</a>
            </p>
        @endunless
    </div>
</div>
@endsection
