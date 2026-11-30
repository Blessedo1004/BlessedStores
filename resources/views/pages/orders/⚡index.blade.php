<?php

use App\Models\Order;
use App\Models\Store;
use App\Models\Payment;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use App\Mail\OrderStatusUpdateEmail;
use App\Notifications\OrderEventNotification;
use App\Events\NotificationEvent;
use Livewire\Component;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    #[Title('Orders')]
    public string $search = '';
    public string $status = '';
    public string $store = '';
    public string $dateFrom = '';
    public string $dateTo = '';
    public ?Order $orderInfo = null;
    public bool $isLoadingInfo = false;

    public function updated($property): void
    {
        if (in_array($property, ['search', 'status', 'store', 'dateFrom', 'dateTo'], true)) {
            $this->resetPage();
        }
    }

    public function with(): array
    {
        $user = auth()->user();
        $isAdmin = $user->can('admin-or-super-admin');
        $query = Order::query()
            ->with(['storeOrders:id,order_id,store_id,store_name,product_subtotal'])
            ->whereNotNull('paid_at')
            ->where(function ($statusQuery) {
                $statusQuery->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_PROCESSED, Order::STATUS_DELIVERED]);
                $statusQuery->orWhere(function ($reconciliationQuery) {
                    $reconciliationQuery->where('status', Order::STATUS_UNPAID)
                        ->whereHas('payments', fn ($paymentQuery) => $paymentQuery
                            ->where('status', Payment::STATUS_SUCCESS)
                            ->whereJsonContains('provider_metadata->reconciliation_required', true));
                });
            })
            ->when(!$isAdmin, fn ($q) => $q->where('user_id', $user->id))
            ->whereHas('payments', fn ($q) => $q->where('status', Payment::STATUS_SUCCESS))
            ->when($this->status, fn ($q) => $q->where('status', $this->status))
            ->when($isAdmin && $this->store, fn ($q) => $q->whereHas('storeOrders', fn ($sq) => $sq->where('store_id', $this->store)))
            ->when($this->dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $this->dateFrom))
            ->when($this->dateTo, fn ($q) => $q->whereDate('created_at', '<=', $this->dateTo))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->where(fn ($sq) => $sq->where('order_id', 'like', $term)
                    ->orWhere('customer_name', 'like', $term)
                    ->orWhere('customer_email', 'like', $term)
                    ->orWhere('customer_phone', 'like', $term));
            });

        return [
            'orders' => $query->latest('created_at')->paginate(10)->onEachSide(0),
            'stores' => $isAdmin ? Store::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'isAdmin' => $isAdmin,
        ];
    }

    public function showOrderInfo(int $id): void
    {
        $user = auth()->user();
        $isAdmin = $user->can('admin-or-super-admin');
        abort_unless($isAdmin || $user->can('customer'), 403);
        $this->isLoadingInfo = true;
        $this->orderInfo = Order::query()->whereKey($id)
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
        $this->isLoadingInfo = false;
    }

    public function closeOrderInfo(): void
    {
        $this->orderInfo = null;
        $this->isLoadingInfo = false;
    }

    public function updateOrderStatus(string $status): void
    {
        abort_unless(auth()->user()->can('admin-or-super-admin'), 403);
        if (!$this->orderInfo) abort(404);
        $orderId = $this->orderInfo->getKey();

        DB::transaction(function () use ($status, $orderId) {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $next = match ($order->status) {
                Order::STATUS_PENDING => Order::STATUS_PROCESSED,
                Order::STATUS_PROCESSED => Order::STATUS_DELIVERED,
                default => null,
            };
            abort_unless(
                $order->paid_at !== null
                    && $order->payments()->where('status', Payment::STATUS_SUCCESS)->exists()
                    && $next === $status,
                422
            );
            $order->status = $status;
            $order->save();
        });
        $updatedOrder = Order::query()->with('user')->findOrFail($orderId);
        $event = $status === Order::STATUS_PROCESSED ? 'processed' : 'delivered';
        $message = $event === 'processed'
            ? "Order {$updatedOrder->order_id} has been processed and is ready for delivery or in transit."
            : "Order {$updatedOrder->order_id} has been delivered.";

        try {
            if ($updatedOrder->user) {
                $alreadyNotified = $updatedOrder->user->notifications()
                    ->where('type', OrderEventNotification::class)
                    ->where('data->event', $event)
                    ->where('data->order_id', $orderId)
                    ->exists();
                if (! $alreadyNotified) {
                    $updatedOrder->user->notify(new OrderEventNotification($event, $updatedOrder->order_id, $message, $orderId));
                    event(new NotificationEvent((int) $updatedOrder->user->getKey()));
                }
            }

            $updatedOrder->load('storeOrders.orderItems');
            Mail::to($updatedOrder->customer_email)
                ->queue((new OrderStatusUpdateEmail($updatedOrder, $event))->afterCommit());
        } catch (\Throwable $exception) {
            Log::error('Order status customer notifications could not be dispatched.', [
                'order_id' => $orderId,
                'status' => $status,
                'exception' => $exception::class,
            ]);
        }

        $this->showOrderInfo($orderId);
        session()->flash('success', 'Order status updated successfully.');
    }
};
?>

<div>
    <div class="dashboard-content">
    @if(session('success'))<div class="alert alert-success border-0 shadow-sm mb-4 p-3 small" wire:transition>{{ session('success') }}</div>@endif
    <div class="row d-flex align-items-center justify-content-between mb-4">
        <div class="col-12 col-lg-4 text-center text-lg-start"><h5 class="fw-bold text-dark mb-1">{{ $isAdmin ? 'Orders' : 'My Orders' }}</h5><p class="text-muted small mb-0">{{ $isAdmin ? 'Review paid orders and update their fulfillment status.' : 'View your paid orders and delivery updates.' }}</p></div>
        <div class="col-12 col-lg-8 mt-4 mt-lg-0"><input type="search" class="header-search-bar mx-auto d-block" placeholder="Search by order ID, customer or phone" wire:model.live.debounce.500ms="search" inputmode="search"></div>
    </div>

    <div class="custom-table-container">
        <div class="p-4 bg-white border-bottom"><div class="row g-3">
            <div class="col-12 col-md-3"><label class="form-label fw-semibold text-dark small mb-2">Filter by status</label><select class="form-select" wire:model.live="status"><option value="">All paid orders</option><option value="pending">Pending</option><option value="processed">Processed</option><option value="delivered">Delivered</option><option value="unpaid">Payment reconciliation</option></select></div>
            @if($isAdmin)<div class="col-12 col-md-3"><label class="form-label fw-semibold text-dark small mb-2">Filter by store</label><select class="form-select" wire:model.live="store"><option value="">All stores</option>@foreach($stores as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach</select></div>@endif
            <div class="col-6 col-md-3"><label class="form-label fw-semibold text-dark small mb-2">From</label><input class="form-control" type="date" wire:model.live="dateFrom"></div>
            <div class="col-6 col-md-3"><label class="form-label fw-semibold text-dark small mb-2">To</label><input class="form-control" type="date" wire:model.live="dateTo"></div>
        </div></div>
        <div class="p-4 bg-white border-bottom d-flex align-items-center justify-content-between"><h6 class="fw-bold text-dark mb-0">{{ $isAdmin ? 'Paid Orders' : 'Your Paid Orders' }}</h6><span class="text-muted small">Total: {{ $orders->total() }}</span></div>
        <div class="table-responsive"><table class="table custom-table mb-0 w-100">
        <thead><tr><th>Order ID</th>
            @if($isAdmin)<th>Customer</th>@endif
            <th>Order Total</th><th>Paid At</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        @forelse($orders as $order)
            <tr wire:key="order-{{ $order->id }}" wire:transition>
                <td class="fw-semibold text-dark">{{ $order->order_id }}</td>
                @if($isAdmin)
                    <td class="fw-semibold text-dark">{{ Str::limit($order->customer_name, 30) }}<div class="small text-muted fw-normal">{{ $order->customer_email }}</div></td>  
                @endif
                <td>{{ $order->currency }} {{ number_format((float) $order->total_payable, 2) }}</td><td>{{ $order->paid_at?->format('M d, Y g:i A') }}</td>
                <td><span class="status-badge {{ $order->status === 'unpaid' ? 'bg-danger' : ($order->status === 'pending' ? 'bg-warning' : ($order->status === 'processed' ? 'bg-info' : 'bg-success')) }}">{{ $order->status === 'unpaid' ? 'Reconciliation' : ucfirst($order->status) }}</span></td>
                <td><button class="btn btn-outline-info btn-sm rounded-pill" wire:click="showOrderInfo({{ $order->id }})" wire:loading.attr="disabled" @disabled($isLoadingInfo)>View Info</button></td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-muted text-center py-4">No paid orders match these filters.</td></tr>
        @endforelse
        </tbody>
        </table></div><div class="p-3">{{ $orders->links() }}</div>
    </div>
    </div>

    <div class="store-info-overlay {{ $orderInfo ? '' : 'd-none' }}" wire:loading.class.remove="d-none" wire:target="showOrderInfo" wire:transition>
        <div class="store-info-panel"><div class="store-info-panel-header"><h5 class="store-info-panel-title">Order Information</h5><button type="button" class="store-info-close" wire:click="closeOrderInfo" wire:loading.attr="disabled" onclick="this.closest('.store-info-overlay').classList.add('d-none')">×</button></div>
            <div class="store-info-panel-body"><div class="store-info-card">
                @if($orderInfo)
                    <div class="store-info-placeholder">
                        <p><strong>Order ID:</strong> {{ $orderInfo->order_id }}</p><p><strong>Status:</strong> {{ $orderInfo->status === 'unpaid' ? 'Payment reconciliation required' : ucfirst($orderInfo->status) }}</p><p><strong>Paid At:</strong> {{ $orderInfo->paid_at?->format('M d, Y g:i A') }}</p>
                        @if($orderInfo->status === 'unpaid')<div class="alert alert-warning">Payment succeeded after the stock reservation expired and available stock could not be confirmed. Review stock and contact the customer before fulfilling this order.</div>@endif
                        <hr><h6>Customer</h6><p><strong>Name:</strong> {{ $orderInfo->customer_name }}</p><p><strong>Email:</strong> {{ $orderInfo->customer_email }}</p><p><strong>Phone:</strong> {{ $orderInfo->customer_phone }}</p><p><strong>Delivery Address:</strong><br>{{ $orderInfo->delivery_address }}, {{ $orderInfo->delivery_city }}, {{ $orderInfo->delivery_state }} {{ $orderInfo->delivery_postal_code }}</p>
                        <hr><h6>Items</h6>
                        @foreach($orderInfo->storeOrders as $storeOrder)
                            <div class="border rounded p-3 mb-3"><h6>{{ $storeOrder->store_name }}</h6>
                                @foreach($storeOrder->orderItems as $item)<div class="d-flex justify-content-between gap-3 py-2 border-bottom"><div><strong>{{ $item->product_name }}</strong>@if($item->variant_name)<div class="small text-muted">{{ $item->variant_name }}</div>@endif<div class="small text-muted">SKU: {{ $item->sku ?: '—' }} · Qty {{ $item->quantity }} × {{ $orderInfo->currency }} {{ number_format((float) $item->unit_price, 2) }}</div></div><strong>{{ $orderInfo->currency }} {{ number_format((float) $item->line_subtotal, 2) }}</strong></div>@endforeach
                                <div class="d-flex justify-content-between pt-2"><strong>Store subtotal</strong><strong>{{ $orderInfo->currency }} {{ number_format((float) $storeOrder->product_subtotal, 2) }}</strong></div>
                            </div>
                        @endforeach
                        <hr><p><strong>Product Subtotal:</strong> {{ $orderInfo->currency }} {{ number_format((float) $orderInfo->product_subtotal, 2) }}</p><p><strong>Shipping:</strong> {{ $orderInfo->currency }} {{ number_format((float) $orderInfo->shipping_amount, 2) }}</p><p><strong>Tax:</strong> {{ $orderInfo->currency }} {{ number_format((float) $orderInfo->tax_amount, 2) }}</p><h5>Total: {{ $orderInfo->currency }} {{ number_format((float) $orderInfo->total_payable, 2) }}</h5>
                        @if($orderInfo->payments->first())<p><strong>Paystack Reference:</strong><br><code>{{ $orderInfo->payments->first()->paystack_reference }}</code></p>@endif
                        @can('admin-or-super-admin')<div class="d-flex flex-wrap gap-2 mt-4">
                            @if($orderInfo->status === 'pending')<button class="fill-btn border-0" wire:click="updateOrderStatus('processed')" wire:confirm="Mark this order as processed?" wire:loading.attr="disabled"><span class="fill-btn-inner"><span class="fill-btn-normal">Mark Processed</span><span class="fill-btn-hover">Mark Processed</span></span></button>
                            @elseif($orderInfo->status === 'processed')<button class="fill-btn border-0" wire:click="updateOrderStatus('delivered')" wire:confirm="Mark this order as delivered?" wire:loading.attr="disabled"><span class="fill-btn-inner"><span class="fill-btn-normal">Mark Delivered</span><span class="fill-btn-hover">Mark Delivered</span></span></button>@endif
                        </div>@endcan
                    </div>
                @else<div class="store-info-loading"><span class="store-search-results-status"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Loading order details...</span></div>@endif
            </div></div>
        </div>
    </div>
</div>
