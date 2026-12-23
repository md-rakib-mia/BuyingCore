@extends('layouts.admin')

@php
    $statusVariant = ['draft' => 'secondary', 'ordered' => 'primary', 'partially_received' => 'info', 'received' => 'success', 'cancelled' => 'dark'];
    $payVariant = ['unpaid' => 'danger', 'partial' => 'warning', 'paid' => 'success'];
    $methods = \App\Models\Payment::METHOD_LABELS;
@endphp

@section('title', $po->po_number)
@section('heading', 'Purchase order '.$po->po_number)

@section('content')
    <div class="mb-3 d-flex flex-wrap gap-2">
        <a href="{{ route('admin.purchases.index') }}" class="btn btn-sm btn-outline-secondary">Back to purchase orders</a>
        @can('update', $po)
            <a href="{{ route('admin.purchases.edit', $po) }}" class="btn btn-sm btn-outline-primary">Edit draft</a>
        @endcan
        @can('place', $po)
            <form method="POST" action="{{ route('admin.purchases.place', $po) }}" class="d-inline" data-confirm="Place this order with the supplier? Lines and prices can no longer be changed.">
                @csrf
                <button type="submit" class="btn btn-sm btn-primary">Place order</button>
            </form>
        @endcan
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="bc-card h-100">
                <div class="card-header-bc d-flex justify-content-between align-items-center">
                    <span>Summary</span>
                    <span>
                        @include('admin._pill', ['text' => ucwords(str_replace('_', ' ', $po->status)), 'variant' => $statusVariant[$po->status] ?? 'secondary'])
                        @include('admin._pill', ['text' => ucfirst($po->payment_status), 'variant' => $payVariant[$po->payment_status] ?? 'secondary'])
                    </span>
                </div>
                <dl class="row p-3 mb-0 small">
                    <dt class="col-sm-4">Supplier</dt>
                    <dd class="col-sm-8">
                        @can('view', $po->supplier)
                            <a href="{{ route('admin.suppliers.show', $po->supplier) }}" class="text-decoration-none">{{ $po->supplier->name }}</a>
                        @else
                            {{ $po->supplier->name }}
                        @endcan
                    </dd>
                    <dt class="col-sm-4">Customer order</dt><dd class="col-sm-8">{{ $po->order?->order_number ?? 'Not linked' }}</dd>
                    <dt class="col-sm-4">Order date</dt><dd class="col-sm-8">{{ $po->order_date->format('d M Y') }}</dd>
                    <dt class="col-sm-4">Expected</dt><dd class="col-sm-8">{{ $po->expected_date?->format('d M Y') ?? '—' }}</dd>
                    <dt class="col-sm-4">Supplier's date</dt>
                    <dd class="col-sm-8">{{ $po->promised_date?->format('d M Y') ?? 'Not confirmed' }}
                        @if ($po->promised_date && $po->expected_date && $po->promised_date->gt($po->expected_date))
                            <span class="badge text-bg-warning">After expected date</span>
                        @endif
                    </dd>
                    <dt class="col-sm-4">Created by</dt><dd class="col-sm-8">{{ $po->creator?->name ?? '—' }}</dd>
                    <dt class="col-sm-4">Notes</dt><dd class="col-sm-8" style="white-space: pre-line;">{{ $po->notes ?? '—' }}</dd>
                    @if ($po->isCancelled())
                        <dt class="col-sm-4">Cancelled</dt>
                        <dd class="col-sm-8">{{ $po->cancelled_at?->format('d M Y H:i') }} — {{ $po->cancel_reason }}</dd>
                    @endif
                </dl>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="bc-card h-100">
                <div class="card-header-bc">Money</div>
                <dl class="row p-3 mb-0">
                    <dt class="col-6">Total</dt><dd class="col-6 text-end">@money($po->total)</dd>
                    <dt class="col-6">Paid</dt><dd class="col-6 text-end">@money($po->amount_paid)</dd>
                    <dt class="col-6">Balance owed</dt><dd class="col-6 text-end fw-semibold">@money($po->balance())</dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="bc-card mb-3">
        <div class="card-header-bc">Items</div>
        <div class="table-responsive">
            <table class="table table-bc mb-0">
                <thead>
                    <tr><th>Description</th><th>Unit</th><th class="text-end">Ordered</th><th class="text-end">Received</th><th class="text-end">Outstanding</th><th class="text-end">Unit cost</th><th class="text-end">Line total</th></tr>
                </thead>
                <tbody>
                    @foreach ($po->items as $item)
                        <tr>
                            <td>{{ $item->description }}</td>
                            <td>{{ $item->unit }}</td>
                            <td class="text-end">{{ number_format($item->quantity) }}</td>
                            <td class="text-end">{{ number_format($item->received_quantity) }}</td>
                            <td class="text-end">{{ number_format($item->outstanding()) }}</td>
                            <td class="text-end">@money($item->unit_cost)</td>
                            <td class="text-end">@money($item->line_total)</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><th colspan="6" class="text-end">Total</th><th class="text-end">@money($po->total)</th></tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="row g-3 mb-3">
        @can('receive', $po)
            <div class="col-lg-6">
                <div class="bc-card h-100">
                    <div class="card-header-bc">Record goods received</div>
                    <form method="POST" action="{{ route('admin.purchases.receive', $po) }}" class="p-3">
                        @csrf
                        @error('quantities')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                        @foreach ($po->items as $item)
                            @if ($item->outstanding() > 0)
                                <div class="mb-2">
                                    <label for="recv-{{ $item->id }}" class="form-label small mb-1">{{ $item->description }} <span class="text-muted">(outstanding {{ number_format($item->outstanding()) }} {{ $item->unit }})</span></label>
                                    <input type="text" inputmode="numeric" id="recv-{{ $item->id }}" name="quantities[{{ $item->id }}]" value="{{ old('quantities.'.$item->id) }}" maxlength="12" class="form-control form-control-sm @error('quantities.'.$item->id) is-invalid @enderror" placeholder="0">
                                    @error('quantities.'.$item->id)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </div>
                            @endif
                        @endforeach
                        <x-field name="received_on" label="Date received" type="date" :value="today()->toDateString()" :required="true" />
                        <button type="submit" class="btn btn-primary btn-sm">Record receipt</button>
                    </form>
                </div>
            </div>
        @endcan

        @can('pay', $po)
            <div class="col-lg-6">
                <div class="bc-card h-100">
                    <div class="card-header-bc">Record supplier payment</div>
                    <form method="POST" action="{{ route('admin.purchases.pay', $po) }}" class="p-3">
                        @csrf
                        <x-field name="amount" label="Amount (BDT)" :required="true" inputmode="decimal" maxlength="20" :help="'Outstanding: '.\App\Support\Money::format($po->balance())" />
                        <div class="mb-3">
                            <label for="f-method" class="form-label required">Method</label>
                            <select id="f-method" name="method" class="form-select @error('method') is-invalid @enderror" required>
                                @foreach ($methods as $key => $label)
                                    <option value="{{ $key }}" @selected(old('method', 'bank') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('method')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                        <x-field name="reference_number" label="Reference number" maxlength="80" help="Required for every method except cash." />
                        <x-field name="payment_date" label="Payment date" type="date" :value="today()->toDateString()" :required="true" />
                        <x-field name="notes" label="Notes" type="textarea" rows="2" maxlength="1000" />
                        <button type="submit" class="btn btn-primary btn-sm">Record payment</button>
                    </form>
                </div>
            </div>
        @endcan
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="bc-card h-100">
                <div class="card-header-bc">Goods received</div>
                <div class="table-responsive">
                    <table class="table table-bc mb-0">
                        <thead><tr><th>Date</th><th>Item</th><th class="text-end">Quantity</th><th>By</th></tr></thead>
                        <tbody>
                            @forelse ($po->receipts as $receipt)
                                <tr>
                                    <td class="text-nowrap">{{ $receipt->received_on->format('d M Y') }}</td>
                                    <td>{{ $receipt->item?->description }}</td>
                                    <td class="text-end">{{ number_format($receipt->quantity) }}</td>
                                    <td>{{ $receipt->receiver?->name ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted py-3">Nothing received yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="bc-card h-100">
                <div class="card-header-bc">Payments made</div>
                <div class="table-responsive">
                    <table class="table table-bc mb-0">
                        <thead><tr><th>Date</th><th>Method</th><th>Reference</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                            @forelse ($po->payments as $payment)
                                <tr>
                                    <td class="text-nowrap">{{ $payment->payment_date->format('d M Y') }}</td>
                                    <td>{{ $payment->methodLabel() }}</td>
                                    <td>{{ $payment->reference_number ?? '—' }}</td>
                                    <td class="text-end">@money($payment->amount)</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted py-3">No payments yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @can('cancel', $po)
        @if (! $po->receipts->count() && ! $po->payments->count())
            <div class="bc-card border-danger">
                <div class="card-header-bc text-danger">Cancel this purchase order</div>
                <form method="POST" action="{{ route('admin.purchases.cancel', $po) }}" class="p-3" data-confirm="Cancel this purchase order? This cannot be undone.">
                    @csrf
                    <x-field name="reason" label="Reason" :required="true" maxlength="255" />
                    <button type="submit" class="btn btn-outline-danger btn-sm">Cancel purchase order</button>
                </form>
            </div>
        @endif
    @endcan
@endsection
