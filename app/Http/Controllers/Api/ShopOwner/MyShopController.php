<?php

namespace App\Http\Controllers\Api\ShopOwner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\SaveShopRequest;
use App\Http\Requests\Shop\UploadShopImageRequest;
use App\Http\Resources\ShopResource;
use App\Http\Responses\ApiResponse;
use App\Models\Shop;
use App\Models\User;
use App\Services\ShopService;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Cửa hàng của chủ shop đang đăng nhập: /api/shop-owner/shop/...
 * Đường dẫn và nội dung trả về khớp với shopApi.ts của frontend.
 */
class MyShopController extends Controller
{
    public function __construct(private readonly ShopService $shops) {}

    /**
     * POST /api/shop-owner/shop: tài khoản đã có vai trò SHOP_OWNER tự tạo cửa hàng (luồng cũ của bản Spring).
     */
    public function store(SaveShopRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $shop = $this->shops->register($user, $request->shopData());

        return ApiResponse::success(
            'Tạo cửa hàng thành công. Cửa hàng đang chờ xác nhận.',
            ShopResource::make($shop)->resolve($request),
            201,
        );
    }

    /**
     * GET /api/shop-owner/shop/me
     */
    public function show(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $shop = $this->ownShop($user);
        Gate::authorize('view', $shop);

        return ApiResponse::success(
            'Lấy thông tin cửa hàng thành công.',
            ShopResource::make($shop)->resolve($request),
        );
    }

    /**
     * PUT /api/shop-owner/shop/me
     */
    public function update(SaveShopRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $shop = $this->ownShop($user);
        Gate::authorize('update', $shop);

        $this->shops->update($shop, $request->shopData());

        return ApiResponse::success(
            'Cập nhật thông tin cửa hàng thành công.',
            ShopResource::make($shop)->resolve($request),
        );
    }

    /**
     * POST /api/shop-owner/shop/me/images (multipart: file, kind = logo | banner)
     */
    public function uploadImage(UploadShopImageRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $shop = $this->ownShop($user);
        Gate::authorize('update', $shop);

        $this->shops->updateImage($shop, $request->imageKind(), $request->imageFile());

        return ApiResponse::success(
            'Tải ảnh cửa hàng thành công.',
            ShopResource::make($shop)->resolve($request),
        );
    }

    private function ownShop(User $user): Shop
    {
        $shop = $user->shop;

        abort_if($shop === null, 404, 'Tài khoản chưa có cửa hàng.');

        return $shop;
    }
}
