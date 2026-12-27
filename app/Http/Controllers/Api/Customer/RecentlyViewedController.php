<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\RecentlyViewed\ListRecentlyViewedRequest;
use App\Http\Requests\RecentlyViewed\RecordRecentlyViewedRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\RecentlyViewed\RecentlyViewedProducts;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Sản phẩm đã xem gần đây của khách (SCRUM-86/87): /api/customer/recently-viewed...
 * user luôn lấy từ phiên đăng nhập, không bao giờ nhận từ body/query.
 */
class RecentlyViewedController extends Controller
{
    public function __construct(private readonly RecentlyViewedProducts $history) {}

    public function index(ListRecentlyViewedRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success('Lấy sản phẩm đã xem gần đây thành công.',
            $this->history->list($user, $request->limit(), $request->terms(), $request->sort()));
    }

    /** POST: mỗi lần gọi đều cập nhật thời điểm xem, luôn 204. */
    public function store(RecordRecentlyViewedRequest $request, #[CurrentUser] User $user): Response
    {
        $this->history->record($user, $request->productId());

        return response()->noContent();
    }

    /** Xóa một mục, idempotent: luôn 204. */
    public function destroy(#[CurrentUser] User $user, string $product): Response
    {
        $this->history->remove($user, $product);

        return response()->noContent();
    }

    /** Xóa toàn bộ lịch sử, idempotent: luôn 204. */
    public function clear(#[CurrentUser] User $user): Response
    {
        $this->history->clear($user);

        return response()->noContent();
    }
}
