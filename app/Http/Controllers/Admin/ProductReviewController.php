<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ManagementIndexRequest;
use App\Http\Requests\Admin\ReviewProductRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Catalog\ProductCatalog;
use App\Services\Catalog\ProductManagement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProductReviewController
{
    public function index(ManagementIndexRequest $request, ProductCatalog $catalog): Response|JsonResponse
    {
        $pending = DB::table('products')->join('shops', 'shops.id', '=', 'products.shop_id')->where('products.status', 'PENDING');
        $search = (string) $request->validated('search', '');
        if ($search !== '') {
            $pending->where(fn ($query) => $query->whereLike('products.name', '%'.$search.'%')->orWhereLike('shops.shop_name', '%'.$search.'%'));
        }
        $products = $catalog->summary($pending)->addSelect('shops.shop_name')->paginate(20)->withQueryString();
        if ($request->expectsJson() || $request->is('api/*')) {
            return ApiResponse::success('Lấy danh sách sản phẩm chờ duyệt thành công.', $products);
        }

        return Inertia::render('admin/product-reviews', [
            'products' => $products, 'filters' => ['search' => $search],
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

    public function decide(ReviewProductRequest $request, string $product, ProductManagement $management): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $admin = $request->user();
        abort_unless($admin instanceof User, 403);
        $management->review($product, (int) $data['revision'], $data['status'], $data['note'] ?? null, $admin);
        if ($request->expectsJson() || $request->is('api/*')) {
            return ApiResponse::success('Đã xử lý duyệt sản phẩm.');
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Đã xử lý duyệt sản phẩm.']);

        return to_route('admin.product-reviews.index');
    }

    public function bulk(ReviewProductRequest $request, ProductManagement $management): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $admin = $request->user();
        abort_unless($admin instanceof User, 403);
        $management->reviewMany($data['products'], $data['status'], $data['note'] ?? null, $admin);
        if ($request->expectsJson() || $request->is('api/*')) {
            return ApiResponse::success('Đã xử lý duyệt các sản phẩm đã chọn.');
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Đã xử lý duyệt các sản phẩm đã chọn.']);

        return to_route('admin.product-reviews.index');
    }
}
