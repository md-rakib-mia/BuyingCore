@extends('layouts.admin')

@section('title', 'New delivery for '.$order->order_number)
@section('heading', 'New delivery: order '.$order->order_number)

@section('content')
    @php
        // Only lines that still have something to deliver get an input. Rows are numbered consecutively.
        $deliverable = $lines->filter(fn ($line) => (int) $line['available'] > 0)->values();
    @endphp

    <div class="mb-3 d-flex align-items-center gap-2">
        <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-sm btn-outline-secondary">Back to order</a>
        <x-status-badge :status="$order->status" type="order" />
        <span class="text-muted">{{ $order->customer_name }}</span>
    </div>

    @if ($blocked)
        <div class="alert alert-warning">Deliveries cannot be created for a {{ $order->statusLabel() }} order.</div>
    @else
        <form method="POST" action="{{ route('admin.deliveries.store', $order) }}">
            @csrf

            @error('order')<div class="alert alert-danger">{{ $message }}</div>@enderror

            <div class="bc-card mb-3">
                <div class="card-header-bc">Items to deliver</div>
                <div class="table-responsive">
                    <table class="table table-bc mb-0">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th class="text-end">Ordered</th>
                                <th class="text-end">Available to deliver</th>
                                <th style="width: 180px;">Quantity in this delivery</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $row = 0; @endphp
                            @foreach ($lines as $line)
                                @php
                                    $item = $line['item'];
                                    $available = (int) $line['available'];
                                @endphp
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $item->product_name }}</div>
                                        <div class="small text-muted">
                                            {{ $item->sku }}
                                            @if ($item->variant) / {{ $item->variant }}@endif
                                            @if ($item->color) / {{ $item->color }}@endif
                                        </div>
                                    </td>
                                    <td class="text-end">{{ number_format($item->quantity) }}</td>
                                    <td class="text-end">{{ number_format($available) }}</td>
                                    <td>
                                        @if ($available > 0)
                                            <input type="hidden" name="items[{{ $row }}][order_item_id]" value="{{ $item->id }}">
                                            <input type="number" name="items[{{ $row }}][quantity]" min="1" max="{{ $available }}" step="1" required
                                                value="{{ old("items.$row.quantity", $available) }}"
                                                class="form-control form-control-sm {{ $errors->has("items.$row.quantity") || $errors->has("items.$row.order_item_id") ? 'is-invalid' : '' }}"
                                                aria-label="Quantity of {{ $item->product_name }} in this delivery">
                                            @error("items.$row.quantity")<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                            @error("items.$row.order_item_id")<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                            @php $row++; @endphp
                                        @else
                                            <span class="text-muted small">Nothing available yet</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="px-3 py-2 border-top small text-muted">
                    Only finished (completed) production that has not already been allocated to another delivery is available.
                    @error('items')<div class="text-danger mt-1">{{ $message }}</div>@enderror
                </div>
            </div>

            @if ($deliverable->isEmpty())
                <div class="alert alert-info">No item on this order has finished goods available to deliver yet. Complete production first.</div>
            @else
                <div class="bc-card mb-3">
                    <div class="card-header-bc">Courier and destination</div>
                    <div class="p-3">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="f-courier" class="form-label required">Courier</label>
                                    <select id="f-courier" name="courier" required class="form-select @error('courier') is-invalid @enderror">
                                        <option value="">Choose courier</option>
                                        @foreach ($couriers as $courier)
                                            <option value="{{ $courier }}" @selected(old('courier') === $courier)>{{ $courier }}</option>
                                        @endforeach
                                    </select>
                                    @error('courier')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <x-field name="tracking_code" label="Tracking code" maxlength="60" help="Letters, digits and . _ / - only (3 to 60 characters)." />
                            </div>
                            <div class="col-md-6">
                                <x-field name="dispatch_date" label="Dispatch date" type="date" />
                            </div>
                            <div class="col-md-6">
                                <x-field name="expected_delivery_date" label="Expected delivery date" type="date" />
                            </div>
                            <div class="col-md-6">
                                <x-field name="contact_number" label="Contact number" type="tel" :value="$order->contact_number" :required="true" maxlength="30" />
                            </div>
                            <div class="col-md-6">
                                <x-field name="delivery_address" label="Delivery address" type="textarea" :value="$order->delivery_address" :required="true" rows="3" maxlength="1000" />
                            </div>
                            <div class="col-md-3">
                                <x-field name="latitude" label="Latitude" type="number" step="any" min="-90" max="90" help="Optional. Enter both coordinates or neither." />
                            </div>
                            <div class="col-md-3">
                                <x-field name="longitude" label="Longitude" type="number" step="any" min="-180" max="180" />
                            </div>
                            <div class="col-md-6">
                                <x-field name="remarks" label="Remarks" type="textarea" rows="3" maxlength="1000" />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Create delivery</button>
                    <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-outline-secondary">Cancel</a>
                </div>
            @endif
        </form>
    @endif
@endsection
