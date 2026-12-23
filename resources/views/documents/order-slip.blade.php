@extends('documents.layout')

@section('title', 'Order '.$order->order_number)
@section('doc_title', 'Order Confirmation Slip')
@section('doc_subtitle')
    <div class="muted" style="margin-top: 4px;">
        Order Ref: <strong style="color:#0f172a;">{{ $order->order_number }}</strong>
        &nbsp;&middot;&nbsp;
        Placed: {{ $order->placed_at?->timezone('Asia/Dhaka')->format('d M Y') }}
    </div>
@endsection

@section('content')
@php
    $statusBadgeClass = match ($order->status) {
        \App\Models\Order::STATUS_DELIVERED => 'status-pill-success',
        \App\Models\Order::STATUS_CANCELLED => 'status-pill-danger',
        default => 'status-pill-info',
    };
@endphp

<style>
    * { box-sizing: border-box; }

    /* Header polish */
    table.head {
        border-bottom: 2px solid #0f172a;
        margin-bottom: 18px;
    }
    table.head td {
        padding-bottom: 12px;
    }
    table.head h1 {
        font-size: 21px;
        color: #0f172a;
        letter-spacing: -0.01em;
    }

    /* Two-column buyer & order metadata box (DomPDF + Browser safe) */
    .slip-summary-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 18px;
    }
    .slip-summary-table td.panel {
        width: 50%;
        vertical-align: top;
        padding: 12px 14px;
        border: 1px solid #dbe2ea;
        background: #f8fafc;
    }
    .panel-title {
        font-size: 10px;
        text-transform: uppercase;
        letter-spacing: 0.07em;
        color: #475569;
        font-weight: 700;
        margin: 0 0 8px 0;
        padding-bottom: 5px;
        border-bottom: 1px solid #e2e8f0;
    }
    .kv-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 11.5px;
    }
    .kv-table td {
        padding: 3px 0;
        vertical-align: top;
        border: none;
    }
    .kv-table td.k {
        width: 40%;
        color: #64748b;
    }
    .kv-table td.v {
        font-weight: 600;
        color: #0f172a;
    }
    .kv-table td.v-normal {
        font-weight: 400;
        color: #1e293b;
        line-height: 1.45;
    }

    /* Status pills */
    .status-pill {
        display: inline-block;
        padding: 2px 9px;
        border-radius: 999px;
        font-size: 10.5px;
        font-weight: 700;
        letter-spacing: 0.02em;
    }
    .status-pill-info { background: #dbeafe; color: #1e40af; }
    .status-pill-success { background: #dcfce7; color: #166534; }
    .status-pill-danger { background: #fee2e2; color: #991b1b; }

    /* Items table */
    .slip-grid {
        width: 100%;
        border-collapse: collapse;
        margin: 6px 0 18px 0;
        font-size: 11.5px;
    }
    .slip-grid th {
        background: #0f172a;
        color: #ffffff;
        text-align: left;
        padding: 9px 10px;
        font-weight: 600;
        font-size: 10px;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        border: 1px solid #0f172a;
    }
    .slip-grid th.num,
    .slip-grid td.num {
        text-align: right;
        white-space: nowrap;
    }
    .slip-grid td {
        padding: 9px 10px;
        border: 1px solid #e2e8f0;
        vertical-align: top;
    }
    .slip-grid tbody tr:nth-child(even) td {
        background: #f8fafc;
    }
    .item-name {
        font-weight: 700;
        color: #0f172a;
    }
    .item-sku {
        font-size: 10.5px;
        color: #64748b;
        font-family: monospace;
        margin-top: 2px;
    }
    .item-meta {
        font-size: 11px;
        color: #334155;
        line-height: 1.5;
    }

    /* Totals & Notes */
    .totals-wrap {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 22px;
    }
    .totals-wrap td.notes-col {
        width: 56%;
        vertical-align: top;
        padding: 0 16px 0 0;
    }
    .totals-wrap td.sum-col {
        width: 44%;
        vertical-align: top;
        padding: 0;
    }
    .notes-box {
        border: 1px solid #e2e8f0;
        border-left: 3px solid #f59e0b;
        background: #fffbeb;
        padding: 10px 12px;
        font-size: 11.5px;
        color: #334155;
        line-height: 1.45;
    }
    .sum-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #cbd5e1;
        font-size: 12px;
    }
    .sum-table td {
        padding: 8px 11px;
        border-bottom: 1px solid #e2e8f0;
    }
    .sum-table tr.grand td {
        background: #0f172a;
        color: #ffffff;
        font-weight: 700;
        font-size: 13px;
        border-bottom: none;
    }

    /* Signatures */
    .sig-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 38px;
        font-size: 11px;
        color: #475569;
    }
    .sig-table td {
        width: 33.33%;
        text-align: center;
        padding: 0 14px;
    }
    .sig-line {
        border-top: 1px solid #64748b;
        padding-top: 6px;
        margin-top: 30px;
    }

    .slip-pdf-bar {
        text-align: right;
        margin: -6px 0 14px 0;
    }
    .slip-pdf-link {
        display: inline-block;
        padding: 5px 12px;
        border-radius: 5px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #1e293b;
        text-decoration: none;
        font-size: 11.5px;
        font-weight: 600;
    }
    .slip-pdf-link:hover {
        background: #f1f5f9;
        border-color: #94a3b8;
    }

    @if (empty($forPdf))
    /* Screen-only centered A4 paper presentation (never applied to PDF or print) */
    @media screen {
        html {
            background: #e9eef5;
            min-height: 100%;
            padding: 28px 16px;
        }
        body {
            max-width: 840px;
            margin: 0 auto;
            background: #ffffff;
            padding: 34px 40px 30px 40px;
            border: 1px solid #d5dde8;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
            font-size: 12px;
        }
        .toolbar {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            margin: 0 0 18px 0;
            padding-bottom: 14px;
            border-bottom: 1px solid #e2e8f0;
        }
        .toolbar button {
            background: #1d4ed8;
            color: #ffffff;
            border: 1px solid #1d4ed8;
            border-radius: 6px;
            padding: 7px 18px;
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
        }
        .toolbar button:hover {
            background: #1e40af;
        }
    }
    @media print {
        html, body {
            background: #ffffff !important;
            padding: 0 !important;
            margin: 0 !important;
            border: none !important;
            box-shadow: none !important;
            max-width: none !important;
        }
        .no-print { display: none !important; }
    }
    @endif
</style>

<table class="slip-summary-table">
    <tr>
        <td class="panel">
            <div class="panel-title">Buyer &amp; Delivery Information</div>
            <table class="kv-table">
                <tr>
                    <td class="k">Customer</td>
                    <td class="v">{{ $order->customer_name }}</td>
                </tr>
                <tr>
                    <td class="k">Contact</td>
                    <td class="v">{{ $order->contact_number }}</td>
                </tr>
                <tr>
                    <td class="k">Delivery Address</td>
                    <td class="v-normal">{!! nl2br(e($order->delivery_address)) !!}</td>
                </tr>
            </table>
        </td>
        <td class="panel">
            <div class="panel-title">Order Summary</div>
            <table class="kv-table">
                <tr>
                    <td class="k">Order Number</td>
                    <td class="v">{{ $order->order_number }}</td>
                </tr>
                <tr>
                    <td class="k">Order Date</td>
                    <td class="v">{{ $order->placed_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</td>
                </tr>
                <tr>
                    <td class="k">Requested Delivery</td>
                    <td class="v">{{ $order->requested_date?->format('d M Y') ?? 'Not specified' }}</td>
                </tr>
                <tr>
                    <td class="k">Order Status</td>
                    <td class="v"><span class="status-pill {{ $statusBadgeClass }}">{{ $order->statusLabel() }}</span></td>
                </tr>
                @if ($order->assignedFactory)
                    <tr>
                        <td class="k">Assigned Factory</td>
                        <td class="v">{{ $order->assignedFactory->name }}</td>
                    </tr>
                @endif
            </table>
        </td>
    </tr>
</table>

<table class="slip-grid">
    <thead>
        <tr>
            <th style="width: 34px;">#</th>
            <th>Product &amp; SKU</th>
            <th>Specifications &amp; Size Breakdown</th>
            <th class="num">Qty</th>
            <th class="num">Unit Price</th>
            <th class="num">Line Total</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>
                    <div class="item-name">{{ $item->product_name }}</div>
                    @if ($item->sku)
                        <div class="item-sku">{{ $item->sku }}</div>
                    @endif
                </td>
                <td class="item-meta">
                    @if ($item->variant)<div><strong>Variant:</strong> {{ $item->variant }}</div>@endif
                    @if ($item->color)<div><strong>Colour:</strong> {{ $item->color }}</div>@endif
                    @if (! empty($item->size_breakdown))
                        <div>
                            <strong>Sizes:</strong>
                            {{ collect($item->size_breakdown)->map(fn ($qty, $size) => "{$size}: {$qty}")->implode(' | ') }}
                        </div>
                    @endif
                    @if ($item->specifications)
                        <div>{!! nl2br(e($item->specifications)) !!}</div>
                    @endif
                </td>
                <td class="num">{{ number_format($item->quantity) }}</td>
                <td class="num">{{ $money($item->unit_price) }}</td>
                <td class="num"><strong>{{ $money($item->lineTotal()) }}</strong></td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="totals-wrap">
    <tr>
        <td class="notes-col">
            @if ($order->notes)
                <div class="notes-box">
                    <div class="panel-title" style="border-bottom-color: #fde68a; color: #92400e;">Special Instructions / Notes</div>
                    {!! nl2br(e($order->notes)) !!}
                </div>
            @endif
        </td>
        <td class="sum-col">
            <table class="sum-table">
                <tr>
                    <td>Total Quantity</td>
                    <td class="num"><strong>{{ number_format($totalQuantity) }} pcs</strong></td>
                </tr>
                <tr class="grand">
                    <td>Order Total</td>
                    <td class="num">{{ $money($totalAmount) }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>

<table class="sig-table">
    <tr>
        <td><div class="sig-line">Prepared By (Merchandiser)</div></td>
        <td><div class="sig-line">Verified By (Operations)</div></td>
        <td><div class="sig-line">Buyer Acknowledgement</div></td>
    </tr>
</table>
@endsection

@section('footer')
    This slip confirms that your order was received. It is not a tax invoice. Prices and lead times are as agreed at the time of ordering.
@endsection