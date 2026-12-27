<?php

use App\Http\Controllers\Admin\CouponRestrictionController;
use App\Http\Controllers\Admin\ProductReviewController;
use App\Http\Controllers\Admin\ShopManagementController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\ShopOwner\VoucherController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'verified', 'role:ADMIN'])->group(function () {
    foreach (['admin' => 'admin.', 'api/admin' => 'api.admin.'] as $prefix => $name) {
        Route::prefix($prefix)->name($name)->group(function () use ($prefix) {
            Route::get('coupons', [VoucherController::class, 'index'])->name('coupons.index');
            Route::post('coupons', [VoucherController::class, 'store'])->name('coupons.store');
            Route::put('coupons/{coupon}', [VoucherController::class, 'update'])->whereUuid('coupon')->name('coupons.update');
            Route::delete('coupons/{coupon}', [VoucherController::class, 'destroy'])->whereUuid('coupon')->name('coupons.destroy');
            Route::get('coupon-restrictions', [CouponRestrictionController::class, 'index'])->name('coupon-restrictions.index');
            Route::post('coupon-restrictions', [CouponRestrictionController::class, 'store'])->name('coupon-restrictions.store');
            Route::get('coupon-restrictions/audits', [CouponRestrictionController::class, 'audits'])->name('coupon-restrictions.audits');
            Route::put('coupon-restrictions/{user}/release', [CouponRestrictionController::class, 'release'])->whereNumber('user')->name('coupon-restrictions.release');
            Route::get('users', [UserManagementController::class, 'index'])->name('users.index');
            Route::patch('users/{user}/status', [UserManagementController::class, 'status'])->whereNumber('user')->name('users.status');
            Route::get('shops', [ShopManagementController::class, 'index'])->name('shops.index');
            Route::patch('shops/{shop}/status', [ShopManagementController::class, 'status'])->whereUuid('shop')->name('shops.status');
            if ($prefix === 'admin') {
                Route::patch('product-reviews/bulk', [ProductReviewController::class, 'bulk'])->name('product-reviews.bulk');
            } else {
                Route::get('products/pending', [ProductReviewController::class, 'index'])->name('products.pending');
                Route::patch('products/review-bulk', [ProductReviewController::class, 'bulk'])->name('products.review-bulk');
                Route::patch('products/{product}/review', [ProductReviewController::class, 'decide'])->whereUuid('product')->name('products.review');
            }
        });
    }
});
