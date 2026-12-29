<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Checkout\CheckoutRequest;
use App\Http\Requests\Checkout\PlaceOrderRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Checkout\Checkout;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/**
 * Xem trước và đặt đơn COD (SCRUM-91): /api/customer/checkout/preview và /api/customer/orders.
 */
class CheckoutController extends Controller
{
    public function __construct(private readonly Checkout $checkout) {}

    public function preview(CheckoutRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success('Tính trước đơn hàng thành công.',
            $this->checkout->preview($user, $request->itemIds(), $request->coupons(), (int) $request->validated('points', 0)));
    }

    public function store(PlaceOrderRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success('Đặt hàng thành công.', $this->checkout->place(
            $user, $request->itemIds(), $request->addressId(), $request->coupons(), $request->expectedTotal(), (int) $request->validated('points', 0),
        ), 201);
    }
}
