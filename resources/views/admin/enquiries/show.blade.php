@extends('layouts.admin')

@php
    $variant = ['new' => 'secondary', 'in_review' => 'info', 'quoted' => 'primary', 'accepted' => 'success', 'converted' => 'success', 'closed' => 'dark'];
    $qVariant = ['draft' => 'secondary', 'sent' => 'primary', 'accepted' => 'success', 'rejected' => 'danger'];
    $sVariant = ['requested' => 'secondary', 'in_development' => 'info', 'sent' => 'primary', 'approved' => 'success', 'rejected' => 'danger'];
    $canEdit = $enquiry->isEditable() && auth()->user()->can('update', $enquiry);
    $canManage = auth()->user()->can('manage', $enquiry);
@endphp

@section('title', $enquiry->enquiry_number)
@section('heading', 'Enquiry '.$enquiry->enquiry_number)

@section('content')
    <div class="mb-3 d-flex flex-wrap gap-2">
        <a href="{{ route('admin.enquiries.index') }}" class="btn btn-sm btn-outline-secondary">Back to enquiries</a>
        @if ($canEdit)
            <a href="{{ route('admin.enquiries.edit', $enquiry) }}" class="btn btn-sm btn-outline-primary">Edit request</a>
        @endif
        @if ($canManage && $enquiry->status === 'new')
            <form method="POST" action="{{ route('admin.enquiries.review', $enquiry) }}" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-primary">Mark in review</button>
            </form>
        @endif
        @if ($canManage && $enquiry->isOpen())
            <a href="{{ route('admin.quotations.create', $enquiry) }}" class="btn btn-sm btn-primary">New quotation</a>
        @endif
    </div>

    <div class="bc-card mb-3">
        <div class="card-header-bc d-flex justify-content-between align-items-center">
            <span>Request</span>
            @include('admin._pill', ['text' => $enquiry->statusLabel(), 'variant' => $variant[$enquiry->status] ?? 'secondary'])
        </div>
        <dl class="row p-3 mb-0 small">
            <dt class="col-sm-3">Buyer</dt>
            <dd class="col-sm-9">
                @if (auth()->user()->hasPermission('customers'))
                    <a href="{{ route('admin.customers.show', $enquiry->customer) }}" class="text-decoration-none">{{ $enquiry->customer->name }}</a>
                @else
                    {{ $enquiry->customer->name }}
                @endif
            </dd>
            <dt class="col-sm-3">Title</dt><dd class="col-sm-9">{{ $enquiry->title }}</dd>
            <dt class="col-sm-3">Target date</dt><dd class="col-sm-9">{{ $enquiry->target_date?->format('d M Y') ?? '—' }}</dd>
            <dt class="col-sm-3">Source</dt><dd class="col-sm-9">{{ $enquiry->source === 'staff' ? 'Entered by staff' : 'Submitted in the portal' }}{{ $enquiry->creator ? ' ('.$enquiry->creator->name.')' : '' }}</dd>
            <dt class="col-sm-3">Notes</dt><dd class="col-sm-9" style="white-space: pre-line;">{{ $enquiry->description ?? '—' }}</dd>
            @if ($enquiry->status === 'closed')
                <dt class="col-sm-3">Closed because</dt><dd class="col-sm-9">{{ $enquiry->closed_reason }}</dd>
            @endif
        </dl>
    </div>

    @foreach ($enquiry->styles as $style)
        <div class="bc-card mb-3">
            <div class="card-header-bc d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>{{ $style->name }} <span class="text-muted fw-normal">· {{ $style->garmentLabel() }} · {{ number_format($style->quantity) }} pcs</span></span>
                @if ($canManage)
                    <span class="d-flex flex-wrap gap-2">
                        @if ($canEdit)
                            <a href="{{ route('admin.styles.edit', $style) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                        @endif
                        <a href="{{ route('admin.techpack.edit', $style) }}" class="btn btn-sm btn-outline-secondary">Tech pack &amp; BOM</a>
                        @if ($enquiry->isOpen())
                            <a href="{{ route('admin.costings.edit', $style) }}" class="btn btn-sm btn-outline-primary">{{ $style->costing ? 'Cost sheet' : 'Add cost sheet' }}</a>
                        @endif
                    </span>
                @endif
            </div>
            <div class="p-3 small">
                <div class="row g-2">
                    <div class="col-md-3"><span class="text-muted">Fabric</span><br>{{ $style->fabric ?? '—' }}</div>
                    <div class="col-md-3"><span class="text-muted">Colours</span><br>{{ $style->colors ?? '—' }}</div>
                    <div class="col-md-2"><span class="text-muted">Sizes</span><br>{{ $style->size_range ?? '—' }}</div>
                    <div class="col-md-2"><span class="text-muted">Buyer's target</span><br>{{ $style->target_price !== null ? \App\Support\Money::format((string) $style->target_price) : '—' }}</div>
                    <div class="col-md-2">
                        <span class="text-muted">Our price / pc</span><br>
                        @if ($style->costing)
                            <strong>@money($style->costing->price_per_piece)</strong>
                            <span class="text-muted">(cost @money($style->costing->cost_per_piece), {{ rtrim(rtrim((string) $style->costing->margin_percent, '0'), '.') }}%)</span>
                        @else
                            <span class="text-muted">No cost sheet</span>
                        @endif
                    </div>
                    @if ($style->description)
                        <div class="col-12" style="white-space: pre-line;"><span class="text-muted">Description</span><br>{{ $style->description }}</div>
                    @endif
                    @if ($style->costing?->assignedFactory)
                        <div class="col-12"><span class="text-muted">Planned factory:</span> {{ $style->costing->assignedFactory->name }}</div>
                    @endif
                </div>
            </div>

            <div class="border-top p-3">
                <div class="fw-semibold small mb-2">Samples</div>
                @forelse ($style->samples as $sample)
                    @php $next = \App\Services\SampleService::TRANSITIONS[$sample->status] ?? []; @endphp
                    <div class="border rounded p-2 mb-2 small">
                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <div>
                                <strong>{{ $sample->typeLabel() }}</strong>
                                @include('admin._pill', ['text' => $sample->statusLabel(), 'variant' => $sVariant[$sample->status] ?? 'secondary'])
                                <span class="text-muted">
                                    @if ($sample->assignedFactory) · {{ $sample->assignedFactory->name }} @endif
                                    @if ($sample->due_date) · due {{ $sample->due_date->format('d M Y') }} @endif
                                    @if ($sample->sent_on) · sent {{ $sample->sent_on->format('d M Y') }} @endif
                                    @if ($sample->decided_on) · decided {{ $sample->decided_on->format('d M Y') }} @endif
                                </span>
                                @if ($sample->comments)<div class="text-muted" style="white-space: pre-line;">{{ $sample->comments }}</div>@endif
                            </div>
                            @if ($canManage && $next !== [])
                                <form method="POST" action="{{ route('admin.samples.status', $sample) }}" class="d-flex flex-wrap gap-1 align-items-start">
                                    @csrf
                                    <select name="status" class="form-select form-select-sm" style="width: auto;" aria-label="Move sample to">
                                        @foreach ($next as $to)
                                            <option value="{{ $to }}">{{ \App\Models\Sample::STATUS_LABELS[$to] }}</option>
                                        @endforeach
                                    </select>
                                    <input type="date" name="on_date" class="form-control form-control-sm" style="width: auto;" max="{{ today()->toDateString() }}" aria-label="Date sent or decided" value="{{ today()->toDateString() }}">
                                    <button type="submit" class="btn btn-sm btn-outline-primary">Update</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="small text-muted mb-2">No samples yet.</p>
                @endforelse

                @if ($canManage && $enquiry->status !== 'closed')
                    <form method="POST" action="{{ route('admin.samples.store', $style) }}" class="row g-2 align-items-end small">
                        @csrf
                        <div class="col-md-3">
                            <label class="form-label small mb-1" for="st-{{ $style->id }}">Request sample</label>
                            <select id="st-{{ $style->id }}" name="sample_type" class="form-select form-select-sm">
                                @foreach ($sampleTypes as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-1" for="sf-{{ $style->id }}">Factory</label>
                            <select id="sf-{{ $style->id }}" name="supplier_id" class="form-select form-select-sm">
                                <option value="">Not decided</option>
                                @foreach ($factories as $factory)
                                    <option value="{{ $factory->id }}">{{ $factory->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1" for="sd-{{ $style->id }}">Due</label>
                            <input type="date" id="sd-{{ $style->id }}" name="due_date" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-1" for="sc-{{ $style->id }}">Comment</label>
                            <input type="text" id="sc-{{ $style->id }}" name="comments" maxlength="2000" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-1"><button type="submit" class="btn btn-sm btn-outline-primary w-100">Add</button></div>
                    </form>
                @endif
            </div>

            @if ($canEdit && $style->costing === null && $style->samples->isEmpty())
                <div class="border-top p-2 text-end">
                    <form method="POST" action="{{ route('admin.styles.destroy', $style) }}" class="d-inline" data-confirm="Remove this style?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-link text-danger">Remove style</button>
                    </form>
                </div>
            @endif
        </div>
    @endforeach

    @if ($canEdit && $enquiry->styles->count() < \App\Services\EnquiryService::MAX_STYLES)
        <div class="bc-card mb-3">
            <div class="card-header-bc">Add a style</div>
            <form method="POST" action="{{ route('admin.styles.store', $enquiry) }}" class="p-3 row g-2 align-items-end">
                @csrf
                <div class="col-md-3"><label for="ns-name" class="form-label small mb-1">Style name</label><input type="text" id="ns-name" name="name" value="{{ old('name') }}" maxlength="150" required class="form-control form-control-sm @error('name') is-invalid @enderror">@error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
                <div class="col-md-2">
                    <label for="ns-type" class="form-label small mb-1">Garment</label>
                    <select id="ns-type" name="garment_type" class="form-select form-select-sm">
                        @foreach (\App\Models\Style::GARMENT_TYPES as $key => $label)
                            <option value="{{ $key }}" @selected(old('garment_type') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2"><label for="ns-qty" class="form-label small mb-1">Quantity</label><input type="text" inputmode="numeric" id="ns-qty" name="quantity" value="{{ old('quantity') }}" maxlength="12" required class="form-control form-control-sm @error('quantity') is-invalid @enderror">@error('quantity')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
                <div class="col-md-3"><label for="ns-fabric" class="form-label small mb-1">Fabric</label><input type="text" id="ns-fabric" name="fabric" value="{{ old('fabric') }}" maxlength="200" class="form-control form-control-sm"></div>
                <div class="col-md-2"><button type="submit" class="btn btn-sm btn-outline-primary w-100">Add style</button></div>
            </form>
        </div>
    @endif

    <div class="bc-card mb-3">
        <div class="card-header-bc">Quotations</div>
        <div class="table-responsive">
            <table class="table table-bc mb-0">
                <thead><tr><th>Quotation</th><th>Valid until</th><th class="text-end">Total</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($enquiry->quotations->sortByDesc('id') as $quotation)
                        <tr>
                            <td class="fw-semibold"><a href="{{ route('admin.quotations.show', $quotation) }}" class="text-decoration-none">{{ $quotation->quotation_number }}</a></td>
                            <td>{{ $quotation->valid_until->format('d M Y') }}</td>
                            <td class="text-end">@money($quotation->total)</td>
                            <td>@include('admin._pill', ['text' => $quotation->statusLabel(), 'variant' => $quotation->isExpired() ? 'warning' : ($qVariant[$quotation->status] ?? 'secondary')])</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-3">No quotation yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can('close', $enquiry)
        <div class="bc-card border-danger">
            <div class="card-header-bc text-danger">Close this enquiry</div>
            <form method="POST" action="{{ route('admin.enquiries.close', $enquiry) }}" class="p-3" data-confirm="Close this enquiry? Any quotation waiting for an answer is rejected.">
                @csrf
                <x-field name="reason" label="Reason" :required="true" maxlength="255" />
                <button type="submit" class="btn btn-outline-danger btn-sm">Close enquiry</button>
            </form>
        </div>
    @endcan
@endsection
