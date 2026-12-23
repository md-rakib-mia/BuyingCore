<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StyleRequest;
use App\Models\Enquiry;
use App\Models\Style;
use App\Services\EnquiryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StyleController extends Controller
{
    public function store(StyleRequest $request, Enquiry $enquiry, EnquiryService $enquiries): RedirectResponse
    {
        $style = $enquiries->addStyle($enquiry, $request->validated(), $request->user());

        return redirect()->route('admin.enquiries.show', $enquiry)->with('success', "Style \"{$style->name}\" added.");
    }

    public function edit(Style $style): View
    {
        $enquiry = Enquiry::query()->findOrFail($style->enquiry_id);
        $this->authorize('update', $enquiry);

        return view('admin.styles.form', ['style' => $style, 'enquiry' => $enquiry]);
    }

    public function update(StyleRequest $request, Style $style, EnquiryService $enquiries): RedirectResponse
    {
        $enquiries->updateStyle($style, $request->validated(), $request->user());

        return redirect()->route('admin.enquiries.show', $style->enquiry_id)->with('success', 'Style updated.');
    }

    public function destroy(Request $request, Style $style, EnquiryService $enquiries): RedirectResponse
    {
        $enquiry = Enquiry::query()->findOrFail($style->enquiry_id);
        $this->authorize('update', $enquiry);

        $enquiries->deleteStyle($style, $request->user());

        return redirect()->route('admin.enquiries.show', $enquiry)->with('success', 'Style removed.');
    }
}
