<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Material;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Services\MaterialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Raw-material stock. Same "suppliers" permission as purchasing (see ASSUMPTIONS). */
class MaterialController extends Controller
{
    private function gate(Request $request): void
    {
        abort_unless($request->user()?->hasPermission('suppliers'), 403);
    }

    public function index(Request $request): View
    {
        $this->gate($request);

        $q = trim((string) $request->query('q'));
        $materials = Material::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('code', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('name', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->when(array_key_exists((string) $request->query('category'), Material::CATEGORIES), fn ($query) => $query->where('category', $request->query('category')))
            ->when($request->query('low') === '1', fn ($query) => $query->where('reorder_level_milli', '>', 0)->whereColumn('on_hand_milli', '<=', 'reorder_level_milli'))
            ->orderBy('category')->orderBy('name')
            ->paginate(25)->withQueryString();

        return view('admin.materials.index', ['materials' => $materials]);
    }

    public function create(Request $request): View
    {
        $this->gate($request);

        return view('admin.materials.form', ['material' => new Material]);
    }

    public function store(Request $request, MaterialService $service): RedirectResponse
    {
        $this->gate($request);
        $material = $service->create($this->masterInput($request), $request->user());

        return redirect()->route('admin.materials.show', $material)->with('success', 'Material added.');
    }

    public function show(Request $request, Material $material): View
    {
        $this->gate($request);

        return view('admin.materials.show', [
            'material' => $material,
            'movements' => $material->movements()->with(['creator:id,name', 'purchaseOrder:id,po_number', 'order:id,order_number'])->paginate(25),
            'purchaseOrders' => PurchaseOrder::query()->whereIn('status', ['ordered', 'partially_received', 'received'])->latest('id')->limit(100)->get(['id', 'po_number']),
            'orders' => Order::query()->where('status', '!=', Order::STATUS_CANCELLED)->latest('id')->limit(100)->get(['id', 'order_number']),
        ]);
    }

    public function edit(Request $request, Material $material): View
    {
        $this->gate($request);

        return view('admin.materials.form', ['material' => $material]);
    }

    public function update(Request $request, Material $material, MaterialService $service): RedirectResponse
    {
        $this->gate($request);
        $service->update($material, $this->masterInput($request), $request->user());

        return redirect()->route('admin.materials.show', $material)->with('success', 'Material updated.');
    }

    public function toggle(Request $request, Material $material, MaterialService $service): RedirectResponse
    {
        $this->gate($request);
        $service->setActive($material, ! $material->is_active, $request->user());

        return back()->with('success', $material->is_active ? 'Material activated.' : 'Material deactivated.');
    }

    public function receive(Request $request, Material $material, MaterialService $service): RedirectResponse
    {
        $this->gate($request);
        $service->receive($material, $request->validate($this->moveRules(['purchase_order_id' => ['nullable', 'integer']])), $request->user());

        return back()->with('success', 'Stock received.');
    }

    public function issue(Request $request, Material $material, MaterialService $service): RedirectResponse
    {
        $this->gate($request);
        $service->issue($material, $request->validate($this->moveRules(['order_id' => ['nullable', 'integer']])), $request->user());

        return back()->with('success', 'Stock issued.');
    }

    public function adjust(Request $request, Material $material, MaterialService $service): RedirectResponse
    {
        $this->gate($request);
        $service->adjust($material, $request->validate($this->moveRules(['direction' => ['required', 'string', 'max:6']])), $request->user());

        return back()->with('success', 'Adjustment recorded.');
    }

    /** @return array<string, mixed> */
    private function masterInput(Request $request): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'max:20'], 'unit' => ['required', 'string', 'max:10'],
            'reorder_level' => ['nullable', 'string', 'max:12'],
        ]);
    }

    /** @param  array<string, array<int, string>>  $extra */
    private function moveRules(array $extra): array
    {
        return $extra + ['quantity' => ['required', 'string', 'max:12'], 'moved_on' => ['nullable', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:255']];
    }
}
