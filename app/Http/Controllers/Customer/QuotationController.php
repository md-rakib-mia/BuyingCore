<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Quotation;
use App\Services\QuotationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A buyer reads and answers their own quotations. Drafts do not exist for them (404), and no
 * cost sheet is loaded: they see styles, quantities and prices only.
 */
class QuotationController extends Controller
{
    public function show(Request $request, string $quotationNumber): View
    {
        $quotation = $this->find($request, $quotationNumber);
        $this->authorize('view', $quotation);

        $quotation->load(['enquiry:id,enquiry_number,title', 'items']);

        $order = $quotation->order_id === null
            ? null
            : Order::query()->forCustomer($request->user())->whereKey($quotation->order_id)->first(['id', 'order_number']);

        return view('customer.quotations.show', [
            'quotation' => $quotation,
            'order' => $order,
            'canDecide' => $request->user()->can('decide', $quotation),
        ]);
    }

    public function decide(Request $request, string $quotationNumber, QuotationService $quotations): RedirectResponse
    {
        $quotation = $this->find($request, $quotationNumber);
        $this->authorize('decide', $quotation);

        $data = $request->validate([
            'decision' => ['required', 'in:accepted,rejected'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $quotations->decide($quotation, $data['decision'], 'customer', $data['note'] ?? null, $request->user());

        return redirect()->route('customer.quotations.show', ['quotationNumber' => $quotation->quotation_number])
            ->with('success', $data['decision'] === 'accepted'
                ? 'Thank you. You accepted the quotation; our team will confirm the order with you.'
                : 'You declined the quotation.');
    }

    private function find(Request $request, string $quotationNumber): Quotation
    {
        return Quotation::query()->forCustomer($request->user())->visibleToCustomer()
            ->where('quotation_number', $quotationNumber)->firstOrFail();
    }
}
