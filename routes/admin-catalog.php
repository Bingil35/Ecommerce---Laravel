<?php

use App\Http\Controllers\Admin\CatalogController;
use App\Http\Controllers\Admin\ProductLabelsController;
use Illuminate\Support\Facades\Route;

Route::prefix('catalog')->name('catalog.')->group(function () {
    Route::get('/', [CatalogController::class, 'index'])->name('index');
    Route::post('{section}', [CatalogController::class, 'store'])->name('store');
    Route::put('{section}/{id}', [CatalogController::class, 'update'])->whereUuid('id')->name('update');
    Route::patch('{section}/{id}/status', [CatalogController::class, 'status'])->whereUuid('id')->name('status');
    Route::delete('{section}/{id}', [CatalogController::class, 'destroy'])->whereUuid('id')->name('destroy');
    Route::put('products/{product}/labels', ProductLabelsController::class)->whereUuid('product')->name('labels');
});
