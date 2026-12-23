@extends('layouts.admin')

@section('title', 'Order '.$order->order_number)
@section('heading', 'Order '.$order->order_number)

@section('content')
    @php
        $itemsById = $order->items->keyBy('id');
        $timelineIndex = array_search($order->status, \App\Models\Order::TIMELINE, true);
        $forwardNext = array_values(array_filter($allowedNext, fn ($s) => $s !== \App\Models\Order::STATUS_CANCELLED));
        $canCancel = in_array(\App\Models\Order::STATUS_CANCELLED, $allowedNext, true);
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('admin.orders.index') }}" class="btn btn-sm btn-outline-secondary">Back to orders</a>
            <x-status-badge :status="$order->status" type="order" class="fs-6" />
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.orders.slip', $order) }}" class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener">Order slip</a>
            <a href="{{ route('admin.orders.slip.pdf', $order) }}" class="btn btn-sm btn-outline-primary">Slip PDF</a>
            @can('update', $order)
                <a href="{{ route('admin.orders.edit', $order) }}" class="btn btn-sm btn-outline-secondary">Edit details</a>
            @endcan
            @can('viewAny', \App\Models\ProductionEntry::class)
                <a href="{{ route('admin.production.show', $order) }}" class="btn btn-sm btn-outline-secondary">Production</a>
            @endcan
            @can('create', \App\Models\Delivery::class)
                @unless ($order->isCancelled())
                    <a href="{{ route('admin.deliveries.create', $order) }}" class="btn btn-sm btn-outline-secondary">New delivery</a>
                @endunless
            @endcan
            @can('create', \App\Models\Invoice::class)
                @unless ($order->isCancelled())
                    <a href="{{ route('admin.invoices.create', $order) }}" class="btn btn-sm btn-outline-secondary">New invoice</a>
                @endunless
            @endcan
        </div>
    </div>

    @if ($order->isCancelled())
        <div class="alert alert-danger">
            <strong>This order was cancelled</strong>
            @if ($order->cancelled_at) on {{ $order->cancelled_at->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}@endif.
            @if ($order->cancel_reason)<div class="mt-1">Reason: {{ $order->cancel_reason }}</div>@endif
        </div>
    @else
        <div class="bc-card p-3 mb-3">
            <ol class="bc-timeline">
                @foreach (\App\Models\Order::TIMELINE as $i => $step)
                    <li class="{{ $timelineIndex !== false && $i <= $timelineIndex ? 'done' : '' }} {{ $i === $timelineIndex ? 'current' : '' }}">{{ $statuses[$step] ?? $step }}</li>
                @endforeach
            </ol>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="bc-card h-100">
                <div class="card-header-bc">Customer and delivery details</div>
                <dl class="row mb-0 p-3">
                    <dt class="col-sm-4">Customer</dt>
                    <dd class="col-sm-8">{{ $order->customer_name }}</dd>
                    <dt class="col-sm-4">Account</dt>
                    <dd class="col-sm-8">{{ $order->customer?->name }} @if ($order->customer?->email)<span class="text-muted">({{ $order->customer->email }})</span>@endif</dd>
                    <dt class="col-sm-4">Contact number</dt>
                    <dd class="col-sm-8">{{ $order->contact_number }}</dd>
                    <dt class="col-sm-4">Delivery address</dt>
                    <dd class="col-sm-8" style="white-space: pre-line;">{{ $order->delivery_address }}</dd>
                    <dt class="col-sm-4">Requested date</dt>
                    <dd class="col-sm-8">{{ $order->requested_date?->format('d M Y') }}</dd>
                    <dt class="col-sm-4">Placed</dt>
                    <dd class="col-sm-8">{{ $order->placed_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</dd>
                    <dt class="col-sm-4">Notes</dt>
                    <dd class="col-sm-8 mb-0" style="white-space: pre-line;">{{ $order->notes ?: 'None' }}</dd>
                </dl>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="bc-card h-100">
                <div class="card-header-bc">Status</div>
                <div class="p-3">
                    <div class="row text-center mb-3">
                        <div class="col-6">
                            <div class="small text-muted text-uppercase">Quantity</div>
                            <div class="fs-5 fw-bold">{{ number_format($order->totalQuantity()) }}</div>
                        </div>
                        <div class="col-6">
                            <div class="small text-muted text-uppercase">Order value</div>
                            <div class="fs-5 fw-bold">@money($order->totalAmount())</div>
                        </div>
                    </div>

                    @can('changeStatus', $order)
                        @if ($forwardNext !== [])
                            <form method="POST" action="{{ route('admin.orders.status', $order) }}" class="mb-3" data-confirm="Change the status of this order?">
                                @csrf
                                <label for="status-next" class="form-label">Move order to</label>
                                <div class="input-group">
                                    <select id="status-next" name="status" class="form-select @error('status') is-invalid @enderror" required>
                                        @foreach ($forwardNext as $next)
                                            <option value="{{ $next }}" @selected(old('status') === $next)>{{ $statuses[$next] ?? $next }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn btn-primary">Update status</button>
                                </div>
                                @error('status')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                <div class="form-text">Forward steps must match the real production and delivery progress.</div>
                            </form>
                        @elseif (! $canCancel)
                            <p class="text-muted mb-0">No further status changes are possible for this order.</p>
                        @endif
                    @endcan

                    @can('cancel', $order)
                        @if ($canCancel)
                            <form method="POST" action="{{ route('admin.orders.cancel', $order) }}" data-confirm="Cancel this order? This cannot be undone.">
                                @csrf
                                <label for="cancel-reason" class="form-label">Cancel this order</label>
                                <input type="text" id="cancel-reason" name="reason" value="{{ old('reason') }}" minlength="3" maxlength="500" required
                                    class="form-control mb-2 @error('reason') is-invalid @enderror" placeholder="Reason for cancelling">
                                @error('reason')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                                <button type="submit" class="btn btn-outline-danger btn-sm">Cancel order</button>
                            </form>
                        @endif
                    @endcan
                </div>
            </div>
        </div>
    </div>

    <!-- <div class="bc-card mb-3">
        <div class="card-header-bc">Factory</div>
        <div class="p-3">
            <p class="mb-2">Making this order: <strong>{{ $order->assignedFactory?->name ?? 'Not assigned' }}</strong></p>
            @can('assignFactory', $order)
                @unless (in_array($order->status, [\App\Models\Order::STATUS_DELIVERED, \App\Models\Order::STATUS_CANCELLED], true))
                    <form method="POST" action="{{ route('admin.orders.factory', $order) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-6">
                            <label for="factory_id" class="form-label small mb-1">Assign factory</label>
                            <select id="factory_id" name="factory_id" class="form-select @error('factory_id') is-invalid @enderror">
                                <option value="">No factory</option>
                                @foreach ($factories as $factory)
                                    <option value="{{ $factory->id }}" @selected((string) old('factory_id', $order->factory_id) === (string) $factory->id)>{{ $factory->name }}</option>
                                @endforeach
                            </select>
                            @error('factory_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-auto"><button type="submit" class="btn btn-outline-primary">Save factory</button></div>
                    </form>
                @endunless -->
            <!-- @endcan
        </div>
    </div> -->

    <div class="bc-card mb-3">
        <div class="card-header-bc">Factory</div>
        <div class="p-3">
            <p class="mb-2">Making this order: <strong>{{ $order->assignedFactory?->name ?? 'Not assigned' }}</strong></p>

            @can('assignFactory', $order)
                @if ($factories->isEmpty())
                    <div class="alert alert-warning mb-0 py-2 small d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span>No active factory is available to assign. Add a supplier with type <strong>Factory</strong> and ensure it is active.</span>
                        @if (Route::has('admin.suppliers.create'))
                            <a href="{{ route('admin.suppliers.create') }}" class="btn btn-sm btn-warning">Add factory</a>
                        @endif
                    </div>
                @else
                    <form method="POST" action="{{ route('admin.orders.factory', $order) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-6">
                            <label for="factory_id" class="form-label small mb-1">Assign factory</label>
                            <select id="factory_id" name="factory_id" class="form-select @error('factory_id') is-invalid @enderror">
                                <option value="">No factory</option>
                                @foreach ($factories as $factory)
                                    <option value="{{ $factory->id }}" @selected((string) old('factory_id', $order->factory_id) === (string) $factory->id)>
                                        {{ $factory->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('factory_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-auto">
                            <button type="submit" class="btn btn-outline-primary">Save factory</button>
                        </div>
                    </form>
                @endif
            @endcan
        </div>
    </div>

    <div class="bc-card mb-3">
        <div class="card-header-bc">Order lines</div>
        <div class="table-responsive">
            <table class="table table-bc mb-0">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Options</th>
                        <th class="text-end">Unit price</th>
                        <th class="text-end">Qty</th>
                        <th class="text-end">Line total</th>
                        <th style="min-width: 150px;">Produced</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        @php
                            $made = (int) ($produced[$item->id] ?? 0);
                            $pct = $item->quantity > 0 ? min(100, (int) round($made / $item->quantity * 100)) : 0;
                        @endphp
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $item->product_name }}</div>
                                <div class="small text-muted">{{ $item->sku }}</div>
                            </td>
                            <td class="small">
                                @if ($item->variant)<div>Variant: {{ $item->variant }}</div>@endif
                                @if ($item->color)<div>Colour: {{ $item->color }}</div>@endif
                                @if (! empty($item->size_breakdown))
                                    <div>
                                        Sizes:
                                        @foreach ($item->size_breakdown as $size => $count){{ $size }} x {{ $count }}@if (! $loop->last), @endif @endforeach
                                    </div>
                                @endif
                                @if ($item->specifications)<div class="text-muted" style="white-space: pre-line;">{{ $item->specifications }}</div>@endif
                            </td>
                            <td class="text-end">@money($item->unit_price)</td>
                            <td class="text-end">{{ number_format($item->quantity) }}</td>
                            <td class="text-end">@money($item->lineTotal())</td>
                            <td>
                                <div class="small mb-1">{{ number_format($made) }} / {{ number_format($item->quantity) }}</div>
                                <div class="progress bc-progress" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Produced {{ $pct }} percent">
                                    <div class="progress-bar" style="width: {{ $pct }}%;"></div>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="3" class="text-end">Total</th>
                        <th class="text-end">{{ number_format($order->totalQuantity()) }}</th>
                        <th class="text-end">@money($order->totalAmount())</th>
                        <th></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="bc-card h-100">
                <div class="card-header-bc">Deliveries</div>
                @if ($order->deliveries->isEmpty())
                    <div class="p-3 text-muted">No deliveries yet.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-bc mb-0">
                            <thead><tr><th>Challan</th><th>Courier</th><th class="text-end">Qty</th><th>Expected</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach ($order->deliveries as $delivery)
                                    <tr>
                                        <td>
                                            @can('view', $delivery)
                                                <a href="{{ route('admin.deliveries.show', $delivery) }}" class="text-decoration-none">{{ $delivery->challan_number }}</a>
                                            @else
                                                {{ $delivery->challan_number }}
                                            @endcan
                                        </td>
                                        <td>{{ $delivery->courier }}</td>
                                        <td class="text-end">{{ number_format($delivery->delivery_quantity) }}</td>
                                        <td class="text-nowrap">{{ $delivery->expected_delivery_date?->format('d M Y') }}</td>
                                        <td><x-status-badge :status="$delivery->status" type="delivery" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-lg-6">
            <div class="bc-card h-100">
                <div class="card-header-bc">Invoices</div>
                @if ($order->invoices->isEmpty())
                    <div class="p-3 text-muted">No invoices yet.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-bc mb-0">
                            <thead><tr><th>Invoice</th><th class="text-end">Total</th><th class="text-end">Paid</th><th>Status</th><th>Payment</th></tr></thead>
                            <tbody>
                                @foreach ($order->invoices as $invoice)
                                    <tr>
                                        <td>
                                            @can('view', $invoice)
                                                <a href="{{ route('admin.invoices.show', $invoice) }}" class="text-decoration-none">{{ $invoice->invoice_number ?: 'Draft #'.$invoice->id }}</a>
                                            @else
                                                {{ $invoice->invoice_number ?: 'Draft #'.$invoice->id }}
                                            @endcan
                                        </td>
                                        <td class="text-end">@money($invoice->total)</td>
                                        <td class="text-end">@money($invoice->amount_paid)</td>
                                        <td><x-status-badge :status="$invoice->status" type="invoice" /></td>
                                        <td><x-status-badge :status="$invoice->payment_status" type="payment" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="bc-card h-100">
                <div class="card-header-bc">Production log</div>
                @if ($order->productionEntries->isEmpty())
                    <div class="p-3 text-muted">No production entries yet.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-bc mb-0">
                            <thead><tr><th>Item</th><th>Description</th><th>Assigned</th><th class="text-end">Produced</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach ($order->productionEntries as $entry)
                                    <tr>
                                        <td>{{ $itemsById[$entry->order_item_id]->product_name ?? '' }}</td>
                                        <td>{{ $entry->description }}</td>
                                        <td>{{ $entry->assignee?->name }}</td>
                                        <td class="text-end">{{ number_format($entry->produced_quantity) }}</td>
                                        <td>{{ ucwords(str_replace('_', ' ', $entry->status)) }} ({{ $entry->progress_percent }}%)</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-lg-5">
            <div class="bc-card h-100">
                <div class="card-header-bc">Follow-up tasks</div>
                @if ($order->followUpTasks->isEmpty())
                    <div class="p-3 text-muted">No follow-up tasks.</div>
                @else
                    <ul class="list-group list-group-flush">
                        @foreach ($order->followUpTasks as $task)
                            <li class="list-group-item d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <div class="{{ $task->status === 'done' ? 'text-decoration-line-through text-muted' : 'fw-semibold' }}">{{ $task->title }}</div>
                                    @if ($task->due_date)<div class="small text-muted">Due {{ $task->due_date->format('d M Y') }}</div>@endif
                                </div>
                                <span class="badge text-bg-{{ $task->status === 'done' ? 'success' : 'secondary' }}">{{ ucfirst($task->status) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
    @include('admin.ta._panel', ['order' => $order])
@endsection
