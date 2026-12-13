<?php

use App\Http\Controllers\Api\PublicStorefrontController;
use Illuminate\Support\Facades\Route;

// Trang chủ và danh mục công khai (SCRUM-71), không cần đăng nhập.
Route::prefix('public')->middleware('throttle:120,1')->name('api.public.')
    ->controller(PublicStorefrontController::class)->group(function () {
        Route::get('home', 'home')->name('home');
        Route::get('categories', 'categories')->name('categories');
        Route::get('brands', 'brands')->name('brands');
        Route::get('banners', 'banners')->name('banners');
        Route::get('products', 'products')->name('products');
        Route::get('shops', 'shops')->name('shops');
        Route::get('shops/{slug}', 'shop')->name('shops.show');
    });
