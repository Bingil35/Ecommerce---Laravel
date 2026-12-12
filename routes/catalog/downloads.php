<?php

use App\Http\Controllers\ShopOwner\CatalogDownloadController;
use Illuminate\Support\Facades\Route;

Route::get('template/{format}', [CatalogDownloadController::class, 'template'])
    ->whereIn('format', ['csv', 'xlsx'])->name('template');

Route::get('export/{format}', [CatalogDownloadController::class, 'export'])
    ->whereIn('format', ['csv', 'xlsx'])->name('export');
