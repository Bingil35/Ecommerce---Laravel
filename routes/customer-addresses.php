<?php

use App\Http\Controllers\Api\Customer\CustomerAddressController;
use Illuminate\Support\Facades\Route;

Route::inertia('account/addresses', 'settings/addresses')
    ->middleware(['auth', 'active', 'verified', 'role:CUSTOMER'])
    ->name('account.addresses');

// Nạp qua web.php để dùng session và CSRF hiện có; không cần JWT/Sanctum.
Route::middleware(['auth', 'active', 'verified', 'role:CUSTOMER'])
    ->prefix('api/customer/addresses')
    ->name('customer.addresses.')
    ->group(function () {
        Route::get('catalog/provinces', [CustomerAddressController::class, 'provinces'])->name('provinces');
        Route::get('catalog/provinces/{province}/wards', [CustomerAddressController::class, 'wards'])->where('province', '[0-9]{2}')->name('wards');
        Route::get('/', [CustomerAddressController::class, 'index'])->name('index');
        Route::post('/', [CustomerAddressController::class, 'store'])->name('store');
        Route::get('{address}', [CustomerAddressController::class, 'show'])->whereUuid('address')->name('show');
        Route::put('{address}', [CustomerAddressController::class, 'update'])->whereUuid('address')->name('update');
        Route::delete('{address}', [CustomerAddressController::class, 'destroy'])->whereUuid('address')->name('destroy');
        Route::put('{address}/default', [CustomerAddressController::class, 'setDefault'])->whereUuid('address')->name('default');
    });
