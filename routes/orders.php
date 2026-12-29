<?php

use App\Http\Controllers\KalaPointsController;
use App\Http\Controllers\OrdersController;
use Illuminate\Support\Facades\Route;

Route::get('api/public/products/{product}/reviews', [OrdersController::class, 'publicReviews'])->whereUuid('product')->middleware('throttle:120,1');
Route::middleware(['auth', 'active', 'verified'])->group(function (): void {
    Route::middleware('role:CUSTOMER')->group(function (): void {
        Route::inertia('kala-xu', 'storefront/kala-points');
        Route::get('api/customer/kala-xu', [KalaPointsController::class, 'show']);
        Route::post('api/customer/kala-xu/check-in', [KalaPointsController::class, 'checkIn'])->middleware('throttle:10,1');
        Route::get('checkout', [OrdersController::class, 'checkoutPage']);
        Route::get('orders', [OrdersController::class, 'page']);
        Route::get('orders/{suborder}', [OrdersController::class, 'detailPage'])->whereUuid('suborder');
        Route::get('orders/{suborder}/items/{line}/image', [OrdersController::class, 'image'])->whereUuid(['suborder', 'line']);
        Route::get('api/customer/orders', [OrdersController::class, 'index']);
        Route::get('api/customer/orders/{suborder}', [OrdersController::class, 'show'])->whereUuid('suborder');
        Route::post('api/customer/checkout/quote', [OrdersController::class, 'quote'])->middleware('throttle:60,1');
        Route::post('api/customer/checkout', [OrdersController::class, 'place'])->middleware('throttle:30,1');
        Route::patch('api/customer/orders/{suborder}', [OrdersController::class, 'transition'])->whereUuid('suborder');
        Route::post('api/customer/orders/{suborder}/reviews', [OrdersController::class, 'review'])->whereUuid('suborder')->middleware('throttle:30,1');
    });
    Route::get('manage/orders', [OrdersController::class, 'page'])->middleware('role:SHOP_OWNER,ADMIN');
    Route::get('api/manage/orders', [OrdersController::class, 'index'])->middleware('role:SHOP_OWNER,ADMIN');
    Route::patch('api/manage/orders/{suborder}', [OrdersController::class, 'transition'])->whereUuid('suborder')->middleware('role:SHOP_OWNER,ADMIN');
    Route::middleware('role:ADMIN')->group(function (): void {
        Route::inertia('admin/customer-reviews', 'orders/reviews');
        Route::get('api/admin/customer-reviews', [OrdersController::class, 'reviews']);
        Route::patch('api/admin/customer-reviews/{review}', [OrdersController::class, 'moderate'])->whereUuid('review');
    });
});
