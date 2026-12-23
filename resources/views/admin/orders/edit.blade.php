@extends('layouts.admin')

@section('title', 'Edit order '.$order->order_number)
@section('heading', 'Edit order '.$order->order_number)

@section('content')
    <div class="row">
        <div class="col-lg-8">
            <div class="bc-card">
                <div class="card-header-bc d-flex justify-content-between align-items-center">
                    <span>Order details</span>
                    <x-status-badge :status="$order->status" type="order" />
                </div>
                <form method="POST" action="{{ route('admin.orders.update', $order) }}" class="p-3">
                    @csrf
                    @method('PUT')

                    <x-field name="customer_name" label="Customer name" :value="$order->customer_name" :required="true" maxlength="120" />
                    <x-field name="contact_number" label="Contact number" type="tel" :value="$order->contact_number" :required="true" maxlength="30" help="Bangladeshi mobile number, for example 01712345678." />
                    <x-field name="delivery_address" label="Delivery address" type="textarea" :value="$order->delivery_address" :required="true" rows="3" maxlength="1000" />
                    <x-field name="requested_date" label="Requested delivery date" type="date" :value="$order->requested_date?->format('Y-m-d')" :required="true" />
                    <x-field name="notes" label="Notes" type="textarea" :value="$order->notes" rows="3" maxlength="2000" />

                    @error('order')<div class="alert alert-danger">{{ $message }}</div>@enderror

                    <p class="small text-muted">Order lines cannot be edited. To change what was ordered, cancel the order and place a new one.</p>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">Save changes</button>
                        <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
