<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PurchaseOrderRequest;
use App\Http\Requests\Admin\PurchasePaymentRequest;
use App\Http\Requests\Admin\PurchaseReceiveRequest;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PurchaseOrderController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', PurchaseOrder::class);

        $orders = PurchaseOrder::query()
            ->with('supplier')
            ->status($request->query('status'))
            ->when($request->query('supplier'), fn ($q, $id) => $q->where('supplier_id', (int) $id))
            ->when($request->query('payment') === 'unpaid', fn ($q) => $q->whereIn('payment_status', ['unpaid', 'partial'])->whereIn('status', ['ordered', 'partially_received', 'received']))
            ->latest('order_date')->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.purchases.index', [
            'purchaseOrders' => $orders,
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', PurchaseOrder::class);

        $po = new PurchaseOrder(['order_date' => today(), 'supplier_id' => $request->integer('supplier') ?: null]);

        return view('admin.purchases.form', $this->formData($po, collect([['description' => '', 'unit' => 'pcs', 'quantity' => '', 'unit_cost' => '']])));
    }

    public function store(PurchaseOrderRequest $request, PurchaseService $purchases): RedirectResponse
    {
        $po = $purchases->createDraft($request->validated(), $request->user());

        return redirect()->route('admin.purchases.show', $po)->with('success', 'Draft purchase order '.$po->po_number.' created.');
    }

    public function show(PurchaseOrder $purchaseOrder): View
    {
        $this->authorize('view', $purchaseOrder);

        $purchaseOrder->load(['supplier', 'order', 'creator', 'items', 'receipts.item', 'receipts.receiver', 'payments.recorder']);

        return view('admin.purchases.show', ['po' => $purchaseOrder]);
    }

    public function edit(PurchaseOrder $purchaseOrder): View
    {
        $this->authorize('update', $purchaseOrder);

        $lines = $purchaseOrder->items()->get()->map(fn ($i) => [
            'description' => $i->description, 'unit' => $i->unit, 'quantity' => (string) $i->quantity, 'unit_cost' => (string) $i->unit_cost,
        ]);

        return view('admin.purchases.form', $this->formData($purchaseOrder, $lines));
    }

    public function update(PurchaseOrderRequest $request, PurchaseOrder $purchaseOrder, PurchaseService $purchases): RedirectResponse
    {
        $purchases->updateDraft($purchaseOrder, $request->validated(), $request->user());

        return redirect()->route('admin.purchases.show', $purchaseOrder)->with('success', 'Purchase order updated.');
    }

    public function place(Request $request, PurchaseOrder $purchaseOrder, PurchaseService $purchases): RedirectResponse
    {
        $this->authorize('place', $purchaseOrder);

        $purchases->markOrdered($purchaseOrder, $request->user());

        return back()->with('success', 'Purchase order placed with the supplier.');
    }

    public function receive(PurchaseReceiveRequest $request, PurchaseOrder $purchaseOrder, PurchaseService $purchases): RedirectResponse
    {
        $data = $request->validated();
        $po = $purchases->receive($purchaseOrder, $data['quantities'], $data['received_on'], $request->user());

        return back()->with('success', $po->status === PurchaseOrder::STATUS_RECEIVED ? 'All goods received. The purchase order is complete.' : 'Goods receipt recorded.');
    }

    public function pay(PurchasePaymentRequest $request, PurchaseOrder $purchaseOrder, PurchaseService $purchases): RedirectResponse
    {
        $purchases->recordPayment($purchaseOrder, $request->validated(), $request->user());

        return back()->with('success', 'Supplier payment recorded.');
    }

    public function cancel(Request $request, PurchaseOrder $purchaseOrder, PurchaseService $purchases): RedirectResponse
    {
        $this->authorize('cancel', $purchaseOrder);

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $purchases->cancel($purchaseOrder, $data['reason'], $request->user());

        return back()->with('success', 'Purchase order cancelled.');
    }

    /** @param  \Illuminate\Support\Collection<int, array<string, string>>  $lines */
    private function formData(PurchaseOrder $po, $lines): array
    {
        return [
            'po' => $po,
            'lines' => $lines,
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            // Order numbers only: no customer details are shown to purchasing staff.
            'customerOrders' => Order::query()->where('status', '!=', Order::STATUS_CANCELLED)->latest('id')->limit(200)->get(['id', 'order_number']),
        ];
    }
}
