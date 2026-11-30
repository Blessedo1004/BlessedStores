<?php

use Livewire\Component;

new class extends Component
{
   public $showNotification = false;
   public $userId;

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

        $notificationCount = Auth::user()->unreadNotifications->count();
        return [
            'notificationCount' => $notificationCount,
        ];
    }    
};
?>

<a href="{{ route('notifications.index') }}" wire:navigate aria-label="Notifications, {{ $notificationCount }} unread" class="btn btn-light rounded-circle p-2 position-relative" style="width: 40px; height: 40px;">
    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" class="text-secondary">
        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
    </svg>
     <span class="position-absolute top-0 translate-middle badge rounded-pill bg-danger">{{ $notificationCount > 0 ? $notificationCount : '' }}</span>
</a>