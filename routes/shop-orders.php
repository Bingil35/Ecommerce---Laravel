<?php

use App\Http\Controllers\ShopOwner\OrderController;
use App\Http\Middleware\ResolveOwnedCatalogShop;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'verified', ResolveOwnedCatalogShop::class])->group(function () {
    Route::prefix('shop-owner/orders')->name('shop-owner.orders.')->group(function () {
        Route::get('/', [OrderController::class, 'index'])->name('index');
        Route::get('{suborder}', [OrderController::class, 'show'])->whereUuid('suborder')->name('show');
    });

    Route::prefix('api/shop-owner/orders')->name('api.shop-owner.orders.')->group(function () {
        Route::get('/', [OrderController::class, 'index'])->middleware('throttle:120,1')->name('index');
        Route::get('{suborder}', [OrderController::class, 'show'])->whereUuid('suborder')->middleware('throttle:120,1')->name('show');
        Route::patch('{suborder}/status', [OrderController::class, 'update'])->whereUuid('suborder')->middleware('throttle:30,1')->name('update');
    });
});
