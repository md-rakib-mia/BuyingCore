@extends('layouts.admin')

@php $qVariant = ['draft' => 'secondary', 'sent' => 'primary', 'accepted' => 'success', 'rejected' => 'danger']; @endphp

@section('title', $quotation->quotation_number)
@section('heading', 'Quotation '.$quotation->quotation_number)

@section('content')
    <div class="mb-3 d-flex flex-wrap gap-2">
        <a href="{{ route('admin.enquiries.show', $quotation->enquiry) }}" class="btn btn-sm btn-outline-secondary">Back to {{ $quotation->enquiry->enquiry_number }}</a>
        @can('update', $quotation)
            <a href="{{ route('admin.quotations.edit', $quotation) }}" class="btn btn-sm btn-outline-primary">Edit draft</a>
        @endcan
        @can('send', $quotation)
            <form method="POST" action="{{ route('admin.quotations.send', $quotation) }}" class="d-inline" data-confirm="Send this quotation to the buyer? Its lines can no longer be changed.">
                @csrf
                <button type="submit" class="btn btn-sm btn-primary">Send to buyer</button>
            </form>
        @endcan
    </div>

    @error('quotation')<div class="alert alert-danger">{{ $message }}</div>@enderror

    <div class="bc-card mb-3">
        <div class="card-header-bc d-flex justify-content-between align-items-center">
            <span>Summary</span>
            @include('admin._pill', ['text' => $quotation->statusLabel(), 'variant' => $quotation->isExpired() ? 'warning' : ($qVariant[$quotation->status] ?? 'secondary')])
        </div>
        <dl class="row p-3 mb-0 small">
            <dt class="col-sm-3">Buyer</dt><dd class="col-sm-9">{{ $quotation->customer->name }}</dd>
            <dt class="col-sm-3">Enquiry</dt><dd class="col-sm-9">{{ $quotation->enquiry->enquiry_number }} · {{ $quotation->enquiry->title }}</dd>
            <dt class="col-sm-3">Valid until</dt><dd class="col-sm-9">{{ $quotation->valid_until->format('d M Y') }}</dd>
            <dt class="col-sm-3">Sent</dt><dd class="col-sm-9">{{ $quotation->sent_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') ?? 'Not sent yet' }}</dd>
            @if ($quotation->decided_at)
                <dt class="col-sm-3">Answer</dt>
                <dd class="col-sm-9">{{ ucfirst($quotation->status) }} on {{ $quotation->decided_at->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}
                    ({{ $quotation->decision_source === 'staff' ? 'recorded by staff' : 'answered by the buyer in the portal' }}){{ $quotation->decision_note ? ': '.$quotation->decision_note : '' }}</dd>
            @endif
            <dt class="col-sm-3">Created by</dt><dd class="col-sm-9">{{ $quotation->creator?->name ?? '—' }}</dd>
            <dt class="col-sm-3">Notes</dt><dd class="col-sm-9" style="white-space: pre-line;">{{ $quotation->notes ?? '—' }}</dd>
            @if ($quotation->order)
                <dt class="col-sm-3">Order</dt>
                <dd class="col-sm-9">@can('view', $quotation->order)<a href="{{ route('admin.orders.show', $quotation->order) }}" class="text-decoration-none">{{ $quotation->order->order_number }}</a>@else{{ $quotation->order->order_number }}@endcan</dd>
            @endif
        </dl>
    </div>

    <div class="bc-card mb-3">
        <div class="card-header-bc">Lines</div>
        <div class="table-responsive">
            <table class="table table-bc mb-0">
                <thead><tr><th>Style</th><th class="text-end">Quantity</th><th class="text-end">Price / pc</th><th class="text-end">Line total</th></tr></thead>
                <tbody>
                    @foreach ($quotation->items as $item)
                        <tr>
                            <td>{{ $item->description }}</td>
                            <td class="text-end">{{ number_format($item->quantity) }}</td>
                            <td class="text-end">@money($item->unit_price)</td>
                            <td class="text-end">@money($item->line_total)</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th colspan="3" class="text-end">Total</th><th class="text-end">@money($quotation->total)</th></tr></tfoot>
            </table>
        </div>
    </div>

    @can('decideOnBehalf', $quotation)
        <div class="bc-card mb-3">
            <div class="card-header-bc">Record the buyer's answer</div>
            <form method="POST" action="{{ route('admin.quotations.decide', $quotation) }}" class="p-3 row g-2 align-items-end" data-confirm="Record this answer? It cannot be undone.">
                @csrf
                <div class="col-md-3">
                    <label for="decision" class="form-label small mb-1">Answer</label>
                    <select id="decision" name="decision" class="form-select" required>
                        <option value="accepted">Accepted</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="note" class="form-label small mb-1">Note (how and when they told you)</label>
                    <input type="text" id="note" name="note" maxlength="255" class="form-control" value="{{ old('note') }}">
                </div>
                <div class="col-md-3"><button type="submit" class="btn btn-outline-primary w-100">Record answer</button></div>
            </form>
        </div>
    @endcan

    @can('convert', $quotation)
        <div class="bc-card mb-3">
            <div class="card-header-bc">Convert to an order</div>
            <form method="POST" action="{{ route('admin.quotations.convert', $quotation) }}" class="p-3" data-confirm="Create the order from this quotation?">
                @csrf
                <p class="small text-muted">Creates one order for the buyer with these lines at the quoted prices. The minimum order quantity applies; if a quoted quantity is below it, write a reason below to convert it anyway (the reason is recorded in the audit log). If it fails, nothing is created.</p>
                <div class="row g-3">
                    <div class="col-md-6"><x-field name="customer_name" label="Name on the order" :value="$quotation->customer->name" maxlength="120" /></div>
                    <div class="col-md-6"><x-field name="contact_number" label="Contact number" :required="true" maxlength="20" /></div>
                    <div class="col-12"><x-field name="delivery_address" label="Delivery address" type="textarea" rows="2" :required="true" maxlength="500" /></div>
                    <div class="col-md-6"><x-field name="requested_date" label="Requested delivery date" type="date" :value="$quotation->enquiry->target_date?->toDateString()" /></div>
                    <div class="col-md-6"><x-field name="notes" label="Order notes" maxlength="1000" /></div>
                    <div class="col-12"><x-field name="below_moq_reason" label="Reason to go below the minimum order quantity (only if needed)" maxlength="255" /></div>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Create order</button>
            </form>
        </div>
    @endcan
@endsection
