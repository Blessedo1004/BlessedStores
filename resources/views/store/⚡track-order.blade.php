<?php

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new class extends Component
{
    #[Layout('components.page-layout')]
    #[Title('Track Your Order')]

    public string $orderId = '';
    public ?string $trackedOrderId = null;

    protected function rules(): array
    {
        return [
            'orderId' => ['required', 'string', 'max:32', 'regex:/^BS-[0-9]{8}-[A-Z0-9]{8}$/'],
        ];
    }

    public function updatedOrderId(): void
    {
        $this->trackedOrderId = null;
        $this->resetErrorBag();
    }

    public function trackOrder(): void
    {
        $this->resetErrorBag();
        $validated = $this->validate();
        $reference = strtoupper(trim($validated['orderId']));

        $key = 'guest-order-tracking:' . request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('orderId', 'Too many tracking attempts. Please try again in one minute.');
            return;
        }

        RateLimiter::hit($key, 60);

        $found = Order::query()->where('order_id', $reference)->exists();
        if (! $found) {
            $this->trackedOrderId = null;
            $this->addError('orderId', 'We could not find an order with that order ID. Check the ID from your confirmation email and try again.');
            return;
        }

        $this->orderId = $reference;
        $this->trackedOrderId = $reference;
    }

    public function with(): array
    {
        $order = null;

        if ($this->trackedOrderId) {
            $order = Order::query()
                ->select(['id', 'order_id', 'created_at', 'product_subtotal', 'shipping_amount', 'tax_amount', 'total_payable', 'currency', 'status', 'paid_at'])
                ->where('order_id', $this->trackedOrderId)
                ->with([
                    'storeOrders' => fn ($query) => $query->select(['id', 'order_id', 'store_name', 'product_subtotal'])
                        ->with(['orderItems' => fn ($items) => $items->select(['id', 'store_order_id', 'product_name', 'variant_name', 'quantity', 'unit_price', 'line_subtotal'])]),
                    'payments' => fn ($query) => $query->select(['id', 'order_id', 'status', 'paid_at', 'provider_metadata', 'created_at'])->latest('created_at'),
                ])
                ->first();
        }

        return ['order' => $order];
    }
};
?>

<div>
    <section class="section-space">
        <div class="container" style="max-width: 960px;">
            <div class="text-center mb-5">
                <span class="badge rounded-pill px-3 py-2 mb-3" style="background:#f5efe7;color:#765b3d;">BlessedStores order support</span>
                <h1 class="h2 fw-bold mb-2">Track your order</h1>
                <p class="text-muted mb-0">Enter the order ID from your order confirmation email to see its latest payment and delivery status.</p>
            </div>

            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-body p-4 p-md-5">
                    <form wire:submit="trackOrder">
                        <label for="tracking-order-id" class="form-label fw-semibold">Order ID</label>
                        <div class="row g-2">
                            <div class="col-12 col-md"><input id="tracking-order-id" type="text" wire:model.live.debounce.500ms="orderId" placeholder="BS-20261109-XXXXXXXX" maxlength="32" autocomplete="off" aria-describedby="order-id-help" required></div>
                            <div class="col-12 col-md-auto"><button type="submit" class="btn btn-dark btn-lg w-100" wire:loading.attr="disabled" wire:target="trackOrder"><span wire:loading.remove wire:target="trackOrder">Track Order</span><span wire:loading wire:target="trackOrder"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Checking...</span></button></div>
                        </div>
                        <div id="order-id-help" class="form-text">Use the order ID beginning with BS- from your confirmation email.</div>
                        @error('orderId')<div class="invalid-feedback mt-1 d-block" role="alert">{{ $message }}</div>@enderror
                    </form>
                </div>
            </div>

            @if($order)
                @php
                    $payment = $order->payments->first();
                    $isPaid = $order->paid_at !== null || $order->payments->contains('status', Payment::STATUS_SUCCESS);
                    $reconciliationRequired = (bool) data_get($payment?->provider_metadata, 'reconciliation_required', false);
                    $statusSteps = [
                        ['key' => 'pending', 'label' => 'Order received'],
                        ['key' => 'processed', 'label' => 'Processed'],
                        ['key' => 'delivered', 'label' => 'Delivered'],
                    ];
                    $statusOrder = ['unpaid' => 0, 'pending' => 1, 'processed' => 2, 'delivered' => 3];
                    $currentStep = $statusOrder[$order->status] ?? 0;
                @endphp

                <div class="card border-0 shadow-sm rounded-4">
                    <div class="card-body p-4 p-md-5">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 border-bottom pb-4 mb-4">
                            <div><div class="text-muted small mb-1">Order ID</div><h2 class="h4 fw-bold mb-2">{{ $order->order_id }}</h2><div class="text-muted small">Placed {{ $order->created_at->format('M d, Y g:i A') }}</div></div>
                            <div class="text-md-end"><div class="text-muted small mb-1">Payment status</div><span class="status-badge {{ $isPaid ? 'bg-success' : ($payment?->status === Payment::STATUS_FAILED ? 'bg-danger' : 'bg-warning') }}">{{ $isPaid ? 'Paid' : ($payment ? ucfirst($payment->status) : 'Awaiting payment') }}</span></div>
                        </div>

                        <h3 class="h6 fw-bold mb-3">Fulfillment status</h3>
                        <div class="d-flex flex-column flex-md-row align-items-stretch align-items-md-center gap-2 mb-4">
                            @foreach($statusSteps as $index => $step)
                                @php($stepNumber = $index + 1)
                                <div class="flex-fill d-flex align-items-center gap-2">
                                    <div class="d-flex align-items-center gap-2 flex-shrink-0"><span class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold {{ $currentStep >= $stepNumber ? 'bg-success text-white' : 'bg-light text-muted border' }}" style="width:34px;height:34px;">{{ $currentStep > $stepNumber ? '✓' : $stepNumber }}</span><span class="small fw-semibold {{ $currentStep >= $stepNumber ? 'text-dark' : 'text-muted' }}">{{ $step['label'] }}</span></div>
                                    @if(!$loop->last)<div class="d-none d-md-block flex-grow-1 border-top mx-2"></div>@endif
                                </div>
                            @endforeach
                        </div>
                        <p class="small text-muted mb-4">Current status: <strong class="text-dark">{{ $reconciliationRequired ? 'Payment reconciliation required' : ucfirst($order->status) }}</strong>@if($reconciliationRequired) — payment succeeded, but stock availability needs administrative review. We will contact you shortly.@elseif($order->status === 'unpaid' && ! $isPaid) — payment has not yet been confirmed.@endif</p>

                        <h3 class="h6 fw-bold mb-3">Items in this order</h3>
                        @foreach($order->storeOrders as $storeOrder)
                            <div class="border rounded-3 p-3 mb-3">
                                <div class="fw-semibold mb-2">{{ $storeOrder->store_name }}</div>
                                @foreach($storeOrder->orderItems as $item)
                                    <div class="d-flex justify-content-between align-items-start gap-3 py-2 border-top">
                                        <div><div class="fw-medium">{{ $item->product_name }}@if($item->variant_name) <span class="text-muted">({{ $item->variant_name }})</span>@endif</div><div class="small text-muted">Qty {{ $item->quantity }} · {{ $order->currency }} {{ number_format((float) $item->unit_price, 2) }} each</div></div>
                                        <strong class="text-nowrap">{{ $order->currency }} {{ number_format((float) $item->line_subtotal, 2) }}</strong>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach

                        <div class="ms-auto" style="max-width:360px;">
                            <div class="d-flex justify-content-between py-1"><span class="text-muted">Items subtotal</span><span>{{ $order->currency }} {{ number_format((float) $order->product_subtotal, 2) }}</span></div>
                            @if((float) $order->shipping_amount > 0)<div class="d-flex justify-content-between py-1"><span class="text-muted">Shipping</span><span>{{ $order->currency }} {{ number_format((float) $order->shipping_amount, 2) }}</span></div>@endif
                            @if((float) $order->tax_amount > 0)<div class="d-flex justify-content-between py-1"><span class="text-muted">Tax</span><span>{{ $order->currency }} {{ number_format((float) $order->tax_amount, 2) }}</span></div>@endif
                            <div class="d-flex justify-content-between border-top mt-2 pt-3 fw-bold"><span>Order total</span><span>{{ $order->currency }} {{ number_format((float) $order->total_payable, 2) }}</span></div>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </section>
</div>
