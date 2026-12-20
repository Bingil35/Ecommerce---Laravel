<?php

use App\Http\Controllers\Api\Customer\CartController;
use App\Http\Controllers\Api\Customer\CouponController;
use App\Http\Controllers\CartPageController;
use Illuminate\Support\Facades\Route;

// Giỏ hàng và voucher của khách (SCRUM-90). Nạp qua web.php: dùng session và CSRF, không cần token.
Route::middleware(['auth', 'active', 'verified', 'role:CUSTOMER'])->group(function () {
    Route::get('cart', CartPageController::class)->name('cart');

    Route::prefix('api/customer')->name('api.customer.')->middleware('throttle:120,1')->group(function () {
        Route::get('cart', [CartController::class, 'show'])->name('cart.show');
        Route::post('cart/items', [CartController::class, 'store'])->name('cart.items.store');
        Route::patch('cart/items/{item}', [CartController::class, 'update'])->whereUuid('item')->name('cart.items.update');
        Route::delete('cart/items/{item}', [CartController::class, 'destroy'])->whereUuid('item')->name('cart.items.destroy');
        Route::get('coupons', [CouponController::class, 'index'])->name('coupons.index');
        Route::post('coupons/validate', [CouponController::class, 'check'])->name('coupons.validate');
    });
});
