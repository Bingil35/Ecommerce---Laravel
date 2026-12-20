<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cart\CheckCouponRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Cart\CartVouchers;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Voucher khả dụng và kiểm tra mã với giỏ hiện tại (SCRUM-91). Chỉ tính thử, không trừ lượt dùng.
 */
class CouponController extends Controller
{
    public function __construct(private readonly CartVouchers $vouchers) {}

    public function index(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $data = $request->validate(['shopId' => ['sometimes', 'string', 'uuid']], ['shopId.uuid' => 'Cửa hàng không hợp lệ.']);

        return ApiResponse::success('Lấy danh sách voucher thành công.', $this->vouchers->available($user, $data['shopId'] ?? null));
    }

    public function check(CheckCouponRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success('Voucher áp dụng được.', $this->vouchers->check($user, $request->shopId(), $request->code()));
    }
}
