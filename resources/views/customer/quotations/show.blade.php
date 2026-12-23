@extends('layouts.app')

@php $qVariant = ['sent' => 'primary', 'accepted' => 'success', 'rejected' => 'danger']; @endphp

@section('title', 'Quotation '.$quotation->quotation_number)

@section('content')
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
        <div>
            <h1 class="h3 mb-1">Quotation {{ $quotation->quotation_number }}</h1>
            @include('admin._pill', ['text' => $quotation->statusLabel(), 'variant' => $quotation->isExpired() ? 'warning' : ($qVariant[$quotation->status] ?? 'secondary')])
        </div>
        <a href="{{ route('customer.enquiries.show', ['enquiryNumber' => $quotation->enquiry->enquiry_number]) }}" class="btn btn-outline-secondary btn-sm">Back to {{ $quotation->enquiry->enquiry_number }}</a>
    </div>

    @error('quotation')<div class="alert alert-danger">{{ $message }}</div>@enderror

    @if ($quotation->isExpired())
        <div class="alert alert-warning">This quotation expired on {{ $quotation->valid_until->format('d M Y') }}. Please contact us for a new one.</div>
    @endif

    <div class="bc-card mb-3">
        <div class="card-header-bc">{{ $quotation->enquiry->title }}</div>
        <dl class="row p-3 mb-0 small">
            <dt class="col-sm-3">Valid until</dt><dd class="col-sm-9">{{ $quotation->valid_until->format('d M Y') }}</dd>
            <dt class="col-sm-3">Terms and notes</dt><dd class="col-sm-9" style="white-space: pre-line;">{{ $quotation->notes ?? '—' }}</dd>
            @if ($quotation->decided_at)
                <dt class="col-sm-3">Your answer</dt><dd class="col-sm-9">{{ ucfirst($quotation->status) }} on {{ $quotation->decided_at->timezone('Asia/Dhaka')->format('d M Y') }}</dd>
            @endif
            @if ($order)
                <dt class="col-sm-3">Order</dt><dd class="col-sm-9"><a href="{{ route('customer.orders.show', ['orderNumber' => $order->order_number]) }}">{{ $order->order_number }}</a></dd>
            @endif
        </dl>
    </div>

    <div class="bc-card mb-3">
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

    @if ($canDecide)
        <div class="bc-card">
            <div class="card-header-bc">Your answer</div>
            <form method="POST" action="{{ route('customer.quotations.decide', ['quotationNumber' => $quotation->quotation_number]) }}" class="p-3">
                @csrf
                <x-field name="note" label="Comment (optional)" maxlength="255" />
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" name="decision" value="accepted" class="btn btn-primary">Accept quotation</button>
                    <button type="submit" name="decision" value="rejected" class="btn btn-outline-danger">Decline</button>
                </div>
                <div class="form-text mt-2">Accepting does not place the order by itself. Our team will confirm the delivery details with you.</div>
            </form>
        </div>
    @endif
@endsection
