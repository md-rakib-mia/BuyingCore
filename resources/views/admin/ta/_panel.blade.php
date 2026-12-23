{{-- Time & Action panel on the order page. --}}
@php
    $milestones = $order->taMilestones;
    $editable = auth()->user()->can('update', $order);
    $team = $editable ? \App\Models\User::query()->privileged()->active()->orderBy('name')->get(['id', 'name']) : collect();
    $done = $milestones->filter->isDone()->count();
@endphp
<div class="bc-card mb-3" id="ta">
    <div class="card-header-bc d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Time &amp; Action</span>
        @if ($milestones->isNotEmpty())
            <span class="badge text-bg-secondary">{{ $done }} of {{ $milestones->count() }} done</span>
        @endif
    </div>

    @if ($milestones->isEmpty())
        <div class="p-3">
            @if ($editable)
                <p class="mb-2 text-muted small">No calendar yet. Pick the delivery (ex-factory) date and the standard milestones are dated backwards from it. You can edit every date afterwards.</p>
                <form method="POST" action="{{ route('admin.ta.generate', $order) }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-12 col-sm-6 col-md-4">
                        <label class="form-label small mb-0" for="ta-target">Delivery (ex-factory) date</label>
                        <input id="ta-target" type="date" name="target_date" value="{{ old('target_date', $order->requested_date?->gte(today()) ? $order->requested_date->toDateString() : '') }}" min="{{ today()->toDateString() }}" required class="form-control">
                    </div>
                    <div class="col-12 col-sm-auto">
                        <button type="submit" class="btn btn-primary bc-touch w-100">Create T&amp;A calendar</button>
                    </div>
                </form>
                <div class="small text-muted mt-2">Template: {{ collect(config('buyingcore.ta.template'))->map(fn ($t) => $t[0])->implode(' → ') }}</div>
            @else
                <p class="mb-0 text-muted">No T&amp;A calendar for this order.</p>
            @endif
        </div>
    @else
        <ul class="list-group list-group-flush">
            @foreach ($milestones as $m)
                @include('admin.ta._milestone', ['m' => $m, 'editable' => $editable, 'from' => 'order', 'team' => $team])
            @endforeach
        </ul>
    @endif

    @if ($editable && $milestones->isNotEmpty())
        <details class="p-3 border-top bc-ta-edit">
            <summary class="small text-primary bc-touch-link">Add a milestone</summary>
            <form method="POST" action="{{ route('admin.ta.store', $order) }}" class="row g-2 mt-1">
                @csrf
                <div class="col-12 col-md-5">
                    <label class="form-label small mb-0" for="ta-new-name">Milestone</label>
                    <input id="ta-new-name" name="name" maxlength="100" required class="form-control form-control-sm" placeholder="e.g. Buyer inline inspection">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small mb-0" for="ta-new-date">Planned date</label>
                    <input id="ta-new-date" type="date" name="planned_date" required class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label small mb-0" for="ta-new-resp">Responsible</label>
                    <select id="ta-new-resp" name="responsible_id" class="form-select form-select-sm">
                        <option value="">Order creator / owners</option>
                        @foreach ($team as $member)
                            <option value="{{ $member->id }}">{{ $member->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label small mb-0" for="ta-new-note">Note</label>
                    <input id="ta-new-note" name="notes" maxlength="255" class="form-control form-control-sm">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-sm btn-primary bc-touch">Add milestone</button>
                </div>
            </form>
        </details>
    @endif
</div>
