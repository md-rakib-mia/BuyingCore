<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancelOrderRequest;
use App\Http\Requests\Admin\InvoiceDraftRequest;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\AmountInWords;
use App\Services\DocumentService;
use App\Services\InvoiceService;
use App\Services\Notifier;
use App\Support\MailOutcome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Invoice::class);

        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', 'string', 'in:'.implode(',', [Invoice::STATUS_DRAFT, Invoice::STATUS_ISSUED, Invoice::STATUS_CANCELLED])],
            'payment_status' => ['nullable', 'string', 'in:'.implode(',', [Invoice::PAYMENT_UNPAID, Invoice::PAYMENT_PARTIAL, Invoice::PAYMENT_PAID])],
            'overdue' => ['nullable', 'boolean'],
        ]);

        $invoices = Invoice::query()->with(['order:id,order_number', 'customer:id,name'])
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where(function ($w) use ($term) {
                $w->where('invoice_number', 'like', "%{$term}%")
                    ->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', "%{$term}%"))
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$term}%"));
            }))
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($data['payment_status'] ?? null, fn ($q, $s) => $q->where('payment_status', $s))
            ->when($request->boolean('overdue'), fn ($q) => $q->overdue())
            ->latest('id')->paginate(15)->withQueryString();

        return view('admin.invoices.index', ['invoices' => $invoices, 'filters' => $data]);
    }

    public function create(Order $order, InvoiceService $invoices): View
    {
        $this->authorize('create', Invoice::class);

        return view('admin.invoices.create', [
            'order' => $order->load('customer:id,name'),
            'lines' => $invoices->eligibleLines($order)->each(fn (array $line) => $line['delivery_item']->loadMissing(['orderItem', 'delivery'])),
            'defaultDueDays' => (int) Setting::get('invoice_due_days', config('buyingcore.invoice.default_due_days')),
            'staff' => $this->staff(),
        ]);
    }

    public function store(InvoiceDraftRequest $request, Order $order, InvoiceService $invoices): RedirectResponse
    {
        $invoice = $invoices->createDraft($order, $request->validated(), $request->user());

        return redirect()->route('admin.invoices.show', $invoice)->with('success', 'Draft invoice created. Review it, then issue it.');
    }

    public function show(Invoice $invoice, AmountInWords $words): View
    {
        $this->authorize('view', $invoice);

        $invoice->load(['items', 'payments.recorder:id,name', 'payments.reversal', 'order', 'customer:id,name,email', 'preparer:id,name', 'checker:id,name', 'authorizer:id,name']);

        return view('admin.invoices.show', [
            'invoice' => $invoice,
            'methods' => config('buyingcore.payment_methods'),
            'canPay' => $invoice->isIssued() && $invoice->balance() !== '0.00',
            'amountInWords' => $invoice->isIssued() ? $words->toWords($invoice->total) : null,
        ]);
    }

    public function edit(Invoice $invoice): View
    {
        $this->authorize('update', $invoice);

        return view('admin.invoices.edit', ['invoice' => $invoice->load('items'), 'staff' => $this->staff()]);
    }

    public function update(InvoiceDraftRequest $request, Invoice $invoice, InvoiceService $invoices): RedirectResponse
    {
        $this->authorize('update', $invoice);

        $invoices->updateDraft($invoice, $request->safe()->except('delivery_item_ids'), $request->user());

        return redirect()->route('admin.invoices.show', $invoice)->with('success', 'Draft updated.');
    }

    public function issue(Request $request, Invoice $invoice, InvoiceService $invoices): RedirectResponse
    {
        $this->authorize('issue', $invoice);

        $invoice = $invoices->issue($invoice, $request->user());

        return redirect()->route('admin.invoices.show', $invoice)->with('success', "Invoice {$invoice->invoice_number} issued. A notification email to the customer is {$this->outcomeNote()}; this is not a delivery confirmation. Use \"Email invoice\" to send the PDF.");
    }

    public function cancel(CancelOrderRequest $request, Invoice $invoice, InvoiceService $invoices): RedirectResponse
    {
        $this->authorize('cancel', $invoice);

        $invoices->cancel($invoice, $request->user(), $request->validated('reason'));

        return back()->with('success', 'Invoice cancelled.');
    }

    public function html(Invoice $invoice, DocumentService $documents): View
    {
        $this->authorize('view', $invoice);

        return view('documents.invoice', $documents->invoice($invoice));
    }

    public function pdf(Invoice $invoice, DocumentService $documents): Response
    {
        $this->authorize('view', $invoice);

        return $documents->pdfResponse($documents->pdf('documents.invoice', $documents->invoice($invoice, true)), $invoice->invoice_number);
    }

    /** Emails the PDF to the customer and reports what actually happened (never "delivered"). */
    public function email(Invoice $invoice, DocumentService $documents, Notifier $notifier): RedirectResponse
    {
        $this->authorize('email', $invoice);

        $invoice->loadMissing('customer');
        $outcome = $notifier->emailInvoice($invoice, $documents->pdf('documents.invoice', $documents->invoice($invoice, true)));

        return back()->with($outcome === MailOutcome::Sent ? 'success' : 'warning', match ($outcome) {
            MailOutcome::Sent => 'Invoice email '.$outcome->label().'. Delivery to the inbox is not confirmed by the system.',
            default => 'Invoice email '.$outcome->label().'.',
        });
    }

    private function outcomeNote(): string
    {
        return config('queue.default') === 'sync' ? 'handed to the mail server' : 'queued for sending';
    }

    private function staff()
    {
        return User::query()->privileged()->active()->orderBy('name')->get(['id', 'name']);
    }
}
