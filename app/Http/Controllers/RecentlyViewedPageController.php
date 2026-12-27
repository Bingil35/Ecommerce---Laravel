<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RecentlyViewed\RecentlyViewedProducts;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trang "Sản phẩm đã xem" (SCRUM-88). Danh sách, tìm kiếm, sắp xếp đi qua /api/customer/recently-viewed;
 * trang chỉ nhận total (số sản phẩm trong lịch sử, không áp tìm kiếm) cho dòng phụ đề, tải lại riêng
 * sau khi xóa. Dùng giao diện storefront nên luôn sáng như WishlistPageController.
 */
class RecentlyViewedPageController extends Controller
{
    public function __invoke(#[CurrentUser] User $user, RecentlyViewedProducts $history): Response
    {
        return Inertia::render('storefront/recently-viewed', [
            'total' => fn () => $history->count($user),
        ])->withViewData(['appearance' => 'light', 'lightOnly' => true]);
    }
}
