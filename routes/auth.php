<?php

use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;
use Laravel\Fortify\Http\Controllers\NewPasswordController;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Laravel\Fortify\Http\Controllers\RegisteredUserController;
use Laravel\Fortify\RoutePath;

/*
|--------------------------------------------------------------------------
| Bổ sung rate limit cho các route POST của Fortify
|--------------------------------------------------------------------------
|
| Fortify chỉ cho cấu hình limiter của login và verification. Các route dưới đây
| đăng ký lại đúng URI (cùng prefix/domain/paths của Fortify), tên route và controller
| của Fortify, chỉ thêm middleware throttle. File này được nạp sau routes của Fortify
| nên thay thế route gốc (cùng method + URI). Limiter định nghĩa trong FortifyServiceProvider.
|
*/

Route::group([
    'prefix' => config('fortify.prefix'),
    'domain' => config('fortify.domain'),
], function () {
    $guest = 'guest:'.config('fortify.guard');

    if (Features::enabled(Features::registration())) {
        Route::post(RoutePath::for('register', '/register'), [RegisteredUserController::class, 'store'])
            ->middleware([$guest, 'throttle:register'])
            ->name('register.store');
    }

    if (Features::enabled(Features::resetPasswords())) {
        Route::post(RoutePath::for('password.email', '/forgot-password'), [PasswordResetLinkController::class, 'store'])
            ->middleware([$guest, 'throttle:password-email'])
            ->name('password.email');

        Route::post(RoutePath::for('password.update', '/reset-password'), [NewPasswordController::class, 'store'])
            ->middleware([$guest, 'throttle:password-reset'])
            ->name('password.update');
    }
});
