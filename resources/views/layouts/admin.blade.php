<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Admin') | BuyingCore Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('head')
</head>
<body class="bc-body">
<a href="#main" class="visually-hidden-focusable bc-skip">Skip to content</a>
@php($authUser = auth()->user())

<div class="bc-admin">
    <aside class="bc-side" id="side">
        <div class="brand d-flex justify-content-between align-items-center">
            <a href="{{ route('admin.dashboard') }}" class="p-0 text-white">Buying<span>Core</span></a>
            <button type="button" id="side-toggle" class="btn btn-sm btn-outline-light d-lg-none bc-touch" aria-controls="side" aria-expanded="false">Menu</button>
        </div>
        <nav aria-label="Admin navigation">
            <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">Dashboard</a>

            @if ($authUser->hasPermission('orders') || $authUser->hasPermission('production') || $authUser->hasPermission('deliveries'))
                <div class="group">Operations</div>
            @endif
            @if ($authUser->hasPermission('orders'))
                <a href="{{ route('admin.orders.index') }}" class="{{ request()->routeIs('admin.orders.*') ? 'active' : '' }}">Orders</a>
                <a href="{{ route('admin.ta.index') }}" class="{{ request()->routeIs('admin.ta.*') ? 'active' : '' }}">T&amp;A calendar</a>
            @endif
            @if ($authUser->hasPermission('production'))
                <a href="{{ route('admin.production.index') }}" class="{{ request()->routeIs('admin.production.*') ? 'active' : '' }}">Production</a>
            @endif
            @if ($authUser->hasPermission('deliveries'))
                <a href="{{ route('admin.deliveries.index') }}" class="{{ request()->routeIs('admin.deliveries.*') ? 'active' : '' }}">Deliveries</a>
            @endif
            @can('view-follow-ups')
                <a href="{{ route('admin.followups.index') }}" class="{{ request()->routeIs('admin.followups.*') ? 'active' : '' }}">Follow-ups</a>
            @endcan

            @if ($authUser->hasPermission('invoices'))
                <div class="group">Billing</div>
                <a href="{{ route('admin.invoices.index') }}" class="{{ request()->routeIs('admin.invoices.*') ? 'active' : '' }}">Invoices</a>
                @if ($authUser->hasPermission('payments'))
                    <a href="{{ route('admin.online-payments.index') }}" class="{{ request()->routeIs('admin.online-payments.*') ? 'active' : '' }}">Online payments</a>
                @endif
            @endif

            @if ($authUser->hasPermission('merchandising'))
                <div class="group">Merchandising</div>
                <a href="{{ route('admin.enquiries.index') }}" class="{{ request()->routeIs('admin.enquiries.*') || request()->routeIs('admin.styles.*') || request()->routeIs('admin.costings.*') ? 'active' : '' }}">Enquiries</a>
                <a href="{{ route('admin.quotations.index') }}" class="{{ request()->routeIs('admin.quotations.*') ? 'active' : '' }}">Quotations</a>
            @endif

            @if ($authUser->hasPermission('commercial'))
                <div class="group">Export &amp; commercial</div>
                <a href="{{ route('admin.lc.index') }}" class="{{ request()->routeIs('admin.lc.*') || request()->routeIs('admin.b2b.*') ? 'active' : '' }}">L/Cs</a>
                <a href="{{ route('admin.shipments.index') }}" class="{{ request()->routeIs('admin.shipments.*') ? 'active' : '' }}">Shipments</a>
            @endif

            @if ($authUser->hasPermission('suppliers') || $authUser->hasPermission('qc') || $authUser->hasPermission('accounts'))
                <div class="group">Sourcing &amp; finance</div>
            @endif
            @if ($authUser->hasPermission('suppliers'))
                <a href="{{ route('admin.suppliers.index') }}" class="{{ request()->routeIs('admin.suppliers.*') ? 'active' : '' }}">Suppliers</a>
                <a href="{{ route('admin.purchases.index') }}" class="{{ request()->routeIs('admin.purchases.*') ? 'active' : '' }}">Purchase orders</a>
                <a href="{{ route('admin.materials.index') }}" class="{{ request()->routeIs('admin.materials.*') ? 'active' : '' }}">Material stock</a>
            @endif
            @if ($authUser->hasPermission('qc'))
                <a href="{{ route('admin.qc.index') }}" class="{{ request()->routeIs('admin.qc.*') ? 'active' : '' }}">Quality control</a>
            @endif
            @if ($authUser->hasPermission('accounts'))
                <a href="{{ route('admin.expenses.index') }}" class="{{ request()->routeIs('admin.expenses.*') ? 'active' : '' }}">Expenses</a>
                <a href="{{ route('admin.accounts.index') }}" class="{{ request()->routeIs('admin.accounts.*') ? 'active' : '' }}">Accounts</a>
            @endif

            @if ($authUser->hasPermission('customers') || $authUser->hasPermission('messages'))
                <div class="group">Customers</div>
            @endif
            @if ($authUser->hasPermission('customers'))
                <a href="{{ route('admin.customers.index') }}" class="{{ request()->routeIs('admin.customers.*') ? 'active' : '' }}">Customers</a>
            @endif
            @if ($authUser->hasPermission('messages'))
                <a href="{{ route('admin.messages.index') }}" class="{{ request()->routeIs('admin.messages.*') ? 'active' : '' }}">
                    Messages
                    @if (($adminUnreadMessages ?? 0) > 0)<span class="badge text-bg-warning ms-1">{{ $adminUnreadMessages }}</span>@endif
                </a>
            @endif

            @if ($authUser->hasPermission('products'))
                <div class="group">Catalog</div>
                <a href="{{ route('admin.products.index') }}" class="{{ request()->routeIs('admin.products.*') ? 'active' : '' }}">Products</a>
                <a href="{{ route('admin.categories.index') }}" class="{{ request()->routeIs('admin.categories.*') ? 'active' : '' }}">Categories</a>
            @endif

            @canany(['view-reports', 'view-audit-log', 'manage-settings'])
                <div class="group">Administration</div>
            @endcanany
            @can('view-reports')
                <a href="{{ route('admin.reports.index') }}" class="{{ request()->routeIs('admin.reports.*') ? 'active' : '' }}">Reports</a>
            @endcan
            @can('view-audit-log')
                <a href="{{ route('admin.audit.index') }}" class="{{ request()->routeIs('admin.audit.*') ? 'active' : '' }}">Audit log</a>
            @endcan
            @can('viewAnyStaff', \App\Models\User::class)
                <a href="{{ route('admin.staff.index') }}" class="{{ request()->routeIs('admin.staff.*') ? 'active' : '' }}">Staff</a>
            @endcan
            @can('manage-settings')
                <a href="{{ route('admin.settings.edit') }}" class="{{ request()->routeIs('admin.settings.*') ? 'active' : '' }}">Settings</a>
            @endcan
        </nav>
    </aside>

    <div class="bc-main">
        <header class="bc-top">
            <h1 class="fw-semibold fs-6 mb-0">@yield('heading', 'Admin')</h1>
            <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3 small">
                <a href="{{ route('home') }}" class="text-decoration-none">View site</a>
                <span class="text-muted d-none d-md-inline">{{ $authUser->name }} ({{ str_replace('_', ' ', $authUser->role) }})</span>
                <a href="{{ route('admin.security.show') }}" class="text-decoration-none">Security
                    @unless ($authUser->hasTwoFactor())
                        <span class="badge text-bg-warning">2FA off</span>
                    @endunless
                </a>
                <a href="{{ route('password.force') }}" class="text-decoration-none">Password</a>
                <form method="POST" action="{{ route('logout') }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary btn-sm">Sign out</button>
                </form>
            </div>
        </header>

        <main class="bc-content" id="main" tabindex="-1">
            <x-flash />
            @yield('content')
        </main>
    </div>
</div>

@include('partials.assistant')

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" nonce="{{ $cspNonce ?? '' }}"></script>
<script src="{{ asset('js/app.js') }}" nonce="{{ $cspNonce ?? '' }}"></script>
@stack('scripts')
</body>
</html>
