<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\OnlinePaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class OnlinePaymentController extends Controller
{
    public function start(Request $request, string $invoiceNumber, OnlinePaymentService $service): RedirectResponse
    {
        $invoice = Invoice::query()->forCustomer($request->user())->where('status', Invoice::STATUS_ISSUED)
            ->where('invoice_number', $invoiceNumber)->firstOrFail();
        $this->authorize('view', $invoice);

        try {
            return redirect()->away($service->start($invoice, $request->user()));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
