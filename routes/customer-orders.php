<?php

use App\Http\Controllers\Api\Customer\CheckoutController;
use App\Http\Controllers\Api\Customer\OrderController;
use App\Http\Controllers\CheckoutPageController;
use App\Http\Controllers\OrderPageController;
use Illuminate\Support\Facades\Route;

// Đặt hàng COD (SCRUM-90) và theo dõi đơn hàng (SCRUM-94). Nạp qua web.php: dùng session và CSRF, không cần token.
Route::middleware(['auth', 'active', 'verified', 'role:CUSTOMER'])->group(function () {
    Route::get('checkout', [CheckoutPageController::class, 'show'])->name('checkout');
    Route::post('checkout', [CheckoutPageController::class, 'select'])->name('checkout.select');
    Route::get('orders/{order}/placed', [CheckoutPageController::class, 'placed'])->whereUuid('order')->name('orders.placed');
    Route::get('account/orders', [OrderPageController::class, 'index'])->name('account.orders');
    Route::get('account/orders/{order}', [OrderPageController::class, 'show'])->whereUuid('order')->name('account.orders.show');

    Route::prefix('api/customer')->name('api.customer.')->group(function () {
        Route::post('checkout/preview', [CheckoutController::class, 'preview'])->middleware('throttle:120,1')->name('checkout.preview');
        Route::post('orders', [CheckoutController::class, 'store'])->middleware('throttle:20,1')->name('orders.store');
        Route::get('orders', [OrderController::class, 'index'])->middleware('throttle:120,1')->name('orders.index');
        Route::get('orders/{order}', [OrderController::class, 'show'])->whereUuid('order')->middleware('throttle:120,1')->name('orders.show');
        Route::post('orders/sub-orders/{suborder}/cancel', [OrderController::class, 'cancel'])
            ->whereUuid('suborder')->middleware('throttle:20,1')->name('orders.cancel');
        Route::post('orders/sub-orders/{suborder}/confirm-received', [OrderController::class, 'confirmReceived'])
            ->whereUuid('suborder')->middleware('throttle:20,1')->name('orders.confirm-received');
    });
});
