<?php

use Livewire\Component;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public $showNotification = false;
    public $userId;
    #[Title('Notifications')]

    public function getListeners()
    {
        return [
            "echo-private:notification.{$this->userId},.NotificationEvent"
                => 'handleNewNotification',
        ];
    }

        public function handleNewNotification()
    {
        $this->showNotification = true;
    }

         public function mount()
    {
        $this->userId = Auth::id();
    }
    public function with(): array
    {
        return [
            'notifications' => auth()->user()->notifications()->latest()->paginate(10)->onEachSide(0),
            'unreadCount' => auth()->user()->unreadNotifications()->count(),
        ];
    }

    public function markAsRead(string $id): void
    {
        $notification = auth()->user()->notifications()->whereKey($id)->firstOrFail();
        if ($notification->read_at === null) $notification->markAsRead();
    }

    public function markAllAsRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);
    }
};
?>

<div class="dashboard-content">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div><h5 class="fw-bold text-dark mb-1">Notifications</h5><p class="text-muted small mb-0">Order updates and account activity.</p></div>
        @if($unreadCount > 0)<button class="btn btn-outline-info btn-sm rounded-pill" wire:click="markAllAsRead">Mark all as read</button>@endif
    </div>

    <div class="custom-table-container">
        <div class="p-4 bg-white border-bottom d-flex justify-content-between align-items-center"><h6 class="fw-bold text-dark mb-0">Your notifications</h6><span class="text-muted small">@if($unreadCount > 0) Unread: {{ $unreadCount }} @endif</span></div>
        <div class="list-group list-group-flush">
            @forelse($notifications as $notification)
                @php($data = $notification->data)
                <article class="list-group-item p-4 {{ $notification->read_at ? '' : 'bg-light' }}" wire:key="notification-{{ $notification->id }}">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div class="d-flex gap-3">
                            <span class="rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0 {{ $notification->read_at ? 'bg-light text-muted' : 'bg-warning-subtle text-warning-emphasis' }}" style="width:42px;height:42px;">
                                <svg xmlns="http://www.w3.org/2000/svg" width="19" height="19" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0Z" /></svg>
                            </span>
                            <div><h6 class="fw-bold text-dark mb-1">{{ $data['order_reference'] ?? 'Order update' }}</h6><p class="mb-1 text-muted">{{ $data['message'] ?? 'You have a new notification.' }}</p><small class="text-muted">{{ $notification->created_at->format('M d, Y g:i A') }}</small></div>
                        </div>
                        <div class="d-flex flex-column align-items-end gap-2">
                            @if(!$notification->read_at)<span class="status-badge bg-info">New</span>@endif
                            @if(!empty($data['url']) && auth()->user()->can('admin-or-super-admin'))<a class="btn btn-outline-info btn-sm rounded-pill" href="{{ $data['url'] }}" wire:navigate wire:click="markAsRead('{{ $notification->id }}')">View Order</a>@elseif(!$notification->read_at)<button class="btn btn-outline-secondary btn-sm rounded-pill" wire:click="markAsRead('{{ $notification->id }}')">Mark read</button>@endif
                        </div>
                    </div>
                </article>
            @empty
                <div class="p-5 text-center text-muted">You’re all caught up. No notifications yet.</div>
            @endforelse
        </div>
        <div class="p-3">{{ $notifications->links() }}</div>
    </div>
</div>
