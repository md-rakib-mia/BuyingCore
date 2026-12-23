@extends('layouts.app')

@section('title', ($portal ?? 'default') === 'supplier' ? 'Supplier Portal Sign in' : 'Sign in')

@section('content')
@php
    $isSupplier = ($portal ?? 'default') === 'supplier';
@endphp

<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-5">
        <div class="bc-card">
            <div class="card-header-bc d-flex justify-content-between align-items-center">
                <span>{{ $isSupplier ? 'Supplier Portal Sign in' : 'Sign in to BuyingCore' }}</span>
                @if ($isSupplier)
                    <span class="badge text-bg-info">Supplier</span>
                @endif
            </div>

            <div class="p-3 p-md-4">
                {{-- Portal Switcher Tabs --}}
                <ul class="nav nav-pills nav-fill mb-3 small" role="tablist">
                    <li class="nav-item" role="presentation">
                        <a href="{{ route('login') }}"
                           class="nav-link {{ ! $isSupplier ? 'active' : '' }}"
                           aria-current="{{ ! $isSupplier ? 'page' : 'false' }}">
                            Buyer &amp; Staff
                        </a>
                    </li>
                    <li class="nav-item" role="presentation">
                        <a href="{{ route('login', ['portal' => 'supplier']) }}"
                           class="nav-link {{ $isSupplier ? 'active' : '' }}"
                           aria-current="{{ $isSupplier ? 'page' : 'false' }}">
                            Sign in as Supplier
                        </a>
                    </li>
                </ul>

                @if ($isSupplier)
                    <div class="alert alert-light border small mb-3">
                        Sign in with the supplier credentials issued by the buying house to view purchase orders and confirm delivery dates.
                    </div>
                @endif

                <form method="POST" action="{{ route('login') }}" novalidate>
                    @csrf

                    <x-field name="login" label="Email or username" type="text" :required="true"
                             autocomplete="username" autocapitalize="none" maxlength="255" />

                    <x-field name="password" label="Password" type="password" :required="true"
                             autocomplete="current-password" maxlength="255" />

                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="remember" id="f-remember" value="1" @checked(old('remember'))>
                            <label class="form-check-label" for="f-remember">Keep me signed in</label>
                        </div>
                        <a href="{{ route('password.request') }}" class="small">Forgot password?</a>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">
                        {{ $isSupplier ? 'Sign in to Supplier Portal' : 'Sign in' }}
                    </button>
                </form>
            </div>
        </div>

        @if ($isSupplier)
            <p class="text-center mt-3 mb-0 small text-muted">
                Need a supplier login? Contact the BuyingCore procurement team to enable your portal access.
            </p>
        @else
            <p class="text-center mt-3 mb-0 small">
                New buyer? <a href="{{ route('register') }}">Create an account</a>
            </p>
        @endif
    </div>
</div>
@endsection