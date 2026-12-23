<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Enquiry;
use App\Models\Sample;
use App\Models\Style;
use App\Services\SampleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Sample tracking is internal: staff record what happened; buyers are not given a portal view of it. */
class SampleController extends Controller
{
    public function store(Request $request, Style $style, SampleService $samples): RedirectResponse
    {
        $enquiry = Enquiry::query()->findOrFail($style->enquiry_id);
        $this->authorize('manage', $enquiry);

        $data = $request->validate([
            'sample_type' => ['required', 'string', 'max:15'],
            'supplier_id' => ['nullable', 'integer'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'comments' => ['nullable', 'string', 'max:2000'],
        ]);

        $samples->request($style, $data, $request->user());

        return redirect()->route('admin.enquiries.show', $enquiry)->with('success', 'Sample requested.');
    }

    public function status(Request $request, Sample $sample, SampleService $samples): RedirectResponse
    {
        $style = Style::query()->findOrFail($sample->style_id);
        $this->authorize('manage', Enquiry::query()->findOrFail($style->enquiry_id));

        $data = $request->validate([
            'status' => ['required', 'string', 'max:15'],
            'on_date' => ['nullable', 'date_format:Y-m-d'],
            'comments' => ['nullable', 'string', 'max:2000'],
        ]);

        // One date field on the form: it is the sent date, or the decision date, depending on the new status.
        $data['sent_on'] = $data['on_date'] ?? null;
        $data['decided_on'] = $data['on_date'] ?? null;

        $samples->updateStatus($sample, $data, $request->user());

        return back()->with('success', 'Sample updated.');
    }
}
