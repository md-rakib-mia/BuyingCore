@extends('layouts.admin')

@section('title', 'T&A calendar')
@section('heading', 'Time & Action calendar')

@section('content')
    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <a href="{{ route('admin.ta.index', array_filter(['show' => 'overdue', 'mine' => $mine ? 1 : null])) }}" class="text-decoration-none text-reset">
                <div class="bc-card bc-stat h-100">
                    <div class="label">Overdue</div>
                    <div class="value {{ $counts['overdue'] > 0 ? 'text-danger' : '' }}">{{ $counts['overdue'] }}</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('admin.ta.index', array_filter(['show' => 'soon', 'mine' => $mine ? 1 : null])) }}" class="text-decoration-none text-reset">
                <div class="bc-card bc-stat h-100">
                    <div class="label">Due in {{ config('buyingcore.ta.due_soon_days') }} days</div>
                    <div class="value">{{ $counts['soon'] }}</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('admin.ta.index', array_filter(['mine' => $mine ? 1 : null])) }}" class="text-decoration-none text-reset">
                <div class="bc-card bc-stat h-100">
                    <div class="label">Open milestones</div>
                    <div class="value">{{ $counts['open'] }}</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <div class="bc-card bc-stat h-100">
                <div class="label">Orders with no calendar</div>
                <div class="value {{ $uncovered->count() > 0 ? 'text-warning' : '' }}">{{ $uncovered->count() }}{{ $uncovered->count() >= 20 ? '+' : '' }}</div>
            </div>
        </div>
    </div>

    <form method="GET" class="bc-card p-3 mb-3 row g-2 align-items-end">
        <div class="col-12 col-sm-6 col-md-4">
            <label class="form-label small mb-0" for="ta-show">Show</label>
            <select id="ta-show" name="show" class="form-select">
                <option value="all" @selected($filter === 'all')>All open milestones</option>
                <option value="overdue" @selected($filter === 'overdue')>Overdue only</option>
                <option value="soon" @selected($filter === 'soon')>Due soon only</option>
            </select>
        </div>
        <div class="col-12 col-sm-6 col-md-4">
            <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" name="mine" value="1" id="ta-mine" @checked($mine)>
                <label class="form-check-label" for="ta-mine">Only milestones assigned to me</label>
            </div>
        </div>
        <div class="col-12 col-md-auto">
            <button type="submit" class="btn btn-primary bc-touch w-100">Apply</button>
        </div>
    </form>

    @php $any = false; @endphp
    @foreach ($groups as $label => $items)
        @continue($items->isEmpty())
        @php $any = true; @endphp
        <div class="bc-card mb-3">
            <div class="card-header-bc d-flex justify-content-between align-items-center">
                <span>{{ $label }}</span>
                <span class="badge text-bg-secondary">{{ $items->count() }}</span>
            </div>
            <ul class="list-group list-group-flush">
                @foreach ($items as $m)
                    @include('admin.ta._milestone', ['m' => $m, 'editable' => true, 'from' => 'overview', 'team' => collect()])
                @endforeach
            </ul>
        </div>
    @endforeach

    @unless ($any)
        <div class="bc-card p-4 text-center text-muted mb-3">
            {{ $filter === 'overdue' ? 'Nothing is overdue.' : 'No open milestones match.' }}
        </div>
    @endunless

    @if ($truncated)
        <p class="small text-muted">Showing the first 300 milestones by date. Narrow the filter to see the rest.</p>
    @endif

    @if ($uncovered->isNotEmpty())
        <div class="bc-card mb-3">
            <div class="card-header-bc">Live orders without a T&amp;A calendar</div>
            <ul class="list-group list-group-flush">
                @foreach ($uncovered as $o)
                    <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <a href="{{ route('admin.orders.show', $o) }}#ta" class="fw-semibold text-decoration-none">{{ $o->order_number }}</a>
                            <span class="text-muted small">· {{ $o->customer_name }}</span>
                            @if ($o->requested_date)<div class="small text-muted">Wanted by {{ $o->requested_date->format('d M Y') }}</div>@endif
                        </div>
                        <a href="{{ route('admin.orders.show', $o) }}#ta" class="btn btn-sm btn-outline-primary bc-touch">Create calendar</a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
@endsection
