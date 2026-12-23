<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="@yield('description', 'BuyingCore: bulk garment and product ordering with order tracking, invoices and delivery updates.')">
    <title>@yield('title', 'BuyingCore') | BuyingCore</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('head')
</head>
<body class="bc-body d-flex flex-column min-vh-100">
<a href="#main" class="visually-hidden-focusable bc-skip">Skip to content</a>
@php($authUser = auth()->user())

<nav class="navbar navbar-expand-lg bc-nav" aria-label="Main navigation">
    <div class="container">
        <a class="navbar-brand" href="{{ route('home') }}">Buying<span>Core</span></a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#main-nav"
                aria-controls="main-nav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="main-nav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item"><a class="nav-link {{ request()->routeIs('catalog.*') ? 'active' : '' }}" href="{{ route('catalog.index') }}">Products</a></li>
                <li class="nav-item"><a class="nav-link {{ request()->routeIs('tracking.show') ? 'active' : '' }}" href="{{ route('tracking.show') }}">Track Order</a></li>

                @if ($authUser && $authUser->isCustomer())
                    <li class="nav-item"><a class="nav-link {{ request()->routeIs('customer.dashboard') ? 'active' : '' }}" href="{{ route('customer.dashboard') }}">Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link {{ request()->routeIs('customer.orders.*') ? 'active' : '' }}" href="{{ route('customer.orders.index') }}">My Orders</a></li>
                    <li class="nav-item"><a class="nav-link {{ request()->routeIs('customer.enquiries.*', 'customer.quotations.*') ? 'active' : '' }}" href="{{ route('customer.enquiries.index') }}">Enquiries</a></li>
                    <li class="nav-item"><a class="nav-link {{ request()->routeIs('customer.invoices.*') ? 'active' : '' }}" href="{{ route('customer.invoices.index') }}">Invoices</a></li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('customer.messages.*') ? 'active' : '' }}" href="{{ route('customer.messages.index') }}">
                            Messages
                            @if (($unreadMessages ?? 0) > 0)<span class="badge text-bg-warning badge-dot">{{ $unreadMessages }}</span>@endif
                        </a>
                    </li>
                @endif
                @if ($authUser && $authUser->isSupplier())
                    <li class="nav-item"><a class="nav-link {{ request()->routeIs('supplier.*') ? 'active' : '' }}" href="{{ route('supplier.dashboard') }}">My purchase orders</a></li>
                @endif
            </ul>

            <ul class="navbar-nav ms-auto align-items-lg-center">
                @guest
                    <li class="nav-item"><a class="nav-link" href="{{ route('login') }}">Sign in</a></li>
                    <li class="nav-item ms-lg-2"><a class="btn btn-warning btn-sm" href="{{ route('register') }}">Create account</a></li>
                @else
                    @if ($authUser->isCustomer())
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('customer.notifications.index') }}">
                                Notifications
                                @if (($unreadNotifications ?? 0) > 0)<span class="badge text-bg-warning badge-dot">{{ $unreadNotifications }}</span>@endif
                            </a>
                        </li>
                        <li class="nav-item"><a class="nav-link" href="{{ route('customer.profile.edit') }}">{{ $authUser->name }}</a></li>
                    @elseif ($authUser->isSupplier())
                        <li class="nav-item"><span class="nav-link">{{ $authUser->name }}</span></li>
                        <li class="nav-item"><a class="nav-link" href="{{ route('password.force') }}">Password</a></li>
                    @else
                        <li class="nav-item"><a class="nav-link" href="{{ route('admin.dashboard') }}">Admin panel</a></li>
                    @endif
                    <li class="nav-item">
                        <form method="POST" action="{{ route('logout') }}" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn-outline-light btn-sm ms-lg-2">Sign out</button>
                        </form>
                    </li>
                @endguest
            </ul>
        </div>
    </div>
</nav>

@yield('hero')

<main class="flex-grow-1 py-4" id="main" tabindex="-1">
    <div class="container">
        <x-flash />
        @yield('content')
    </div>
</main>

<footer class="bc-footer py-4 mt-auto">
    <div class="container d-flex flex-column flex-md-row justify-content-between gap-2 small">
        <div>&copy; {{ now()->year }} {{ \App\Models\Setting::get('company_name', 'BuyingCore') }}. All rights reserved.</div>
        <div class="d-flex gap-3">
            <a href="{{ route('terms') }}">Terms &amp; Conditions</a>
            <a href="{{ route('tracking.show') }}">Track an order</a>
        </div>
    </div>
</footer>

@include('partials.assistant')

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" nonce="{{ $cspNonce ?? '' }}"></script>
<script src="{{ asset('js/app.js') }}" nonce="{{ $cspNonce ?? '' }}"></script>
@stack('scripts')
</body>
</html>
