@extends('layouts.app')

@section('title', 'Order '.$order->order_number)

@section('content')
    @php
        $currentIndex = array_search($order->status, $timeline, true);
    @endphp

    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
        <div>
            <h1 class="h3 mb-1">Order {{ $order->order_number }}</h1>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <x-status-badge :status="$order->status" type="order" />
                <span class="text-muted small">Placed {{ $order->placed_at?->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</span>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('customer.orders.slip', ['orderNumber' => $order->order_number]) }}" class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener">Confirmation slip</a>
            <a href="{{ route('customer.orders.slip.pdf', ['orderNumber' => $order->order_number]) }}" class="btn btn-outline-primary btn-sm">Download slip (PDF)</a>
            <a href="{{ route('customer.orders.index') }}" class="btn btn-outline-secondary btn-sm">Back to orders</a>
        </div>
    </div>

    @if ($order->status === \App\Models\Order::STATUS_CANCELLED)
        <div class="alert alert-danger">
            <div class="fw-semibold">This order was cancelled{{ $order->cancelled_at ? ' on '.$order->cancelled_at->timezone('Asia/Dhaka')->format('d M Y, h:i A') : '' }}.</div>
            @if ($order->cancel_reason)
                <div>Reason: {{ $order->cancel_reason }}</div>
            @endif
        </div>
    @else
        <div class="bc-card mb-4">
            <div class="card-header-bc">Progress</div>
            <div class="p-3">
                <ol class="bc-timeline">
                    @foreach ($timeline as $i => $step)
                        <li class="{{ $currentIndex !== false && $i <= $currentIndex ? 'done' : '' }} {{ $i === $currentIndex ? 'current' : '' }}">
                            {{ \App\Models\Order::LABELS[$step] ?? ucfirst(str_replace('_', ' ', $step)) }}
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="bc-card mb-4">
                <div class="card-header-bc">Items</div>
                <div class="table-responsive">
                    <table class="table table-bc mb-0">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Details</th>
                                <th class="text-end">Qty</th>
                                <th class="text-end">Unit price</th>
                                <th class="text-end">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($order->items as $item)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $item->product_name }}</div>
                                        <div class="small text-muted">{{ $item->sku }}</div>
                                    </td>
                                    <td class="small">
                                        @if ($item->variant)<div>Variant: {{ $item->variant }}</div>@endif
                                        @if ($item->color)<div>Colour: {{ $item->color }}</div>@endif
                                        @if (! empty($item->size_breakdown))
                                            <div>Sizes: {{ collect($item->size_breakdown)->map(fn ($qty, $size) => $size.': '.$qty)->implode(', ') }}</div>
                                        @endif
                                        @if ($item->specifications)<div style="white-space: pre-line;">{{ $item->specifications }}</div>@endif
                                    </td>
                                    <td class="text-end">{{ number_format($item->quantity) }}</td>
                                    <td class="text-end text-nowrap">@money($item->unit_price)</td>
                                    <td class="text-end text-nowrap">@money($item->lineTotal())</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="2" class="text-end">Total</th>
                                <th class="text-end">{{ number_format($order->totalQuantity()) }}</th>
                                <th></th>
                                <th class="text-end text-nowrap">@money($order->totalAmount())</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <div class="bc-card mb-4">
                <div class="card-header-bc">Deliveries</div>
                @if ($order->deliveries->isEmpty())
                    <div class="p-3 text-muted">No deliveries have been scheduled yet.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-bc mb-0">
                            <thead>
                                <tr>
                                    <th>Challan</th>
                                    <th>Courier</th>
                                    <th>Tracking</th>
                                    <th class="text-end">Qty</th>
                                    <th>Expected</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($order->deliveries as $delivery)
                                    <tr>
                                        <td>{{ $delivery->challan_number }}</td>
                                        <td>{{ $delivery->courier }}</td>
                                        <td>
                                            @if ($delivery->tracking_code)
                                                <a href="{{ route('tracking.show', ['code' => $delivery->tracking_code]) }}">{{ $delivery->tracking_code }}</a>
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                        <td class="text-end">{{ number_format($delivery->delivery_quantity) }}</td>
                                        <td class="text-nowrap">{{ $delivery->expected_delivery_date?->format('d M Y') ?? '-' }}</td>
                                        <td><x-status-badge :status="$delivery->status" type="delivery" /></td>
                                        <td class="text-end text-nowrap">
                                            <a href="{{ route('customer.deliveries.challan', ['challanNumber' => $delivery->challan_number]) }}" class="btn btn-outline-primary btn-sm">Challan (PDF)</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="bc-card">
                <div class="card-header-bc">Invoices</div>
                @if ($order->invoices->isEmpty())
                    <div class="p-3 text-muted">No invoice has been issued for this order yet.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-bc mb-0">
                            <thead>
                                <tr>
                                    <th>Invoice</th>
                                    <th>Due</th>
                                    <th class="text-end">Total</th>
                                    <th class="text-end">Balance</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($order->invoices as $invoice)
                                    <tr>
                                        <td>{{ $invoice->invoice_number }}</td>
                                        <td class="text-nowrap">{{ $invoice->due_date?->format('d M Y') ?? '-' }}</td>
                                        <td class="text-end text-nowrap">@money($invoice->total)</td>
                                        <td class="text-end text-nowrap">@money($invoice->balance())</td>
                                        <td>
                                            @if ($invoice->isCancelled())
                                                <x-status-badge status="cancelled" type="invoice" />
                                            @else
                                                <x-status-badge :status="$invoice->isOverdue() ? 'overdue' : $invoice->payment_status" type="payment" />
                                            @endif
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a href="{{ route('customer.invoices.show', ['invoiceNumber' => $invoice->invoice_number]) }}" class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener">View</a>
                                            <a href="{{ route('customer.invoices.pdf', ['invoiceNumber' => $invoice->invoice_number]) }}" class="btn btn-outline-primary btn-sm">PDF</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-lg-4">
            <div class="bc-card mb-4">
                <div class="card-header-bc">Delivery information</div>
                <dl class="p-3 mb-0">
                    <dt class="small text-muted">Customer</dt>
                    <dd>{{ $order->customer_name }}</dd>
                    <dt class="small text-muted">Contact number</dt>
                    <dd>{{ $order->contact_number }}</dd>
                    <dt class="small text-muted">Delivery address</dt>
                    <dd style="white-space: pre-line;">{{ $order->delivery_address }}</dd>
                    <dt class="small text-muted">Requested date</dt>
                    <dd @class(['mb-0' => ! $order->notes])>{{ $order->requested_date?->format('d M Y') }}</dd>
                    @if ($order->notes)
                        <dt class="small text-muted">Notes</dt>
                        <dd class="mb-0" style="white-space: pre-line;">{{ $order->notes }}</dd>
                    @endif
                </dl>
            </div>

            @can('cancelOwn', $order)
                <div class="bc-card">
                    <div class="card-header-bc">Cancel this order</div>
                    <div class="p-3">
                        <p class="small text-muted">You can cancel an order only while it is still Placed.</p>
                        <form method="POST" action="{{ route('customer.orders.cancel', ['orderNumber' => $order->order_number]) }}"
                              data-confirm="Cancel order {{ $order->order_number }}? This cannot be undone.">
                            @csrf
                            <x-field name="reason" label="Reason for cancelling" type="textarea" :required="true" rows="3" minlength="3" maxlength="500" />
                            <button type="submit" class="btn btn-outline-danger">Cancel order</button>
                        </form>
                    </div>
                </div>
            @endcan
        </div>
    </div>
@endsection
