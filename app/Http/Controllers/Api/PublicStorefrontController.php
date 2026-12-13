<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Storefront\PublicStorefront;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Trang chủ và danh mục công khai (SCRUM-71): /api/public/..., không cần đăng nhập.
 */
class PublicStorefrontController extends Controller
{
    private const PER_PAGE = 24;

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

    public function products(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'shop' => ['nullable', 'string', 'max:255'],
            'featured' => ['nullable', 'boolean'],
            ...$this->pageRules(),
        ]);
        $filters = [
            'category' => $data['category'] ?? null,
            'brand' => $data['brand'] ?? null,
            'shop' => $data['shop'] ?? null,
            'featured' => isset($data['featured']) ? filter_var($data['featured'], FILTER_VALIDATE_BOOLEAN) : null,
        ];

        return ApiResponse::success('Lấy danh sách sản phẩm thành công.',
            $this->storefront->productPage($filters, (int) ($data['page'] ?? 1), (int) ($data['perPage'] ?? self::PER_PAGE)));
    }

    public function shops(Request $request): JsonResponse
    {
        $data = $request->validate($this->pageRules());

        return ApiResponse::success('Lấy danh sách cửa hàng thành công.',
            $this->storefront->shopPage((int) ($data['page'] ?? 1), (int) ($data['perPage'] ?? self::PER_PAGE)));
    }

    public function shop(string $slug): JsonResponse
    {
        return ApiResponse::success('Lấy thông tin cửa hàng thành công.', $this->storefront->shopDetail($slug));
    }

    /** @return array<string, list<string>> */
    private function pageRules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'perPage' => ['nullable', 'integer', 'between:1,48'],
        ];
    }
}
