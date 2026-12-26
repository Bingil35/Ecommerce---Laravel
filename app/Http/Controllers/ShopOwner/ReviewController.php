<?php

namespace App\Http\Controllers\ShopOwner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reviews\ReplyReviewRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Shop;
use App\Models\User;
use App\Services\Reviews\ProductReviews;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Đánh giá sản phẩm của shop (SCRUM-98): chủ shop xem đánh giá và trả lời khách.
 */
class ReviewController extends Controller
{
    public function __construct(private readonly ProductReviews $reviews) {}

    /** Trang /shop-owner/reviews và API /api/shop-owner/reviews dùng chung bộ lọc ?filter=unreplied&rating=1&page=2. */
    public function index(Request $request, #[CurrentUser] User $user): JsonResponse|RedirectResponse|Response
    {
        $shop = $this->shop($request);
        $input = $request->validate([
            'filter' => ['nullable', 'string', Rule::in(ProductReviews::SHOP_FILTERS)],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ], [
            'filter.in' => 'Bộ lọc không hợp lệ.',
            'rating.integer' => 'Số sao phải từ 1 đến 5.',
            'rating.between' => 'Số sao phải từ 1 đến 5.',
            'page.integer' => 'Số trang không hợp lệ.',
            'page.min' => 'Số trang không hợp lệ.',
            'page.max' => 'Số trang không hợp lệ.',
        ]);
        $filter = isset($input['filter']) ? (string) $input['filter'] : null;
        $rating = isset($input['rating']) ? (int) $input['rating'] : null;
        $page = (int) ($input['page'] ?? 1);
        $reviews = $this->reviews->forShop($shop, $filter, $rating, $page);

        if ($request->routeIs('api.*')) {
            return ApiResponse::success('Lấy đánh giá của shop thành công.', $reviews);
        }

        // Trang đang xem không còn mục nào (ví dụ vừa trả lời mục cuối của trang cuối ở bộ lọc "Chưa trả lời"):
        // chuyển về trang hợp lệ cuối cùng để không bị kẹt ở trang rỗng mất nút phân trang.
        $lastPage = $reviews['pagination']['lastPage'];
        if ($page > $lastPage) {
            return to_route('shop-owner.reviews.index', array_filter(
                ['filter' => $filter, 'rating' => $rating, 'page' => $lastPage > 1 ? $lastPage : null],
                fn (mixed $value) => $value !== null,
            ));
        }

        return Inertia::render('shop-owner/reviews', [
            'shopName' => $shop->shop_name,
            'reviews' => $reviews,
            'filters' => ['filter' => $filter, 'rating' => $rating],
            // Đánh giá mới của shop (SCRUM-98), mới nhất trước.
            'updates' => $this->reviews->recentNotifications($user, $shop),
        ]);
    }

    public function reply(ReplyReviewRequest $request, string $review): JsonResponse
    {
        return ApiResponse::success('Đã gửi trả lời đánh giá.', $this->reviews->reply($this->shop($request), $review, $request->content()));
    }

    private function shop(Request $request): Shop
    {
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);
        abort_if($shop->status->isRestricted(), 403);

        return $shop;
    }
}
