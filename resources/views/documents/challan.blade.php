@extends('documents.layout')

@section('title', 'Challan '.$delivery->challan_number)
@section('doc_title', 'Delivery Challan')
@section('doc_subtitle')
    <div class="muted">{{ $delivery->challan_number }}</div>
@endsection

@section('content')
<h2>Delivery</h2>
<table class="meta">
    <tr><td>Challan number</td><td><strong>{{ $delivery->challan_number }}</strong></td></tr>
    <tr><td>Order number</td><td>{{ $order->order_number }}</td></tr>
    <tr><td>Status</td><td>{{ $delivery->statusLabel() }}</td></tr>
    <tr><td>Dispatch date</td><td>{{ $delivery->dispatch_date?->format('d M Y') ?? '-' }}</td></tr>
    <tr><td>Expected delivery</td><td>{{ $delivery->expected_delivery_date?->format('d M Y') ?? '-' }}</td></tr>
    <tr><td>Courier</td><td>{{ $delivery->courier }}</td></tr>
    <tr><td>Tracking code</td><td>{{ $delivery->tracking_code ?? '-' }}</td></tr>
    <tr><td>Deliver to</td><td>{{ $order->customer_name }}<br>{!! nl2br(e($delivery->delivery_address)) !!}</td></tr>
    <tr><td>Contact number</td><td>{{ $delivery->contact_number }}</td></tr>
</table>

<h2>Goods</h2>
<table class="grid">
    <thead><tr><th>#</th><th>Item</th><th>SKU</th><th class="num">Quantity</th></tr></thead>
    <tbody>
    @foreach($lines as $i => $line)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>{{ $line->orderItem?->product_name }}</td>
            <td>{{ $line->orderItem?->sku }}</td>
            <td class="num">{{ number_format($line->quantity) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<table class="totals">
    <tr class="final"><td>Total quantity</td><td class="num">{{ number_format($delivery->delivery_quantity) }}</td></tr>
</table>

@if($delivery->remarks)
    <h2>Remarks</h2>
    <p>{!! nl2br(e($delivery->remarks)) !!}</p>
@endif

<table class="sign">
    <tr>
        <td><div class="line">Dispatched by</div></td>
        <td><div class="line">Driver / courier</div></td>
        <td><div class="line">Received by (name, signature, date)</div></td>
    </tr>
</table>
@endsection
