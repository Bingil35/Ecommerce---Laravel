<?php

use App\Http\Controllers\Api\PublicStorefrontController;
use Illuminate\Support\Facades\Route;

// Trang chủ, danh mục, tìm kiếm và chi tiết sản phẩm công khai (SCRUM-71, SCRUM-75, SCRUM-78), không cần đăng nhập.
Route::prefix('public')->middleware('throttle:120,1')->name('api.public.')
    ->controller(PublicStorefrontController::class)->group(function () {
        Route::get('home', 'home')->name('home');
        Route::get('categories', 'categories')->name('categories');
        Route::get('brands', 'brands')->name('brands');
        Route::get('banners', 'banners')->name('banners');
        Route::get('products', 'products')->name('products');
        Route::get('products/{slug}', 'product')->name('products.show');
        Route::get('products/{slug}/related', 'relatedProducts')->name('products.related');
        Route::get('shops', 'shops')->name('shops');
        Route::get('shop-locations', 'shopLocations')->name('shop-locations');
        Route::get('shops/{slug}', 'shop')->name('shops.show');
    });
