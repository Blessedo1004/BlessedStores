<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\WebController;
use Illuminate\Support\Facades\Broadcast;

Broadcast::routes();


Route::get('/', [WebController::class,'home'])->name('home');

Route::livewire('/signup', 'auth.⚡signup')->name('signUp');
Route::livewire('/register-store', 'auth.⚡register-store')->name('register-store');
Route::livewire('/preregistration-notice', 'auth.⚡preregistration-notice')->name('preregistration-notice');
Route::livewire('/store-preapplication-notice', 'auth.⚡store-preapplication-notice')->name('store-preapplication-notice');
Route::livewire('/forgot-password', 'auth.⚡forgot-password')->name('forgot-password');
Route::livewire('/forgot-password-verify', 'auth.⚡forgot-password-verify')->name('forgot-password-verify');
Route::livewire('/reset-password', 'auth.⚡reset-password')->name('reset-password');
Route::livewire('/product-details/{slug}', '.⚡product-details')->name('product-details');
Route::livewire('/store-details/{slug}', '.⚡store-details')->name('store-details');
Route::livewire('/new-arrivals', '.⚡all-new-arrivals')->name('all-new-arrivals');
Route::livewire('/category-products/{slug}', '.⚡category-products')->name('category-products');
Route::livewire('/checkout', '.⚡checkout')->name('checkout');
Route::livewire('/track-order', '⚡track-order')->name('track-order');

Route::middleware('cache.headers:no_store,private')->controller(AuthController::class)->group(function(){
    Route::get('/login','showSignIn')->name('login');
    Route::post('/login','signIn')->name('auth.signin')->middleware('throttle:auth');
});

Route::group(['middleware' => ['auth', 'cache.headers:no_store,private', 'auth.session']], function () {
   Route::livewire('/dashboard', '⚡dashboard')->name('dashboard');
   Route::livewire('/stores', 'stores.⚡index')->name('stores')->middleware(['can:admin-super-admin-or-store']);
   Route::livewire('/stores/edit/{slug}', 'stores.⚡edit')->name('stores.edit')->middleware(['can:admin-super-admin-or-store']);
   Route::livewire('/stores/settlement', 'stores.⚡store-settlement')->name('stores.settlement')->middleware(['can:store']);
   Route::livewire('/store-applications', 'stores.⚡applications')->name('store-applications')->middleware(['can:admin-or-super-admin']);
   Route::livewire('/admins', 'admins.⚡index')->name('admins')->middleware(['can:super-admin']);
   Route::livewire('/admins/create', 'admins.⚡create')->name('admins.create')->middleware(['can:super-admin']);
   Route::livewire('/admins/edit/{user}', 'admins.⚡edit')->name('admins.edit')->middleware(['can:super-admin']);
   Route::livewire('/profile', '⚡profile')->name('profile');
   Route::livewire('/change-password', '⚡change-password')->name('change-password');
   Route::livewire('/notifications', '⚡notifications')->name('notifications.index');
   Route::livewire('/products', 'products.⚡index')->name('products')->middleware(['can:store']);
   Route::livewire('/products/create', 'products.⚡create')->name('products.create')->middleware(['can:store']);
   Route::livewire('/products/edit/{slug}', 'products.⚡edit')->name('products.edit')->middleware(['can:store']);
   Route::livewire('/orders', 'orders.⚡index')->name('orders.index')->middleware(['can:admin-super-admin-or-customer']);
   Route::livewire('/orders/{order}', 'orders.⚡show')->name('orders.show')->middleware(['can:admin-super-admin-or-customer']);
   Route::livewire('/store/orders', 'orders.⚡store-index')->name('store-orders.index')->middleware(['can:store']);
   Route::livewire('/store/orders/{order}', 'orders.⚡store-show')->name('store-orders.show')->middleware(['can:store']);
   Route::livewire('/add-store', 'stores.⚡register-store')->name('stores.register')->middleware(['can:store']);
   Route::livewire('/categories', 'categories.⚡index')->name('categories')->middleware(['can:super-admin']);
   Route::livewire('/categories/create', 'categories.⚡create')->name('categories.create')->middleware(['can:super-admin']);
   Route::livewire('/categories/edit/{slug}', 'categories.⚡edit')->name('categories.edit')->middleware(['can:super-admin']);
});

Route::get('/payment/callback', [PaymentController::class, 'callback'])->name('payment.callback');
Route::livewire('/payment/successful', '.⚡payment-successful')->name('payment.successful');
Route::post('/payment/paystack/webhook', [PaymentController::class, 'webhook'])->name('payment.webhook');

