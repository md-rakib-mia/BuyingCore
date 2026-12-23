@extends('layouts.admin')

@section('title', 'Production '.$order->order_number)
@section('heading', 'Production: order '.$order->order_number)

@section('content')
    @php
        $entriesByItem = $order->productionEntries->groupBy('order_item_id');
        // Validation errors and old input are only replayed into the form that was submitted.
        $submitted = (string) old('_entry', '');
        $dtLocal = fn ($value) => $value ? $value->format('Y-m-d\TH:i') : '';
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('admin.production.index') }}" class="btn btn-sm btn-outline-secondary">Back to production</a>
            <x-status-badge :status="$order->status" type="order" />
            <span class="text-muted">{{ $order->customer_name }}, requested {{ $order->requested_date?->format('d M Y') }}</span>
        </div>
        @can('view', $order)
            <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-sm btn-outline-primary">View order</a>
        @endcan
    </div>

    @unless ($editable)
        <div class="alert alert-info">Production can only be changed while the order is Placed or In Production. This order is {{ $order->statusLabel() }}.</div>
    @endunless

    @error('order')<div class="alert alert-danger">{{ $message }}</div>@enderror
    @error('entry')<div class="alert alert-danger">{{ $message }}</div>@enderror

    @foreach ($order->items as $item)
        @php
            $entries = $entriesByItem->get($item->id, collect());
            $pct = (int) ($progress[$item->id] ?? 0);
            $made = (int) $entries->sum('produced_quantity');
        @endphp
        <div class="bc-card mb-3">
            <div class="card-header-bc d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>{{ $item->product_name }} <span class="text-muted fw-normal small">{{ $item->sku }}</span></span>
                <span class="small fw-normal">{{ number_format($made) }} of {{ number_format($item->quantity) }} produced ({{ $pct }}%)</span>
            </div>
            <div class="px-3 pt-3">
                <div class="progress bc-progress" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $item->product_name }} progress {{ $pct }} percent">
                    <div class="progress-bar" style="width: {{ $pct }}%;"></div>
                </div>
                <div class="small text-muted mt-2">
                    @if ($item->variant)Variant: {{ $item->variant }}. @endif
                    @if ($item->color)Colour: {{ $item->color }}. @endif
                    @if (! empty($item->size_breakdown))
                        Sizes: @foreach ($item->size_breakdown as $size => $count){{ $size }} x {{ $count }}@if (! $loop->last), @endif @endforeach
                    @endif
                </div>
            </div>

            @if ($entries->isEmpty())
                <div class="p-3 text-muted">No production entries for this item yet.</div>
            @else
                <div class="list-group list-group-flush mt-2">
                    @foreach ($entries as $entry)
                        @php
                            $mine = $submitted === 'e'.$entry->id;
                            $v = fn (string $key, $default) => $mine ? old($key, $default) : $default;
                        @endphp
                        <div class="list-group-item">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <div>
                                    <span class="fw-semibold">{{ $entry->description ?: 'Entry #'.$entry->id }}</span>
                                    <span class="badge text-bg-secondary ms-1">{{ ucwords(str_replace('_', ' ', $entry->status)) }}</span>
                                    <div class="small text-muted">
                                        {{ number_format($entry->produced_quantity) }} produced
                                        ({{ $entry->progress_percent }}%)
                                        @if ($entry->assignee), assigned to {{ $entry->assignee->name }}@endif
                                        @if ($entry->started_at), started {{ $entry->started_at->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}@endif
                                        @if ($entry->finished_at), finished {{ $entry->finished_at->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}@endif
                                    </div>
                                    @if ($entry->remarks)<div class="small" style="white-space: pre-line;">{{ $entry->remarks }}</div>@endif
                                </div>
                            </div>

                            @if ($editable)
                                @can('update', $entry)
                                    <details class="mt-2" @if ($mine) open @endif>
                                        <summary class="small text-primary" style="cursor: pointer;">Edit entry</summary>
                                        <form method="POST" action="{{ route('admin.production.update', $entry) }}" class="row g-2 mt-1">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="_entry" value="e{{ $entry->id }}">
                                            <input type="hidden" name="order_item_id" value="{{ $entry->order_item_id }}">
                                            <div class="col-md-6">
                                                <label for="e{{ $entry->id }}-desc" class="form-label small mb-1">Description</label>
                                                <input type="text" id="e{{ $entry->id }}-desc" name="description" maxlength="500" value="{{ $v('description', $entry->description) }}" class="form-control form-control-sm @if ($mine) @error('description') is-invalid @enderror @endif">
                                            </div>
                                            <div class="col-6 col-md-3">
                                                <label for="e{{ $entry->id }}-qty" class="form-label small mb-1 required">Produced quantity</label>
                                                <input type="number" id="e{{ $entry->id }}-qty" name="produced_quantity" min="0" step="1" required value="{{ $v('produced_quantity', $entry->produced_quantity) }}" class="form-control form-control-sm @if ($mine) @error('produced_quantity') is-invalid @enderror @endif">
                                            </div>
                                            <div class="col-6 col-md-3">
                                                <label for="e{{ $entry->id }}-status" class="form-label small mb-1 required">Status</label>
                                                <select id="e{{ $entry->id }}-status" name="status" required class="form-select form-select-sm @if ($mine) @error('status') is-invalid @enderror @endif">
                                                    @foreach ($statuses as $s)
                                                        <option value="{{ $s }}" @selected($v('status', $entry->status) === $s)>{{ ucwords(str_replace('_', ' ', $s)) }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label for="e{{ $entry->id }}-assign" class="form-label small mb-1">Assigned to</label>
                                                <select id="e{{ $entry->id }}-assign" name="assigned_to" class="form-select form-select-sm @if ($mine) @error('assigned_to') is-invalid @enderror @endif">
                                                    <option value="">Unassigned</option>
                                                    @foreach ($staff as $member)
                                                        <option value="{{ $member->id }}" @selected((string) $v('assigned_to', $entry->assigned_to) === (string) $member->id)>{{ $member->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-6 col-md-4">
                                                <label for="e{{ $entry->id }}-start" class="form-label small mb-1">Started</label>
                                                <input type="datetime-local" id="e{{ $entry->id }}-start" name="started_at" value="{{ $v('started_at', $dtLocal($entry->started_at)) }}" class="form-control form-control-sm @if ($mine) @error('started_at') is-invalid @enderror @endif">
                                            </div>
                                            <div class="col-6 col-md-4">
                                                <label for="e{{ $entry->id }}-finish" class="form-label small mb-1">Finished</label>
                                                <input type="datetime-local" id="e{{ $entry->id }}-finish" name="finished_at" value="{{ $v('finished_at', $dtLocal($entry->finished_at)) }}" class="form-control form-control-sm @if ($mine) @error('finished_at') is-invalid @enderror @endif">
                                            </div>
                                            <div class="col-12">
                                                <label for="e{{ $entry->id }}-rem" class="form-label small mb-1">Remarks</label>
                                                <textarea id="e{{ $entry->id }}-rem" name="remarks" rows="2" maxlength="1000" class="form-control form-control-sm @if ($mine) @error('remarks') is-invalid @enderror @endif">{{ $v('remarks', $entry->remarks) }}</textarea>
                                            </div>
                                            <div class="col-12">
                                                <button type="submit" class="btn btn-primary btn-sm">Save entry</button>
                                            </div>
                                        </form>

                                        @can('delete', $entry)
                                            @if ($entry->produced_quantity === 0 && $entry->status !== 'completed')
                                                <form method="POST" action="{{ route('admin.production.destroy', $entry) }}" class="mt-2" data-confirm="Remove this production entry?">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-outline-danger btn-sm">Remove entry</button>
                                                </form>
                                            @endif
                                        @endcan
                                    </details>
                                @endcan
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach

    @if ($editable)
        @can('create', \App\Models\ProductionEntry::class)
            @php $isNew = $submitted === 'new'; @endphp
            <div class="bc-card">
                <div class="card-header-bc">Add production entry</div>
                <form method="POST" action="{{ route('admin.production.store', $order) }}" class="row g-3 p-3">
                    @csrf
                    <input type="hidden" name="_entry" value="new">
                    <div class="col-md-6">
                        <label for="new-item" class="form-label required">Order item</label>
                        <select id="new-item" name="order_item_id" required class="form-select @if ($isNew) @error('order_item_id') is-invalid @enderror @endif">
                            <option value="">Choose item</option>
                            @foreach ($order->items as $item)
                                <option value="{{ $item->id }}" @selected($isNew && (string) old('order_item_id') === (string) $item->id)>{{ $item->product_name }} ({{ number_format($item->quantity) }} ordered)</option>
                            @endforeach
                        </select>
                        @if ($isNew) @error('order_item_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror @endif
                    </div>
                    <div class="col-md-6">
                        <label for="new-desc" class="form-label">Description</label>
                        <input type="text" id="new-desc" name="description" maxlength="500" value="{{ $isNew ? old('description') : '' }}" class="form-control @if ($isNew) @error('description') is-invalid @enderror @endif" placeholder="For example: Cutting and stitching, batch 1">
                    </div>
                    <div class="col-6 col-md-3">
                        <label for="new-qty" class="form-label required">Produced quantity</label>
                        <input type="number" id="new-qty" name="produced_quantity" min="0" step="1" required value="{{ $isNew ? old('produced_quantity', 0) : 0 }}" class="form-control @if ($isNew) @error('produced_quantity') is-invalid @enderror @endif">
                        @if ($isNew) @error('produced_quantity')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror @endif
                    </div>
                    <div class="col-6 col-md-3">
                        <label for="new-status" class="form-label required">Status</label>
                        <select id="new-status" name="status" required class="form-select @if ($isNew) @error('status') is-invalid @enderror @endif">
                            @foreach ($statuses as $s)
                                <option value="{{ $s }}" @selected(($isNew ? old('status', 'queued') : 'queued') === $s)>{{ ucwords(str_replace('_', ' ', $s)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="new-assign" class="form-label">Assigned to</label>
                        <select id="new-assign" name="assigned_to" class="form-select @if ($isNew) @error('assigned_to') is-invalid @enderror @endif">
                            <option value="">Unassigned</option>
                            @foreach ($staff as $member)
                                <option value="{{ $member->id }}" @selected($isNew && (string) old('assigned_to') === (string) $member->id)>{{ $member->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label for="new-start" class="form-label">Started</label>
                        <input type="datetime-local" id="new-start" name="started_at" value="{{ $isNew ? old('started_at') : '' }}" class="form-control @if ($isNew) @error('started_at') is-invalid @enderror @endif">
                        @if ($isNew) @error('started_at')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror @endif
                    </div>
                    <div class="col-6 col-md-3">
                        <label for="new-finish" class="form-label">Finished</label>
                        <input type="datetime-local" id="new-finish" name="finished_at" value="{{ $isNew ? old('finished_at') : '' }}" class="form-control @if ($isNew) @error('finished_at') is-invalid @enderror @endif">
                        @if ($isNew) @error('finished_at')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror @endif
                    </div>
                    <div class="col-12">
                        <label for="new-rem" class="form-label">Remarks</label>
                        <textarea id="new-rem" name="remarks" rows="2" maxlength="1000" class="form-control @if ($isNew) @error('remarks') is-invalid @enderror @endif">{{ $isNew ? old('remarks') : '' }}</textarea>
                    </div>
                    <div class="col-12">
                        <div class="form-text mb-2">Progress is calculated from the produced quantity. A completed entry must have a quantity above zero and adds to stock.</div>
                        <button type="submit" class="btn btn-primary">Add entry</button>
                    </div>
                </form>
            </div>
        @endcan
    @endif
@endsection
