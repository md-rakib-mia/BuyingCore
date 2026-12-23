@extends('layouts.admin')

@section('title', 'Follow-ups')
@section('heading', 'Follow-ups')

@section('content')
    <div class="row g-3 mb-3">
        <div class="col-lg-8">
            <div class="bc-card h-100">
                <div class="card-header-bc d-flex justify-content-between align-items-center">
                    <span>Open tasks</span>
                    <span class="badge text-bg-secondary">{{ $tasks->count() }}</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-bc mb-0">
                        <thead>
                            <tr><th>Task</th><th>Order</th><th>Assigned to</th><th>Due</th><th></th></tr>
                        </thead>
                        <tbody>
                            @forelse ($tasks as $task)
                                @php $late = $task->due_date && $task->due_date->lt(today()); @endphp
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $task->title }}</div>
                                        @if ($task->details)<div class="small text-muted" style="white-space: pre-line;">{{ $task->details }}</div>@endif
                                    </td>
                                    <td>
                                        @if ($task->order)
                                            @can('viewAny', \App\Models\Order::class)
                                                <a href="{{ route('admin.orders.show', $task->order) }}" class="text-decoration-none">{{ $task->order->order_number }}</a>
                                            @else
                                                {{ $task->order->order_number }}
                                            @endcan
                                        @endif
                                    </td>
                                    <td>{{ $task->assignee?->name ?? 'Unassigned' }}</td>
                                    <td class="text-nowrap {{ $late ? 'text-danger fw-semibold' : '' }}">
                                        {{ $task->due_date?->format('d M Y') ?? 'No date' }}
                                        @if ($late)<span class="small">(overdue)</span>@endif
                                    </td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('admin.followups.update', $task) }}" data-confirm="Mark this task as done?">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="done">
                                            <button type="submit" class="btn btn-sm btn-outline-success">Mark done</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">No open follow-up tasks.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="bc-card h-100">
                <div class="card-header-bc">Add a follow-up task</div>
                <div class="p-3">
                    @if ($orders->isEmpty())
                        <p class="text-muted mb-0">Tasks are attached to an active order. This list is empty either because there are no active orders or because your account cannot view orders.</p>
                    @else
                        <form method="POST" action="{{ route('admin.followups.store') }}">
                            @csrf
                            <div class="mb-3">
                                <label for="fu-order" class="form-label required">Order</label>
                                <select id="fu-order" name="order_id" required class="form-select @error('order_id') is-invalid @enderror">
                                    <option value="">Choose an order</option>
                                    @foreach ($orders as $orderOption)
                                        <option value="{{ $orderOption->id }}" @selected((string) old('order_id') === (string) $orderOption->id)>{{ $orderOption->order_number }}</option>
                                    @endforeach
                                </select>
                                @error('order_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <x-field name="title" label="Title" :required="true" maxlength="150" id="fu-title" />
                            <x-field name="details" label="Details" type="textarea" rows="3" maxlength="2000" id="fu-details" />
                            <x-field name="due_date" label="Due date" type="date" id="fu-due" />
                            <div class="mb-3">
                                <label for="fu-assignee" class="form-label">Assign to</label>
                                <select id="fu-assignee" name="assigned_to" class="form-select @error('assigned_to') is-invalid @enderror">
                                    <option value="">Unassigned</option>
                                    @foreach ($staff as $person)
                                        <option value="{{ $person->id }}" @selected((string) old('assigned_to') === (string) $person->id)>{{ $person->name }}</option>
                                    @endforeach
                                </select>
                                @error('assigned_to')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <button type="submit" class="btn btn-primary">Add task</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @can('viewAny', \App\Models\Invoice::class)
        <div class="bc-card mb-3">
            <div class="card-header-bc">Overdue invoices</div>
            <div class="table-responsive">
                <table class="table table-bc table-hover mb-0">
                    <thead>
                        <tr><th>Invoice</th><th>Order</th><th>Customer</th><th>Due</th><th class="text-end">Balance</th><th></th></tr>
                    </thead>
                    <tbody>
                        @forelse ($overdueInvoices as $invoice)
                            <tr>
                                <td class="fw-semibold">{{ $invoice->invoice_number }}</td>
                                <td>{{ $invoice->order?->order_number }}</td>
                                <td>{{ $invoice->customer?->name }}</td>
                                <td class="text-nowrap text-danger">{{ $invoice->due_date?->format('d M Y') }}</td>
                                <td class="text-end text-nowrap">@money($invoice->balance())</td>
                                <td class="text-end"><a href="{{ route('admin.invoices.show', $invoice) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No overdue invoices.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endcan

    @can('viewAny', \App\Models\Order::class)
        <div class="bc-card mb-3">
            <div class="card-header-bc">Orders past their requested date</div>
            <div class="table-responsive">
                <table class="table table-bc table-hover mb-0">
                    <thead>
                        <tr><th>Order</th><th>Customer</th><th>Status</th><th>Requested</th><th></th></tr>
                    </thead>
                    <tbody>
                        @forelse ($lateOrders as $lateOrder)
                            <tr>
                                <td class="fw-semibold">{{ $lateOrder->order_number }}</td>
                                <td>{{ $lateOrder->customer_name }}</td>
                                <td><x-status-badge :status="$lateOrder->status" type="order" /></td>
                                <td class="text-nowrap text-danger">{{ $lateOrder->requested_date?->format('d M Y') }}</td>
                                <td class="text-end"><a href="{{ route('admin.orders.show', $lateOrder) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">No stalled orders.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endcan

    @can('viewAny', \App\Models\Delivery::class)
        <div class="bc-card">
            <div class="card-header-bc">Delayed deliveries</div>
            <div class="table-responsive">
                <table class="table table-bc table-hover mb-0">
                    <thead>
                        <tr><th>Challan</th><th>Order</th><th>Courier</th><th>Status</th><th>Expected</th><th></th></tr>
                    </thead>
                    <tbody>
                        @forelse ($delayedDeliveries as $delivery)
                            <tr>
                                <td class="fw-semibold">{{ $delivery->challan_number }}</td>
                                <td>{{ $delivery->order?->order_number }}</td>
                                <td>{{ $delivery->courier }}</td>
                                <td><x-status-badge :status="$delivery->status" type="delivery" /></td>
                                <td class="text-nowrap text-danger">{{ $delivery->expected_delivery_date?->format('d M Y') ?? '-' }}</td>
                                <td class="text-end"><a href="{{ route('admin.deliveries.show', $delivery) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No delayed deliveries.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endcan
@endsection
