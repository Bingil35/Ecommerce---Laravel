<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Wishlist\ListWishlistRequest;
use App\Http\Requests\Wishlist\WishlistStatusRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Wishlist\CustomerWishlist;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Sản phẩm yêu thích của khách (SCRUM-86/87): /api/customer/wishlist...
 * user luôn lấy từ phiên đăng nhập, không bao giờ nhận từ body/query.
 */
class WishlistController extends Controller
{
    public function __construct(private readonly CustomerWishlist $wishlist) {}

    public function index(ListWishlistRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success('Lấy danh sách yêu thích thành công.',
            $this->wishlist->page($user, $request->filters(), $request->page(), $request->perPage()));
    }

    /** PUT idempotent: 201 khi vừa thêm, 200 khi sản phẩm đã có sẵn trong danh sách. */
    public function store(#[CurrentUser] User $user, string $product): JsonResponse
    {
        $added = $this->wishlist->add($user, $product);

        return ApiResponse::success(
            $added ? 'Đã thêm sản phẩm vào danh sách yêu thích.' : 'Sản phẩm đã có trong danh sách yêu thích.',
            ['productId' => strtolower($product), 'inWishlist' => true],
            $added ? 201 : 200,
        );
    }

    /** DELETE idempotent: luôn 204, kể cả khi sản phẩm không có trong danh sách. */
    public function destroy(#[CurrentUser] User $user, string $product): Response
    {
        $this->wishlist->remove($user, $product);

        return response()->noContent();
    }

    /** DELETE /api/customer/wishlist: xóa toàn bộ danh sách, idempotent: luôn 204. */
    public function clear(#[CurrentUser] User $user): Response
    {
        $this->wishlist->clear($user);

        return response()->noContent();
    }

    public function status(WishlistStatusRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success('Lấy trạng thái yêu thích thành công.',
            (object) $this->wishlist->statuses($user, $request->productIds()));
    }
}
