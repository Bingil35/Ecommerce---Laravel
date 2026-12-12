<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Services\Catalog\ProductCatalog;
use App\Services\Catalog\ProductManagement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProductReviewController
{
    public function index(ProductCatalog $catalog): Response
    {
        $pending = DB::table('products')->join('shops', 'shops.id', '=', 'products.shop_id')->where('products.status', 'PENDING');

        return Inertia::render('admin/product-reviews', [
            'products' => $catalog->summary($pending)->addSelect('shops.shop_name')->paginate(20),
        ]);
    }

    public function show(string $product, ProductCatalog $catalog): Response
    {
        $item = DB::table('products')->join('shops', 'shops.id', '=', 'products.shop_id')
            ->where('products.status', 'PENDING')->where('products.id', $product)
            ->firstOrFail(['products.*', 'shops.shop_name']);

        return Inertia::render('shop-owner/product-editor', [
            'product' => $catalog->details($item),
            'categories' => $catalog->categories(),
            'review' => true,
        ]);
    }

    public function decide(Request $request, string $product, ProductManagement $management): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'in:ACTIVE,REJECTED'],
            'note' => ['nullable', 'string', 'max:1000', 'required_if:status,REJECTED'],
        ]);
        $admin = $request->user();
        abort_unless($admin instanceof User, 403);
        $management->review($product, (int) $data['revision'], $data['status'], $data['note'] ?? null, $admin);

        return to_route('admin.product-reviews.index');
    }
}
