{{-- One milestone. Layout is a wrapping flex list item, so it reads well from 320px up. --}}
@php
    /** @var \App\Models\TaMilestone $m */
    $editable = $editable ?? false;
    $from = $from ?? 'order';
    $var = $m->varianceDays();
@endphp
<li class="list-group-item bc-ta-item" id="ta-{{ $m->id }}">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div class="bc-ta-main">
            <div class="fw-semibold {{ $m->isDone() ? 'text-muted' : '' }}">{{ $m->name }}</div>
            @if ($from === 'overview')
                <div class="small"><a href="{{ route('admin.orders.show', $m->order_id) }}#ta" class="text-decoration-none">{{ $m->order->order_number }}</a>
                    <span class="text-muted">· {{ $m->order->customer_name }}</span></div>
            @endif
            <div class="small text-muted">
                Planned {{ $m->planned_date->format('d M Y') }}
                @if ($m->isDone())
                    · done {{ $m->completed_on->format('d M Y') }}
                    @if ($var > 0) <span class="text-danger">({{ $var }} day{{ $var === 1 ? '' : 's' }} late)</span>
                    @elseif ($var < 0) <span class="text-success">({{ abs($var) }} day{{ abs($var) === 1 ? '' : 's' }} early)</span>
                    @else <span class="text-success">(on time)</span> @endif
                @elseif ($m->daysLate() > 0)
                    · <span class="text-danger fw-semibold">{{ $m->daysLate() }} day{{ $m->daysLate() === 1 ? '' : 's' }} overdue</span>
                @endif
            </div>
            @if ($m->responsible || $m->notes)
                <div class="small text-muted">
                    @if ($m->responsible) Owner: {{ $m->responsible->name }} @endif
                    @if ($m->responsible && $m->notes) · @endif
                    {{ $m->notes }}
                </div>
            @endif
        </div>
        <span class="badge text-bg-{{ $m->badgeClass() }}">{{ $m->stateLabel() }}</span>
    </div>

    @if ($editable)
        <div class="d-flex flex-wrap gap-2 mt-2 align-items-center">
            @if (! $m->isDone())
                <form method="POST" action="{{ route('admin.ta.complete', $m) }}" class="d-flex flex-wrap gap-2 align-items-center">
                    @csrf
                    <input type="hidden" name="from" value="{{ $from }}">
                    @if ($from === 'overview')
                        <input type="hidden" name="show" value="{{ request('show') }}">
                        <input type="hidden" name="mine" value="{{ request('mine') }}">
                    @endif
                    <label class="visually-hidden" for="done-{{ $m->id }}">Completed on</label>
                    <input type="date" id="done-{{ $m->id }}" name="completed_on" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-control form-control-sm bc-ta-date">
                    <button type="submit" class="btn btn-sm btn-success bc-touch">Mark done</button>
                </form>
            @else
                <form method="POST" action="{{ route('admin.ta.reopen', $m) }}" data-confirm="Reopen this milestone?">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-secondary bc-touch">Reopen</button>
                </form>
            @endif

            @if ($from === 'order')
                <details class="bc-ta-edit w-100">
                    <summary class="small text-primary bc-touch-link">Edit or remove</summary>
                    <form method="POST" action="{{ route('admin.ta.update', $m) }}" class="row g-2 mt-1">
                        @csrf
                        @method('PUT')
                        <div class="col-12 col-md-5">
                            <label class="form-label small mb-0" for="n-{{ $m->id }}">Milestone</label>
                            <input id="n-{{ $m->id }}" name="name" value="{{ $m->name }}" maxlength="100" required class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small mb-0" for="d-{{ $m->id }}">Planned date</label>
                            <input id="d-{{ $m->id }}" type="date" name="planned_date" value="{{ $m->planned_date->toDateString() }}" required class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label small mb-0" for="r-{{ $m->id }}">Responsible</label>
                            <select id="r-{{ $m->id }}" name="responsible_id" class="form-select form-select-sm">
                                <option value="">Order creator / owners</option>
                                @foreach ($team as $member)
                                    <option value="{{ $member->id }}" @selected($m->responsible_id === $member->id)>{{ $member->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small mb-0" for="o-{{ $m->id }}">Note</label>
                            <input id="o-{{ $m->id }}" name="notes" value="{{ $m->notes }}" maxlength="255" class="form-control form-control-sm">
                        </div>
                        <div class="col-12 d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-sm btn-primary bc-touch">Save</button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('admin.ta.destroy', $m) }}" data-confirm="Remove this milestone?" class="mt-2">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger bc-touch">Remove milestone</button>
                    </form>
                </details>
            @endif
        </div>
    @endif
</li>
