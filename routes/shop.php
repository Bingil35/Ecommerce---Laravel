<?php

use App\Http\Controllers\Api\Customer\ShopRegistrationController;
use App\Http\Controllers\Api\ShopOwner\MyShopController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API cửa hàng (SCRUM-106)
|--------------------------------------------------------------------------
|
| Đường dẫn khớp với "Danh sách API". Được nạp trong routes/web.php với tiền tố "api" và
| middleware auth, active, verified: React cùng domain gọi bằng phiên đăng nhập và CSRF.
| Vai trò được kiểm tra bằng middleware "role" (SCRUM-66); admin cũng đi qua được.
|
*/

Route::post('customer/shop-registration', ShopRegistrationController::class)
    ->middleware('role:CUSTOMER')
    ->name('customer.shop-registration');

Route::middleware('role:SHOP_OWNER')
    ->prefix('shop-owner/shop')
    ->name('shop-owner.shop.')
    ->group(function () {
        Route::post('/', [MyShopController::class, 'store'])->name('store');
        Route::get('me', [MyShopController::class, 'show'])->name('show');
        Route::put('me', [MyShopController::class, 'update'])->name('update');
        Route::post('me/images', [MyShopController::class, 'uploadImage'])->name('images');
    });
