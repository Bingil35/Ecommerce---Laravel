<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\SearchProductsRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Storefront\ProductDetail;
use App\Services\Storefront\PublicStorefront;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Trang chủ, danh mục, tìm kiếm và chi tiết sản phẩm công khai (SCRUM-71, SCRUM-75, SCRUM-78): /api/public/..., không cần đăng nhập.
 */
class PublicStorefrontController extends Controller
{
    public function __construct(private readonly PublicStorefront $storefront) {}

    public function home(): JsonResponse
    {
        return ApiResponse::success('Lấy dữ liệu trang chủ thành công.', $this->storefront->home());
    }

    public function categories(): JsonResponse
    {
        return ApiResponse::success('Lấy danh mục thành công.', $this->storefront->categories());
    }

    public function brands(): JsonResponse
    {
        return ApiResponse::success('Lấy thương hiệu thành công.', $this->storefront->brands());
    }

    public function banners(): JsonResponse
    {
        return ApiResponse::success('Lấy banner thành công.', $this->storefront->banners());
    }

    public function products(SearchProductsRequest $request): JsonResponse
    {
        return ApiResponse::success('Lấy danh sách sản phẩm thành công.',
            $this->storefront->productPage($request->filters(), $request->page(), $request->perPage()));
    }

    public function product(string $slug, ProductDetail $details): JsonResponse
    {
        return ApiResponse::success('Lấy chi tiết sản phẩm thành công.', $details->show($slug));
    }

    public function relatedProducts(string $slug, ProductDetail $details): JsonResponse
    {
        return ApiResponse::success('Lấy sản phẩm liên quan thành công.', $details->related($slug));
    }

    public function shops(Request $request): JsonResponse
    {
        $data = $request->validate(SearchProductsRequest::pageRules());

        return ApiResponse::success('Lấy danh sách cửa hàng thành công.', $this->storefront->shopPage(
            SearchProductsRequest::clampPage($data['page'] ?? null), (int) ($data['perPage'] ?? SearchProductsRequest::PER_PAGE)));
    }

    public function shopLocations(): JsonResponse
    {
        return ApiResponse::success('Lấy danh sách tỉnh/thành của cửa hàng thành công.', $this->storefront->shopLocations());
    }

    public function shop(string $slug): JsonResponse
    {
        return ApiResponse::success('Lấy thông tin cửa hàng thành công.', $this->storefront->shopDetail($slug));
    }
}
