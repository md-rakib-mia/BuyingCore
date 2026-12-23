<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductionEntryRequest;
use App\Models\Order;
use App\Models\ProductionEntry;
use App\Models\User;
use App\Services\ProductionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ProductionController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', ProductionEntry::class);

        $orders = Order::query()->whereIn('status', [Order::STATUS_PLACED, Order::STATUS_IN_PRODUCTION, Order::STATUS_READY])
            ->with('items')->orderBy('requested_date')->paginate(15);

        $produced = ProductionEntry::query()->whereIn('order_id', $orders->pluck('id'))
            ->selectRaw('order_id, SUM(produced_quantity) as produced')->groupBy('order_id')->pluck('produced', 'order_id');

        return view('admin.production.index', ['orders' => $orders, 'produced' => $produced]);
    }

    public function show(Order $order, ProductionService $production): View
    {
        $this->authorize('viewAny', ProductionEntry::class);

        $order->load(['items', 'productionEntries.assignee:id,name']);

        return view('admin.production.order', [
            'order' => $order,
            'progress' => $order->items->mapWithKeys(fn ($item) => [$item->id => $production->itemProgress($item)]),
            'staff' => User::query()->privileged()->active()->orderBy('name')->get(['id', 'name']),
            'statuses' => ProductionEntry::STATUSES,
            'editable' => in_array($order->status, [Order::STATUS_PLACED, Order::STATUS_IN_PRODUCTION], true),
        ]);
    }

    public function store(ProductionEntryRequest $request, Order $order, ProductionService $production): RedirectResponse
    {
        $production->create($order, $request->validated(), $request->user());

        return back()->with('success', 'Production entry added.');
    }

    public function update(ProductionEntryRequest $request, ProductionEntry $entry, ProductionService $production): RedirectResponse
    {
        $this->authorize('update', $entry);

        $production->update($entry, $request->validated(), $request->user());

        return back()->with('success', 'Production entry updated.');
    }

    public function destroy(ProductionEntry $entry, ProductionService $production): RedirectResponse
    {
        $this->authorize('delete', $entry);

        $production->delete($entry, request()->user());

        return back()->with('success', 'Production entry removed.');
    }
}
