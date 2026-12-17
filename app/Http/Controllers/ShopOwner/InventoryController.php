<?php

namespace App\Http\Controllers\ShopOwner;

use App\Models\Shop;
use App\Models\User;
use App\Services\Inventory\Stock;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController
{
    public function index(Request $request, Stock $stock): JsonResponse|RedirectResponse|Response
    {
        $filters = $request->validate(['low_stock' => ['sometimes', 'boolean']]);
        $lowStock = (bool) ($filters['low_stock'] ?? false);

        $inventory = $this->inventory($this->shop($request), $stock)
            ->when($lowStock, fn (Builder $query) => $query
                ->where('product_variants.status', '<>', 'ARCHIVED')
                ->whereRaw('inventories.quantity <= inventories.reserved_quantity + inventories.low_stock_threshold'))
            ->orderBy('products.name')
            ->orderBy('product_variants.sku')
            ->orderBy('product_variants.id')
            ->paginate(25)
            ->appends($lowStock ? ['low_stock' => 1] : []);

        if ($request->expectsJson()) {
            return response()->json($inventory);
        }

        if ($inventory->currentPage() > $inventory->lastPage()) {
            return redirect()->to($inventory->url($inventory->lastPage()));
        }

        return Inertia::render('shop-owner/inventory', ['inventory' => $inventory, 'lowStock' => $lowStock]);
    }

    public function update(Request $request, string $variant, Stock $stock): JsonResponse|RedirectResponse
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

        if ($request->expectsJson()) {
            return response()->json(['data' => $this->inventory($shop, $stock)->where('product_variants.id', $variant)->firstOrFail()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Đã lưu cập nhật tồn kho.']);

        return back();
    }

    public function history(Request $request, string $variant, Stock $stock): JsonResponse|Response
    {
        $item = $this->inventory($this->shop($request), $stock)->where('product_variants.id', $variant)->firstOrFail();
        $listPage = $request->integer('inventory_page', 1);
        $lowStock = $request->boolean('low_stock');
        $movements = DB::table('inventory_movements')
            ->where('variant_id', $item->variant_id)
            ->orderByDesc('id')
            ->paginate(25)
            ->appends(($listPage > 1 ? ['inventory_page' => $listPage] : []) + ($lowStock ? ['low_stock' => 1] : []))
            ->through(function (\stdClass $movement): \stdClass {
                $movement->created_at = Carbon::parse($movement->created_at)->toIso8601String();

                return $movement;
            });

        return $request->expectsJson()
            ? response()->json($movements)
            : Inertia::render('shop-owner/inventory-history', [
                'variant' => $item,
                'movements' => $movements,
                'inventoryUrl' => route('shop-owner.products.inventory.index',
                    ($lowStock ? ['low_stock' => 1] : []) + ($listPage > 1 ? ['page' => $listPage] : [])),
            ]);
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
            ->selectRaw("CASE WHEN product_variants.status = 'ARCHIVED' THEN 1 ELSE 0 END AS archived")
            ->selectRaw('CASE WHEN inventories.quantity <= inventories.reserved_quantity + inventories.low_stock_threshold THEN 1 ELSE 0 END AS low_stock');
    }

    private function shop(Request $request): Shop
    {
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);
        abort_if($shop->status->isRestricted(), 403);

        return $shop;
    }
}
