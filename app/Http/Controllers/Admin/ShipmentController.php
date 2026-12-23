<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExportLc;
use App\Models\ExportShipment;
use App\Models\Order;
use App\Services\ShipmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Export shipments (commercial invoice + packing list). Guarded by "commercial" (route middleware) and ExportShipmentPolicy. */
class ShipmentController extends Controller
{
    private const HEADER = ['exporter_name', 'exporter_address', 'erc_number', 'consignee_name', 'consignee_address', 'notify_party', 'buyer_po_number',
        'country_of_destination', 'port_of_loading', 'port_of_discharge', 'incoterm', 'freight_term', 'freight_amount', 'insurance_amount',
        'invoice_date', 'exchange_rate', 'order_id', 'lines', 'packing'];

    private const SHIPPING = ['booking_number', 'vessel', 'voyage', 'bl_number', 'bl_date', 'exp_number', 'exp_date', 'ad_bank', 'marks_and_numbers'];

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ExportShipment::class);

        $status = in_array($request->query('status'), array_keys(ExportShipment::STATUS_LABELS), true) ? $request->query('status') : null;

        $shipments = ExportShipment::query()->with(['exportLc:id,lc_number', 'customer:id,name'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')->paginate(20)->withQueryString();

        return view('admin.shipments.index', ['shipments' => $shipments, 'status' => $status]);
    }

    public function create(ExportLc $lc, ShipmentService $shipments): View
    {
        $this->authorize('create', ExportShipment::class);
        abort_unless($lc->isOpen(), 403);

        $lc->loadMissing('customer');

        return view('admin.shipments.form', $this->formData($lc, new ExportShipment($shipments->defaults($lc) + ['currency' => $lc->currency])));
    }

    public function store(Request $request, ExportLc $lc, ShipmentService $shipments): RedirectResponse
    {
        $this->authorize('create', ExportShipment::class);

        $shipment = $shipments->createDraft($lc, $request->only(self::HEADER), $request->user());

        return redirect()->route('admin.shipments.show', $shipment)->with('success', 'Draft saved. Check it, then issue the invoice.');
    }

    public function show(ExportShipment $shipment, ShipmentService $service): View
    {
        $this->authorize('view', $shipment);

        $shipment->load(['exportLc.customer', 'lines', 'packingRows', 'order:id,order_number']);

        return view('admin.shipments.show', [
            'shipment' => $shipment,
            'lc' => $shipment->exportLc,
            'problems' => $shipment->isDraft() ? $service->issueProblems($shipment, $shipment->exportLc) : [],
            'totals' => $shipment->packingTotals(),
        ]);
    }

    public function edit(ExportShipment $shipment): View
    {
        $this->authorize('update', $shipment);

        $shipment->load(['exportLc.customer', 'lines', 'packingRows']);

        return view('admin.shipments.form', $this->formData($shipment->exportLc, $shipment));
    }

    public function update(Request $request, ExportShipment $shipment, ShipmentService $shipments): RedirectResponse
    {
        $this->authorize('update', $shipment);

        $shipments->updateDraft($shipment, $request->only(self::HEADER), $request->user());

        return redirect()->route('admin.shipments.show', $shipment)->with('success', 'Draft updated.');
    }

    public function issue(Request $request, ExportShipment $shipment, ShipmentService $shipments): RedirectResponse
    {
        $this->authorize('issue', $shipment);

        $issued = $shipments->issue($shipment, $request->user());

        return redirect()->route('admin.shipments.show', $issued)->with('success', 'Invoice '.$issued->invoice_number.' issued.');
    }

    public function shipping(Request $request, ExportShipment $shipment, ShipmentService $shipments): RedirectResponse
    {
        $this->authorize('ship', $shipment);

        $done = $shipments->recordShipping($shipment, $request->only(self::SHIPPING), $request->input('action') === 'ship', $request->user());

        return redirect()->route('admin.shipments.show', $done)->with('success', $done->isShipped() ? 'Marked as shipped.' : 'Shipping details saved.');
    }

    public function cancel(Request $request, ExportShipment $shipment, ShipmentService $shipments): RedirectResponse
    {
        $this->authorize('cancel', $shipment);

        $shipments->cancel($shipment, $request->input('reason'), $request->user());

        return redirect()->route('admin.shipments.show', $shipment)->with('success', 'Shipment cancelled. The L/C value is released.');
    }

    /** @return array<string, mixed> */
    private function formData(ExportLc $lc, ExportShipment $shipment): array
    {
        return [
            'lc' => $lc,
            'shipment' => $shipment,
            'orders' => Order::query()->where('customer_id', $lc->customer_id)->orderByDesc('id')->limit(100)->get(['id', 'order_number']),
            'remaining' => $lc->remainingMinor($shipment->exists ? $shipment->id : null),
        ];
    }
}
