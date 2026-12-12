<?php

use App\Http\Controllers\ShopOwner\CatalogImportController;
use Illuminate\Support\Facades\Route;

Route::get('import', [CatalogImportController::class, 'create'])->name('import');
Route::post('import', CatalogImportController::class)->name('import.store');
