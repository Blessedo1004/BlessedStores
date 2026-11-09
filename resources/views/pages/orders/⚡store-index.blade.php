<?php

use App\Models\Order;
use App\Models\Payment;
use Livewire\Component;
use Livewire\Attributes\Title;
use Livewire\WithPagination;
use Illuminate\Support\Str;

new class extends Component
{
    use WithPagination;

    #[Title('Store orders')]
    public string $search = '';
    public string $status = '';
    public string $dateFrom = '';
    public string $dateTo = '';
    public ?Order $orderInfo = null;
    public bool $isLoadingInfo = false;

    public function updated($property): void
    {
        if (in_array($property, ['search', 'status', 'dateFrom', 'dateTo'], true)) $this->resetPage();
    }

    public function with(): array
    {
        $storeIds = auth()->user()->stores()->select('stores.id');
        $query = Order::query()
            ->whereNotNull('paid_at')
            ->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_PROCESSED, Order::STATUS_DELIVERED])
            ->whereHas('payments', fn ($q) => $q->where('status', \App\Models\Payment::STATUS_SUCCESS))
            ->whereHas('storeOrders', fn ($q) => $q->whereIn('store_id', $storeIds))
            ->with([
                'storeOrders' => fn ($q) => $q->whereIn('store_id', $storeIds)->select(['id', 'order_id', 'store_id', 'store_name', 'product_subtotal', 'commission_amount', 'vendor_share']),
                'payments' => fn ($q) => $q->where('status', Payment::STATUS_SUCCESS)->latest('paid_at'),
            ])
            ->when($this->status, fn ($q) => $q->where('status', $this->status))
            ->when($this->dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $this->dateFrom))
            ->when($this->dateTo, fn ($q) => $q->whereDate('created_at', '<=', $this->dateTo))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->where(fn ($sq) => $sq->where('order_id', 'like', $term)
                    ->orWhere('customer_name', 'like', $term)
                    ->orWhere('customer_email', 'like', $term));
            });

        return ['orders' => $query->latest('created_at')->paginate(10)];
    }

    public function showOrderInfo(int $id): void
    {
        abort_unless(auth()->user()->can('store'), 403);
        $storeIds = auth()->user()->stores()->select('stores.id');
        $this->isLoadingInfo = true;
        $this->orderInfo = Order::query()->whereKey($id)
            ->whereNotNull('paid_at')
            ->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_PROCESSED, Order::STATUS_DELIVERED])
            ->whereHas('payments', fn ($q) => $q->where('status', Payment::STATUS_SUCCESS))
            ->whereHas('storeOrders', fn ($q) => $q->whereIn('store_id', $storeIds))
            ->with([
                'storeOrders' => fn ($q) => $q->whereIn('store_id', $storeIds)->with('orderItems'),
                'payments' => fn ($q) => $q->where('status', Payment::STATUS_SUCCESS)->latest('paid_at'),
            ])
            ->firstOrFail();
        $this->isLoadingInfo = false;
    }

    public function closeOrderInfo(): void
    {
        $this->orderInfo = null;
        $this->isLoadingInfo = false;
    }
};
?>

<div><div class="dashboard-content">
    @if(session('success'))<div class="alert alert-success border-0 shadow-sm mb-4 p-3 small" wire:transition>{{ session('success') }}</div>@endif
    <div class="row d-flex align-items-center justify-content-between mb-4"><div class="col-12 col-lg-4 text-center text-lg-start"><h5 class="fw-bold text-dark mb-1">Store Orders</h5><p class="text-muted small mb-0">Review paid orders containing products from your stores.</p></div><div class="col-12 col-lg-8 mt-4 mt-lg-0"><input type="search" class="header-search-bar mx-auto d-block" placeholder="Search by order ID or customer" wire:model.live.debounce.500ms="search" inputmode="search"></div></div>
    <div class="custom-table-container">
    <div class="p-4 bg-white border-bottom"><div class="row g-3"><div class="col-12 col-md-4"><label class="form-label fw-semibold text-dark small mb-2">Filter by status</label><select class="form-select" wire:model.live="status"><option value="">All paid orders</option><option value="pending">Pending</option><option value="processed">Processed</option><option value="delivered">Delivered</option></select></div><div class="col-6 col-md-4"><label class="form-label fw-semibold text-dark small mb-2">From</label><input class="form-control" type="date" wire:model.live="dateFrom"></div><div class="col-6 col-md-4"><label class="form-label fw-semibold text-dark small mb-2">To</label><input class="form-control" type="date" wire:model.live="dateTo"></div></div></div>
    <div class="p-4 bg-white border-bottom d-flex align-items-center justify-content-between"><h6 class="fw-bold text-dark mb-0">Paid Store Orders</h6><span class="text-muted small">Total: {{ $orders->total() }}</span></div>
    <div class="table-responsive"><table class="table custom-table mb-0 w-100"><thead><tr><th>Order ID</th><th>Customer</th><th>Your Subtotal</th><th>Paid At</th><th>Status</th><th>Action</th></tr></thead><tbody>
        @forelse($orders as $order)
            <tr wire:key="store-order-{{ $order->id }}" wire:transition><td class="fw-semibold text-dark">{{ $order->order_id }}</td><td class="fw-semibold text-dark">{{ Str::limit($order->customer_name, 30) }}<div class="small text-muted fw-normal">{{ $order->customer_email }}</div></td><td>{{ $order->currency }} {{ number_format((float) $order->storeOrders->sum('product_subtotal'), 2) }}</td><td>{{ $order->paid_at?->format('M d, Y g:i A') }}</td><td><span class="status-badge {{ $order->status === 'pending' ? 'bg-warning' : ($order->status === 'processed' ? 'bg-info' : 'bg-success') }}">{{ ucfirst($order->status) }}</span></td><td><button class="btn btn-outline-info btn-sm rounded-pill" wire:click="showOrderInfo({{ $order->id }})" wire:loading.attr="disabled" @disabled($isLoadingInfo)>View Info</button></td></tr>
        @empty<tr><td colspan="6" class="text-muted text-center py-4">No paid orders match these filters.</td></tr>@endforelse
    </tbody></table></div><div class="p-3">{{ $orders->links() }}</div></div></div>
    <div class="store-info-overlay {{ $orderInfo ? '' : 'd-none' }}" wire:loading.class.remove="d-none" wire:target="showOrderInfo" wire:transition><div class="store-info-panel"><div class="store-info-panel-header"><h5 class="store-info-panel-title">Order Information</h5><button type="button" class="store-info-close" wire:click="closeOrderInfo" wire:loading.attr="disabled" onclick="this.closest('.store-info-overlay').classList.add('d-none')">×</button></div><div class="store-info-panel-body"><div class="store-info-card">
        @if($orderInfo)<div class="store-info-placeholder"><p><strong>Order ID:</strong> {{ $orderInfo->order_id }}</p><p><strong>Fulfillment Status:</strong> {{ ucfirst($orderInfo->status) }}</p><p><strong>Paid At:</strong> {{ $orderInfo->paid_at?->format('M d, Y g:i A') }}</p><hr><h6>Customer</h6><p><strong>Name:</strong> {{ $orderInfo->customer_name }}</p><p><strong>Email:</strong> {{ $orderInfo->customer_email }}</p><p><strong>Phone:</strong> {{ $orderInfo->customer_phone }}</p><p><strong>Delivery Address:</strong><br>{{ $orderInfo->delivery_address }}, {{ $orderInfo->delivery_city }}, {{ $orderInfo->delivery_state }} {{ $orderInfo->delivery_postal_code }}</p><hr><h6>Your Items</h6>
            @foreach($orderInfo->storeOrders as $storeOrder)<div class="border rounded p-3 mb-3"><h6>{{ $storeOrder->store_name }}</h6>@foreach($storeOrder->orderItems as $item)<div class="d-flex justify-content-between gap-3 py-2 border-bottom"><div><strong>{{ $item->product_name }}</strong>@if($item->variant_name)<div class="small text-muted">{{ $item->variant_name }}</div>@endif<div class="small text-muted">SKU: {{ $item->sku ?: '—' }} · Qty {{ $item->quantity }} × {{ $orderInfo->currency }} {{ number_format((float) $item->unit_price, 2) }}</div></div><strong>{{ $orderInfo->currency }} {{ number_format((float) $item->line_subtotal, 2) }}</strong></div>@endforeach<div class="d-flex justify-content-between pt-2"><strong>Your store subtotal</strong><strong>{{ $orderInfo->currency }} {{ number_format((float) $storeOrder->product_subtotal, 2) }}</strong></div><div class="d-flex justify-content-between small text-muted"><span>Commission</span><span>{{ $orderInfo->currency }} {{ number_format((float) $storeOrder->commission_amount, 2) }}</span></div><div class="d-flex justify-content-between small text-muted"><span>Vendor share</span><span>{{ $orderInfo->currency }} {{ number_format((float) $storeOrder->vendor_share, 2) }}</span></div></div>@endforeach
            @if($orderInfo->payments->first())<p><strong>Paystack Reference:</strong><br><code>{{ $orderInfo->payments->first()->paystack_reference }}</code></p>@endif<div class="alert alert-light small">Order status is updated by BlessedStores support.</div></div>@else<div class="store-info-loading"><span class="store-search-results-status"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Loading order details...</span></div>@endif
    </div></div></div></div>
</div>
