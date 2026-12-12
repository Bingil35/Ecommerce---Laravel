<?php

namespace App\Http\Controllers\ShopOwner;

use App\Enums\ShopStatus;
use App\Models\Shop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CatalogSellingStatusController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);
        $request->validate(['paused' => ['required', 'boolean']]);

        $shop->getConnection()->transaction(function () use ($shop, $request): void {
            $ownedShop = $shop->newQuery()
                ->whereKey($shop->id)
                ->where('owner_user_id', $request->user()?->getAuthIdentifier())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($ownedShop->status->canToggleSellingPause(), 403, 'Không thể thay đổi trạng thái bán của cửa hàng.');
            $ownedShop->status = $request->boolean('paused') ? ShopStatus::Paused : ShopStatus::Active;
            $ownedShop->save();
        }, 3);

        return to_route('shop-owner.products.index');
    }
}
