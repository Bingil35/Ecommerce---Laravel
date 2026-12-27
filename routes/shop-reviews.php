<?php

use App\Http\Controllers\ShopOwner\ReviewController;
use App\Http\Middleware\ResolveOwnedCatalogShop;
use Illuminate\Support\Facades\Route;

// Đánh giá sản phẩm của shop (SCRUM-98): chủ shop xem và trả lời.
Route::middleware(['auth', 'active', 'verified', ResolveOwnedCatalogShop::class])->group(function () {
    Route::get('shop-owner/reviews', [ReviewController::class, 'index'])->name('shop-owner.reviews.index');

    Route::prefix('api/shop-owner/reviews')->name('api.shop-owner.reviews.')->group(function () {
        Route::get('/', [ReviewController::class, 'index'])->middleware('throttle:120,1')->name('index');
        Route::post('{review}/reply', [ReviewController::class, 'reply'])->middleware('throttle:30,1')->name('reply');
    });
});
