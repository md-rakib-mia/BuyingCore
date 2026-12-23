<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Queue-compatible: with QUEUE_CONNECTION=sync it runs inside the request (no worker needed);
 * with database/redis a worker must run. The in-app record is created first so it exists even when
 * the SMTP server is down.
 */
class OrderPlacedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $orderNumber,
        public readonly int $totalQuantity,
    ) {
    }

    public static function for(Order $order): self
    {
        return new self($order->order_number, $order->totalQuantity());
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Order {$this->orderNumber} received")
            ->greeting("Hello {$notifiable->name},")
            ->line("We received your order {$this->orderNumber} for {$this->totalQuantity} pieces.")
            ->line('You can follow its progress at any time from your account.')
            ->action('View order', route('customer.orders.show', ['orderNumber' => $this->orderNumber]));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'order_placed',
            'order_number' => $this->orderNumber,
            'message' => "Your order {$this->orderNumber} was placed.",
        ];
    }

    public function failed(Throwable $e): void
    {
        Log::warning('Order placed notification failed', ['order_number' => $this->orderNumber, 'error' => $e::class]);
    }
}
