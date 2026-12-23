<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\ShopFollow\ListFollowedShopsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\ShopFollow\ShopFollows;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Theo dõi cửa hàng của khách (SCRUM-86/87): /api/customer/shops/{shop}/follow... và /api/customer/followed-shops.
 * user luôn lấy từ phiên đăng nhập, không bao giờ nhận từ body/query.
 */
class ShopFollowController extends Controller
{
    public function __construct(private readonly ShopFollows $follows) {}

    public function index(ListFollowedShopsRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success('Lấy danh sách cửa hàng đang theo dõi thành công.',
            $this->follows->page($user, $request->page(), $request->perPage()));
    }

    /** PUT idempotent: 201 khi vừa theo dõi, 200 khi đã theo dõi từ trước. */
    public function follow(#[CurrentUser] User $user, string $shop): JsonResponse
    {
        $followed = $this->follows->follow($user, $shop);

        return ApiResponse::success(
            $followed ? 'Đã theo dõi cửa hàng.' : 'Bạn đã theo dõi cửa hàng này.',
            ['shopId' => strtolower($shop), 'following' => true],
            $followed ? 201 : 200,
        );
    }

    /** DELETE idempotent: luôn 204, kể cả khi chưa theo dõi. */
    public function unfollow(#[CurrentUser] User $user, string $shop): Response
    {
        $this->follows->unfollow($user, $shop);

        return response()->noContent();
    }

    public function status(#[CurrentUser] User $user, string $shop): JsonResponse
    {
        return ApiResponse::success('Lấy trạng thái theo dõi thành công.',
            ['following' => $this->follows->isFollowing($user, $shop)]);
    }
}
