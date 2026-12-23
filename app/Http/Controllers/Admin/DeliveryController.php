<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DeliveryRequest;
use App\Http\Requests\Admin\DeliveryStatusRequest;
use App\Models\Delivery;
use App\Models\Order;
use App\Services\DeliveryService;
use App\Services\DocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class DeliveryController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Delivery::class);

        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', 'string', 'in:'.implode(',', Delivery::STATUSES)],
            'delayed' => ['nullable', 'boolean'],
        ]);

        $deliveries = Delivery::query()->with('order:id,order_number,customer_name')
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where(function ($w) use ($term) {
                $w->where('challan_number', 'like', "%{$term}%")->orWhere('tracking_code', 'like', "%{$term}%")
                    ->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', "%{$term}%"));
            }))
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($request->boolean('delayed'), fn ($q) => $q->delayed())
            ->latest('id')->paginate(15)->withQueryString();

        return view('admin.deliveries.index', ['deliveries' => $deliveries, 'filters' => $data, 'statuses' => Delivery::LABELS]);
    }

    public function create(Order $order, DeliveryService $deliveries): View
    {
        $this->authorize('create', Delivery::class);

        $order->load('items');

        return view('admin.deliveries.create', [
            'order' => $order,
            'lines' => $order->items->map(fn ($item) => ['item' => $item, 'available' => $deliveries->availableToDeliver($item)]),
            'couriers' => config('buyingcore.courier_options'),
            'blocked' => in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_DELIVERED], true),
        ]);
    }

    public function store(DeliveryRequest $request, Order $order, DeliveryService $deliveries): RedirectResponse
    {
        $delivery = $deliveries->create($order, $request->validated(), $request->user());

        return redirect()->route('admin.deliveries.show', $delivery)->with('success', "Delivery {$delivery->challan_number} created.");
    }

    public function show(Delivery $delivery): View
    {
        $this->authorize('view', $delivery);

        $delivery->load(['order.customer:id,name', 'items.orderItem', 'creator:id,name']);

        return view('admin.deliveries.show', [
            'delivery' => $delivery,
            'nextStatuses' => Delivery::TRANSITIONS[$delivery->status] ?? [],
            'labels' => Delivery::LABELS,
            'mapsKey' => $delivery->hasValidCoordinates() ? config('buyingcore.maps.api_key') : null,
        ]);
    }

    public function edit(Delivery $delivery): View
    {
        $this->authorize('update', $delivery);

        return view('admin.deliveries.edit', ['delivery' => $delivery->load('order'), 'couriers' => config('buyingcore.courier_options')]);
    }

    public function update(DeliveryRequest $request, Delivery $delivery, DeliveryService $deliveries): RedirectResponse
    {
        $this->authorize('update', $delivery);

        $deliveries->update($delivery, $request->validated(), $request->user());

        return redirect()->route('admin.deliveries.show', $delivery)->with('success', 'Delivery updated.');
    }

    public function status(DeliveryStatusRequest $request, Delivery $delivery, DeliveryService $deliveries): RedirectResponse
    {
        $data = $request->validated();
        $status = $data['status'];
        unset($data['status']);

        $deliveries->updateStatus($delivery, $status, $request->user(), array_filter($data, fn ($v) => $v !== null && $v !== ''));

        return back()->with('success', 'Delivery status updated.');
    }

    public function challan(Delivery $delivery, DocumentService $documents): View
    {
        $this->authorize('view', $delivery);

        return view('documents.challan', $documents->challan($delivery));
    }

    public function challanPdf(Delivery $delivery, DocumentService $documents): Response
    {
        $this->authorize('view', $delivery);

        return $documents->pdfResponse($documents->pdf('documents.challan', $documents->challan($delivery, true)), 'challan-'.$delivery->challan_number);
    }
}
