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
        public ?int $storeId = null,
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
            'store_id' => $this->storeId,
            'message' => $this->message,
            'url' => $this->orderId && $notifiable->can('admin-or-super-admin')
                ? route('orders.show', $this->orderId)
                : ($this->storeId && $notifiable->can('store') ? route('store-orders.index') : null),
        ];
    }
}
