<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Enquiry;
use App\Models\Style;
use App\Models\StyleFile;
use App\Services\BomService;
use App\Services\TechPackService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Tech pack files and bill of materials of a style. Staff only: the enquiry "manage" ability (merchandising permission). */
class StyleTechPackController extends Controller
{
    public function edit(Style $style, BomService $bom): View
    {
        $enquiry = $this->enquiryFor($style);
        $this->authorize('manage', $enquiry);

        $oldLines = old('lines');
        $rows = is_array($oldLines)
            ? array_values($oldLines)
            : $style->bomLines()->get()->map(fn ($l) => [
                'category' => $l->category, 'description' => $l->description, 'unit' => $l->unit, 'consumption' => rtrim(rtrim((string) $l->consumption, '0'), '.'),
                'wastage_percent' => rtrim(rtrim((string) $l->wastage_percent, '0'), '.'), 'unit_price' => rtrim(rtrim((string) $l->unit_price, '0'), '.'),
            ])->all();

        $target = min(BomService::MAX_LINES, max(8, count($rows) + 2));

        while (count($rows) < $target) {
            $rows[] = ['category' => 'fabric', 'description' => '', 'unit' => 'kg', 'consumption' => '', 'wastage_percent' => '', 'unit_price' => ''];
        }

        $lines = $style->bomLines()->get();

        return view('admin.styles.techpack', [
            'style' => $style,
            'enquiry' => $enquiry,
            'files' => $style->files()->with('uploader:id,name')->get(),
            'rows' => $rows,
            'lineCosts' => $lines->mapWithKeys(fn ($l) => [$l->id => Money::fromMinor($l->costMinor())]),
            'totals' => $bom->totals($style),
            'locked' => in_array($enquiry->status, [Enquiry::STATUS_CONVERTED, Enquiry::STATUS_CLOSED], true),
        ]);
    }

    public function saveBom(Request $request, Style $style, BomService $bom): RedirectResponse
    {
        $this->authorize('manage', $this->enquiryFor($style));

        // Rows with nothing typed are spare rows on the form; keys are kept so errors show on the right row.
        $lines = collect((array) $request->input('lines', []))
            ->filter(fn ($r) => is_array($r) && (trim((string) ($r['description'] ?? '')) !== '' || trim((string) ($r['consumption'] ?? '')) !== '' || trim((string) ($r['unit_price'] ?? '')) !== ''))
            ->all();

        $total = $bom->save($style, ['lines' => $lines], $request->user());

        return redirect()->route('admin.techpack.edit', $style)->with('success', 'BOM saved: material cost '.Money::fromMinor($total).' BDT per piece.');
    }

    public function upload(Request $request, Style $style, TechPackService $files): RedirectResponse
    {
        $this->authorize('manage', $this->enquiryFor($style));

        $files->upload($style, $request->file('file'), $request->input('kind'), $request->user());

        return redirect()->route('admin.techpack.edit', $style)->with('success', 'File uploaded.');
    }

    public function download(StyleFile $file, TechPackService $files): StreamedResponse
    {
        $style = Style::query()->findOrFail($file->style_id);
        $this->authorize('manage', $this->enquiryFor($style));

        abort_unless(Storage::disk('local')->exists($file->stored_path), 404);

        return Storage::disk('local')->download($file->stored_path, $files->downloadName($file), [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function destroy(Request $request, StyleFile $file, TechPackService $files): RedirectResponse
    {
        $style = Style::query()->findOrFail($file->style_id);
        $this->authorize('manage', $this->enquiryFor($style));

        $files->delete($file, $request->user());

        return redirect()->route('admin.techpack.edit', $style)->with('success', 'File deleted.');
    }

    private function enquiryFor(Style $style): Enquiry
    {
        return Enquiry::query()->findOrFail($style->enquiry_id);
    }
}
