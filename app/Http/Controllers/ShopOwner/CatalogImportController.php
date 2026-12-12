<?php

namespace App\Http\Controllers\ShopOwner;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Services\Catalog\CatalogImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CatalogImportController
{
    public function create(Request $request): Response
    {
        $this->activeShop($request);

        return Inertia::render('shop-owner/import-products', ['maxUploadKiB' => $this->maxUploadKiB()]);
    }

    public function __invoke(Request $request, CatalogImport $import): JsonResponse|RedirectResponse
    {
        $shop = $this->activeShop($request);

        $request->validate(['file' => ['required', 'file', 'max:'.$this->maxUploadKiB(), 'extensions:csv,xlsx']]);
        $file = $request->file('file');
        if (! $file instanceof UploadedFile || ($path = $file->getRealPath()) === false) {
            throw ValidationException::withMessages(['file' => 'Không đọc được tệp tải lên.']);
        }

        $counts = $import->import($shop, $path, strtolower($file->getClientOriginalExtension()) === 'xlsx');
        if ($request->expectsJson()) {
            return response()->json($counts, 201);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Đã tạo {$counts['products']} sản phẩm nháp và {$counts['variants']} biến thể.",
        ]);

        return to_route('shop-owner.products.import');
    }

    private function activeShop(Request $request): Shop
    {
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);
        abort_unless($shop->status === ShopStatus::Active, 403, 'Chỉ cửa hàng đang hoạt động mới có thể nhập sản phẩm.');

        return $shop;
    }

    private function maxUploadKiB(): int
    {
        $limit = min(5 * 1024 * 1024, UploadedFile::getMaxFilesize());
        $postMax = ini_parse_quantity((string) ini_get('post_max_size'));

        // PHP limits the complete multipart request, including its headers and boundaries.
        if ($postMax > 0) {
            $limit = min($limit, max(0, $postMax - 64 * 1024));
        }

        return intdiv((int) $limit, 1024);
    }
}
