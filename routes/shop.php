<?php

use App\Http\Controllers\Api\Customer\ShopRegistrationController;
use App\Http\Controllers\Api\ShopOwner\MyShopController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API cửa hàng (SCRUM-106)
|--------------------------------------------------------------------------
|
| Đường dẫn khớp với "Danh sách API" và frontend/src/services/shop/shopApi.ts.
| Vai trò được kiểm tra bằng middleware "role" (SCRUM-66); admin cũng đi qua được.
|
| File này CHƯA được nạp. Khi khung API sẵn sàng (php artisan install:api + Sanctum),
| nạp nó trong routes/api.php, bên trong nhóm đã đăng nhập, ví dụ:
|
|     Route::middleware('auth:sanctum')->group(base_path('routes/shop.php'));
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
