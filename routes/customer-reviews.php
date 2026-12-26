<?php

use App\Http\Controllers\Api\Customer\ReviewController;
use Illuminate\Support\Facades\Route;

// Đánh giá của khách (SCRUM-98). Nạp qua web.php: dùng session và CSRF, không cần token.
Route::middleware(['auth', 'active', 'verified', 'role:CUSTOMER'])->prefix('api/customer/reviews')->name('api.customer.reviews.')
    ->controller(ReviewController::class)->group(function () {
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::get('likes', 'likes')->middleware('throttle:120,1')->name('likes');
        // PUT/DELETE: gọi lại bao nhiêu lần kết quả vẫn như nhau (thích một lần, bỏ thích một lần).
        Route::put('{review}/like', 'like')->middleware('throttle:60,1')->name('like');
        Route::delete('{review}/like', 'unlike')->middleware('throttle:60,1')->name('unlike');
    });
