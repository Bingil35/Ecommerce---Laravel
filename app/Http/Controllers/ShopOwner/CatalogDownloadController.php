<?php

namespace App\Http\Controllers\ShopOwner;

use App\Models\Shop;
use App\Services\Catalog\CatalogDownload;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CatalogDownloadController
{
    public function template(Request $request, string $format, CatalogDownload $download): StreamedResponse
    {
        return $download->download($this->shop($request), $format, template: true);
    }

    public function export(Request $request, string $format, CatalogDownload $download): StreamedResponse
    {
        return $download->download($this->shop($request), $format, template: false);
    }

    private function shop(Request $request): Shop
    {
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);
        abort_if($shop->status->isRestricted(), 403, 'Không thể tải danh mục của cửa hàng đang bị khóa hoặc đã đóng.');

        return $shop;
    }
}
