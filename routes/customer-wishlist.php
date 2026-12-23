<?php

use App\Http\Controllers\Api\Customer\WishlistController;
use Illuminate\Support\Facades\Route;

// Sản phẩm yêu thích của khách (SCRUM-86/87). Nạp qua web.php: dùng session và CSRF, không cần token.
// Route dùng productId nên không lộ id dòng wishlistitems; productId sai định dạng UUID trả 404 như các route khác.
Route::middleware(['auth', 'active', 'verified', 'role:CUSTOMER', 'throttle:120,1'])
    ->prefix('api/customer/wishlist')
    ->name('api.customer.wishlist.')
    ->controller(WishlistController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('status', 'status')->name('status');
        Route::put('items/{product}', 'store')->whereUuid('product')->name('items.store');
        Route::delete('items/{product}', 'destroy')->whereUuid('product')->name('items.destroy');
    });
