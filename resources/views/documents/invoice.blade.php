@extends('documents.layout')

@section('title', 'Invoice '.$invoice->invoice_number)
@section('doc_title', 'Invoice')
@section('doc_subtitle')
    <div class="muted">{{ $invoice->invoice_number }}</div>
    @if($invoice->isDraft())<span class="stamp">DRAFT</span>@endif
    @if($invoice->isCancelled())<span class="stamp">CANCELLED</span>@endif
    @if($invoice->isIssued() && $invoice->payment_status === \App\Models\Invoice::PAYMENT_PAID)<span class="stamp ok">PAID</span>@endif
@endsection

@section('content')
<table>
    <tr>
        <td style="width:55%">
            <h2>Bill to</h2>
            <strong>{{ $invoice->customer?->name }}</strong><br>
            {!! nl2br(e($invoice->billing_address)) !!}
        </td>
        <td>
            <h2>Invoice details</h2>
            <table class="meta">
                <tr><td>Invoice number</td><td><strong>{{ $invoice->invoice_number }}</strong></td></tr>
                <tr><td>Order number</td><td>{{ $invoice->order?->order_number }}</td></tr>
                <tr><td>Issue date</td><td>{{ $invoice->issue_date?->format('d M Y') ?? '-' }}</td></tr>
                <tr><td>Due date</td><td>{{ $invoice->due_date?->format('d M Y') ?? '-' }}</td></tr>
                <tr><td>Payment status</td><td>{{ ucfirst($invoice->payment_status) }}@if($invoice->isOverdue()) (overdue)@endif</td></tr>
            </table>
        </td>
    </tr>
</table>

<h2>Items</h2>
<table class="grid">
    <thead><tr><th>#</th><th>Description</th><th>SKU</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Amount</th></tr></thead>
    <tbody>
    @foreach($items as $i => $item)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>{{ $item->description }}</td>
            <td>{{ $item->sku }}</td>
            <td class="num">{{ number_format($item->quantity) }}</td>
            <td class="num">{{ $money($item->unit_price) }}</td>
            <td class="num">{{ $money($item->line_total) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td>Subtotal</td><td class="num">{{ $money($invoice->subtotal) }}</td></tr>
    @if($invoice->discount_type !== \App\Models\Invoice::DISCOUNT_NONE)
        <tr>
            <td>Discount @if($invoice->discount_type === \App\Models\Invoice::DISCOUNT_PERCENT)({{ rtrim(rtrim($invoice->discount_value, '0'), '.') }}%)@endif</td>
            <td class="num">- {{ $money($invoice->discount_amount) }}</td>
        </tr>
    @endif
    <tr class="final"><td>Total</td><td class="num">{{ $money($invoice->total) }}</td></tr>
    <tr><td>Paid</td><td class="num">{{ $money($invoice->amount_paid) }}</td></tr>
    <tr><td><strong>Balance due</strong></td><td class="num"><strong>{{ $money($balance) }}</strong></td></tr>
</table>

<p><strong>Amount in words:</strong> {{ $amountInWords }}</p>

@if($payments->isNotEmpty())
    <h2>Payments received</h2>
    <table class="grid">
        <thead><tr><th>Date</th><th>Method</th><th>Reference</th><th class="num">Amount</th></tr></thead>
        <tbody>
        @foreach($payments as $payment)
            <tr>
                <td>{{ $payment->payment_date?->format('d M Y') }}</td>
                <td>{{ ucfirst($payment->method) }}</td>
                <td>{{ $payment->reference_number ?? '-' }}</td>
                <td class="num">{{ $money($payment->amount) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

@if($invoice->notes)
    <h2>Notes</h2>
    <p>{!! nl2br(e($invoice->notes)) !!}</p>
@endif

@if($invoice->isCancelled())
    <p><strong>Cancelled</strong>@if($invoice->cancel_reason): {{ $invoice->cancel_reason }}@endif</p>
@endif

<table class="sign">
    <tr>
        <td><div class="line">Prepared by: {{ $invoice->preparer?->name }}</div></td>
        <td><div class="line">Checked by: {{ $invoice->checker?->name }}</div></td>
        <td><div class="line">Authorized signature: {{ $invoice->authorizer?->name }}</div></td>
    </tr>
</table>
@endsection
