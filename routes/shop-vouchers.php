<?php

use App\Http\Controllers\ShopOwner\VoucherController;
use Illuminate\Support\Facades\Route;

// Both interfaces use web sessions and CSRF, like the existing shop catalog.
foreach (['shop-owner/coupons' => 'shop-owner.coupons.', 'api/shop-owner/coupons' => 'api.shop-owner.coupons.'] as $prefix => $name) {
    Route::middleware(['auth', 'active', 'verified', 'role:SHOP_OWNER'])->prefix($prefix)->name($name)->group(function (): void {
        Route::get('/', [VoucherController::class, 'index'])->name('index');
        Route::post('/', [VoucherController::class, 'store'])->name('store');
        Route::put('{coupon}', [VoucherController::class, 'update'])->whereUuid('coupon')->name('update');
        // Soft-disable, including used vouchers. Never erase redemption history.
        Route::delete('{coupon}', [VoucherController::class, 'destroy'])->whereUuid('coupon')->name('destroy');
    });
}
