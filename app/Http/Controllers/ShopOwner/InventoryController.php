<?php

namespace App\Http\Controllers\ShopOwner;

use App\Models\Shop;
use App\Models\User;
use App\Services\Inventory\Stock;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class InventoryController
{
    public function index(Request $request, Stock $stock): JsonResponse
    {
        $filters = $request->validate(['low_stock' => ['sometimes', 'boolean']]);

        return response()->json($this->inventory($this->shop($request), $stock)
            ->when($filters['low_stock'] ?? false, fn (Builder $query) => $query
                ->whereRaw('inventories.quantity <= inventories.reserved_quantity + inventories.low_stock_threshold'))
            ->orderBy('products.name')
            ->orderBy('product_variants.sku')
            ->orderBy('product_variants.id')
            ->paginate(25)
            ->withQueryString());
    }

    public function update(Request $request, string $variant, Stock $stock): JsonResponse
    {
        $input = $request->validate([
            'delta' => ['sometimes', 'required', 'integer', 'between:-'.Stock::MAX_QUANTITY.','.Stock::MAX_QUANTITY, 'not_in:0'],
            'low_stock_threshold' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.Stock::MAX_QUANTITY],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        if (! array_key_exists('delta', $input) && ! array_key_exists('low_stock_threshold', $input)) {
            throw ValidationException::withMessages(['delta' => 'Nhập thay đổi số lượng hoặc ngưỡng cảnh báo.']);
        }

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $shop = $this->shop($request);
        $settings = [];
        if (array_key_exists('low_stock_threshold', $input)) {
            $settings['low_stock_threshold'] = $input['low_stock_threshold'] === null ? null : (int) $input['low_stock_threshold'];
        }

        $stock->adjust($shop, $variant, $actor, (int) ($input['delta'] ?? 0), $input['reason'], $settings);

        return response()->json(['data' => $this->inventory($shop, $stock)->where('product_variants.id', $variant)->firstOrFail()]);
    }

    private function inventory(Shop $shop, Stock $stock): Builder
    {
        return $stock->variants($shop)
            ->join('inventories', 'inventories.variant_id', '=', 'product_variants.id')
            ->select([
                'product_variants.id as variant_id', 'product_variants.sku', 'products.name as product_name',
                'inventories.quantity', 'inventories.reserved_quantity', 'inventories.low_stock_threshold',
            ])
            ->selectRaw('CASE WHEN inventories.quantity >= inventories.reserved_quantity THEN inventories.quantity - inventories.reserved_quantity ELSE 0 END AS available_quantity')
            ->selectRaw('CASE WHEN inventories.quantity <= inventories.reserved_quantity + inventories.low_stock_threshold THEN 1 ELSE 0 END AS low_stock');
    }

    private function shop(Request $request): Shop
    {
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);

        return $shop;
    }
}
