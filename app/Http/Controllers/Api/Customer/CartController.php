<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cart\AddCartItemRequest;
use App\Http\Requests\Cart\UpdateCartItemRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Cart\CustomerCart;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/**
 * Giỏ hàng của khách (SCRUM-91): /api/customer/cart... Mọi phản hồi trả lại cả giỏ sau thay đổi.
 */
class CartController extends Controller
{
    public function __construct(private readonly CustomerCart $cart) {}

    public function show(#[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success('Lấy giỏ hàng thành công.', $this->cart->show($user));
    }

    public function store(AddCartItemRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success('Đã thêm sản phẩm vào giỏ hàng.',
            $this->cart->add($user, $request->variantId(), $request->quantity()), 201);
    }

    public function update(UpdateCartItemRequest $request, #[CurrentUser] User $user, string $item): JsonResponse
    {
        return ApiResponse::success('Đã cập nhật số lượng.', $this->cart->update($user, $item, $request->quantity()));
    }

    public function destroy(#[CurrentUser] User $user, string $item): JsonResponse
    {
        return ApiResponse::success('Đã xóa sản phẩm khỏi giỏ hàng.', $this->cart->remove($user, $item));
    }
}
