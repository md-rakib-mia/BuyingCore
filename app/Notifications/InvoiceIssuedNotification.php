<?php

namespace App\Notifications;

use App\Models\Invoice;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Short notice with a link. The PDF itself is downloaded after login, or emailed by the explicit "Email invoice" action. */
class InvoiceIssuedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $invoiceNumber,
        public readonly string $totalFormatted,
    ) {
    }

    public static function for(Invoice $invoice): self
    {
        return new self($invoice->invoice_number, Money::format($invoice->total));
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Invoice {$this->invoiceNumber} issued")
            ->greeting("Hello {$notifiable->name},")
            ->line("Invoice {$this->invoiceNumber} for {$this->totalFormatted} has been issued.")
            ->action('View invoice', route('customer.invoices.show', ['invoiceNumber' => $this->invoiceNumber]));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'invoice_issued',
            'invoice_number' => $this->invoiceNumber,
            'message' => "Invoice {$this->invoiceNumber} ({$this->totalFormatted}) was issued.",
        ];
    }

    public function failed(Throwable $e): void
    {
        Log::warning('Invoice notification failed', ['invoice_number' => $this->invoiceNumber, 'error' => $e::class]);
    }
}
