<?php

use App\Models\Order;
use App\Models\Payment;
use Livewire\Component;
use Livewire\Attributes\Title;

new class extends Component
{
    public Order $order;

    public function mount(Order $order): void
    {
        $storeIds = auth()->user()->stores()->select('stores.id');
        $this->order = Order::query()->whereKey($order->getKey())
            ->whereNotNull('paid_at')
            ->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_PROCESSED, Order::STATUS_DELIVERED])
            ->whereHas('payments', fn ($q) => $q->where('status', Payment::STATUS_SUCCESS))
            ->whereHas('storeOrders', fn ($q) => $q->whereIn('store_id', $storeIds))
            ->with(['storeOrders' => fn ($q) => $q->whereIn('store_id', $storeIds)->with('orderItems')])
            ->firstOrFail();
    }

    #[Title('Store order details')]
    public function with(): array
    {
        return ['order' => $this->order];
    }
};
?>

<div class="container py-5">
    <div class="mb-4"><a href="{{ route('store-orders.index') }}" wire:navigate class="text-decoration-none">← Your orders</a></div>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4"><div><p class="text-uppercase small text-muted mb-1">Store order details</p><h1 class="h2 mb-1">{{ $order->order_id }}</h1><span class="badge text-bg-light">Paid {{ $order->paid_at?->format('d M Y, H:i') }}</span></div><span class="badge text-bg-{{ $order->status === 'delivered' ? 'success' : ($order->status === 'processed' ? 'primary' : 'warning') }} fs-6">{{ ucfirst($order->status) }}</span></div>
    <div class="row g-4"><div class="col-lg-8">
        @foreach($order->storeOrders as $storeOrder)
            <section class="card border-0 shadow-sm mb-4"><div class="card-header bg-white py-3"><h2 class="h5 mb-0">{{ $storeOrder->store_name }}</h2></div><div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Item</th><th>SKU</th><th>Unit price</th><th>Qty</th><th>Subtotal</th></tr></thead><tbody>
                @foreach($storeOrder->orderItems as $item)<tr><td><div class="fw-semibold">{{ $item->product_name }}</div>@if($item->variant_name)<div class="small text-muted">{{ $item->variant_name }}</div>@endif</td><td>{{ $item->sku ?: '—' }}</td><td>{{ $order->currency }} {{ number_format((float) $item->unit_price, 2) }}</td><td>{{ $item->quantity }}</td><td>{{ $order->currency }} {{ number_format((float) $item->line_subtotal, 2) }}</td></tr>@endforeach
            </tbody></table></div><div class="card-body"><div class="d-flex justify-content-between"><span>Your store subtotal</span><strong>{{ $order->currency }} {{ number_format((float) $storeOrder->product_subtotal, 2) }}</strong></div><hr><div class="d-flex justify-content-between small text-muted"><span>Commission</span><span>{{ $order->currency }} {{ number_format((float) $storeOrder->commission_amount, 2) }}</span></div><div class="d-flex justify-content-between small text-muted"><span>Vendor share</span><span>{{ $order->currency }} {{ number_format((float) $storeOrder->vendor_share, 2) }}</span></div></div></section>
        @endforeach
    </div><aside class="col-lg-4"><section class="card border-0 shadow-sm"><div class="card-body"><h2 class="h5">Customer and delivery</h2><p class="mb-1 fw-semibold">{{ $order->customer_name }}</p><p class="mb-1">{{ $order->customer_email }}</p><p>{{ $order->customer_phone }}</p><hr><p class="mb-0">{{ $order->delivery_address }}<br>{{ $order->delivery_city }}, {{ $order->delivery_state }} {{ $order->delivery_postal_code }}</p><hr><p class="small text-muted mb-0">Order fulfillment status is managed by BlessedStores support.</p></div></section></aside></div>
</div>
