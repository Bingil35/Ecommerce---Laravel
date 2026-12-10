<?php

use App\Http\Controllers\ShopOwner\CatalogImportController;
use Illuminate\Support\Facades\Route;

Route::inertia('import', 'shop-owner/import-products')->name('import');
Route::post('import', CatalogImportController::class)->name('import.store');
