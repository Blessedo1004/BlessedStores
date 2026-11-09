<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? config('app.name') }}</title>
    <link rel="shortcut icon" type="image/x-icon" href="{{asset('imgs/logo/logo.png')}}">

    <!-- Google Fonts - Sora -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="{{ asset('css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/slick.css') }}">
    
    <!-- Main Project CSS -->
    <link rel="stylesheet" href="{{ asset('css/main.css') }}">

    <!-- Custom CSS-->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body>

    @php
        $storesNeedingPaymentSetup = auth()->user()?->can('store')
            ? auth()->user()->stores()
                ->where('payment_setup_status', '!=', 'ready')
                ->orderBy('name')
                ->get(['id', 'name', 'payment_setup_status', 'paystack_subaccount_code'])
            : collect();
    @endphp

    @if($storesNeedingPaymentSetup->isNotEmpty() && !request()->routeIs('stores.settlement'))
        <div
            id="settlementReminderModal"
            class="store-info-overlay settlement-reminder"
            role="presentation"
        >
            <section class="store-info-panel" role="dialog" aria-modal="true" aria-labelledby="settlement-reminder-title">
                <header class="store-info-panel-header">
                    <div>
                        <span class="badge text-bg-warning mb-2">Action needed</span>
                        <h2 id="settlement-reminder-title" class="store-info-panel-title">Complete your store settlement setup</h2>
                    </div>
                    <button type="button" class="store-info-close" aria-label="Close reminder" data-dismiss-settlement-reminder>×</button>
                </header>

                <div class="store-info-panel-body">
                    <div class="store-info-card">
                        <p>Complete settlement setup for each store below to enable product listings and prepare the store to receive payments.</p>

                        <ul class="list-group list-group-flush mb-4">
                            @foreach($storesNeedingPaymentSetup as $storeNeedingSetup)
                                <li class="list-group-item px-0 bg-transparent">
                                    <div class="fw-semibold">{{ $storeNeedingSetup->name }}</div>
                                    @if($storeNeedingSetup->payment_setup_status === 'requires_review')
                                        <small class="text-warning-emphasis">Contact Blessed Stores Support to verify and review its subaccount in the Paystack Dashboard.</small>
                                    @elseif($storeNeedingSetup->payment_setup_status === 'processing')
                                        <small class="text-muted">Settlement setup is processing. Please do not submit another request.</small>
                                    @else
                                        <small class="text-muted">Settlement setup is {{ str_replace('_', ' ', $storeNeedingSetup->payment_setup_status) }}.</small>
                                    @endif
                                </li>
                            @endforeach
                        </ul>

                        <div class="d-flex flex-column flex-sm-row justify-content-end gap-2">
                            <button type="button" class="btn btn-outline-secondary" data-dismiss-settlement-reminder>Remind me later</button>
                            <a class="btn btn-dark" href="{{ route('stores.settlement') }}" wire:navigate data-dismiss-settlement-reminder>Go to Payment Setup</a>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    @endif

    @if(session('login-success'))
        <div class="alert alert-success border-0 shadow-sm mb-4 p-3 d-flex gap-2 small justify-content-center col-9 col-md-5 position-fixed align-items-center" wire:transition>
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" class="flex-shrink-0 mt-0.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
            </svg>
            <span>{{session('login-success')}}</span>
        </div>
        
    @endif

     <!-- preloader start -->
   <div id="preloader">
      <div class="bd-loader-inner">
         <div class="bd-loader">
            <span class="bd-loader-item"></span>
            <span class="bd-loader-item"></span>
            <span class="bd-loader-item"></span>
            <span class="bd-loader-item"></span>
            <span class="bd-loader-item"></span>
            <span class="bd-loader-item"></span>
            <span class="bd-loader-item"></span>
            <span class="bd-loader-item"></span>
         </div>
      </div>
   </div>
   <!-- preloader end -->    

    <div class="dashboard-layout">
        
        <!-- Sidebar Navigation -->
        <aside class="dashboard-sidebar d-flex flex-col justify-between" id="dashboardSidebar">
            <div>
                <!-- Brand Brand/Logo Header -->
                <div class="sidebar-brand d-flex align-items-center justify-content-between">
                    <a href="{{ route('home') }}" class="d-flex align-items-center gap-2">
                        <img src="{{ asset('imgs/logo/logo.png') }}" alt="logo" class="mb-3 logo">
                    </a>
                    <button class="btn btn-link text-white p-0 sidebar-toggle-btn d-lg-none" id="closeSidebarBtn">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Nav Links -->
                <nav class="nav flex-column mt-4">
                    <a href="{{ route('dashboard')}}" class="nav-link  {{ request()->routeIs('dashboard') ? 'active' : ''}}" wire:navigate>
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2H6a2 2 0 01-2-2v-4zM14 16a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2h-2a2 2 0 01-2-2v-4z" />
                        </svg>
                        <span>Overview</span>
                    </a>
                    
                    @can('store')
                        <a href="{{ route('stores.settlement') }}" class="nav-link {{ request()->routeIs('stores.settlement') ? 'active' : ''}}" wire:navigate>
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M5 6h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2Zm3 9h4" />
                            </svg>
                            <span>Payment Setup</span>
                        </a>
                      <a href="{{ route('products') }}" class="nav-link {{ request()->routeIs('products') || request()->routeIs('products.create') || request()->routeIs('products.edit') ? 'active' : ''}}" wire:navigate>
                          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                              <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                          </svg>
                          <span>Products</span>
                      </a>
                    @endcan
                    
                    @if(Gate::allows('store'))
                          <a class="nav-link {{ request()->routeIs('store-orders.*') ? 'active' : '' }}" href="{{ route('store-orders.index') }}" wire:navigate>
                              <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                  <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                              </svg>
                              <span>Store Orders</span>
                          </a>
                    @endif

                    @can('admin-super-admin-or-customer')
                        <a class="nav-link {{ request()->routeIs('orders.*') ? 'active' : '' }}" href="{{ route('orders.index') }}" wire:navigate>
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5h6m-6 4h6m-6 4h6m-6 4h6M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" /></svg>
                            <span>Orders</span>
                        </a>
                    @endcan

                    {{-- <a class="nav-link" href="#">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                        <span>Customers</span>
                    </a> --}}

                    <a class="nav-link" href="#" wire:navigate>
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10a2 2 0 01-2 2h-2a2 2 0 01-2-2zm9-1v-6a2 2 0 00-2-2h-2a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2z" />
                        </svg>
                        <span>Analytics</span>
                    </a>

                    @can('super-admin')
                      <a class="nav-link {{ request()->routeIs('categories') || request()->routeIs('categories.create') || request()->routeIs('categories.edit') ? 'active' : ''}} }}" href="{{ route('categories') }}" wire:navigate>
                          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                              <path stroke-linecap="round" stroke-linejoin="round" d="M20.59 13.41 13.41 20.59a2 2 0 0 1-2.82 0L3.41 13.41a2 2 0 0 1 0-2.82l7.18-7.18a2 2 0 0 1 1.41-.59H18a2 2 0 0 1 2 2v6a2 2 0 0 1-.59 1.41Z" />
                              <circle cx="16" cy="8" r="1" />
                          </svg>
                          <span>Categories</span>
                      </a>
                    @endcan

                    @can('super-admin')
                      <a class="nav-link {{ request()->routeIs('admins') || request()->routeIs('admins.create') || request()->routeIs('admins.edit') ? 'active' : ''}} }}" href="{{ route('admins') }}" wire:navigate>
                          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                              <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                          </svg>
                          <span>Admins</span>
                      </a>
                    @endcan

                    @if (Gate::allows('super-admin') || Gate::allows('admin') || Gate::allows('store'))
                          <a class="nav-link {{ request()->routeIs('stores') || request()->routeIs('stores.edit') ? 'active' : ''}}" href="{{ route('stores') }}" wire:navigate>
                              <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                  <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 21V16.5h-3V21m-6.213-9.103V18.75a.75.75 0 0 0 .75.75h14.25a.75.75 0 0 0 .75-.75v-6.853m-15.75 0a.75.75 0 0 1 .462-.692l7.5-3a.75.75 0 0 1 .576 0l7.5 3a.75.75 0 0 1 .462.692M3.75 12h16.5" />
                              </svg>
                              <span>Stores</span>
                          </a>
                    @endif

                    @if (Gate::allows('super-admin') || Gate::allows('admin'))
                          <a class="nav-link {{ request()->routeIs('store-applications') ? 'active' : ''}}" href="{{ route('store-applications') }}" wire:navigate>
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"> 
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 3.75h6A2.25 2.25 0 0 1 17.25 6v12A2.25 2.25 0 0 1 15 20.25H9A2.25 2.25 0 0 1 6.75 18V6A2.25 2.25 0 0 1 9 3.75ZM9 8.25h6M9 12h6M9 15.75h3" /> 
                            </svg>
                            <span>Store Applications</span>
                          </a>
                    @endif
                </nav>
                
            <a href="{{ route('profile') }}" class="sidebar-profile nav-link d-lg-none" wire:navigate>
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.25a7.5 7.5 0 0 1 15 0" />
                </svg>
                <span>
                    <strong class="d-block">{{ Auth::user()->name }}</strong>
                    <small>{{ Auth::user()->email }}</small>
                </span>
            </a>

            <livewire:logout />    
            </div>

        </aside>

        <!-- Main Dashboard View Container -->
        <main class="dashboard-main d-flex flex-column">
            
            <!-- Top Dashboard Header -->
            <header class="dashboard-header d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <button class="btn btn-link text-dark p-0 sidebar-toggle-btn d-lg-none" id="openSidebarBtn">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                    @if(Gate::allows('customer') || Gate::allows('store'))
                    <div class="position-relative d-none d-md-block">
                        <span class="position-absolute start-0 top-50 translate-middle-y ps-3 text-muted">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </span>
                        <input type="text" class="header-search-bar" placeholder="Search orders, products...">
                    </div>
                     @endif
                </div> 
             


                <!-- User Profile & Notifications dropdown -->
                <div class="d-flex align-items-center gap-3">
                    <!-- Notifications -->
                    <a href="{{ route('notifications.index') }}" wire:navigate aria-label="Notifications, {{ Auth::user()->unreadNotifications()->count() }} unread" class="btn btn-light rounded-circle p-2 position-relative" style="width: 40px; height: 40px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" class="text-secondary">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                        </svg>
                        @if(Auth::user()->unreadNotifications()->exists())<span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">{{ Auth::user()->unreadNotifications()->count() }}</span>@endif
                    </a>

                    <!-- Divider -->
                    <div class="vr bg-secondary opacity-25" style="height: 24px;"></div>

                    <!-- User Profile Dropdown -->
                    <div class="dropdown d-none d-lg-block">
                        <button class="btn btn-link text-decoration-none d-flex align-items-center gap-2 p-0 text-dark" type="button" id="userMenuButton" data-bs-toggle="dropdown" aria-expanded="false">
                            {{-- <div class="rounded-circle d-flex align-items-center justify-content-center bg-color-1 text-white fw-bold shadow-sm" style="width: 40px; height: 40px; background-color: var(--primary-color);">
                                
                            </div> --}}
                            <a href="{{ route('profile') }}" wire:navigate>
                                <div class="text-start d-none d-sm-block">
                                    <h5 class="mb-0">{{ Auth::user()->name }}</h5>
                                    <h6 class="text-muted">{{ Auth::user()->email }}</h6>
                                </div>
                            </a>

                        </button>
                    </div>
                </div>
            </header>
          {{ $slot }}  
        </main>
    </div>
    <script src="{{asset('js/jquery-3.6.0.min.js')}}"></script>
    <script src="{{asset('js/slick.min.js')}}"></script>
     <script src="{{asset('js/main.js')}}"></script>
    @livewireScripts
    <script>
        (() => {
            const modal = document.getElementById('settlementReminderModal');
            if (!modal) return;

            const dismiss = () => {
                modal.hidden = true;
            };

            modal.querySelectorAll('[data-dismiss-settlement-reminder]').forEach((button) => {
                button.addEventListener('click', dismiss);
            });
            modal.addEventListener('click', (event) => {
                if (event.target === modal) dismiss();
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !modal.hidden) dismiss();
            });
        })();
    </script>
</body>
</html>
          
          
          
