<?php

declare(strict_types=1);

namespace App\Http\Controllers\Supplier;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\SupplierPortalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Supplier self-service portal.
 * Every query is strictly scoped to the authenticated user's active supplier_id;
 * foreign or draft purchase orders return 404 to prevent IDOR enumeration.
 */
class PortalController extends Controller
{
    /** Statuses visible to suppliers (drafts remain internal). */
    private const VISIBLE = [
        PurchaseOrder::STATUS_ORDERED,
        PurchaseOrder::STATUS_PARTIAL,
        PurchaseOrder::STATUS_RECEIVED,
        PurchaseOrder::STATUS_CANCELLED,
    ];

    /** Statuses in which a supplier may still confirm/update a promised delivery date. */
    private const CONFIRMABLE = [
        PurchaseOrder::STATUS_ORDERED,
        PurchaseOrder::STATUS_PARTIAL,
    ];

    public function dashboard(Request $request): View
    {
        $supplier = $this->activeSupplier($request);
        $statusFilter = $request->query('status');

        $orders = PurchaseOrder::query()
            ->where('supplier_id', $supplier->id)
            ->whereIn('status', self::VISIBLE)
            ->withCount('items')
            ->when(
                is_string($statusFilter) && in_array($statusFilter, self::VISIBLE, true),
                fn ($q) => $q->where('status', $statusFilter)
            )
            ->latest('order_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('supplier.dashboard', [
            'orders' => $orders,
            'supplier' => $supplier,
        ]);
    }

    public function show(Request $request, int $purchaseOrder): View
    {
        $supplier = $this->activeSupplier($request);
        $po = $this->own($supplier, $purchaseOrder)->load(['items', 'receipts']);

        return view('supplier.show', [
            'po' => $po,
            'supplier' => $supplier,
        ]);
    }

    public function confirm(Request $request, int $purchaseOrder, SupplierPortalService $service): RedirectResponse
    {
        $supplier = $this->activeSupplier($request);
        $po = $this->own($supplier, $purchaseOrder);

        if (! in_array($po->status, self::CONFIRMABLE, true)) {
            return back()->with('warning', 'Delivery date cannot be changed for a received or cancelled purchase order.');
        }

        $data = $request->validate([
            'promised_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], [
            'promised_date.after_or_equal' => 'The promised delivery date cannot be in the past.',
        ]);

        $service->confirmDelivery($po, $request->user(), $data['promised_date']);

        return back()->with('success', 'Delivery date saved. The buying house can see it.');
    }

    private function activeSupplier(Request $request): Supplier
    {
        $user = $request->user();
        $supplier = $user?->supplier;

        abort_unless($supplier instanceof Supplier && $supplier->is_active, 403, 'Supplier account is inactive.');

        return $supplier;
    }

    private function own(Supplier $supplier, int $id): PurchaseOrder
    {
        return PurchaseOrder::query()
            ->where('supplier_id', $supplier->id)
            ->whereIn('status', self::VISIBLE)
            ->findOrFail($id);
    }
}