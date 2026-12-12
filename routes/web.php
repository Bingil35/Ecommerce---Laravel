<?php

use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::get('/', StorefrontController::class)->name('home');

// Công khai: phải đọc được khi chưa đăng nhập (liên kết từ form đăng ký).
Route::inertia('dieu-khoan-su-dung', 'legal/terms')->name('terms');

/*
|--------------------------------------------------------------------------
| Quy tắc truy cập cho người đã đăng nhập
|--------------------------------------------------------------------------
|
| Thứ tự middleware: auth -> active -> verified -> role.
| - active:   tài khoản bị khóa giữa chừng sẽ bị đăng xuất, hủy session, trả 403.
| - verified: tài khoản CHƯA xác minh email được đăng nhập, xem/sửa hồ sơ, đăng xuất và
|             gửi lại mail xác minh, nhưng KHÔNG được dùng các chức năng được bảo vệ
|             (dashboard, khu vực theo vai trò, bảo mật tài khoản...). Mọi nhóm route
|             chức năng mới phải dùng đủ ['auth', 'active', 'verified'].
| - role:     phân quyền theo vai trò kiểm tra ở backend (ADMIN được vào mọi khu vực).
|
*/

Route::middleware(['auth', 'active', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

Route::middleware(['auth', 'active', 'verified', 'role:ADMIN'])->prefix('admin')->name('admin.')->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    require __DIR__.'/admin-catalog.php';
});

Route::middleware(['auth', 'active', 'verified', 'role:SHOP_OWNER'])->prefix('shop-owner')->name('shop-owner.')->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    require __DIR__.'/catalog.php';
});

require __DIR__.'/auth.php';
require __DIR__.'/settings.php';
