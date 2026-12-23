@extends('layouts.admin')

@section('title', 'Material stock')
@section('heading', 'Material stock')

@section('content')
    <div class="bc-card mb-3">
        <form method="GET" action="{{ route('admin.materials.index') }}" class="p-3 row g-2 align-items-end">
            <div class="col-md-4"><label for="q" class="form-label small mb-1">Search</label><input id="q" name="q" value="{{ request('q') }}" class="form-control" maxlength="60" placeholder="Code or name"></div>
            <div class="col-md-3">
                <label for="category" class="form-label small mb-1">Category</label>
                <select id="category" name="category" class="form-select">
                    <option value="">All</option>
                    @foreach (\App\Models\Material::CATEGORIES as $k => $label)<option value="{{ $k }}" @selected(request('category') === $k)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2"><div class="form-check mt-4"><input class="form-check-input" type="checkbox" name="low" value="1" id="low" @checked(request('low') === '1')><label class="form-check-label" for="low">Low stock only</label></div></div>
            <div class="col-md-3 d-flex gap-2"><button type="submit" class="btn btn-primary">Filter</button><a href="{{ route('admin.materials.index') }}" class="btn btn-outline-secondary">Clear</a></div>
        </form>
    </div>

    <div class="bc-card">
        <div class="card-header-bc d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>{{ number_format($materials->total()) }} {{ \Illuminate\Support\Str::plural('material', $materials->total()) }}</span>
            <a href="{{ route('admin.materials.create') }}" class="btn btn-sm btn-primary">Add material</a>
        </div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0" style="min-width: 640px;">
                <thead><tr><th>Code</th><th>Name</th><th>Category</th><th class="text-end">On hand</th><th class="text-end">Reorder at</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($materials as $m)
                    <tr>
                        <td class="text-nowrap">{{ $m->code }}</td>
                        <td>{{ $m->name }}</td>
                        <td>{{ \App\Models\Material::CATEGORIES[$m->category] ?? $m->category }}</td>
                        <td class="text-end text-nowrap">{{ \App\Models\Material::format($m->on_hand_milli) }} {{ $m->unit }}</td>
                        <td class="text-end text-nowrap">{{ $m->reorder_level_milli > 0 ? \App\Models\Material::format($m->reorder_level_milli).' '.$m->unit : '—' }}</td>
                        <td>
                            @if (! $m->is_active) @include('admin._pill', ['text' => 'Inactive', 'variant' => 'secondary'])
                            @elseif ($m->isLow()) @include('admin._pill', ['text' => 'Low stock', 'variant' => 'warning'])
                            @else @include('admin._pill', ['text' => 'OK', 'variant' => 'success']) @endif
                        </td>
                        <td class="text-end"><a href="{{ route('admin.materials.show', $m) }}" class="btn btn-sm btn-outline-primary">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No materials yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $materials->links() }}</div>
    </div>
@endsection
