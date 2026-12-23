<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\DocumentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Customers see their own issued (or cancelled) invoices, never drafts. */
class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $invoices = Invoice::query()->forCustomer($request->user())->where('status', '!=', Invoice::STATUS_DRAFT)
            ->with('order:id,order_number')->latest('id')->paginate(10);

        $online = app(\App\Services\OnlinePaymentService::class);
        $attempt = is_string($request->query('tx'))
            ? \App\Models\GatewayPayment::query()->where('tran_id', $request->query('tx'))->where('user_id', $request->user()->id)->with('invoice:id,invoice_number')->first()
            : null;

        return view('customer.invoices.index', ['invoices' => $invoices, 'online' => $online, 'attempt' => $attempt]);
    }

    public function show(Request $request, string $invoiceNumber, DocumentService $documents): View
    {
        $invoice = $this->find($request, $invoiceNumber);
        $this->authorize('view', $invoice);

        return view('documents.invoice', $documents->invoice($invoice));
    }

    public function pdf(Request $request, string $invoiceNumber, DocumentService $documents): Response
    {
        $invoice = $this->find($request, $invoiceNumber);
        $this->authorize('view', $invoice);

        return $documents->pdfResponse($documents->pdf('documents.invoice', $documents->invoice($invoice, true)), $invoice->invoice_number);
    }

    private function find(Request $request, string $invoiceNumber): Invoice
    {
        return Invoice::query()->forCustomer($request->user())->where('status', '!=', Invoice::STATUS_DRAFT)
            ->where('invoice_number', $invoiceNumber)->firstOrFail();
    }
}
