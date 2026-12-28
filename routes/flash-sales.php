<?php

use App\Http\Controllers\FlashCampaignsController;
use App\Http\Controllers\PublicFlashSalesController;
use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

// Storefront browsing is public; the component prefix opts out of AppLayout.
// All campaign management and mutations stay in the protected group below.
Route::get('flash-sales', [StorefrontController::class, 'flashSales'])->name('flash-sales.index');
Route::get('api/public/flash-sales', [PublicFlashSalesController::class, 'index'])->middleware('throttle:120,1');

Route::middleware(['auth', 'active', 'verified', 'role:SHOP_OWNER,ADMIN'])->group(function (): void {
    Route::inertia('manage/flash-sales', 'flash-sales/manage');
    Route::prefix('api/manage/flash-sales')->middleware('throttle:120,1')->group(function (): void {
        Route::get('shops', [FlashCampaignsController::class, 'shops']);
        Route::get('variants', [FlashCampaignsController::class, 'variants']);
        Route::get('/', [FlashCampaignsController::class, 'index']);
        Route::post('/', [FlashCampaignsController::class, 'store']);
        Route::put('{campaign}', [FlashCampaignsController::class, 'update'])->whereUuid('campaign');
        Route::post('{campaign}/actions', [FlashCampaignsController::class, 'decide'])->whereUuid('campaign');
    });
});
