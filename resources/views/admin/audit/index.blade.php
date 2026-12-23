@extends('layouts.admin')

@section('title', 'Audit log')
@section('heading', 'Audit log')

@section('content')
    @php
        $activeFilters = array_filter($filters, fn ($v) => $v !== null && $v !== '');
    @endphp

    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.audit.index') }}" class="p-3">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label for="flt-user" class="form-label small mb-1">Staff member</label>
                    <select id="flt-user" name="user_id" class="form-select form-select-sm">
                        <option value="">Anyone</option>
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}" @selected((string) ($filters['user_id'] ?? '') === (string) $u->id)>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label for="flt-action" class="form-label small mb-1">Action starts with</label>
                    <input type="text" id="flt-action" name="action" value="{{ $filters['action'] ?? '' }}" maxlength="60" class="form-control form-control-sm" placeholder="e.g. order. or invoice.">
                </div>
                <div class="col-6 col-md-2">
                    <label for="flt-from" class="form-label small mb-1">From</label>
                    <input type="date" id="flt-from" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label for="flt-to" class="form-label small mb-1">To</label>
                    <input type="date" id="flt-to" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control form-control-sm">
                </div>
                <div class="col-12 col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill">Filter</button>
                    @if ($activeFilters !== [])
                        <a href="{{ route('admin.audit.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
                    @endif
                </div>
            </div>
        </form>
    </div>

    <div class="bc-card">
        <div class="card-header-bc">{{ number_format($logs->total()) }} {{ \Illuminate\Support\Str::plural('entry', $logs->total()) }}</div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle small">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Who</th>
                        <th>Action</th>
                        <th>Record</th>
                        <th>IP</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td class="text-nowrap">{{ $log->created_at?->format('d M Y, h:i A') }}</td>
                        <td>{{ $log->user?->name ?? 'System' }}</td>
                        <td><code>{{ $log->action }}</code></td>
                        <td>
                            @if ($log->entity_type)
                                {{ class_basename($log->entity_type) }} #{{ $log->entity_id }}
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td class="text-nowrap">{{ $log->ip_address }}</td>
                        <td class="text-break" style="max-width: 320px;">
                            @if (! empty($log->metadata))
                                {{ \Illuminate\Support\Str::limit(json_encode($log->metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 220) }}
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No audit entries match these filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($logs->hasPages())
            <div class="p-3">{{ $logs->links() }}</div>
        @endif
    </div>
@endsection
