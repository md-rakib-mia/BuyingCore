<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExportLc;
use App\Models\User;
use App\Services\LcService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Master L/Cs and sales contracts. Guarded by the "commercial" permission (route middleware) and ExportLcPolicy. */
class ExportLcController extends Controller
{
    private const FIELDS = ['lc_number', 'kind', 'customer_id', 'issuing_bank', 'advising_bank', 'currency', 'amount', 'tolerance_percent',
        'issue_date', 'latest_shipment_date', 'expiry_date', 'payment_terms', 'usance_days', 'notes'];

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ExportLc::class);

        $status = in_array($request->query('status'), array_keys(ExportLc::STATUS_LABELS), true) ? $request->query('status') : null;
        $q = trim((string) $request->query('q', ''));

        $lcs = ExportLc::query()->with('customer:id,name')
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('lc_number', 'like', '%'.addcslashes(mb_substr($q, 0, 60), '%_\\').'%')
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', '%'.addcslashes(mb_substr($q, 0, 60), '%_\\').'%'))))
            ->orderByRaw("CASE status WHEN 'open' THEN 0 ELSE 1 END")
            ->orderBy('latest_shipment_date')
            ->paginate(20)->withQueryString();

        return view('admin.lc.index', ['lcs' => $lcs, 'status' => $status, 'q' => $q]);
    }

    public function create(): View
    {
        $this->authorize('create', ExportLc::class);

        return view('admin.lc.form', ['lc' => new ExportLc(['kind' => ExportLc::KIND_MASTER_LC, 'currency' => 'USD', 'tolerance_percent' => '0', 'payment_terms' => ExportLc::TERMS_AT_SIGHT]), 'customers' => $this->customers()]);
    }

    public function store(Request $request, LcService $lcs): RedirectResponse
    {
        $this->authorize('create', ExportLc::class);

        $lc = $lcs->create($request->only(self::FIELDS), $request->user());

        return redirect()->route('admin.lc.show', $lc)->with('success', 'L/C recorded.');
    }

    public function show(ExportLc $lc): View
    {
        $this->authorize('view', $lc);

        $lc->load(['customer:id,name', 'backToBackLcs.supplier:id,name', 'shipments']);

        return view('admin.lc.show', [
            'lc' => $lc,
            'suppliers' => \App\Models\Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'invoiced' => $lc->invoicedMinor(),
            'b2b' => $lc->activeB2bMinor(),
        ]);
    }

    public function edit(ExportLc $lc): View
    {
        $this->authorize('update', $lc);

        return view('admin.lc.form', ['lc' => $lc, 'customers' => $this->customers()]);
    }

    public function update(Request $request, ExportLc $lc, LcService $lcs): RedirectResponse
    {
        $this->authorize('update', $lc);

        $lcs->update($lc, $request->only(self::FIELDS), $request->user());

        return redirect()->route('admin.lc.show', $lc)->with('success', 'L/C updated.');
    }

    public function close(Request $request, ExportLc $lc, LcService $lcs): RedirectResponse
    {
        $this->authorize('manage', $lc);

        $lcs->close($lc, $request->input('reason'), $request->user());

        return redirect()->route('admin.lc.show', $lc)->with('success', 'L/C closed.');
    }

    public function cancel(Request $request, ExportLc $lc, LcService $lcs): RedirectResponse
    {
        $this->authorize('manage', $lc);

        $lcs->cancel($lc, $request->input('reason'), $request->user());

        return redirect()->route('admin.lc.show', $lc)->with('success', 'L/C cancelled.');
    }

    private function customers()
    {
        return User::query()->where('role', User::ROLE_CUSTOMER)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }
}
