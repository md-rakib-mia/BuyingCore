<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Explicit "email this invoice to the customer" action, with the PDF attached. Sent synchronously. */
class InvoiceMail extends Mailable
{
    public function __construct(
        public readonly string $customerName,
        public readonly string $invoiceNumber,
        public readonly string $totalFormatted,
        public readonly ?string $dueDate,
        private readonly string $pdfBytes,
    ) {
    }

    public static function forInvoice(Invoice $invoice, string $pdfBytes): self
    {
        $invoice->loadMissing('customer');

        return new self(
            $invoice->customer->name,
            $invoice->invoice_number,
            \App\Support\Money::format($invoice->total),
            $invoice->due_date?->format('d M Y'),
            $pdfBytes,
        );
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Invoice {$this->invoiceNumber} from BuyingCore");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.invoice');
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdfBytes, $this->invoiceNumber.'.pdf')->withMime('application/pdf'),
        ];
    }
}
