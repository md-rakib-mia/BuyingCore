<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FactoryCertificate;
use App\Models\Supplier;
use App\Services\FactoryComplianceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FactoryComplianceController extends Controller
{
    public function capacity(Request $request, Supplier $supplier, FactoryComplianceService $service): RedirectResponse
    {
        $this->authorize('update', $supplier);

        $data = $request->validate([
            'lines_count' => ['nullable', 'string', 'max:10'],
            'workers_count' => ['nullable', 'string', 'max:10'],
            'daily_capacity_pcs' => ['nullable', 'string', 'max:10'],
        ]);
        $service->updateCapacity($supplier, $data, $request->user());

        return back()->with('success', 'Capacity saved.');
    }

    public function addCertificate(Request $request, Supplier $supplier, FactoryComplianceService $service): RedirectResponse
    {
        $this->authorize('update', $supplier);

        $data = $request->validate([
            'type' => ['required', 'string', 'max:60'],
            'reference' => ['required', 'string', 'max:80'],
            'issued_on' => ['nullable', 'date_format:Y-m-d'],
            'expires_on' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $service->addCertificate($supplier, $data, $request->user());

        return back()->with('success', 'Certificate added.');
    }

    public function removeCertificate(Request $request, Supplier $supplier, FactoryCertificate $certificate, FactoryComplianceService $service): RedirectResponse
    {
        $this->authorize('update', $supplier);
        $service->removeCertificate($supplier, $certificate, $request->user());

        return back()->with('success', 'Certificate removed.');
    }
}
