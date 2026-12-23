@extends('layouts.admin')

@section('title', 'Invoice '.$invoice->invoice_number)
@section('heading', 'Invoice '.$invoice->invoice_number)

@section('content')
    @php
        $overdue = $invoice->isOverdue();
        $stamp = fn ($date) => $date ? $date->timezone('Asia/Dhaka')->format('d M Y, h:i A') : null;
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="{{ route('admin.invoices.index') }}" class="btn btn-sm btn-outline-secondary">Back to invoices</a>
            <x-status-badge :status="$invoice->status" type="invoice" />
            @if ($invoice->isIssued())
                <x-status-badge :status="$overdue ? 'overdue' : $invoice->payment_status" type="payment" />
            @endif
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.invoices.print', $invoice) }}" class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener">Print view</a>
            <a href="{{ route('admin.invoices.pdf', $invoice) }}" class="btn btn-sm btn-outline-primary">PDF</a>
            @can('update', $invoice)
                <a href="{{ route('admin.invoices.edit', $invoice) }}" class="btn btn-sm btn-outline-secondary">Edit draft</a>
            @endcan
            @can('email', $invoice)
                <form method="POST" action="{{ route('admin.invoices.email', $invoice) }}" class="d-inline" data-confirm="Email this invoice as a PDF to {{ $invoice->customer?->email ?? 'the customer' }}?">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-primary">Email invoice</button>
                </form>
            @endcan
            @can('issue', $invoice)
                <form method="POST" action="{{ route('admin.invoices.issue', $invoice) }}" class="d-inline" data-confirm="Issue this invoice? Lines and amounts are frozen after issuing.">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-primary">Issue invoice</button>
                </form>
            @endcan
        </div>
    </div>

    @error('invoice')<div class="alert alert-danger">{{ $message }}</div>@enderror

    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="bc-card h-100">
                <div class="card-header-bc">Details</div>
                <dl class="row mb-0 p-3">
                    <dt class="col-sm-4">Customer</dt>
                    <dd class="col-sm-8">
                        {{ $invoice->customer?->name }}
                        @if ($invoice->customer?->email)<span class="text-muted">({{ $invoice->customer->email }})</span>@endif
                    </dd>
                    <dt class="col-sm-4">Order</dt>
                    <dd class="col-sm-8">
                        @if ($invoice->order)
                            @can('viewAny', \App\Models\Order::class)
                                <a href="{{ route('admin.orders.show', $invoice->order) }}" class="text-decoration-none">{{ $invoice->order->order_number }}</a>
                            @else
                                {{ $invoice->order->order_number }}
                            @endcan
                        @endif
                    </dd>
                    <dt class="col-sm-4">Billing address</dt>
                    <dd class="col-sm-8" style="white-space: pre-line;">{{ $invoice->billing_address }}</dd>
                    <dt class="col-sm-4">Issue date</dt>
                    <dd class="col-sm-8">{{ $invoice->issue_date?->format('d M Y') ?? 'Not issued yet' }}</dd>
                    <dt class="col-sm-4">Due date</dt>
                    <dd class="col-sm-8">
                        {{ $invoice->due_date?->format('d M Y') ?? 'Not set' }}
                        @if ($overdue)<span class="text-danger small ms-1">Overdue</span>@endif
                    </dd>
                    <dt class="col-sm-4">Prepared by</dt>
                    <dd class="col-sm-8">{{ $invoice->preparer?->name ?? 'Not set' }}</dd>
                    <dt class="col-sm-4">Checked by</dt>
                    <dd class="col-sm-8">{{ $invoice->checker?->name ?? 'Not set' }}</dd>
                    <dt class="col-sm-4">Authorized by</dt>
                    <dd class="col-sm-8">{{ $invoice->authorizer?->name ?? 'Not set' }}</dd>
                    <dt class="col-sm-4">Notes</dt>
                    <dd class="col-sm-8" style="white-space: pre-line;">{{ $invoice->notes ?: 'None' }}</dd>
                    @if ($invoice->isCancelled())
                        <dt class="col-sm-4">Cancelled</dt>
                        <dd class="col-sm-8 mb-0">
                            {{ $stamp($invoice->cancelled_at) }}
                            @if ($invoice->cancel_reason)<div class="text-muted">Reason: {{ $invoice->cancel_reason }}</div>@endif
                        </dd>
                    @else
                        <dt class="col-sm-4">Issued at</dt>
                        <dd class="col-sm-8 mb-0">{{ $stamp($invoice->issued_at) ?? 'Not issued yet' }}</dd>
                    @endif
                </dl>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="bc-card h-100">
                <div class="card-header-bc">Amounts</div>
                <dl class="row mb-0 p-3">
                    <dt class="col-6">Subtotal</dt>
                    <dd class="col-6 text-end">@money($invoice->subtotal)</dd>
                    <dt class="col-6">
                        Discount
                        @if ($invoice->discount_type === 'percent')<span class="text-muted small">({{ $invoice->discount_value }}%)</span>@endif
                    </dt>
                    <dd class="col-6 text-end">@money($invoice->discount_amount)</dd>
                    <dt class="col-6">Total</dt>
                    <dd class="col-6 text-end fw-bold">@money($invoice->total)</dd>
                    <dt class="col-6">Paid</dt>
                    <dd class="col-6 text-end">@money($invoice->amount_paid)</dd>
                    <dt class="col-6">Balance</dt>
                    <dd class="col-6 text-end fw-bold {{ $overdue ? 'text-danger' : '' }}">@money($invoice->balance())</dd>
                    @isset($amountInWords)
                        <dt class="col-12 mt-2">In words</dt>
                        <dd class="col-12 mb-0">{{ $amountInWords }}</dd>
                    @endisset
                </dl>
            </div>
        </div>
    </div>

    <div class="bc-card mb-3">
        <div class="card-header-bc">Lines</div>
        <div class="table-responsive">
            <table class="table table-bc mb-0">
                <thead>
                    <tr><th>Description</th><th>SKU</th><th class="text-end">Qty</th><th class="text-end">Unit price</th><th class="text-end">Line total</th></tr>
                </thead>
                <tbody>
                    @forelse ($invoice->items as $line)
                        <tr>
                            <td>{{ $line->description }}</td>
                            <td>{{ $line->sku }}</td>
                            <td class="text-end">{{ number_format($line->quantity) }}</td>
                            <td class="text-end text-nowrap">@money($line->unit_price)</td>
                            <td class="text-end text-nowrap">@money($line->line_total)</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-3">No lines.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="bc-card h-100">
                <div class="card-header-bc">Payments</div>
                <div class="table-responsive">
                    <table class="table table-bc mb-0">
                        <thead>
                            <tr><th>Date</th><th>Method</th><th>Reference</th><th class="text-end">Amount</th><th>Recorded by</th><th></th></tr>
                        </thead>
                        <tbody>
                            @forelse ($invoice->payments as $payment)
                                <tr>
                                    <td class="text-nowrap">{{ $payment->payment_date?->format('d M Y') }}</td>
                                    <td>{{ $payment->methodLabel() }}</td>
                                    <td>{{ $payment->reference_number ?: '-' }}</td>
                                    <td class="text-end text-nowrap">@money($payment->amount)</td>
 
                                    <td>{{ $payment->recorder?->name ?? '-' }}</td>
                                    <td class="text-end">
                                        @if ($payment->isReversal())
                                            <span class="badge text-bg-secondary">Reversal</span>
                                        @elseif ($payment->reversal)
                                            <span class="badge text-bg-secondary">Reversed</span>
                                        @else
                                            @can('recordPayment', $invoice)
                                                <form method="POST" action="{{ route('admin.payments.reverse', [$invoice, $payment]) }}" class="d-flex gap-1" data-confirm="Reverse this payment? A negative entry is added; the original cannot be deleted.">
                                                    @csrf
                                                    <input type="text" name="reason" required maxlength="500" class="form-control form-control-sm" placeholder="Reason" aria-label="Reason for reversal">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm">Reverse</button>
                                                </form>
                                            @endcan
                                        @endif
                                    </td>
                                </tr>
                                @if ($payment->notes)
                                    <tr><td colspan="6" class="small text-muted border-top-0 pt-0">Note: {{ $payment->notes }}</td></tr>
                                @endif
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-3">No payments recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            @can('recordPayment', $invoice)
                <div class="bc-card mb-3">
                    <div class="card-header-bc">Record a payment</div>
                    <div class="p-3">
                        @if ($canPay)
                            <form method="POST" action="{{ route('admin.payments.store', $invoice) }}" data-confirm="Record this payment? Payments cannot be edited or deleted afterwards.">
                                @csrf
                                <x-field name="amount" label="Amount (BDT)" :required="true" inputmode="decimal" maxlength="20" placeholder="0.00" id="pay-amount"
                                    :help="'Outstanding balance: '.\App\Support\Money::format($invoice->balance()).'. Payments above the balance are rejected.'" />
                                <div class="mb-3">
                                    <label for="pay-method" class="form-label required">Method</label>
                                    <select id="pay-method" name="method" required class="form-select @error('method') is-invalid @enderror">
                                        <option value="">Choose method</option>
                                        @foreach ($methods as $method)
                                            <option value="{{ $method }}" @selected(old('method') === $method)>{{ \App\Models\Payment::METHOD_LABELS[$method] ?? ucfirst($method) }}</option>
                                        @endforeach
                                    </select>
                                    @error('method')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </div>
                                <x-field name="reference_number" label="Reference number" maxlength="100" id="pay-reference" help="Required for every method except cash." />
                                <x-field name="payment_date" label="Payment date" type="date" :required="true" :value="now('Asia/Dhaka')->format('Y-m-d')" :max="now('Asia/Dhaka')->format('Y-m-d')" id="pay-date" />
                                <x-field name="notes" label="Notes" type="textarea" rows="2" maxlength="500" id="pay-notes" />
                                <button type="submit" class="btn btn-primary">Record payment</button>
                            </form>
                        @else
                            <p class="text-muted mb-0">This invoice has no outstanding balance.</p>
                        @endif
                    </div>
                </div>
            @endcan

            @can('cancel', $invoice)
                <div class="bc-card">
                    <div class="card-header-bc">Cancel invoice</div>
                    <div class="p-3">
                        @if (\App\Support\Money::isPositive($invoice->amount_paid))
                            <p class="text-muted mb-0">This invoice has payments and cannot be cancelled. Reverse each payment first; every reversal is a new negative entry.</p>
                        @else
                            <form method="POST" action="{{ route('admin.invoices.cancel', $invoice) }}" data-confirm="Cancel invoice {{ $invoice->invoice_number }}? This cannot be undone.">
                                @csrf
                                <x-field name="reason" label="Reason" type="textarea" :required="true" rows="2" maxlength="500" id="cancel-reason" help="The delivered goods become available for invoicing again." />
                                <button type="submit" class="btn btn-outline-danger">Cancel invoice</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endcan
        </div>
    </div>
@endsection
