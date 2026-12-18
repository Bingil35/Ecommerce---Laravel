<?php

use App\Http\Controllers\Api\Customer\CheckoutController;
use App\Http\Controllers\CheckoutPageController;
use Illuminate\Support\Facades\Route;

// Đặt hàng COD (SCRUM-90). Nạp qua web.php: dùng session và CSRF, không cần token.
Route::middleware(['auth', 'active', 'verified', 'role:CUSTOMER'])->group(function () {
    Route::get('checkout', [CheckoutPageController::class, 'show'])->name('checkout');
    Route::post('checkout', [CheckoutPageController::class, 'select'])->name('checkout.select');
    Route::get('orders/{order}/placed', [CheckoutPageController::class, 'placed'])->whereUuid('order')->name('orders.placed');

    Route::prefix('api/customer')->name('api.customer.')->group(function () {
        Route::post('checkout/preview', [CheckoutController::class, 'preview'])->middleware('throttle:120,1')->name('checkout.preview');
        Route::post('orders', [CheckoutController::class, 'store'])->middleware('throttle:20,1')->name('orders.store');
    });
});
