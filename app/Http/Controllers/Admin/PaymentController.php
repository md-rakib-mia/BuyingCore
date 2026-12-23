<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaymentRequest;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\InvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function store(PaymentRequest $request, Invoice $invoice, InvoiceService $invoices): RedirectResponse
    {
        $invoices->recordPayment($invoice, $request->validated(), $request->user());

        return redirect()->route('admin.invoices.show', $invoice)->with('success', 'Payment recorded.');
    }

    public function reverse(Request $request, Invoice $invoice, Payment $payment, InvoiceService $invoices): RedirectResponse
    {
        $this->authorize('recordPayment', $invoice);

        // The payment must belong to this invoice; anything else is a 404.
        abort_unless($payment->invoice_id === $invoice->id, 404);

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $invoices->reversePayment($payment, $data['reason'], $request->user());

        return redirect()->route('admin.invoices.show', $invoice)->with('success', 'Payment reversed. A negative entry was added; the original stays on record.');
    }
}
