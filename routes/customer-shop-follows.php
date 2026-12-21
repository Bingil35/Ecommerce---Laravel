<?php

use App\Http\Controllers\Api\Customer\ShopFollowController;
use Illuminate\Support\Facades\Route;

// Theo dõi cửa hàng của khách (SCRUM-86/87). Nạp qua web.php: dùng session và CSRF, không cần token.
// Route dùng shopId nên không lộ id dòng shopfollowers; shopId sai định dạng UUID trả 404 như các route khác.
Route::middleware(['auth', 'active', 'verified', 'role:CUSTOMER', 'throttle:120,1'])
    ->prefix('api/customer')
    ->name('api.customer.')
    ->controller(ShopFollowController::class)
    ->group(function () {
        Route::get('followed-shops', 'index')->name('followed-shops.index');
        Route::put('shops/{shop}/follow', 'follow')->whereUuid('shop')->name('shops.follow');
        Route::delete('shops/{shop}/follow', 'unfollow')->whereUuid('shop')->name('shops.unfollow');
        Route::get('shops/{shop}/follow-status', 'status')->whereUuid('shop')->name('shops.follow-status');
    });
