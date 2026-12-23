<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SupplierRequest;
use App\Models\Supplier;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Supplier::class);

        $suppliers = Supplier::query()
            ->search($request->query('q'))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->query('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->withCount('purchaseOrders')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.suppliers.index', ['suppliers' => $suppliers]);
    }

    public function create(): View
    {
        $this->authorize('create', Supplier::class);

        return view('admin.suppliers.form', ['supplier' => new Supplier(['is_active' => true])]);
    }

    public function store(SupplierRequest $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();
        $supplier = new Supplier(\Illuminate\Support\Arr::except($data, ['type']));
        $supplier->forceFill(['type' => $data['type'], 'is_active' => true])->save();

        $audit->log('supplier.created', $supplier, ['name' => $supplier->name], $request->user());

        return redirect()->route('admin.suppliers.show', $supplier)->with('success', 'Supplier added.');
    }

    public function show(Supplier $supplier): View
    {
        $this->authorize('view', $supplier);

        $supplier->load(['certificates', 'logins', 'purchaseOrders' => fn ($q) => $q->latest('order_date')->latest('id')->limit(20)]);

        return view('admin.suppliers.show', ['supplier' => $supplier, 'compliance' => $supplier->isFactory() ? app(\App\Services\FactoryComplianceService::class)->complianceStatus($supplier) : null]);
    }

    public function edit(Supplier $supplier): View
    {
        $this->authorize('update', $supplier);

        return view('admin.suppliers.form', ['supplier' => $supplier]);
    }

    public function update(SupplierRequest $request, Supplier $supplier, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();
        $supplier->fill(\Illuminate\Support\Arr::except($data, ['type']));
        $supplier->forceFill(['type' => $data['type']])->save();

        $audit->log('supplier.updated', $supplier, ['name' => $supplier->name], $request->user());

        return redirect()->route('admin.suppliers.show', $supplier)->with('success', 'Supplier updated.');
    }

    public function toggle(Request $request, Supplier $supplier, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('toggle', $supplier);

        $supplier->forceFill(['is_active' => ! $supplier->is_active])->save();

        $audit->log($supplier->is_active ? 'supplier.activated' : 'supplier.deactivated', $supplier, ['name' => $supplier->name], $request->user());

        return back()->with('success', $supplier->is_active ? 'Supplier activated.' : 'Supplier deactivated. Existing purchase orders are unaffected.');
    }
}
