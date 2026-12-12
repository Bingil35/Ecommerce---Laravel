<?php

use App\Enums\ShopStatus;
use App\Http\Controllers\ShopOwner\CatalogSellingStatusController;
use App\Http\Controllers\ShopOwner\InventoryController;
use App\Http\Middleware\ResolveOwnedCatalogShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::prefix('products')->name('products.')->group(function () {
    Route::get('/', function (Request $request) {
        $user = $request->user();
        abort_unless($user?->hasRole('SHOP_OWNER'), 403);
        $status = $user->shop?->status;

        return Inertia::render('shop-owner/products', [
            'shopStatus' => $status?->value,
            'sellingStatusUrl' => $status?->canToggleSellingPause() ? route('shop-owner.products.selling-status') : null,
            'inventoryUrl' => $status !== null && ! $status->isRestricted() ? route('shop-owner.products.inventory.index') : null,
            'importUrl' => $status === ShopStatus::Active && Route::has('shop-owner.products.import') ? route('shop-owner.products.import') : null,
            'downloads' => $status !== null && ! $status->isRestricted() && Route::has('shop-owner.products.export') ? [
                'templateCsv' => route('shop-owner.products.template', 'csv'),
                'templateXlsx' => route('shop-owner.products.template', 'xlsx'),
                'exportCsv' => route('shop-owner.products.export', 'csv'),
                'exportXlsx' => route('shop-owner.products.export', 'xlsx'),
            ] : null,
        ]);
    })->name('index');

    Route::middleware(ResolveOwnedCatalogShop::class)->group(function () {
        Route::patch('selling-status', CatalogSellingStatusController::class)->name('selling-status');
        Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::patch('inventory/{variant}', [InventoryController::class, 'update'])->whereUuid('variant')->name('inventory.update');
        Route::get('inventory/{variant}/history', [InventoryController::class, 'history'])->whereUuid('variant')->name('inventory.history');

        foreach (['downloads', 'import'] as $feature) {
            $file = __DIR__.'/catalog/'.$feature.'.php';

            if (is_file($file)) {
                require $file;
            }
        }
    });
});
