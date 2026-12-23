<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

class OrderStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $orderNumber,
        public readonly string $fromStatus,
        public readonly string $toStatus,
    ) {
    }

    public static function for(Order $order, string $fromStatus): self
    {
        return new self($order->order_number, $fromStatus, $order->status);
    }

    private function label(): string
    {
        return Order::LABELS[$this->toStatus] ?? ucfirst(str_replace('_', ' ', $this->toStatus));
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Order {$this->orderNumber}: {$this->label()}")
            ->greeting("Hello {$notifiable->name},")
            ->line("Your order {$this->orderNumber} is now: {$this->label()}.")
            ->action('Track order', route('customer.orders.show', ['orderNumber' => $this->orderNumber]));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'order_status',
            'order_number' => $this->orderNumber,
            'status' => $this->toStatus,
            'message' => "Order {$this->orderNumber} is now {$this->label()}.",
        ];
    }

    public function failed(Throwable $e): void
    {
        Log::warning('Order status notification failed', ['order_number' => $this->orderNumber, 'error' => $e::class]);
    }
}
