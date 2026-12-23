<?php

namespace App\Http\Controllers;

use App\Http\Requests\Customer\TrackOrderRequest;
use App\Models\Delivery;
use App\Models\Order;
use Illuminate\View\View;

/**
 * Public tracking by tracking code or order number.
 *
 * Guests see only non-personal facts: order number, status, courier, tracking code, quantity and
 * dates. Names, addresses, prices, product names and map coordinates are shown only to the order's
 * own customer or to staff allowed to see deliveries (DeliveryPolicy::view), so knowing a code
 * is never enough to learn where someone lives.
 */
class TrackingController extends Controller
{
    private const STEPS = [Order::STATUS_PLACED, Order::STATUS_IN_PRODUCTION, Order::STATUS_READY, Order::STATUS_DISPATCHED, Order::STATUS_DELIVERED];

    public function show(TrackOrderRequest $request): View
    {
        $term = $request->validated('code');

        if ($term === null) {
            return view('tracking.show', ['searched' => false]);
        }

        $deliveries = Delivery::query()->where('tracking_code', $term)->with('order')->get();
        $order = $deliveries->first()?->order;

        if ($order === null) {
            $order = Order::query()->where('order_number', mb_strtoupper($term))->first();
            $deliveries = $order === null ? collect() : $order->deliveries()->with('order')->orderBy('id')->get();
        }

        if ($order === null) {
            return view('tracking.show', ['searched' => true, 'term' => $term, 'found' => false]);
        }

        $user = $request->user();

        $cards = $deliveries
            ->filter(fn (Delivery $d) => $d->status !== Delivery::STATUS_PENDING_DISPATCH || $user?->can('view', $d))
            ->map(function (Delivery $d) use ($user) {
                $authorized = $user !== null && $user->can('view', $d);

                return [
                    'delivery' => $d,
                    'step' => $this->deliveryStep($d),
                    'map' => $authorized && $d->hasValidCoordinates() && filled(config('buyingcore.maps.api_key'))
                        ? ['lat' => (float) $d->latitude, 'lng' => (float) $d->longitude]
                        : null,
                    'authorized' => $authorized,
                ];
            })->values();

        return view('tracking.show', [
            'searched' => true,
            'term' => $term,
            'found' => true,
            'order' => $order,
            'orderStep' => array_search($order->status, self::STEPS, true),
            'steps' => self::STEPS,
            'cards' => $cards,
            'mapsKey' => $cards->contains(fn ($c) => $c['map'] !== null) ? config('buyingcore.maps.api_key') : null,
        ]);
    }

    /** 0 = dispatched, 1 = on the way, 2 = out for delivery, 3 = delivered; null when not dispatched or delayed. */
    private function deliveryStep(Delivery $delivery): ?int
    {
        return match ($delivery->status) {
            Delivery::STATUS_IN_TRANSIT => 1,
            Delivery::STATUS_OUT_FOR_DELIVERY => 2,
            Delivery::STATUS_DELIVERED => 3,
            default => null,
        };
    }
}
