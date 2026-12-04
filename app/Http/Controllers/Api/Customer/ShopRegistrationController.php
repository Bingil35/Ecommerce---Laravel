<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\SaveShopRequest;
use App\Http\Resources\ShopResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\ShopService;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/customer/shop-registration: khách hàng gửi đăng ký mở cửa hàng.
 *
 * Cửa hàng được tạo ở trạng thái PENDING, chờ admin duyệt (SCRUM-138).
 * Frontend (SellerRegisterShopPage) còn đọc data.accessToken và data.user để cập nhật phiên đăng nhập;
 * hai trường này sẽ được bổ sung khi có đăng nhập bằng token (SCRUM-58) và phân quyền (SCRUM-66).
 */
class ShopRegistrationController extends Controller
{
    public function __invoke(SaveShopRequest $request, #[CurrentUser] User $user, ShopService $shops): JsonResponse
    {
        $shop = $shops->register($user, $request->shopData());

        return ApiResponse::success(
            'Đăng ký mở cửa hàng thành công. Cửa hàng đang chờ xác nhận.',
            ['shop' => ShopResource::make($shop)->resolve($request)],
            201,
        );
    }
}
