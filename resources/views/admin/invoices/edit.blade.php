@extends('layouts.admin')

@section('title', 'Edit '.$invoice->invoice_number)
@section('heading', 'Edit draft '.$invoice->invoice_number)

@section('content')
    <div class="mb-3 d-flex flex-wrap align-items-center gap-2">
        <a href="{{ route('admin.invoices.show', $invoice) }}" class="btn btn-sm btn-outline-secondary">Back to invoice</a>
        <x-status-badge :status="$invoice->status" type="invoice" />
    </div>

    @error('invoice')<div class="alert alert-danger">{{ $message }}</div>@enderror

    <div class="bc-card mb-3">
        <div class="card-header-bc">Lines</div>
        <div class="table-responsive">
            <table class="table table-bc mb-0">
                <thead>
                    <tr><th>Description</th><th>SKU</th><th class="text-end">Qty</th><th class="text-end">Unit price</th><th class="text-end">Line total</th></tr>
                </thead>
                <tbody>
                    @foreach ($invoice->items as $line)
                        <tr>
                            <td>{{ $line->description }}</td>
                            <td>{{ $line->sku }}</td>
                            <td class="text-end">{{ number_format($line->quantity) }}</td>
                            <td class="text-end text-nowrap">@money($line->unit_price)</td>
                            <td class="text-end text-nowrap">@money($line->line_total)</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><th colspan="4" class="text-end">Subtotal</th><th class="text-end text-nowrap">@money($invoice->subtotal)</th></tr>
                    <tr><th colspan="4" class="text-end">Discount</th><th class="text-end text-nowrap">@money($invoice->discount_amount)</th></tr>
                    <tr><th colspan="4" class="text-end">Total</th><th class="text-end text-nowrap">@money($invoice->total)</th></tr>
                </tfoot>
            </table>
        </div>
        <div class="p-3 border-top small text-muted">Lines are fixed to delivered goods. To change them, cancel this draft and create a new invoice from the order.</div>
    </div>

    <form method="POST" action="{{ route('admin.invoices.update', $invoice) }}">
        @csrf
        @method('PUT')

        <div class="bc-card mb-3">
            <div class="card-header-bc">Invoice details</div>
            <div class="p-3">
                @include('admin.invoices._fields', ['invoice' => $invoice, 'dueDefault' => null, 'staff' => $staff])
            </div>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">Save draft</button>
            <a href="{{ route('admin.invoices.show', $invoice) }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
