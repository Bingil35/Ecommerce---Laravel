<?php

namespace App\Http\Controllers\ShopOwner;

use App\Enums\ShopStatus;
use App\Http\Requests\Shop\SaveProductRequest;
use App\Models\Shop;
use App\Models\User;
use App\Services\Catalog\ProductCatalog;
use App\Services\Catalog\ProductManagement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

class ProductController
{
    public function __construct(private ProductCatalog $catalog, private ProductManagement $management) {}

    public function editor(Request $request, ?string $product = null): Response
    {
        $shop = $this->shop($request);
        $item = $product ? $this->catalog->owned($shop)->where('id', $product)->firstOrFail() : null;

        return Inertia::render('shop-owner/product-editor', [
            'product' => $item ? $this->catalog->details($item) : null,
            'categories' => $this->catalog->categories(),
            'limits' => [
                'file' => min(UploadedFile::getMaxFilesize(), SaveProductRequest::MAX_FILE_KB * 1024),
                'request' => ini_parse_quantity((string) ini_get('post_max_size')),
            ],
        ]);
    }

    public function save(SaveProductRequest $request, ?string $product = null): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $this->management->save($this->shop($request), $actor, $product, $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Đã lưu sản phẩm.']);

        return to_route('shop-owner.products.index');
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'list', 'max:100'],
            'ids.*' => ['required', 'uuid', 'distinct:ignore_case'],
            'action' => ['required', 'in:PENDING,ACTIVE,INACTIVE,DELETE'],
        ]);
        $this->management->apply($this->shop($request), $data['ids'], $data['action']);

        return $this->done();
    }

    public function status(Request $request, string $product): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:PENDING,ACTIVE,INACTIVE']]);
        $this->management->apply($this->shop($request), [$product], $data['status']);

        return $this->done();
    }

    public function destroy(Request $request, string $product): RedirectResponse
    {
        $this->management->apply($this->shop($request), [$product], 'DELETE');

        return $this->done();
    }

    private function done(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Đã cập nhật danh sách sản phẩm.']);

        return back();
    }

    private function shop(Request $request): Shop
    {
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop && $shop->status === ShopStatus::Active, 403);

        return $shop;
    }
}
