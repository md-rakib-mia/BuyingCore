<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Costing;
use App\Models\Enquiry;
use App\Models\Style;
use App\Models\Supplier;
use App\Services\CostingService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Internal cost sheet of a style. Staff only; no customer route reads costings. */
class CostingController extends Controller
{
    public function edit(Request $request, Style $style, \App\Services\BomService $bom): View
    {
        $enquiry = $this->enquiryFor($style);
        $this->authorize('manage', $enquiry);

        $costing = $style->costing()->with('items')->first() ?? new Costing;

        $oldItems = old('items');
        $fromBom = ! is_array($oldItems) && $request->boolean('from_bom') && $style->bomLines()->exists();
        $bomTotals = $bom->totals($style);
        $material = \App\Services\BomService::CATEGORIES;
        $saved = $costing->items->map(fn ($i) => ['category' => $i->category, 'description' => $i->description, 'cost_per_piece' => (string) $i->cost_per_piece]);

        if ($fromBom) {
            // Material lines come from the BOM; non-material lines (cutting, freight, ...) of the saved sheet are kept.
            $oldItems = $style->bomLines()->get()
                ->map(fn ($l) => ['category' => $l->category, 'description' => mb_substr($l->description, 0, 150), 'cost_per_piece' => Money::fromMinor($l->costMinor())])
                ->concat($saved->reject(fn ($r) => in_array($r['category'], $material, true)))
                ->values()->all();
        }

        $rows = is_array($oldItems)
            ? array_values($oldItems)
            : $costing->items->map(fn ($i) => ['category' => $i->category, 'description' => $i->description, 'cost_per_piece' => (string) $i->cost_per_piece])->all();

        $target = min(CostingService::MAX_LINES, max(8, count($rows) + 2));

        while (count($rows) < $target) {
            $rows[] = ['category' => 'fabric', 'description' => '', 'cost_per_piece' => ''];
        }

        return view('admin.costings.form', [
            'style' => $style,
            'enquiry' => $enquiry,
            'costing' => $costing,
            'bomTotals' => $bomTotals,
            'fromBom' => $fromBom,
            'rows' => $rows,
            'factories' => Supplier::query()->factories()->active()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Style $style, CostingService $costings): RedirectResponse
    {
        $enquiry = $this->enquiryFor($style);
        $this->authorize('manage', $enquiry);

        // Rows with no description and no cost are spare rows on the form.
        $items = collect((array) $request->input('items', []))
            ->filter(fn ($r) => is_array($r) && (trim((string) ($r['description'] ?? '')) !== '' || trim((string) ($r['cost_per_piece'] ?? '')) !== ''))
            ->all(); // keys kept, so an error on row 3 is shown on row 3 of the form

        $request->merge(['items' => $items]);

        $data = $request->validate([
            'supplier_id' => ['nullable', 'integer'],
            'margin_percent' => ['required', 'string', 'max:7'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:'.CostingService::MAX_LINES],
            'items.*' => ['array'],
            'items.*.category' => ['required', 'string', 'max:15'],
            'items.*.description' => ['nullable', 'string', 'max:150'],
            'items.*.cost_per_piece' => ['nullable', 'string', 'max:20'],
        ], ['items.required' => 'Add at least one cost line.']);

        $costing = $costings->save($style, $data, $request->user());

        return redirect()->route('admin.enquiries.show', $enquiry)
            ->with('success', "Cost sheet saved: price per piece {$costing->price_per_piece} BDT.");
    }

    private function enquiryFor(Style $style): Enquiry
    {
        return Enquiry::query()->findOrFail($style->enquiry_id);
    }
}
