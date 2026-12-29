<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * Trang "Sản phẩm yêu thích" (SCRUM-88). Danh sách, tìm kiếm, lọc, sắp xếp đi qua /api/customer/wishlist,
 * nên trang không nhận dữ liệu ban đầu. Dùng giao diện storefront nên luôn sáng như CartPageController.
 */
class WishlistPageController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('storefront/wishlist')
            ->withViewData(['appearance' => 'light', 'lightOnly' => true]);
    }
}
