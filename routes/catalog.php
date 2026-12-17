<?php

use App\Enums\ShopStatus;
use App\Http\Controllers\ShopOwner\CatalogSellingStatusController;
use App\Http\Controllers\ShopOwner\InventoryController;
use App\Http\Controllers\ShopOwner\ProductController;
use App\Http\Middleware\ResolveOwnedCatalogShop;
use App\Services\Catalog\ProductCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::prefix('products')->name('products.')->group(function () {
    Route::get('/', function (Request $request, ProductCatalog $catalog) {
        $user = $request->user();
        abort_unless($user?->hasRole('SHOP_OWNER'), 403);
        $shop = $user->shop;
        $status = $shop?->status;
        $search = $request->query('search') ?? '';
        abort_unless(is_string($search), 404);
        $search = mb_substr(trim($search), 0, 255);
        $products = null;
        if ($shop && $status === ShopStatus::Active) {
            $query = $catalog->owned($shop);
            if ($search !== '') {
                $query->where(function ($query) use ($search) {
                    $query->whereLike('products.name', "%$search%")->orWhereLike('products.slug', "%$search%")
                        ->orWhereExists(fn ($variants) => $variants->from('product_variants')
                            ->whereColumn('product_id', 'products.id')->where('status', '<>', 'ARCHIVED')->whereLike('sku', "%$search%"));
                });
            }
            $products = $catalog->summary($query)->paginate(20)->withQueryString();
            if ($products->currentPage() > $products->lastPage()) {
                return redirect()->to($products->url($products->lastPage()));
            }
        }

        return Inertia::render('shop-owner/products', [
            'products' => $products,
            'search' => $search,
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
        Route::get('create', [ProductController::class, 'editor'])->name('create');
        Route::post('/', [ProductController::class, 'save'])->name('store');
        Route::patch('bulk', [ProductController::class, 'bulk'])->name('bulk');
        Route::get('{product}', [ProductController::class, 'editor'])->whereUuid('product')->name('show');
        Route::put('{product}', [ProductController::class, 'save'])->whereUuid('product')->name('update');
        Route::patch('{product}/status', [ProductController::class, 'status'])->whereUuid('product')->name('status');
        Route::delete('{product}', [ProductController::class, 'destroy'])->whereUuid('product')->name('destroy');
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
