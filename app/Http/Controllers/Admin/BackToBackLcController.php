<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BackToBackLc;
use App\Models\ExportLc;
use App\Services\LcService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BackToBackLcController extends Controller
{
    private const FIELDS = ['lc_number', 'supplier_id', 'purpose', 'issuing_bank', 'amount', 'issue_date', 'expiry_date', 'maturity_date', 'notes'];

    public function store(Request $request, ExportLc $lc, LcService $lcs): RedirectResponse
    {
        $this->authorize('manage', $lc);

        $lcs->addBackToBack($lc, $request->only(self::FIELDS), $request->user());

        return redirect()->route('admin.lc.show', $lc)->with('success', 'Back-to-Back L/C added.');
    }

    public function update(Request $request, BackToBackLc $b2b, LcService $lcs): RedirectResponse
    {
        $lc = $b2b->exportLc;
        $this->authorize('manage', $lc);

        $lcs->updateBackToBack($b2b, $request->only(self::FIELDS), $request->user());

        return redirect()->route('admin.lc.show', $lc)->with('success', 'Back-to-Back L/C updated.');
    }

    public function settle(Request $request, BackToBackLc $b2b, LcService $lcs): RedirectResponse
    {
        $this->authorize('manage', $b2b->exportLc);

        $lcs->settleBackToBack($b2b, $request->input('settled_on'), $request->user());

        return redirect()->route('admin.lc.show', $b2b->export_lc_id)->with('success', 'Back-to-Back L/C marked settled.');
    }

    public function cancel(Request $request, BackToBackLc $b2b, LcService $lcs): RedirectResponse
    {
        $this->authorize('manage', $b2b->exportLc);

        $lcs->cancelBackToBack($b2b, $request->input('reason'), $request->user());

        return redirect()->route('admin.lc.show', $b2b->export_lc_id)->with('success', 'Back-to-Back L/C cancelled.');
    }
}
