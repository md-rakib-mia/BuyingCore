@extends('layouts.app')

@section('title', 'My Invoices')

@section('content')
    <div class="mb-3">
        <h1 class="h3 mb-0">My invoices</h1>
        <p class="text-muted mb-0">Issued and cancelled invoices for your orders.</p>
    </div>

    @if ($attempt)
        @php
            $msg = match ($attempt->status) {
                'paid' => ['success', 'Payment received for invoice '.$attempt->invoice?->invoice_number.'. Thank you.'],
                'review' => ['warning', 'We received your payment details for invoice '.$attempt->invoice?->invoice_number.' and are checking it. We will confirm shortly; you do not need to pay again.'],
                'initiated' => ['info', 'We are waiting for the payment gateway to confirm your payment for invoice '.$attempt->invoice?->invoice_number.'. Refresh in a minute.'],
                'cancelled' => ['secondary', 'You cancelled the payment. Nothing was charged.'],
                default => ['danger', 'The payment was not completed. Nothing was recorded on your invoice.'],
            };
        @endphp
        <div class="alert alert-{{ $msg[0] }}" role="{{ in_array($msg[0], ['danger', 'warning'], true) ? 'alert' : 'status' }}">{{ $msg[1] }}</div>
    @endif

    <div class="bc-card">
        @if ($invoices->isEmpty())
            <div class="p-4 text-center text-muted">No invoices have been issued to you yet.</div>
        @else
            <div class="table-responsive">
                <table class="table table-bc table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Invoice</th>
                            <th>Order</th>
                            <th>Issued</th>
                            <th>Due</th>
                            <th class="text-end">Total</th>
                            <th class="text-end">Paid</th>
                            <th class="text-end">Balance</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($invoices as $invoice)
                            <tr>
                                <td class="fw-semibold">{{ $invoice->invoice_number }}</td>
                                <td>
                                    @if ($invoice->order)
                                        <a href="{{ route('customer.orders.show', ['orderNumber' => $invoice->order->order_number]) }}">{{ $invoice->order->order_number }}</a>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </div></td>
                                <td class="text-nowrap">{{ $invoice->issue_date?->format('d M Y') ?? '-' }}</td>
                                <td class="text-nowrap">{{ $invoice->due_date?->format('d M Y') ?? '-' }}</td>
                                <td class="text-end text-nowrap">@money($invoice->total)</td>
                                <td class="text-end text-nowrap">@money($invoice->amount_paid)</td>
                                <td class="text-end text-nowrap">@money($invoice->balance())</td>
                                <td>
                                    @if ($invoice->isCancelled())
                                        <x-status-badge status="cancelled" type="invoice" />
                                    @else
                                        <x-status-badge :status="$invoice->isOverdue() ? 'overdue' : $invoice->payment_status" type="payment" />
                                    @endif
                                </td>
                                <td class="text-end text-nowrap"><div class="d-inline-flex gap-2 align-items-center">
                                    <a href="{{ route('customer.invoices.show', ['invoiceNumber' => $invoice->invoice_number]) }}" class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener" aria-label="View invoice {{ $invoice->invoice_number }}">View</a>
                                    <a href="{{ route('customer.invoices.pdf', ['invoiceNumber' => $invoice->invoice_number]) }}" class="btn btn-outline-primary btn-sm" aria-label="Download PDF of invoice {{ $invoice->invoice_number }}">PDF</a>
                                    @if ($online->canOffer($invoice))
                                        <form method="POST" action="{{ route('customer.invoices.pay', ['invoiceNumber' => $invoice->invoice_number]) }}" class="d-inline" data-confirm="Pay @money($invoice->balance()) online now?">
                                            @csrf
                                            <button type="submit" class="btn btn-success btn-sm" aria-label="Pay invoice {{ $invoice->invoice_number }} online">Pay online</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if ($invoices->hasPages())
        <div class="mt-3">{{ $invoices->links() }}</div>
    @endif
@endsection
