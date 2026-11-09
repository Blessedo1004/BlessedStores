<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OrderEventNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $event,
        public string $orderReference,
        public string $message,
        public ?int $orderId = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'event' => $this->event,
            'order_reference' => $this->orderReference,
            'order_id' => $this->orderId,
            'message' => $this->message,
            'url' => $notifiable->can('admin-or-super-admin') && $this->orderId
                ? route('orders.show', $this->orderId)
                : null,
        ];
    }
}
