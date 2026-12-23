@extends('layouts.admin')

@section('title', 'New invoice')
@section('heading', 'New invoice for '.$order->order_number)

@section('content')
    @php
        $selectedIds = old('delivery_item_ids');
        $dueDefault = now('Asia/Dhaka')->addDays($defaultDueDays)->format('Y-m-d');
    @endphp

    <div class="mb-3">
        <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-sm btn-outline-secondary">Back to order</a>
    </div>

    @error('order')<div class="alert alert-danger">{{ $message }}</div>@enderror

    <div class="bc-card mb-3">
        <div class="card-header-bc">Order</div>
        <dl class="row mb-0 p-3">
            <dt class="col-sm-3">Order</dt>
            <dd class="col-sm-9">{{ $order->order_number }}</dd>
            <dt class="col-sm-3">Customer</dt>
            <dd class="col-sm-9 mb-0">{{ $order->customer_name }}</dd>
        </dl>
    </div>

    @if ($lines->isEmpty())
        <div class="bc-card p-4 text-center text-muted">
            There are no delivered goods waiting to be invoiced on this order. Goods become billable once a delivery is marked as Delivered.
        </div>
    @else
        <form method="POST" action="{{ route('admin.invoices.store', $order) }}">
            @csrf

            <div class="bc-card mb-3">
                <div class="card-header-bc">Delivered goods to bill</div>
                <div class="table-responsive">
                    <table class="table table-bc mb-0">
                        <thead>
                            <tr>
                                <th style="width: 2.5rem;"></th>
                                <th>Item</th>
                                <th>SKU</th>
                                <th>Challan</th>
                                <th>Delivered</th>
                                <th class="text-end">Qty to bill</th>
                                <th class="text-end">Unit price</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lines as $line)
                                @php
                                    $deliveryItem = $line['delivery_item'];
                                    $orderItem = $deliveryItem->orderItem;
                                    $checked = $selectedIds === null ? true : in_array((string) $deliveryItem->id, array_map('strval', (array) $selectedIds), true);
                                @endphp
                                <tr>
                                    <td>
                                        <input type="checkbox" class="form-check-input" name="delivery_item_ids[]" value="{{ $deliveryItem->id }}"
                                            id="di-{{ $deliveryItem->id }}" @checked($checked) aria-label="Bill {{ $orderItem?->product_name }}">
                                    </td>
                                    <td>
                                        <label for="di-{{ $deliveryItem->id }}" class="mb-0">{{ $orderItem?->product_name }}</label>
                                        @if ($orderItem?->color)<span class="text-muted small">({{ $orderItem->color }})</span>@endif
                                    </td>
                                    <td>{{ $orderItem?->sku }}</td>
                                    <td>{{ $deliveryItem->delivery?->challan_number }}</td>
                                    <td class="text-nowrap">{{ $deliveryItem->delivery?->actual_delivery_date?->format('d M Y') }}</td>
                                    <td class="text-end">{{ number_format($line['quantity']) }}</td>
                                    <td class="text-end text-nowrap">@money($orderItem?->unit_price)</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-3 border-top small text-muted">
                    Lines come from delivered goods at the agreed order price, so they cannot be typed in by hand. Tick the lines to include. Totals are calculated by the system when the draft is saved.
                    @error('delivery_item_ids')<div class="text-danger mt-1">{{ $message }}</div>@enderror
                    @error('delivery_item_ids.*')<div class="text-danger mt-1">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="bc-card mb-3">
                <div class="card-header-bc">Invoice details</div>
                <div class="p-3">
                    @include('admin.invoices._fields', ['invoice' => null, 'dueDefault' => $dueDefault])
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Create draft invoice</button>
                <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    @endif
@endsection
