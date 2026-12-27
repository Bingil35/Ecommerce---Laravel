<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reviews\StoreReviewRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Reviews\ProductReviews;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Đánh giá của khách (SCRUM-99): gửi đánh giá sản phẩm đã nhận, thích/bỏ thích đánh giá.
 */
class ReviewController extends Controller
{
    public function __construct(private readonly ProductReviews $reviews) {}

    public function store(StoreReviewRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success('Cảm ơn bạn đã đánh giá sản phẩm.', $this->reviews->create(
            $user,
            (string) $request->validated('suborderId'),
            (string) $request->validated('variantId'),
            (int) $request->validated('rating'),
            $request->content(),
        ), 201);
    }

    /** GET ?ids[]=...: những đánh giá đang hiển thị mà khách đã thích. */
    public function likes(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $input = $request->validate([
            'ids' => ['required', 'array', 'max:'.ProductReviews::PER_PAGE * 5],
            'ids.*' => ['required', 'string', 'uuid'],
        ], [
            'ids.required' => 'Thiếu danh sách đánh giá.',
            'ids.max' => 'Danh sách đánh giá quá dài.',
            'ids.*.uuid' => 'Đánh giá không hợp lệ.',
        ]);

        return ApiResponse::success('Lấy trạng thái thích thành công.', [
            'liked' => $this->reviews->likedIds($user, array_values(array_map('strval', $input['ids']))),
        ]);
    }

    public function like(#[CurrentUser] User $user, string $review): JsonResponse
    {
        return ApiResponse::success('Đã thích đánh giá.', $this->reviews->like($user, $review));
    }

    public function unlike(#[CurrentUser] User $user, string $review): JsonResponse
    {
        return ApiResponse::success('Đã bỏ thích đánh giá.', $this->reviews->unlike($user, $review));
    }
}
