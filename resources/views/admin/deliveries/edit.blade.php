@extends('layouts.admin')

@section('title', 'Edit delivery '.$delivery->challan_number)
@section('heading', 'Edit delivery '.$delivery->challan_number)

@section('content')
    @php
        $locked = $delivery->status === 'delivered' || ($delivery->order?->isCancelled() ?? false);
        $currentCourier = old('courier', $delivery->courier);
        // Keep a courier that is no longer in the config selectable so saving does not silently change it.
        $courierChoices = in_array($delivery->courier, $couriers, true) ? $couriers : array_merge([$delivery->courier], $couriers);
    @endphp

    <div class="mb-3 d-flex align-items-center gap-2">
        <a href="{{ route('admin.deliveries.show', $delivery) }}" class="btn btn-sm btn-outline-secondary">Back to delivery</a>
        <x-status-badge :status="$delivery->status" type="delivery" />
        @if ($delivery->order)<span class="text-muted">Order {{ $delivery->order->order_number }}</span>@endif
    </div>

    @error('delivery')<div class="alert alert-danger">{{ $message }}</div>@enderror

    @if ($locked)
        <div class="alert alert-warning">This delivery can no longer be edited because it is delivered or its order is cancelled.</div>
    @else
        <div class="row">
            <div class="col-lg-8">
                <div class="bc-card">
                    <div class="card-header-bc">Delivery details</div>
                    <form method="POST" action="{{ route('admin.deliveries.update', $delivery) }}" class="p-3">
                        @csrf
                        @method('PUT')

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="f-courier" class="form-label required">Courier</label>
                                    <select id="f-courier" name="courier" required class="form-select @error('courier') is-invalid @enderror">
                                        @foreach ($courierChoices as $courier)
                                            <option value="{{ $courier }}" @selected($currentCourier === $courier)>{{ $courier }}</option>
                                        @endforeach
                                    </select>
                                    @error('courier')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <x-field name="tracking_code" label="Tracking code" :value="$delivery->tracking_code" maxlength="60" help="Letters, digits and . _ / - only (3 to 60 characters)." />
                            </div>
                            <div class="col-md-6">
                                <x-field name="dispatch_date" label="Dispatch date" type="date" :value="$delivery->dispatch_date?->format('Y-m-d')" help="Once the goods have left, the recorded dispatch date cannot be changed." />
                            </div>
                            <div class="col-md-6">
                                <x-field name="expected_delivery_date" label="Expected delivery date" type="date" :value="$delivery->expected_delivery_date?->format('Y-m-d')" />
                            </div>
                            <div class="col-md-6">
                                <x-field name="contact_number" label="Contact number" type="tel" :value="$delivery->contact_number" :required="true" maxlength="30" />
                            </div>
                            <div class="col-md-6">
                                <x-field name="delivery_address" label="Delivery address" type="textarea" :value="$delivery->delivery_address" :required="true" rows="3" maxlength="1000" />
                            </div>
                            <div class="col-md-3">
                                <x-field name="latitude" label="Latitude" type="number" step="any" min="-90" max="90" :value="$delivery->latitude" help="Enter both coordinates or neither." />
                            </div>
                            <div class="col-md-3">
                                <x-field name="longitude" label="Longitude" type="number" step="any" min="-180" max="180" :value="$delivery->longitude" />
                            </div>
                            <div class="col-md-6">
                                <x-field name="remarks" label="Remarks" type="textarea" :value="$delivery->remarks" rows="3" maxlength="1000" />
                            </div>
                        </div>

                        <p class="small text-muted">Quantities cannot be edited. Create another delivery for additional pieces.</p>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Save changes</button>
                            <a href="{{ route('admin.deliveries.show', $delivery) }}" class="btn btn-outline-secondary">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
@endsection
