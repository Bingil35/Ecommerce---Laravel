<?php

use App\Http\Controllers\Api\Customer\RecentlyViewedController;
use App\Http\Controllers\RecentlyViewedPageController;
use Illuminate\Support\Facades\Route;

// Sản phẩm đã xem gần đây của khách (SCRUM-86/87). Nạp qua web.php: dùng session và CSRF, không cần token.
// Route dùng productId nên không lộ id dòng; productId sai định dạng UUID trả 404 như các route khác.
Route::middleware(['auth', 'active', 'verified', 'role:CUSTOMER'])
    ->get('recently-viewed', RecentlyViewedPageController::class)->name('recently-viewed');

Route::middleware(['auth', 'active', 'verified', 'role:CUSTOMER'])
    ->prefix('api/customer/recently-viewed')
    ->name('api.customer.recently-viewed.')
    ->controller(RecentlyViewedController::class)
    ->group(function () {
        // Trang chi tiết sản phẩm gọi mỗi lần mở: 60 lần/phút/user, bộ đếm riêng (prefix) để không
        // dùng chung với giới hạn 120 lần/phút của các API khách khác.
        Route::post('/', 'store')->middleware('throttle:60,1,recently-viewed')->name('store');

        Route::middleware('throttle:120,1')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::delete('/', 'clear')->name('clear');
            Route::delete('{product}', 'destroy')->whereUuid('product')->name('destroy');
        });
    });
