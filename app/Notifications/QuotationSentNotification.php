<?php

namespace App\Notifications;

use App\Models\Quotation;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Short notice with a link; prices are only visible after login. */
class QuotationSentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $quotationNumber,
        public readonly string $totalFormatted,
        public readonly string $validUntil,
    ) {
    }

    public static function for(Quotation $quotation): self
    {
        return new self($quotation->quotation_number, Money::format($quotation->total), $quotation->valid_until->format('d M Y'));
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Quotation {$this->quotationNumber}")
            ->greeting("Hello {$notifiable->name},")
            ->line("We have sent you quotation {$this->quotationNumber}, valid until {$this->validUntil}.")
            ->action('View quotation', route('customer.quotations.show', ['quotationNumber' => $this->quotationNumber]));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'quotation_sent',
            'quotation_number' => $this->quotationNumber,
            'message' => "Quotation {$this->quotationNumber} ({$this->totalFormatted}) is ready. It is valid until {$this->validUntil}.",
        ];
    }

    public function failed(Throwable $e): void
    {
        Log::warning('Quotation notification failed', ['quotation_number' => $this->quotationNumber, 'error' => $e::class]);
    }
}
