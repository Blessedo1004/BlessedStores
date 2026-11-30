<?php

use App\Models\Order;
use App\Models\Payment;
use App\Mail\OrderStatusUpdateEmail;
use App\Notifications\OrderEventNotification;
use App\Events\NotificationEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Livewire\Component;
use Livewire\Attributes\Title;

new class extends Component
{
    public Order $order;

    public function mount(Order $order): void
    {
        abort_unless(auth()->user()->can('admin-or-super-admin') || auth()->user()->can('customer'), 403);
        $this->order = $this->loadPaidOrder($order->getKey());
    }

    public function updateStatus(string $status): void
    {
        abort_unless(auth()->user()->can('admin-or-super-admin'), 403);
        $this->resetErrorBag('status');
        $updatedOrderId = $this->order->getKey();
        $this->order = DB::transaction(function () use ($status, $updatedOrderId) {
            $order = Order::query()->whereKey($updatedOrderId)->lockForUpdate()->firstOrFail();
            abort_unless($order->paid_at !== null && in_array($order->status, [Order::STATUS_PENDING, Order::STATUS_PROCESSED, Order::STATUS_DELIVERED], true), 404);

            $validNext = match ($order->status) {
                Order::STATUS_PENDING => Order::STATUS_PROCESSED,
                Order::STATUS_PROCESSED => Order::STATUS_DELIVERED,
                default => null,
            };

            if ($status !== $validNext) {
                $this->addError('status', 'Orders can only move from pending to processed, then delivered.');
                return $this->loadPaidOrder($order->getKey());
            }

            $order->status = $status;
            $order->save();
            return $this->loadPaidOrder($order->getKey());
        });

        if ($this->getErrorBag()->isEmpty()) {
            $this->sendStatusNotifications($updatedOrderId, $status);
            session()->flash('success', 'Order status updated.');
        }
    }

    #[Title('Order details')]
    public function with(): array
    {
        return ['order' => $this->order];
    }

    private function loadPaidOrder(int $id): Order
    {
        $user = auth()->user();
        $isAdmin = $user->can('admin-or-super-admin');
        return Order::query()
            ->whereKey($id)
            ->when(!$isAdmin, fn ($q) => $q->where('user_id', $user->id))
            ->whereNotNull('paid_at')
            ->where(function ($statusQuery) {
                $statusQuery->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_PROCESSED, Order::STATUS_DELIVERED])
                    ->orWhere(function ($reconciliationQuery) {
                        $reconciliationQuery->where('status', Order::STATUS_UNPAID)
                            ->whereHas('payments', fn ($paymentQuery) => $paymentQuery
                                ->where('status', Payment::STATUS_SUCCESS)
                                ->whereJsonContains('provider_metadata->reconciliation_required', true));
                    });
            })
            ->whereHas('payments', fn ($q) => $q->where('status', Payment::STATUS_SUCCESS))
            ->with(['storeOrders.orderItems', 'payments' => fn ($q) => $q->where('status', Payment::STATUS_SUCCESS)->latest('paid_at')])
            ->firstOrFail();
    }

    private function sendStatusNotifications(int $orderId, string $status): void
    {
        $order = Order::query()->with(['user', 'storeOrders.orderItems'])->findOrFail($orderId);
        $event = $status === Order::STATUS_PROCESSED ? 'processed' : 'delivered';
        $message = $event === 'processed'
            ? "Order {$order->order_id} has been processed and is ready for delivery or in transit."
            : "Order {$order->order_id} has been delivered.";

        try {
            if ($order->user) {
                $alreadyNotified = $order->user->notifications()
                    ->where('type', OrderEventNotification::class)
                    ->where('data->event', $event)
                    ->where('data->order_id', $orderId)
                    ->exists();

                if (! $alreadyNotified) {
                    $order->user->notify(new OrderEventNotification($event, $order->order_id, $message, $orderId));
                    event(new NotificationEvent((int) $order->user->getKey()));
                }
            }

            Mail::to($order->customer_email)
                ->queue((new OrderStatusUpdateEmail($order, $event))->afterCommit());
        } catch (\Throwable $exception) {
            Log::error('Order status customer notifications could not be dispatched.', [
                'order_id' => $orderId,
                'status' => $status,
                'exception' => $exception::class,
            ]);
        }
    }
};
?>

<div class="container py-5">
    <div class="mb-4"><a href="{{ route('orders.index') }}" wire:navigate class="text-decoration-none">← All orders</a></div>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @error('status')<div class="alert alert-danger">{{ $message }}</div>@enderror
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div><p class="text-uppercase small text-muted mb-1">Order details</p><h1 class="h2 mb-1">{{ $order->order_id }}</h1><span class="badge text-bg-light">Paid {{ $order->paid_at?->format('d M Y, H:i') }}</span></div>
        @can('admin-or-super-admin')
        @if($order->status === 'unpaid')<span class="badge text-bg-danger fs-6">Payment reconciliation required</span>
        @elseif($order->status === 'pending')<button class="btn btn-primary" wire:click="updateStatus('processed')" wire:confirm="Mark this order as processed?">Mark processed</button>
        @elseif($order->status === 'processed')<button class="btn btn-success" wire:click="updateStatus('delivered')" wire:confirm="Mark this order as delivered?">Mark delivered</button>
        @else<span class="badge text-bg-success fs-6">Delivered</span>@endif
        @else<span class="badge text-bg-{{ $order->status === 'delivered' ? 'success' : ($order->status === 'processed' ? 'info' : 'warning') }} fs-6">{{ ucfirst($order->status) }}</span>
        @endcan
    </div>

    <div class="row g-4">
        @if($order->status === 'unpaid')<div class="col-12"><div class="alert alert-warning">Payment succeeded after the stock reservation expired and available stock could not be confirmed. Review stock and contact the customer before fulfillment.</div></div>@endif
        <div class="col-lg-8">
            @foreach($order->storeOrders as $storeOrder)
                <section class="card border-0 shadow-sm mb-4"><div class="card-header bg-white py-3"><h2 class="h5 mb-0">{{ $storeOrder->store_name }}</h2></div><div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Item</th><th>SKU</th><th>Unit price</th><th>Qty</th><th>Subtotal</th></tr></thead><tbody>
                    @foreach($storeOrder->orderItems as $item)<tr><td><div class="fw-semibold">{{ $item->product_name }}</div>@if($item->variant_name)<div class="small text-muted">{{ $item->variant_name }}</div>@endif</td><td>{{ $item->sku ?: '—' }}</td><td>{{ $order->currency }} {{ number_format((float) $item->unit_price, 2) }}</td><td>{{ $item->quantity }}</td><td>{{ $order->currency }} {{ number_format((float) $item->line_subtotal, 2) }}</td></tr>@endforeach
                </tbody></table></div><div class="card-body d-flex justify-content-between"><span>Store subtotal</span><strong>{{ $order->currency }} {{ number_format((float) $storeOrder->product_subtotal, 2) }}</strong></div></section>
            @endforeach
        </div>
        <aside class="col-lg-4">
            <section class="card border-0 shadow-sm mb-4"><div class="card-body"><h2 class="h5">Customer</h2><p class="mb-1 fw-semibold">{{ $order->customer_name }}</p><p class="mb-1">{{ $order->customer_email }}</p><p>{{ $order->customer_phone }}</p><hr><h3 class="h6">Delivery address</h3><p class="mb-0">{{ $order->delivery_address }}<br>{{ $order->delivery_city }}, {{ $order->delivery_state }} {{ $order->delivery_postal_code }}</p></div></section>
            <section class="card border-0 shadow-sm"><div class="card-body"><h2 class="h5">Payment and totals</h2><dl class="row mb-0"><dt class="col-7">Items subtotal</dt><dd class="col-5 text-end">{{ $order->currency }} {{ number_format((float) $order->product_subtotal, 2) }}</dd><dt class="col-7">Shipping</dt><dd class="col-5 text-end">{{ $order->currency }} {{ number_format((float) $order->shipping_amount, 2) }}</dd><dt class="col-7">Tax</dt><dd class="col-5 text-end">{{ $order->currency }} {{ number_format((float) $order->tax_amount, 2) }}</dd><dt class="col-7 border-top pt-2">Order total</dt><dd class="col-5 text-end border-top pt-2 fw-bold">{{ $order->currency }} {{ number_format((float) $order->total_payable, 2) }}</dd></dl>
                @if($order->payments->first())<hr><p class="small mb-1">Paystack reference</p><code class="text-break">{{ $order->payments->first()->paystack_reference }}</code>@endif
            </div></section>
        </aside>
    </div>
</div>
