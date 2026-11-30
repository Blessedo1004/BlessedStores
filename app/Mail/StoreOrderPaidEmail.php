<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class StoreOrderPaidEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @param array<int, array{name: string, variant: ?string, quantity: int, line_subtotal: string}> $items */
    public function __construct(
        public string $orderReference,
        public string $storeName,
        public string $currency,
        public string $storeSubtotal,
        public array $items,
        public bool $reconciliationRequired,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "New paid order {$this->orderReference} for {$this->storeName}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.store-order-paid');
    }
}
