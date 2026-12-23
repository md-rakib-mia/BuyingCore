<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\QuotationRequest;
use App\Models\Enquiry;
use App\Models\Quotation;
use App\Services\QuotationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QuotationController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Quotation::class);

        $status = $request->query('status');

        $quotations = Quotation::query()
            ->with(['enquiry:id,enquiry_number,title', 'customer:id,name'])
            ->when(is_string($status) && array_key_exists($status, Quotation::LABELS), fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.quotations.index', ['quotations' => $quotations]);
    }

    public function create(Enquiry $enquiry): View
    {
        $this->authorize('manage', $enquiry);

        $quotation = new Quotation(['valid_until' => today()->addDays(14)]);

        return view('admin.quotations.form', $this->formData($enquiry, $quotation, []));
    }

    public function store(QuotationRequest $request, Enquiry $enquiry, QuotationService $quotations): RedirectResponse
    {
        $quotation = $quotations->createDraft($enquiry, $request->validated(), $request->user());

        return redirect()->route('admin.quotations.show', $quotation)->with('success', 'Draft quotation '.$quotation->quotation_number.' saved.');
    }

    public function show(Quotation $quotation): View
    {
        $this->authorize('view', $quotation);

        $quotation->load(['enquiry', 'customer', 'creator', 'order', 'items']);

        return view('admin.quotations.show', ['quotation' => $quotation]);
    }

    public function edit(Quotation $quotation): View
    {
        $this->authorize('update', $quotation);

        $enquiry = Enquiry::query()->findOrFail($quotation->enquiry_id);
        $existing = $quotation->items()->get()->keyBy('style_id');

        return view('admin.quotations.form', $this->formData($enquiry, $quotation, $existing->all()));
    }

    public function update(QuotationRequest $request, Quotation $quotation, QuotationService $quotations): RedirectResponse
    {
        $quotations->updateDraft($quotation, $request->validated(), $request->user());

        return redirect()->route('admin.quotations.show', $quotation)->with('success', 'Quotation updated.');
    }

    public function send(Request $request, Quotation $quotation, QuotationService $quotations): RedirectResponse
    {
        $this->authorize('send', $quotation);

        $quotations->send($quotation, $request->user());

        return back()->with('success', 'Quotation sent to the buyer.');
    }

    /** Staff record an answer the buyer gave by phone or email. */
    public function decide(Request $request, Quotation $quotation, QuotationService $quotations): RedirectResponse
    {
        $this->authorize('decideOnBehalf', $quotation);

        $data = $request->validate([
            'decision' => ['required', 'in:accepted,rejected'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $quotations->decide($quotation, $data['decision'], 'staff', $data['note'] ?? null, $request->user());

        return back()->with('success', 'The buyer\'s answer was recorded.');
    }

    public function convert(Request $request, Quotation $quotation, QuotationService $quotations): RedirectResponse
    {
        $this->authorize('convert', $quotation);

        $data = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:120'],
            'delivery_address' => ['required', 'string', 'max:500'],
            'contact_number' => ['required', 'string', 'max:20'],
            'requested_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'below_moq_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $order = $quotations->convertToOrder($quotation, $data, $request->user());

        return redirect()->route('admin.orders.show', $order)->with('success', 'Order '.$order->order_number.' created from the quotation.');
    }

    /**
     * @param  array<int, \App\Models\QuotationItem>  $existing  keyed by style id
     */
    private function formData(Enquiry $enquiry, Quotation $quotation, array $existing): array
    {
        $enquiry->load('styles.costing');

        return [
            'enquiry' => $enquiry,
            'quotation' => $quotation,
            'existing' => $existing,
        ];
    }
}
