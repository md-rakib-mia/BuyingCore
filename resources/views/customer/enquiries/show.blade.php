@extends('layouts.app')

@php
    $variant = ['new' => 'secondary', 'in_review' => 'info', 'quoted' => 'primary', 'accepted' => 'success', 'converted' => 'success', 'closed' => 'dark'];
    $qVariant = ['sent' => 'primary', 'accepted' => 'success', 'rejected' => 'danger'];
@endphp

@section('title', 'Enquiry '.$enquiry->enquiry_number)

@section('content')
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
        <div>
            <h1 class="h3 mb-1">Enquiry {{ $enquiry->enquiry_number }}</h1>
            <div class="d-flex flex-wrap align-items-center gap-2">
                @include('admin._pill', ['text' => $enquiry->statusLabel(), 'variant' => $variant[$enquiry->status] ?? 'secondary'])
                <span class="text-muted small">Sent {{ $enquiry->created_at->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}</span>
            </div>
        </div>
        <a href="{{ route('customer.enquiries.index') }}" class="btn btn-outline-secondary btn-sm">Back to enquiries</a>
    </div>

    <div class="bc-card mb-3">
        <div class="card-header-bc">{{ $enquiry->title }}</div>
        <dl class="row p-3 mb-0 small">
            <dt class="col-sm-3">Target date</dt><dd class="col-sm-9">{{ $enquiry->target_date?->format('d M Y') ?? '—' }}</dd>
            <dt class="col-sm-3">Notes</dt><dd class="col-sm-9" style="white-space: pre-line;">{{ $enquiry->description ?? '—' }}</dd>
            @if ($enquiry->status === 'closed')
                <dt class="col-sm-3">Closed</dt><dd class="col-sm-9">{{ $enquiry->closed_reason }}</dd>
            @endif
        </dl>
    </div>

    <div class="bc-card mb-3">
        <div class="card-header-bc">Styles</div>
        <div class="table-responsive">
            <table class="table table-bc mb-0">
                <thead><tr><th>Style</th><th>Garment</th><th class="text-end">Quantity</th><th>Fabric</th><th>Colours</th><th>Sizes</th><th class="text-end">Your target</th></tr></thead>
                <tbody>
                    @foreach ($enquiry->styles as $style)
                        <tr>
                            <td>{{ $style->name }}</td>
                            <td>{{ $style->garmentLabel() }}</td>
                            <td class="text-end">{{ number_format($style->quantity) }}</td>
                            <td>{{ $style->fabric ?? '—' }}</td>
                            <td>{{ $style->colors ?? '—' }}</td>
                            <td>{{ $style->size_range ?? '—' }}</td>
                            <td class="text-end">{{ $style->target_price !== null ? \App\Support\Money::format((string) $style->target_price) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="bc-card mb-3">
        <div class="card-header-bc">Quotations</div>
        @if ($enquiry->quotations->isEmpty())
            <p class="p-3 mb-0 text-muted">No quotation yet. We will notify you when one is ready.</p>
        @else
            <div class="table-responsive">
                <table class="table table-bc mb-0">
                    <thead><tr><th>Quotation</th><th>Valid until</th><th class="text-end">Total</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($enquiry->quotations as $quotation)
                            <tr>
                                <td class="fw-semibold">{{ $quotation->quotation_number }}</td>
                                <td>{{ $quotation->valid_until->format('d M Y') }}</td>
                                <td class="text-end">@money($quotation->total)</td>
                                <td>@include('admin._pill', ['text' => $quotation->statusLabel(), 'variant' => $quotation->isExpired() ? 'warning' : ($qVariant[$quotation->status] ?? 'secondary')])</td>
                                <td class="text-end"><a href="{{ route('customer.quotations.show', ['quotationNumber' => $quotation->quotation_number]) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if ($canWithdraw)
        <div class="bc-card border-danger">
            <div class="card-header-bc text-danger">Withdraw this enquiry</div>
            <form method="POST" action="{{ route('customer.enquiries.withdraw', ['enquiryNumber' => $enquiry->enquiry_number]) }}" class="p-3" data-confirm="Withdraw this enquiry? Any quotation waiting for your answer is declined.">
                @csrf
                <p class="small text-muted">You no longer need this. You can send a new enquiry any time.</p>
                <button type="submit" class="btn btn-outline-danger btn-sm">Withdraw enquiry</button>
            </form>
        </div>
    @endif
@endsection
